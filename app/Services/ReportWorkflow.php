<?php

namespace App\Services;

use App\Models\HseReport;
use App\Models\HseReportStatusHistory;
use App\Models\User;
use App\Notifications\HseReportCreatedNotification;
use App\Notifications\HseReportStatusChangedNotification;
use App\Notifications\HseReportWorkflowNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * The report review workflow.
 *
 *   new ──accept──► under_review ──triage──► under_investigation ──complete_investigation──► actions_in_progress
 *    │                  │            └──(low risk: straight to actions)──────────────────────────────┘
 *    ├──reject──► rejected                                                                            │
 *    └──return──► returned ──resubmit──► new                                       submit_for_approval (no open actions)
 *                                                                                                     ▼
 *                                         closed ◄──approve (manager)── pending_approval ──send_back──► actions_in_progress
 */
class ReportWorkflow
{
    /** action => [allowed from statuses, who may do it]. */
    private const ACTIONS = [
        'accept' => [['new'], 'staff'],
        'reject' => [['new', 'under_review'], 'staff'],
        'return' => [['new', 'under_review'], 'staff'],
        'resubmit' => [['returned'], 'author'],
        'triage' => [['under_review'], 'staff'],
        'complete_investigation' => [['under_investigation'], 'owner'],
        'submit_for_approval' => [['actions_in_progress'], 'owner'],
        'approve' => [['pending_approval'], 'approver'],
        'send_back' => [['pending_approval'], 'approver'],
    ];

    /** Actions the user may take on the report right now (buttons on the report page). */
    public function allowedActions(HseReport $report, ?User $user): array
    {
        return array_values(array_filter(array_keys(self::ACTIONS), fn ($action) => $this->can($report, $user, $action)));
    }

    public function can(HseReport $report, ?User $user, string $action): bool
    {
        if (! $user || ! isset(self::ACTIONS[$action])) {
            return false;
        }
        [$from, $who] = self::ACTIONS[$action];
        if (! in_array($report->status, $from, true)) {
            return false;
        }

        return match ($who) {
            'staff' => $user->isStaff(),
            // The owner works the report; any other HSE staff member may step in.
            'owner' => $user->isStaff() || (int) $report->owner_id === (int) $user->id,
            'author' => $user->isStaff() || (int) $report->user_id === (int) $user->id,
            'approver' => $user->canApproveReports(),
        };
    }

    /**
     * Run a workflow action. Returns an error message (translated) when a precondition
     * is not met, or null on success. Authorization is checked by the caller with can().
     */
    public function perform(HseReport $report, User $actor, string $action, array $input = []): ?string
    {
        $note = isset($input['note']) ? trim((string) $input['note']) : null;

        switch ($action) {
            case 'accept':
                $this->move($report, 'under_review', $actor);
                break;

            case 'reject':
            case 'return':
                $this->move($report, $action === 'reject' ? 'rejected' : 'returned', $actor, $note, ['workflow_note' => $note]);
                break;

            case 'resubmit':
                $this->move($report, 'new', $actor, null, ['workflow_note' => null]);
                $this->notifyTeam($report, $actor);
                break;

            case 'triage':
                $report->fill(array_intersect_key($input, array_flip(['report_type', 'risk_level', 'hipo', 'owner_id'])));
                $next = $report->requiresInvestigation() ? 'under_investigation' : 'actions_in_progress';
                $this->move($report, $next, $actor);
                $owner = $report->owner;
                if ($owner && (int) $owner->id !== (int) $actor->id) {
                    $owner->notify(new HseReportWorkflowNotification($report, 'assigned', $actor->name));
                }
                break;

            case 'complete_investigation':
                if (blank($report->direct_cause) || blank($report->root_cause)) {
                    return __('messages.wf_need_causes');
                }
                $this->move($report, 'actions_in_progress', $actor);
                break;

            case 'submit_for_approval':
                if ($report->actions()->open()->exists()) {
                    return __('messages.wf_open_actions');
                }
                $this->toApproval($report, $actor);
                break;

            case 'approve':
                if ($report->actions()->open()->exists()) {
                    return __('messages.wf_open_actions');
                }
                $this->move($report, 'closed', $actor, $input['closure_summary'] ?? null, [
                    'closure_summary' => $input['closure_summary'] ?? null,
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                ]);
                break;

            case 'send_back':
                $this->move($report, 'actions_in_progress', $actor, $note);
                $owner = $report->owner;
                if ($owner && (int) $owner->id !== (int) $actor->id) {
                    $owner->notify(new HseReportWorkflowNotification($report, 'sent_back', $actor->name, $note));
                }
                break;
        }

        return null;
    }

    /** Called when an action is completed: once nothing is open, the report goes to approval by itself. */
    public function actionsChanged(HseReport $report, User $actor): void
    {
        $report->refresh();
        $hasOpen = $report->actions()->open()->exists();

        if ($report->status === 'actions_in_progress' && ! $hasOpen && $report->actions()->exists()) {
            $this->toApproval($report, $actor);
        } elseif ($report->status === 'pending_approval' && $hasOpen) {
            // A new or reopened action means the work is not finished after all.
            $this->move($report, 'actions_in_progress', $actor);
        }
    }

    /** New report (or resubmitted one): tell the HSE team. */
    public function notifyTeam(HseReport $report, ?User $actor): void
    {
        $team = User::query()->whereIn('role', User::STAFF_ROLES)->where('is_approved', true)
            ->when($actor, fn ($q) => $q->whereKeyNot($actor->id))->get();
        Notification::send($team, new HseReportCreatedNotification($report));
    }

    private function toApproval(HseReport $report, User $actor): void
    {
        $this->move($report, 'pending_approval', $actor);
        $approvers = User::query()->whereIn('role', ['hse_manager', 'admin'])->where('is_approved', true)
            ->whereKeyNot($actor->id)->get();
        Notification::send($approvers, new HseReportWorkflowNotification($report, 'needs_approval', $actor->name));
    }

    /** Change the status, start the stage timer, record the history and tell the author. */
    private function move(HseReport $report, string $to, User $actor, ?string $note = null, array $extra = []): void
    {
        $from = $report->status;

        DB::transaction(function () use ($report, $to, $actor, $note, $extra, $from) {
            $report->fill($extra + ['status' => $to, 'stage_started_at' => now(), 'last_escalated_at' => null])->save();

            HseReportStatusHistory::create([
                'hse_report_id' => $report->id,
                'report_number' => $report->report_number,
                'old_status' => $from,
                'new_status' => $to,
                'note' => $note ?: null,
                'changed_by' => $actor->id,
                'changed_by_name' => $actor->name,
            ]);
        });

        $author = $report->user;
        if (! $author || (int) $author->id === (int) $actor->id) {
            return;
        }
        $author->notify(new HseReportStatusChangedNotification($report, $from, $actor->name, $note ?: null));

        if ($author->isEmployee() && $author->email) {
            try {
                $body = __('messages.status_changed_email_body', ['report_number' => $report->report_number, 'status' => __('messages.' . $to)]);
                if ($note) {
                    $body .= "\n\n" . $note;
                }
                $body .= "\n" . route('hse-reports.show', $report);
                Mail::raw($body, fn ($message) => $message->to($author->email)->subject(__('messages.status_changed_email_subject')));
            } catch (\Throwable $e) {
                Log::warning('Status change email failed', ['report' => $report->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
