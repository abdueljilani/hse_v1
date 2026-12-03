<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HseOptionController;
use App\Http\Controllers\HseReportActionController;
use App\Http\Controllers\HseReportWorkflowController;
use App\Http\Controllers\HseReportAttachmentController;
use App\Http\Controllers\HseReportController;
use App\Http\Controllers\JoinRequestController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StatusHistoryController;
use App\Http\Controllers\UserController;

// الصفحة الرئيسية
Route::get('/', function () {
    return redirect()->route('dashboard');
});

// البلاغات والتحليلات: تتطلب تسجيل الدخول
Route::middleware('auth')->group(function () {

    Route::get('/hse-reports', [HseReportController::class, 'index'])
        ->name('hse-reports.index');

    Route::get('/notifications/unread-reports', [HseReportController::class, 'unreadReportNotificationCount'])
        ->name('notifications.unread-reports');

    // مركز الإشعارات
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])->name('notifications.open');

    Route::get('/hse-reports/create', [HseReportController::class, 'create'])
        ->name('hse-reports.create');

    Route::post('/hse-reports', [HseReportController::class, 'store'])
        ->name('hse-reports.store');

    Route::get('/hse-reports/export/excel', [HseReportController::class, 'exportExcel'])
        ->name('hse-reports.export.excel');

    Route::get('/hse-reports/export/pdf/data', [HseReportController::class, 'exportPdfData'])
        ->name('hse-reports.export.pdf.data');

    Route::get('/hse-reports/export/pdf', [HseReportController::class, 'exportPdf'])
        ->name('hse-reports.export.pdf');

    Route::get('/hse-reports/{hseReport}/export/excel', [HseReportController::class, 'exportReportExcel'])
        ->name('hse-reports.report.export.excel');

    Route::get('/hse-reports/{hseReport}/export/pdf', [HseReportController::class, 'exportReportPdf'])
        ->name('hse-reports.report.export.pdf');

    Route::get('/hse-reports/{hseReport}/edit', [HseReportController::class, 'edit'])
        ->name('hse-reports.edit');

    Route::put('/hse-reports/{hseReport}', [HseReportController::class, 'update'])
        ->name('hse-reports.update');

    Route::delete('/hse-reports/{hseReport}', [HseReportController::class, 'destroy'])
        ->name('hse-reports.destroy');

    Route::get('/hse-reports/{hseReport}', [HseReportController::class, 'show'])
        ->name('hse-reports.show');

    Route::post('/hse-reports/{hseReport}/workflow', [HseReportWorkflowController::class, 'store'])
        ->name('hse-reports.workflow');

    // مرفقات البلاغ
    Route::post('/hse-reports/{hseReport}/attachments', [HseReportAttachmentController::class, 'store'])
        ->name('hse-reports.attachments.store');
    Route::get('/hse-reports/{hseReport}/attachments/{attachment}', [HseReportAttachmentController::class, 'show'])
        ->name('hse-reports.attachments.show');
    Route::delete('/hse-reports/{hseReport}/attachments/{attachment}', [HseReportAttachmentController::class, 'destroy'])
        ->name('hse-reports.attachments.destroy');

    // الإجراءات التصحيحية (مهام)
    Route::get('/actions', [HseReportActionController::class, 'index'])
        ->name('actions.index');
    Route::post('/hse-reports/{hseReport}/actions', [HseReportActionController::class, 'store'])
        ->name('hse-reports.actions.store');
    Route::put('/hse-reports/{hseReport}/actions/{action}', [HseReportActionController::class, 'update'])
        ->name('hse-reports.actions.update');
    Route::post('/hse-reports/{hseReport}/actions/{action}/toggle', [HseReportActionController::class, 'toggle'])
        ->name('hse-reports.actions.toggle');
    Route::delete('/hse-reports/{hseReport}/actions/{action}', [HseReportActionController::class, 'destroy'])
        ->name('hse-reports.actions.destroy');

    Route::get('/analytics', [HseReportController::class, 'analytics'])
        ->name('analytics.index');

    // إدارة المستخدمين (Admin only)
    Route::resource('admin/users', UserController::class)
        ->except('show')
        ->names('admin.users');

    Route::post('admin/users/{user}/reset-password', [UserController::class, 'resetPassword'])
        ->name('admin.users.reset-password');

    Route::get('/admin/join-requests', [JoinRequestController::class, 'index'])
        ->name('admin.join-requests.index');
    Route::post('/admin/join-requests/{user}/approve', [JoinRequestController::class, 'approve'])
        ->name('admin.join-requests.approve');
    Route::post('/admin/join-requests/{user}/deny', [JoinRequestController::class, 'deny'])
        ->name('admin.join-requests.deny');

    Route::get('/admin/status-history', [StatusHistoryController::class, 'index'])
        ->name('admin.status-history.index');

    // قوائم الاختيار (الأقسام، التصنيفات، الأسباب)
    Route::get('/admin/options', [HseOptionController::class, 'index'])->name('admin.options.index');
    Route::post('/admin/options', [HseOptionController::class, 'store'])->name('admin.options.store');
    Route::patch('/admin/options/{option}', [HseOptionController::class, 'update'])->name('admin.options.update');
    Route::post('/admin/options/{option}/move', [HseOptionController::class, 'move'])->name('admin.options.move');
    Route::delete('/admin/options/{option}', [HseOptionController::class, 'destroy'])->name('admin.options.destroy');

    // الملف الشخصي
    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

});

// تبديل اللغة
Route::get('/language/{locale}', [LanguageController::class, 'switch'])
    ->where('locale', 'en|ar')
    ->name('language.switch');

// لوحة التحكم
Route::get('/dashboard', [HseReportController::class, 'dashboard'])
    ->middleware(['auth', 'verified'])->name('dashboard');

// تسجيل الدخول والخروج
require __DIR__.'/auth.php';
