<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A corrective action (task) attached to an HSE report. */
class HseReportAction extends Model
{
    public const STATUSES = ['open', 'done'];

    protected $fillable = [
        'hse_report_id', 'description', 'assigned_to', 'due_date', 'status',
        'completed_at', 'completed_by', 'completion_note', 'created_by', 'last_reminded_at',
    ];

    protected $appends = ['is_overdue'];

    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'completed_at' => 'datetime',
            'last_reminded_at' => 'datetime',
        ];
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString());
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->status === 'open' && $this->due_date !== null && $this->due_date->lt(now()->startOfDay());
    }

    public function report()
    {
        return $this->belongsTo(HseReport::class, 'hse_report_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function completer()
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Staff manage everything; the assignee may complete / reopen their own action. */
    public function canBeCompletedBy(?User $user): bool
    {
        return $user && ($user->isHseOfficer() || $user->isAdmin() || (int) $this->assigned_to === (int) $user->id);
    }
}
