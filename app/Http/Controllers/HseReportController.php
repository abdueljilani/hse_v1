<?php

namespace App\Http\Controllers;

use App\Models\HseOption;
use App\Models\HseReport;
use App\Models\HseReportAction;
use App\Models\HseReportAttachment;
use App\Models\HseReportStatusHistory;
use App\Models\User;
use App\Services\ReportWorkflow;
use App\Notifications\HseReportCreatedNotification;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class HseReportController extends Controller
{
/** Query-string filters of the report list (kept in links, exports and pagination). */
private const LIST_FILTERS = ['search', 'report_type', 'risk_level', 'status', 'mine', 'overdue', 'sort'];

/** The part of the form employees fill in. */
private const EVENT_FIELDS = [
    'title', 'report_type', 'location', 'department', 'event_date', 'event_time',
    'risk_level', 'event_class', 'hipo', 'description',
];

public function __construct(private ReportWorkflow $workflow)
{
}

public function dashboard()
{
    $reports = HseReport::query();
    if (auth()->user()?->isEmployee()) {
        $reports->where('user_id', auth()->id());
    }

    $aggregate = (clone $reports)
        ->selectRaw('COUNT(*) as total')
        ->selectRaw('COALESCE(SUM(CASE WHEN report_type = ? THEN 1 ELSE 0 END), 0) as hazard_count', ['hazard'])
        ->selectRaw('COALESCE(SUM(CASE WHEN report_type = ? THEN 1 ELSE 0 END), 0) as incident_count', ['incident'])
        ->selectRaw('COALESCE(SUM(CASE WHEN report_type = ? THEN 1 ELSE 0 END), 0) as near_miss_count', ['near_miss'])
        ->selectRaw('COALESCE(SUM(CASE WHEN report_type = ? THEN 1 ELSE 0 END), 0) as observation_count', ['observation'])
        ->selectRaw('COALESCE(SUM(CASE WHEN risk_level = ? THEN 1 ELSE 0 END), 0) as low_risk_count', ['low'])
        ->selectRaw('COALESCE(SUM(CASE WHEN risk_level = ? THEN 1 ELSE 0 END), 0) as medium_risk_count', ['medium'])
        ->selectRaw('COALESCE(SUM(CASE WHEN risk_level = ? THEN 1 ELSE 0 END), 0) as high_risk_count', ['high'])
        ->selectRaw('COALESCE(SUM(CASE WHEN risk_level = ? THEN 1 ELSE 0 END), 0) as critical_risk_count', ['critical'])
        ->first();

    $byStatus = $this->statusCounts(clone $reports);
    $stats = [
        'total' => (int) $aggregate->total,
        'active' => array_sum(array_intersect_key($byStatus, array_flip(HseReport::ACTIVE_STATUSES))),
        // Staff: reports past their stage time limit. Employees: reports returned to them for more information.
        'attention' => auth()->user()->isEmployee() ? $byStatus['returned'] : (clone $reports)->overdue()->count(),
        'closed' => $byStatus['closed'],
        'by_status' => $byStatus,
    ];
    $chartData = [
        'types' => [
            'hazard' => (int) $aggregate->hazard_count,
            'incident' => (int) $aggregate->incident_count,
            'near_miss' => (int) $aggregate->near_miss_count,
            'observation' => (int) $aggregate->observation_count,
        ],
        'risks' => [
            'low' => (int) $aggregate->low_risk_count,
            'medium' => (int) $aggregate->medium_risk_count,
            'high' => (int) $aggregate->high_risk_count,
            'critical' => (int) $aggregate->critical_risk_count,
        ],
    ];

    return Inertia::render('Dashboard', [
        'stats' => $stats,
        'chartData' => $chartData,
        'locale' => app()->getLocale(),
        'summary' => auth()->user()->isEmployee()
            ? (app()->getLocale() === 'ar'
                ? 'ملخص تقاريرك وحالاتها ومستويات المخاطر المرتبطة بها.'
                : 'A summary of your reports, statuses, and risk levels.')
            : __('messages.dashboard_summary'),
        'labels' => [
            'dashboard' => __('messages.dashboard'),
            'total_reports' => __('messages.total_reports'),
            'active' => __('messages.wf_active_reports'),
            'active_summary' => __('messages.wf_active_summary'),
            'attention' => auth()->user()->isEmployee() ? __('messages.returned') : __('messages.wf_overdue_reports'),
            'attention_summary' => auth()->user()->isEmployee() ? __('messages.wf_returned_summary') : __('messages.wf_overdue_summary'),
            'closed' => __('messages.closed_reports'),
            'statuses' => HseReport::STATUSES,
            'status_labels' => $this->statusLabels(),
            'all_reports_summary' => auth()->user()->isEmployee()
                ? (app()->getLocale() === 'ar' ? 'إجمالي تقاريرك المرسلة' : 'Your submitted reports')
                : __('messages.all_reports_summary'),
            'need_followup_summary' => __('messages.need_followup_summary'),
            'completed_summary' => __('messages.completed_summary'),
            'report_types_chart' => __('messages.report_types_chart'),
            'risk_levels_chart' => __('messages.risk_levels_chart'),
            'report_status_chart' => __('messages.report_status_chart'),
            'chart_count_and_percent' => __('messages.chart_count_and_percent'),
            'no_chart_data' => __('messages.no_chart_data'),
            'hazard' => __('messages.hazard'),
            'incident' => __('messages.incident'),
            'near_miss' => __('messages.near_miss'),
            'observation' => __('messages.observation'),
            'low' => __('messages.low'),
            'medium' => __('messages.medium'),
            'high' => __('messages.high'),
            'critical' => __('messages.critical'),
        ],
        'links' => [
            'total' => route('hse-reports.index'),
            'active' => route('hse-reports.index', ['status' => 'active']),
            'attention' => auth()->user()->isEmployee()
                ? route('hse-reports.index', ['status' => 'returned'])
                : route('hse-reports.index', ['overdue' => 1]),
            'closed' => route('hse-reports.index', ['status' => 'closed']),
            'status' => route('hse-reports.index'),
        ],
        'success' => session('success'),
    ]);
}
public function index(Request $request)
{
    $user = auth()->user();
    if ($user?->isStaff()) {
        $user->unreadNotifications()
            ->where('type', HseReportCreatedNotification::class)
            ->update(['read_at' => now()]);
    }

    // The author's name is shown to staff only.
    $isStaff = (bool) $user?->isStaff();
    $reports = $this->reportListQuery($request)->when($isStaff, fn ($q) => $q->with(['user:id,name', 'owner:id,name']))
        ->paginate(25)->withQueryString()
        ->through(fn (HseReport $r) => $r->setAttribute('is_overdue', $r->isOverdue()));

    return Inertia::render('Reports/Index', [
        'reports' => $reports,
        'filters' => $request->only(self::LIST_FILTERS),
        'statuses' => HseReport::STATUSES,
        'isStaff' => $isStaff,
        'canDelete' => $user?->isStaff(),
        'userId' => $user?->id,
        'showAuthor' => $user?->isStaff(),
        'labels' => $this->reportUiLabels(),
        'success' => session('success'),
    ]);
}

public function unreadReportNotificationCount(): JsonResponse
{
    $user = auth()->user();
    abort_unless($user?->isStaff(), 403);

    $count = $user->unreadNotifications()
        ->where('type', HseReportCreatedNotification::class)
        ->count();

    return response()->json(['count' => $count]);
}

public function exportExcel(Request $request)
{
    $reports = $this->reportListQuery($request);
    $filename = 'hse-reports-' . now()->format('Y-m-d') . '.csv';

    return $this->excelResponse($reports, $filename);
}

public function exportReportExcel(HseReport $hseReport)
{
    $this->authorizeReportExport($hseReport);

    return $this->excelResponse(collect([$hseReport]), 'hse-report-' . $hseReport->id . '.csv', true);
}

public function exportReportPdf(HseReport $hseReport)
{
    $this->authorizeReportExport($hseReport);

    $hseReport->load(['user:id,name', 'reportedBy:id,name', 'notifyUser:id,name']);

    return Inertia::render('Reports/Print', $this->printProps([], $hseReport));
}

private function excelResponse($reports, string $filename, bool $includeDetails = false)
{

    return response()->streamDownload(function () use ($reports, $includeDetails) {
        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF");
        $headers = [
            __('messages.report_number'), __('messages.title'), __('messages.report_type'),
            __('messages.location'), __('messages.risk_level'), __('messages.status'),
            __('messages.reported_at'),
        ];
        $optionFields = ['department', 'event_class', 'direct_cause', 'underlying_cause', 'root_cause'];
        $options = HseOption::labels();
        if ($includeDetails) {
            array_push($headers,
                __('messages.description'), __('messages.immediate_actions'),
                __('messages.department'), __('messages.event_date'), __('messages.event_time'),
                __('messages.event_class'), __('messages.hipo'),
                __('messages.direct_cause'), __('messages.direct_cause') . ' - ' . __('messages.comments'),
                __('messages.underlying_cause'), __('messages.underlying_cause') . ' - ' . __('messages.comments'),
                __('messages.root_cause'), __('messages.root_cause') . ' - ' . __('messages.comments'),
                __('messages.confirmed_by_investigation'), __('messages.notify'),
                __('messages.reported_by'), __('messages.created_by'),
            );
        }
        fputcsv($output, $headers);

        $rows = $reports instanceof Builder ? $reports->cursor() : $reports;

        foreach ($rows as $report) {
            $opt = fn (string $field) => $report->{$field} ? ($options[$field][$report->{$field}] ?? $report->{$field}) : '';
            $values = [
                $report->report_number,
                $report->title,
                __('messages.' . $report->report_type),
                $opt('location'),
                __('messages.' . $report->risk_level),
                __('messages.' . $report->status),
                $report->reported_at?->format('Y-m-d H:i') ?? '',
            ];
            if ($includeDetails) {
                $values[] = $report->description;
                $values[] = $report->corrective_action ?? '';
                $yesNo = fn (bool $v) => $v ? __('messages.yes') : __('messages.no');
                array_push($values,
                    $opt('department'), $report->event_date?->format('Y-m-d') ?? '', $report->event_time ? substr($report->event_time, 0, 5) : '',
                    $opt('event_class'), $yesNo((bool) $report->hipo),
                    $opt('direct_cause'), $report->direct_cause_comment ?? '',
                    $opt('underlying_cause'), $report->underlying_cause_comment ?? '',
                    $opt('root_cause'), $report->root_cause_comment ?? '',
                    $yesNo((bool) $report->confirmed_by_investigation), $report->notifyUser?->name ?? '',
                    $report->reportedBy?->name ?? '', $report->user?->name ?? '',
                );
            }

            fputcsv($output, array_map(fn ($value) => preg_match('/^[=+@\\-\\t\\r]/u', (string) $value) ? "'" . $value : $value, $values));
        }

        fclose($output);
    }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
}

public function exportPdf(Request $request)
{
    $query = $this->reportListQuery($request);
    $filters = $request->only(self::LIST_FILTERS);

    return Inertia::render('Reports/Print', $this->printProps(
        [],
        null,
        route('hse-reports.export.pdf.data', $filters),
        (clone $query)->count(),
    ));
}

public function exportPdfData(Request $request)
{
    $reports = $this->reportListQuery($request);
    $columns = [
        'report_number', 'title', 'report_type', 'location', 'risk_level',
        'status', 'reported_at',
    ];

    return response()->stream(function () use ($reports, $columns): void {
        $buffer = [];
        $flushBuffer = function () use (&$buffer): void {
            if ($buffer === []) {
                return;
            }

            echo implode("\n", $buffer) . "\n";
            $buffer = [];

            if (ob_get_level() > 0) {
                ob_flush();
            }

            flush();
        };

        foreach ($reports->cursor() as $report) {
            $buffer[] = json_encode(
                $report->only($columns),
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
            );

            if (count($buffer) >= 100) {
                $flushBuffer();
            }
        }

        $flushBuffer();
    }, 200, [
        'Content-Type' => 'application/x-ndjson; charset=UTF-8',
        'Cache-Control' => 'no-store',
        'X-Accel-Buffering' => 'no',
    ]);
}

private function printProps($reports, ?HseReport $singleReport = null, ?string $dataUrl = null, int $reportCount = 0): array
{
    return [
        'reports' => $reports,
        'singleReport' => $singleReport,
        'dataUrl' => $dataUrl,
        'reportCount' => $reportCount,
        'generatedAt' => now()->format('Y-m-d H:i'),
        'labels' => $this->reportUiLabels() + [
            'app_name' => __('messages.app_name'),
            'print' => __('Print'),
            'loading_reports' => app()->getLocale() === 'ar' ? 'جارٍ تجهيز التقارير للطباعة...' : 'Preparing reports for printing...',
            'loaded_reports' => app()->getLocale() === 'ar' ? 'تم تجهيز :loaded من :total تقرير' : 'Prepared :loaded of :total reports',
            'export_error' => app()->getLocale() === 'ar' ? 'تعذر تجهيز التقارير للطباعة. حاول مرة أخرى.' : 'Unable to prepare reports for printing. Please try again.',
        ],
    ];
}

private function reportListQuery(Request $request)
{
    $filters = $request->validate([
        'search' => ['nullable', 'string', 'max:255'],
        'report_type' => ['nullable', Rule::in(['hazard', 'incident', 'near_miss', 'observation'])],
        'risk_level' => ['nullable', Rule::in(['low', 'medium', 'high', 'critical'])],
        'status' => ['nullable', Rule::in([...HseReport::STATUSES, 'active'])],
        'mine' => ['nullable', 'boolean'],
        'sort' => ['nullable', Rule::in(['asc', 'desc'])],
        'overdue' => ['nullable', 'boolean'],
    ]);

    $query = HseReport::query();

    if (! empty($filters['mine'])) {
        $query->where('owner_id', auth()->id());
    }
    if (! empty($filters['overdue'])) {
        $query->overdue();
    }

    if (auth()->user()?->isEmployee()) {
        $query->visibleToEmployee(auth()->id());
    }

    if (! empty($filters['search'])) {
        $search = trim($filters['search']);
        // Locations are stored as list keys (e.g. "office"); match their Arabic/English names too.
        $needle = mb_strtolower($search);
        $locationKeys = HseOption::allCached()->where('group', 'location')
            ->filter(fn (HseOption $o) => str_contains(mb_strtolower($o->label_ar), $needle) || str_contains(mb_strtolower($o->label_en), $needle))
            ->pluck('key')->all();
        $query->where(function ($q) use ($search, $locationKeys) {
            $q->where('report_number', 'like', "%{$search}%")
                ->orWhere('title', 'like', "%{$search}%")
                ->orWhere('location', 'like', "%{$search}%");
            if ($locationKeys) {
                $q->orWhereIn('location', $locationKeys);
            }
        });
    }

    if (($filters['status'] ?? null) === 'active') {
        $query->whereIn('status', HseReport::ACTIVE_STATUSES);
        unset($filters['status']);
    }

    foreach (['report_type', 'risk_level', 'status'] as $filter) {
        if (! empty($filters[$filter])) {
            $query->where($filter, $filters[$filter]);
        }
    }

    // Report numbers follow the id: oldest (smallest number) first by default, newest first on request.
    return $query->orderBy('id', ($filters['sort'] ?? 'asc') === 'desc' ? 'desc' : 'asc');
}

private function authorizeReportExport(HseReport $report): void
{
    abort_unless($report->isVisibleTo(auth()->user()), 403);
}

/**
 * The HSE team may delete any report. Employees may delete only their own reports, and only
 * while new or returned to them: once the HSE team accepts a report it becomes part of the
 * permanent safety record.
 */
private function canDeleteReport(HseReport $report): bool
{
    $user = auth()->user();

    return $user?->isStaff()
        || ($user?->isEmployee() && (int) $report->user_id === (int) $user->id && in_array($report->status, HseReport::AUTHOR_EDITABLE_STATUSES, true));
}

private function formProps(): array
{
    return [
        'labels' => $this->reportUiLabels(),
        'options' => HseOption::activeKeys(),
        // Employees only fill in the event section, so they never pick a user.
        'users' => auth()->user()?->isEmployee() ? [] : User::query()->where('is_approved', true)->orderBy('name')->get(['id', 'name']),
        'currentUserId' => auth()->id(),
        'attachmentLimits' => $this->attachmentLimits(),
    ];
}

/** Latest history entries of a report, with user-id fields resolved to names. */
private function auditTrail(HseReport $report): array
{
    $audits = $report->audits()->limit(100)->get();

    $userIds = $audits->flatMap(fn ($a) => collect($a->changes ?? [])
        ->only(['notify_user_id', 'reported_by_id', 'user_id', 'owner_id', 'approved_by'])->flatten())
        ->filter()->unique()->values();
    $names = User::whereIn('id', $userIds)->pluck('name', 'id');

    return $audits->map(function ($audit) use ($names) {
        $changes = $audit->changes;
        if ($audit->event === 'updated') {
            foreach (['notify_user_id', 'reported_by_id', 'user_id', 'owner_id', 'approved_by'] as $field) {
                if (isset($changes[$field])) {
                    $changes[$field] = array_map(fn ($id) => $id ? ($names[$id] ?? "#{$id}") : null, $changes[$field]);
                }
            }
        }

        return [
            'id' => $audit->id,
            'event' => $audit->event,
            'user_name' => $audit->user_name,
            'changes' => $changes,
            'created_at' => $audit->created_at,
        ];
    })->all();
}

private function attachmentLimits(): array
{
    return [
        'max_files' => HseReportAttachment::MAX_FILES,
        'max_mb' => HseReportAttachment::MAX_KB / 1024,
        'accept' => collect(explode(',', HseReportAttachment::MIMES))->map(fn ($ext) => '.' . $ext)->implode(','),
    ];
}

/**
 * A dropdown field: one of the group's keys, or — when the group offers an "other" option —
 * the free text the user typed in its place.
 */
private function optionRule(string $group): array
{
    $keys = HseOption::keysFor($group);
    if (! in_array('other', $keys, true)) {
        return ['nullable', Rule::in($keys)];
    }

    return ['nullable', 'string', 'max:255'];
}

/** The form sends "H:i"; the database stores "H:i:s". Saving the stored format keeps unchanged times out of the audit trail. */
private function normalizeEventTime(array $validated): array
{
    if (! empty($validated['event_time']) && strlen($validated['event_time']) === 5) {
        $validated['event_time'] .= ':00';
    }

    return $validated;
}

private function safeNetRules(): array
{
    return [
        'title' => 'required|string|max:255',
        'report_type' => 'required|in:hazard,incident,near_miss,observation',
        'location' => ['required', ...array_slice($this->optionRule('location'), 1)],
        'department' => $this->optionRule('department'),
        // "tomorrow" leaves room for users ahead of the server's time zone.
        'event_date' => 'required|date|before_or_equal:tomorrow',
        'event_time' => 'nullable|date_format:H:i',
        'risk_level' => 'required|in:low,medium,high,critical',
        'event_class' => $this->optionRule('event_class'),
        'hipo' => 'boolean',
        'description' => 'required|string',
        'direct_cause' => $this->optionRule('direct_cause'),
        'direct_cause_comment' => 'nullable|string',
        'underlying_cause' => $this->optionRule('underlying_cause'),
        'underlying_cause_comment' => 'nullable|string',
        'root_cause' => $this->optionRule('root_cause'),
        'root_cause_comment' => 'nullable|string',
        'confirmed_by_investigation' => 'boolean',
        'corrective_action' => 'nullable|string',
        'notify_user_id' => 'nullable|exists:users,id',
        'reported_by_id' => 'nullable|exists:users,id',
        'reported_at' => 'nullable|date',
    ];
}
    public function create()
    {
        return Inertia::render('Reports/Create', $this->formProps() + [
            'employeeMode' => (bool) auth()->user()?->isEmployee(),
        ]);
    }
public function show(HseReport $hseReport)
{
    abort_unless($hseReport->isVisibleTo(auth()->user()), 403);

    $isStaff = auth()->user()->isStaff();
    $hseReport->load([
        'user:id,name', 'reportedBy:id,name', 'notifyUser:id,name', 'attachments.user:id,name',
        'actions.assignee:id,name', 'actions.completer:id,name', 'owner:id,name', 'approver:id,name',
    ]);
    if (! $isStaff) {
        // The author's name is shown to staff only.
        $hseReport->setRelation('user', null);
    }

    return Inertia::render('Reports/Show', [
        'report' => $hseReport,
        'canAttach' => $hseReport->acceptsAttachmentsFrom(auth()->user()),
        'canManageActions' => $isStaff,
        'audits' => $isStaff ? $this->auditTrail($hseReport) : [],
        'users' => $isStaff ? User::query()->where('is_approved', true)->orderBy('name')->get(['id', 'name']) : [],
        'attachmentLimits' => $this->attachmentLimits(),
        'showAuthor' => auth()->user()?->isStaff(),
        'canEdit' => auth()->user()?->isStaff() || $this->authorMayEdit($hseReport),
        'canDelete' => $this->canDeleteReport($hseReport),
        'workflow' => $this->workflowProps($hseReport),
        'labels' => $this->reportUiLabels(),
        'success' => session('success'),
    ]);
}
public function edit(HseReport $hseReport)
{
    $authorMode = ! auth()->user()?->isStaff() && $this->authorMayEdit($hseReport);
    abort_unless(auth()->user()?->isStaff() || $authorMode, 403);

    $hseReport->load('user:id,name');

    return Inertia::render('Reports/Edit', ['report' => $hseReport, 'employeeMode' => $authorMode] + $this->formProps());
}
    public function store(Request $request)
    {
        $validated = $request->validate($this->safeNetRules());
        $request->validate(HseReportAttachment::rules());

        // Employees only fill in the event section; analysis fields are completed by the HSE team.
        if (auth()->user()?->isEmployee()) {
            $validated = array_intersect_key($validated, array_flip(self::EVENT_FIELDS));
        }

        $validated = $this->normalizeEventTime($validated);
        $validated['status'] = 'new';
        $validated['stage_started_at'] = now();

        $validated['user_id'] = auth()->id();
        $validated['reported_by_id'] ??= auth()->id();
        $validated['reported_at'] ??= now();

        $report = DB::transaction(function () use ($validated) {
            $report = HseReport::create([
                ...$validated,
                'report_number' => 'TEMP-' . Str::uuid(),
            ]);

            $sequence = $report->id;
            do {
                $reportNumber = 'HSE-' . now()->format('Y') . '-' . str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
                $sequence++;
            } while (HseReport::where('report_number', $reportNumber)->exists());

            $report->update(['report_number' => $reportNumber]);

            return $report;
        });

        foreach ($request->file('attachments', []) as $file) {
            HseReportAttachment::storeFor($report, $file, auth()->id());
        }

        $this->workflow->notifyTeam($report, auth()->user());

        $notifyUser = $report->notifyUser;
        if ($notifyUser && ! $notifyUser->isStaff() && (int) $notifyUser->id !== (int) auth()->id()) {
            $notifyUser->notify(new HseReportCreatedNotification($report));
        }
        if ($notifyUser) {
            try {
                \Illuminate\Support\Facades\Mail::raw(
                    __('messages.safenet_report') . ': ' . $report->report_number . ' - ' . $report->title
                        . "\n" . __('messages.created_by') . ': ' . auth()->user()->name
                        . "\n" . route('hse-reports.show', $report),
                    fn ($message) => $message->to($notifyUser->email)->subject(__('messages.safenet_report') . ' ' . $report->report_number)
                );
            } catch (\Throwable $e) {
                // ignore mail errors
            }
        }

        return redirect()
            ->route('hse-reports.index')
            ->with('success', __('messages.success'));
    }
    public function update(Request $request, HseReport $hseReport)
{
    $user = auth()->user();

    // The author fixes a report that was returned to them: only the event section, then it goes back to the team.
    if (! $user?->isStaff()) {
        abort_unless($this->authorMayEdit($hseReport), 403);
        $validated = array_intersect_key($request->validate($this->safeNetRules()), array_flip(self::EVENT_FIELDS));
        $hseReport->update($this->normalizeEventTime($validated));
        $this->workflow->perform($hseReport, $user, 'resubmit');

        return redirect()->route('hse-reports.show', $hseReport->id)->with('success', __('messages.wf_done_resubmit'));
    }

    // The status changes only through the workflow buttons on the report page.
    $validated = $request->validate($this->safeNetRules());

    // The form edits reported_at to the minute: an unchanged value must not drop the stored seconds.
    if (! empty($validated['reported_at']) && $hseReport->reported_at
        && Carbon::parse($validated['reported_at'])->format('Y-m-d H:i') === $hseReport->reported_at->format('Y-m-d H:i')) {
        unset($validated['reported_at']);
    }

    $hseReport->update($this->normalizeEventTime($validated));

    return redirect()
        ->route('hse-reports.show', $hseReport->id)
        ->with('success', __('messages.report_updated'));
}

/** The author may change the report only while it is returned to them for more information. */
private function authorMayEdit(HseReport $report): bool
{
    return $report->status === 'returned' && (int) $report->user_id === (int) auth()->id();
}

/** Workflow panel on the report page: stage history, time limit, and the buttons this user may press. */
private function workflowProps(HseReport $report): array
{
    $actions = $this->workflow->allowedActions($report, auth()->user());

    return [
        'statuses' => HseReport::STATUSES,
        'actions' => $actions,
        'requires_investigation' => $report->requiresInvestigation(),
        'sla_due_at' => $report->slaDueAt(),
        'is_overdue' => $report->isOverdue(),
        'open_actions' => $report->actions->where('status', 'open')->count(),
        'history' => $report->statusHistories()->get(['id', 'old_status', 'new_status', 'note', 'changed_by_name', 'created_at']),
        // People who can own a report (the HSE team): only needed when assigning.
        'team' => in_array('triage', $actions, true)
            ? User::query()->whereIn('role', User::STAFF_ROLES)->where('is_approved', true)->orderBy('name')->get(['id', 'name'])
            : [],
    ];
}

private function statusLabels(): array
{
    return collect(HseReport::STATUSES)->mapWithKeys(fn ($s) => [$s => __('messages.' . $s)])->all();
}

/** status => number of reports, for every workflow status (zeros included). */
private function statusCounts($query): array
{
    $counts = $query->toBase()->reorder()->select('status')->selectRaw('COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

    return collect(HseReport::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all();
}
public function analytics(Request $request)
{
    if (! auth()->user()?->isStaff()) {
        abort(403);
    }

    $filters = $request->validate([
        'start_date' => ['nullable', 'date'],
        'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        'risk_level' => ['nullable', Rule::in(['low', 'medium', 'high', 'critical'])],
        'status' => ['nullable', Rule::in(HseReport::STATUSES)],
    ]);

    $query = HseReport::query();

    if (! empty($filters['start_date'])) {
        $query->whereDate('reported_at', '>=', $filters['start_date']);
    }

    if (! empty($filters['end_date'])) {
        $query->whereDate('reported_at', '<=', $filters['end_date']);
    }

    if (! empty($filters['risk_level'])) {
        $query->where('risk_level', $filters['risk_level']);
    }

    if (! empty($filters['status'])) {
        $query->where('status', $filters['status']);
    }

    $summary = (clone $query)
        ->selectRaw('COUNT(*) as total')
        ->selectRaw('COALESCE(SUM(CASE WHEN risk_level = ? THEN 1 ELSE 0 END), 0) as risk_low', ['low'])
        ->selectRaw('COALESCE(SUM(CASE WHEN risk_level = ? THEN 1 ELSE 0 END), 0) as risk_medium', ['medium'])
        ->selectRaw('COALESCE(SUM(CASE WHEN risk_level = ? THEN 1 ELSE 0 END), 0) as risk_high', ['high'])
        ->selectRaw('COALESCE(SUM(CASE WHEN risk_level = ? THEN 1 ELSE 0 END), 0) as risk_critical', ['critical'])
        ->first();

    $monthExpression = match (DB::connection()->getDriverName()) {
        'sqlite' => "strftime('%Y-%m', reported_at)",
        'pgsql' => "TO_CHAR(reported_at, 'YYYY-MM')",
        default => "DATE_FORMAT(reported_at, '%Y-%m')",
    };

    $monthlyData = (clone $query)
        ->whereNotNull('reported_at')
        ->selectRaw("{$monthExpression} as month")
        ->selectRaw('COUNT(*) as total')
        ->groupBy('month')
        ->orderBy('month')
        ->pluck('total', 'month');

    $chartEnd = ! empty($filters['end_date'])
        ? Carbon::parse($filters['end_date'])->startOfMonth()
        : now()->startOfMonth();
    $chartStart = ! empty($filters['start_date'])
        ? Carbon::parse($filters['start_date'])->startOfMonth()
        : $chartEnd->copy()->subMonths(11);

    // Keep the chart readable (and cheap) for very wide date ranges: at most the last 60 months.
    if ($chartStart->lt($chartEnd->copy()->subMonths(59))) {
        $chartStart = $chartEnd->copy()->subMonths(59);
    }

    $months = [];
    $monthlyCounts = [];
    for ($month = $chartStart->copy(); $month->lte($chartEnd); $month->addMonth()) {
        $monthKey = $month->format('Y-m');
        $months[] = $monthKey;
        $monthlyCounts[] = (int) ($monthlyData[$monthKey] ?? 0);
    }

    $riskLevels = ['low', 'medium', 'high', 'critical'];
    $riskCounts = [
        'low' => (int) $summary->risk_low,
        'medium' => (int) $summary->risk_medium,
        'high' => (int) $summary->risk_high,
        'critical' => (int) $summary->risk_critical,
    ];
    $statusCounts = $this->statusCounts(clone $query);
    $totalReports = (int) $summary->total;

    // Safe.Net breakdowns (reports without a value are left out of each breakdown).
    $breakdown = fn (string $column) => (clone $query)
        ->whereNotNull($column)->where($column, '!=', '')
        ->select($column . ' as key')->selectRaw('COUNT(*) as total')
        ->groupBy($column)->orderByDesc('total')->limit(10)
        ->get()->map(fn ($row) => ['key' => $row->key, 'count' => (int) $row->total])->values();

    $breakdowns = [];
    foreach (['department', 'event_class', 'direct_cause', 'underlying_cause', 'root_cause'] as $column) {
        $breakdowns[$column] = $breakdown($column);
    }

    $actionQuery = HseReportAction::query()->whereIn('hse_report_id', (clone $query)->select('id'));
    $actionsTotal = (clone $actionQuery)->count();
    $actionsDone = (clone $actionQuery)->where('status', 'done')->count();
    $actionStats = [
        'total' => $actionsTotal,
        'open' => (clone $actionQuery)->open()->count(),
        'overdue' => (clone $actionQuery)->overdue()->count(),
        'done' => $actionsDone,
        'completion_rate' => $actionsTotal ? (int) round($actionsDone / $actionsTotal * 100) : null,
    ];
    $hipoCount = (clone $query)->where('hipo', true)->count();

    return Inertia::render('Analytics/Index', [
        'months' => $months,
        'monthlyCounts' => $monthlyCounts,
        'riskLevels' => $riskLevels,
        'riskCounts' => $riskCounts,
        'statusCounts' => $statusCounts,
        'statuses' => HseReport::STATUSES,
        'overdueCount' => (clone $query)->overdue()->count(),
        'totalReports' => $totalReports,
        'breakdowns' => $breakdowns,
        'actionStats' => $actionStats,
        'hipoCount' => $hipoCount,
        'filters' => $filters,
        'labels' => [
            'title' => __('HSE Analytics'), 'subtitle' => __('Monthly reports and risk-level analysis'),
            'total' => __('Total Reports'), 'closed' => __('Closed Reports'),
            'filter' => __('Filter Analytics'), 'filter_hint' => __('Choose a date range, risk level, or report status.'),
            'start_date' => __('Start Date'), 'end_date' => __('End Date'), 'risk' => __('Risk Level'),
            'all_risks' => __('All Risk Levels'), 'status' => __('Report Status'), 'all_statuses' => __('All Statuses'),
            'apply' => __('Apply Filters'), 'reset' => __('Reset'), 'export_csv' => __('Export to Excel (CSV)'),
            'export_pdf' => __('Print / Save as PDF'), 'monthly' => __('Monthly Reports'),
            'monthly_hint' => __('Number of reports recorded in each of the last 12 months.'),
            'risk_analysis' => __('Risk Level Analysis'), 'risk_hint' => __('Distribution of reports across risk levels.'),
            'reports' => __('Reports'), 'low' => __('messages.low'), 'medium' => __('messages.medium'),
            'high' => __('messages.high'), 'critical' => __('messages.critical'),
        ] + array_filter(__('messages'), 'is_string') + ['opt' => HseOption::labels()],
    ]);
}

private function reportUiLabels(): array
{
    // Every string in lang/messages.php is available to the report pages (keeps the key list in one place).
    $labels = array_filter(__('messages'), 'is_string');
    $labels['opt'] = HseOption::labels();
    $labels['export_all_hint'] = __('Export all reports matching the selected filters');
    $labels['export_report_hint'] = __('Export this report');
    $labels['export_excel'] = __('Export to Excel (CSV)');
    $labels['export_pdf'] = __('Print / Save as PDF');
    return $labels;
}
    public function destroy(HseReport $hseReport)
    {
        if (! $this->canDeleteReport($hseReport)) {
            abort(403);
        }

        $hseReport->delete();

        $message = app()->getLocale() === 'ar'
            ? 'تم حذف تقرير HSE بنجاح'
            : 'HSE report deleted successfully.';

        return redirect()->route('hse-reports.index')->with('success', $message);
    }


}
