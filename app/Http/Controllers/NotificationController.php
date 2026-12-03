<?php

namespace App\Http\Controllers;

use App\Notifications\HseActionNotification;
use App\Notifications\HseReportCreatedNotification;
use App\Notifications\HseReportStatusChangedNotification;
use App\Notifications\HseReportWorkflowNotification;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The current user's notification centre. */
class NotificationController extends Controller
{
    private const KINDS = [
        HseReportCreatedNotification::class => 'report_created',
        HseActionNotification::class => 'action',
        HseReportStatusChangedNotification::class => 'status_changed',
        HseReportWorkflowNotification::class => 'workflow',
    ];

    public function index(Request $request)
    {
        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';
        $query = $filter === 'unread' ? $request->user()->unreadNotifications() : $request->user()->notifications();

        $notifications = $query->latest()->paginate(20)->withQueryString()
            ->through(fn ($n) => [
                'id' => $n->id,
                'kind' => self::KINDS[$n->type] ?? 'other',
                'data' => $n->data,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at,
            ]);

        return Inertia::render('Notifications/Index', [
            'notifications' => $notifications,
            'filter' => $filter,
            'unreadCount' => $request->user()->unreadNotifications()->count(),
            'labels' => array_filter(__('messages'), 'is_string'),
        ]);
    }

    /** Mark one notification as read and open what it is about. */
    public function open(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        $reportId = $notification->data['report_id'] ?? null;

        return $reportId ? redirect()->route('hse-reports.show', $reportId) : redirect()->route('notifications.index');
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }
}
