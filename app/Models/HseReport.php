<?php


namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HseReport extends Model
{
    /** Dropdown option keys for the Safe.Net report form (labels live in lang/messages.php → hse_options). */
    public const OPTIONS = [
        'department' => ['operations', 'production', 'maintenance', 'drilling', 'engineering', 'hse', 'logistics', 'security', 'administration', 'other'],
        'event_class' => ['struck_by_moving_vehicle', 'struck_by_object', 'slip_trip_fall', 'fall_from_height', 'caught_in_between', 'fire_explosion', 'electrical', 'chemical_exposure', 'spill_leak', 'manual_handling', 'environmental_release', 'other'],
        'direct_cause' => ['human_error', 'unsafe_act', 'unsafe_condition', 'equipment_failure', 'inadequate_ppe', 'procedure_not_followed', 'environmental_conditions', 'other'],
        'underlying_cause' => ['lack_of_training', 'inadequate_supervision', 'inadequate_procedures', 'poor_communication', 'fatigue', 'inadequate_maintenance', 'time_pressure', 'other'],
        'root_cause' => ['management_system_failure', 'inadequate_risk_assessment', 'inadequate_design', 'inadequate_standards', 'lack_of_resources', 'organizational_culture', 'other'],
    ];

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
    ];

    protected function casts(): array
    {
        return [
            'reported_at' => 'datetime',
            'event_date' => 'date:Y-m-d',
            'hipo' => 'boolean',
            'confirmed_by_investigation' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Delete attachments through Eloquent so their files are removed from disk too.
        static::deleting(fn (self $report) => $report->attachments()->get()->each->delete());
        static::deleted(fn (self $report) => \Illuminate\Support\Facades\Storage::disk(HseReportAttachment::DISK)->deleteDirectory('hse-reports/' . $report->id));
    }

    /** Whether the user may open this report (staff, or an employee linked to it). */
    public function isVisibleTo(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->isHseOfficer() || $user->isAdmin()) {
            return true;
        }

        return in_array((int) $user->id, array_map('intval', array_filter([
            $this->user_id, $this->reported_by_id, $this->notify_user_id,
        ])), true) || $this->actions()->where('assigned_to', $user->id)->exists();
    }

    /** Limit a query to the reports an employee is linked to (author, reporter, notified, or action assignee). */
    public function scopeVisibleToEmployee($query, int $userId)
    {
        return $query->where(fn ($q) => $q->where('user_id', $userId)
            ->orWhere('reported_by_id', $userId)
            ->orWhere('notify_user_id', $userId)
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

        return $user->isHseOfficer() || $user->isAdmin()
            || ((int) $this->user_id === (int) $user->id && $this->status === 'in_progress');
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
