<?php

namespace App\Notifications;

use App\Models\HseReport;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Workflow events for the HSE team:
 *  - assigned:       the report was given to you as its owner
 *  - needs_approval: a report waits for your approval to close (managers)
 *  - sent_back:      the manager sent the report you own back to the actions stage
 *  - overdue:        a report stayed in its stage past the time limit (escalation)
 */
class HseReportWorkflowNotification extends Notification
{
    use Queueable;

    public function __construct(public HseReport $report, public string $event, public ?string $actorName = null, public ?string $note = null)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'report_id' => $this->report->id,
            'report_number' => $this->report->report_number,
            'title' => $this->report->title,
            'event' => $this->event,
            'status' => $this->report->status,
            'actor' => $this->actorName,
            'note' => $this->note,
        ];
    }
}
