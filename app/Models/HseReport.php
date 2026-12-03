<?php


namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HseReport extends Model
{
    /** Workflow stages, in order. "returned" and "rejected" are side exits. */
    public const STATUSES = [
        'new', 'returned', 'under_review', 'under_investigation', 'actions_in_progress', 'pending_approval', 'closed', 'rejected',
    ];

    /** Stages that are still being worked on. */
    public const ACTIVE_STATUSES = ['new', 'returned', 'under_review', 'under_investigation', 'actions_in_progress', 'pending_approval'];

    /** Time allowed in each stage (hours) before the report counts as overdue and is escalated. */
    public const SLA_HOURS = [
        'new' => 24,
        'under_review' => 24,
        'under_investigation' => 24 * 7,
        'pending_approval' => 24 * 3,
    ];

    /** Stages in which the author may still change the report (delete it, add files). */
    public const AUTHOR_EDITABLE_STATUSES = ['new', 'returned'];

    protected $fillable = [
        'user_id',
        'report_number',
        'title',
        'report_type',
        'location',
        'department',
        'event_date',
        'event_time',
        'description',
        'direct_cause',
        'direct_cause_comment',
        'underlying_cause',
        'underlying_cause_comment',
        'root_cause',
        'root_cause_comment',
        'confirmed_by_investigation',
        'risk_level',
        'event_class',
        'hipo',
        'corrective_action',
        'notify_user_id',
        'reported_by_id',
        'status',
        'reported_at',
        'owner_id',
        'stage_started_at',
        'last_escalated_at',
        'workflow_note',
        'closure_summary',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'reported_at' => 'datetime',
            'stage_started_at' => 'datetime',
            'last_escalated_at' => 'datetime',
            'approved_at' => 'datetime',
            'event_date' => 'date:Y-m-d',
            'hipo' => 'boolean',
            'confirmed_by_investigation' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Delete attachments through Eloquent so their files are removed from disk too.
        static::created(fn (self $report) => HseReportAudit::record($report, 'created'));
        static::updated(function (self $report) {
            $changes = HseReportAudit::diff($report);
            if ($changes) {
                HseReportAudit::record($report, 'updated', $changes);
            }
        });
        static::deleting(fn (self $report) => $report->attachments()->get()->each->delete());
        static::deleted(fn (self $report) => \Illuminate\Support\Facades\Storage::disk(HseReportAttachment::DISK)->deleteDirectory('hse-reports/' . $report->id));
    }

    /** Whether the user may open this report (staff, or an employee linked to it). */
    public function isVisibleTo(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->isStaff()) {
            return true;
        }

        return in_array((int) $user->id, array_map('intval', array_filter([
            $this->user_id, $this->reported_by_id, $this->notify_user_id, $this->owner_id,
        ])), true) || $this->actions()->where('assigned_to', $user->id)->exists();
    }

    /** Limit a query to the reports an employee is linked to (author, reporter, notified, or action assignee). */
    public function scopeVisibleToEmployee($query, int $userId)
    {
        return $query->where(fn ($q) => $q->where('user_id', $userId)
            ->orWhere('reported_by_id', $userId)
            ->orWhere('notify_user_id', $userId)
            ->orWhere('owner_id', $userId)
            ->orWhereHas('actions', fn ($a) => $a->where('assigned_to', $userId)));
    }

    public function actions()
    {
        return $this->hasMany(HseReportAction::class)->oldest('id');
    }

    /** Staff may always attach files; the author may while the report is still in progress. */
    public function acceptsAttachmentsFrom(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->isStaff()
            || ((int) $this->user_id === (int) $user->id && in_array($this->status, self::AUTHOR_EDITABLE_STATUSES, true));
    }

    /** Incidents, high/critical risk and HiPo events must be investigated before actions are set. */
    public function requiresInvestigation(): bool
    {
        return $this->report_type === 'incident' || in_array($this->risk_level, ['high', 'critical'], true) || (bool) $this->hipo;
    }

    /** When the current stage should be finished, or null if the stage has no time limit. */
    public function slaDueAt(): ?\Illuminate\Support\Carbon
    {
        $hours = self::SLA_HOURS[$this->status] ?? null;

        return $hours && $this->stage_started_at ? $this->stage_started_at->copy()->addHours($hours) : null;
    }

    public function isOverdue(): bool
    {
        $due = $this->slaDueAt();

        return $due !== null && $due->isPast();
    }

    /** Reports whose current stage has run past its time limit. */
    public function scopeOverdue($query)
    {
        return $query->where(function ($q) {
            foreach (self::SLA_HOURS as $status => $hours) {
                $q->orWhere(fn ($s) => $s->where('status', $status)->where('stage_started_at', '<', now()->subHours($hours)));
            }
        });
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function statusHistories()
    {
        return $this->hasMany(HseReportStatusHistory::class)->oldest('id');
    }

    public function audits()
    {
        return $this->hasMany(HseReportAudit::class)->latest('id');
    }

    public function attachments()
    {
        return $this->hasMany(HseReportAttachment::class)->latest();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function notifyUser()
    {
        return $this->belongsTo(User::class, 'notify_user_id');
    }

    public function reportedBy()
    {
        return $this->belongsTo(User::class, 'reported_by_id');
    }
}
