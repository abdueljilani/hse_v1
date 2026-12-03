<?php

namespace App\Http\Controllers;

use App\Models\HseReport;
use App\Models\HseReportAction;
use App\Models\HseReportAudit;
use App\Notifications\HseActionNotification;
use App\Services\ReportWorkflow;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class HseReportActionController extends Controller
{
    /** "My actions" page. Staff can switch to every action in the system. */
    public function index(Request $request)
    {
        $user = $request->user();
        $isStaff = $user->isStaff();

        $filters = $request->validate([
            'scope' => ['nullable', Rule::in(['mine', 'all'])],
            'status' => ['nullable', Rule::in(['open', 'overdue', 'done', 'any'])],
        ]);
        $scope = $isStaff ? ($filters['scope'] ?? 'mine') : 'mine';
        $status = $filters['status'] ?? 'open';

        $query = HseReportAction::query()->with(['report:id,report_number,title,status', 'assignee:id,name']);
        if ($scope === 'mine') {
            $query->where('assigned_to', $user->id);
        }
        match ($status) {
            'open' => $query->open(),
            'overdue' => $query->overdue(),
            'done' => $query->where('status', 'done'),
            default => null,
        };

        $base = HseReportAction::query()->when($scope === 'mine', fn ($q) => $q->where('assigned_to', $user->id));

        return Inertia::render('Actions/Index', [
            'actions' => $query
                ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
                ->orderByRaw('due_date IS NULL')
                ->orderBy('due_date')
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'counts' => [
                'open' => (clone $base)->open()->count(),
                'overdue' => (clone $base)->overdue()->count(),
                'done' => (clone $base)->where('status', 'done')->count(),
            ],
            'filters' => ['scope' => $scope, 'status' => $status],
            'isStaff' => $isStaff,
            'labels' => array_filter(__('messages'), 'is_string'),
        ]);
    }

    public function store(Request $request, HseReport $hseReport)
    {
        $this->authorizeStaff($request);

        $data = $request->validate($this->rules());
        $action = $hseReport->actions()->create($data + ['created_by' => $request->user()->id, 'status' => 'open']);
        HseReportAudit::record($hseReport, 'action_added', $this->summary($action));

        $this->notifyAssignee($action, $request);
        app(ReportWorkflow::class)->actionsChanged($hseReport, $request->user());

        return back()->with('success', __('messages.action_added'));
    }

    public function update(Request $request, HseReport $hseReport, HseReportAction $action)
    {
        $this->authorizeStaff($request);
        $this->ensureBelongs($hseReport, $action);

        $previousAssignee = $action->assigned_to;
        $action->update($request->validate($this->rules()));
        HseReportAudit::record($hseReport, 'action_updated', $this->summary($action));

        if ((int) $action->assigned_to !== (int) $previousAssignee) {
            $this->notifyAssignee($action, $request);
        }

        return back()->with('success', __('messages.action_updated'));
    }

    /** Mark an action done (with an optional note) or reopen it. */
    public function toggle(Request $request, HseReport $hseReport, HseReportAction $action)
    {
        $this->ensureBelongs($hseReport, $action);
        abort_unless($action->canBeCompletedBy($request->user()), 403);

        $data = $request->validate(['completion_note' => ['nullable', 'string', 'max:2000']]);

        if ($action->status === 'open') {
            $action->update([
                'status' => 'done',
                'completed_at' => now(),
                'completed_by' => $request->user()->id,
                'completion_note' => $data['completion_note'] ?? null,
            ]);

            $creator = $action->creator;
            if ($creator && (int) $creator->id !== (int) $request->user()->id) {
                $creator->notify(new HseActionNotification($action, 'completed', $request->user()->name));
            }
            HseReportAudit::record($hseReport, 'action_completed', $this->summary($action));
            $message = __('messages.action_completed');
        } else {
            $action->update(['status' => 'open', 'completed_at' => null, 'completed_by' => null, 'completion_note' => null]);
            HseReportAudit::record($hseReport, 'action_reopened', $this->summary($action));
            $message = __('messages.action_reopened');
        }

        // Last open action done → the report goes to approval; a reopened action brings it back.
        app(ReportWorkflow::class)->actionsChanged($hseReport, $request->user());

        return back()->with('success', $message);
    }

    public function destroy(Request $request, HseReport $hseReport, HseReportAction $action)
    {
        $this->authorizeStaff($request);
        $this->ensureBelongs($hseReport, $action);

        $action->delete();
        HseReportAudit::record($hseReport, 'action_deleted', $this->summary($action));
        app(ReportWorkflow::class)->actionsChanged($hseReport, $request->user());

        return back()->with('success', __('messages.action_deleted'));
    }

    private function summary(HseReportAction $action): array
    {
        return ['name' => mb_substr($action->description, 0, 120), 'assignee' => $action->assignee?->name];
    }

    private function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:2000'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
        ];
    }

    private function notifyAssignee(HseReportAction $action, Request $request): void
    {
        $assignee = $action->assignee;
        if ($assignee && (int) $assignee->id !== (int) $request->user()->id) {
            $assignee->notify(new HseActionNotification($action, 'assigned', $request->user()->name));
        }
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless($request->user()?->isStaff(), 403);
    }

    private function ensureBelongs(HseReport $report, HseReportAction $action): void
    {
        abort_unless((int) $action->hse_report_id === (int) $report->id, 404);
    }
}
