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

// تصعيد يومي للبلاغات التي تجاوزت المدة المسموحة في مرحلتها (مرة واحدة في اليوم لكل بلاغ):
// يصل تنبيه لمديري HSE (أو المسؤولين عن النظام إن لم يوجد مدير) وللمسؤول عن البلاغ.
Artisan::command('hse:escalate-overdue-reports', function () {
    $managers = \App\Models\User::query()->where('role', 'hse_manager')->where('is_approved', true)->get();
    if ($managers->isEmpty()) {
        $managers = \App\Models\User::query()->where('role', 'admin')->where('is_approved', true)->get();
    }
    $sent = 0;

    \App\Models\HseReport::query()
        ->overdue()
        ->where(fn ($q) => $q->whereNull('last_escalated_at')->orWhereDate('last_escalated_at', '<', today()))
        ->with('owner')
        ->chunkById(100, function ($reports) use ($managers, &$sent) {
            foreach ($reports as $report) {
                $recipients = $report->owner ? $managers->merge([$report->owner]) : $managers;
                \Illuminate\Support\Facades\Notification::send($recipients, new \App\Notifications\HseReportWorkflowNotification($report, 'overdue'));
                $report->forceFill(['last_escalated_at' => now()])->saveQuietly();
                $sent++;
            }
        });

    $this->info("Overdue reports escalated: {$sent}");
})->purpose('Escalate HSE reports that stayed in their workflow stage past the time limit');

Schedule::command('hse:escalate-overdue-reports')->dailyAt('08:00');
