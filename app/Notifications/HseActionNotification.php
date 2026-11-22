<?php

namespace App\Notifications;

use App\Models\HseReportAction;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Database notification about a corrective action.
 * kind: 'assigned' (new task for the user) | 'overdue' (daily reminder) | 'completed' (sent to the creator).
 */
class HseActionNotification extends Notification
{
    use Queueable;

    public function __construct(public HseReportAction $action, public string $kind, public ?string $actorName = null)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $report = $this->action->report;

        return [
            'kind' => $this->kind,
            'action_id' => $this->action->id,
            'report_id' => $report?->id,
            'report_number' => $report?->report_number,
            'title' => $report?->title,
            'description' => mb_substr($this->action->description, 0, 200),
            'due_date' => $this->action->due_date?->format('Y-m-d'),
            'actor' => $this->actorName,
        ];
    }
}
