<?php

namespace App\Notifications;

use App\Models\HseReport;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Tells the report author that the HSE team moved their report to a new status. */
class HseReportStatusChangedNotification extends Notification
{
    use Queueable;

    public function __construct(public HseReport $report, public string $oldStatus, public ?string $actorName = null, public ?string $note = null)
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
            'old_status' => $this->oldStatus,
            'new_status' => $this->report->status,
            'actor' => $this->actorName,
            'note' => $this->note,
        ];
    }
}
