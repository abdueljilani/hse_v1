<?php

use App\Models\HseReportAction;
use App\Notifications\HseActionNotification;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// تذكير يومي بالإجراءات التصحيحية المتأخرة (مرة واحدة في اليوم لكل إجراء)
Artisan::command('hse:remind-overdue-actions', function () {
    $sent = 0;

    HseReportAction::query()
        ->overdue()
        ->whereNotNull('assigned_to')
        ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhereDate('last_reminded_at', '<', today()))
        ->with(['assignee', 'report'])
        ->chunkById(100, function ($actions) use (&$sent) {
            foreach ($actions as $action) {
                if (! $action->assignee) {
                    continue;
                }
                $action->assignee->notify(new HseActionNotification($action, 'overdue'));
                $action->forceFill(['last_reminded_at' => now()])->saveQuietly();
                $sent++;
            }
        });

    $this->info("Overdue reminders sent: {$sent}");
})->purpose('Notify assignees about overdue HSE corrective actions');

Schedule::command('hse:remind-overdue-actions')->dailyAt('08:00');
