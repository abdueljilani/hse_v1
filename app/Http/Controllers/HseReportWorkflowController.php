<?php

namespace App\Http\Controllers;

use App\Models\HseReport;
use App\Models\User;
use App\Services\ReportWorkflow;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Moves a report through the review workflow (buttons on the report page). */
class HseReportWorkflowController extends Controller
{
    public function __construct(private ReportWorkflow $workflow)
    {
    }

    public function store(Request $request, HseReport $hseReport)
    {
        $action = $request->validate(['action' => ['required', 'string']])['action'];
        abort_unless($this->workflow->can($hseReport, $request->user(), $action), 403);

        $input = $request->validate($this->rules($action));
        $error = $this->workflow->perform($hseReport, $request->user(), $action, $input);

        if ($error) {
            return back()->withErrors(['workflow' => $error]);
        }

        return back()->with('success', __('messages.wf_done_' . $action));
    }

    private function rules(string $action): array
    {
        return match ($action) {
            'reject', 'return', 'send_back' => ['note' => ['required', 'string', 'max:2000']],
            'triage' => [
                'owner_id' => ['required', Rule::exists('users', 'id')->where(fn ($q) => $q->whereIn('role', User::STAFF_ROLES)->where('is_approved', true))],
                'report_type' => ['required', Rule::in(['hazard', 'incident', 'near_miss', 'observation'])],
                'risk_level' => ['required', Rule::in(['low', 'medium', 'high', 'critical'])],
                'hipo' => ['required', 'boolean'],
            ],
            'approve' => ['closure_summary' => ['required', 'string', 'max:5000']],
            default => [],
        };
    }
}
