<?php

namespace Tests\Feature;

use App\Models\HseReport;
use App\Models\User;
use App\Notifications\HseReportCreatedNotification;
use App\Notifications\HseReportStatusChangedNotification;
use App\Notifications\HseReportWorkflowNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The report review workflow: new → review → (investigation) → actions → approval → closed. */
class ReportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_low_risk_report_goes_from_new_to_closed(): void
    {
        $employee = $this->user('employee');
        $officer = $this->user('hse_officer');
        $manager = $this->user('hse_manager');
        $report = $this->report($employee, ['report_type' => 'observation', 'risk_level' => 'low']);

        $this->actingAs($officer)->post($this->url($report), ['action' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame('under_review', $report->fresh()->status);

        // Low risk observation: no investigation, straight to actions.
        $this->post($this->url($report), ['action' => 'triage', 'owner_id' => $officer->id, 'report_type' => 'observation', 'risk_level' => 'low', 'hipo' => false])
            ->assertSessionHasNoErrors();
        $report->refresh();
        $this->assertSame('actions_in_progress', $report->status);
        $this->assertSame($officer->id, (int) $report->owner_id);

        // The last open action being completed sends the report to approval by itself.
        $this->post(route('hse-reports.actions.store', $report), ['description' => 'Fix the guard rail', 'assigned_to' => $employee->id]);
        $action = $report->actions()->firstOrFail();
        $this->actingAs($employee)->post(route('hse-reports.actions.toggle', [$report, $action]))->assertSessionHasNoErrors();
        $this->assertSame('pending_approval', $report->fresh()->status);
        $this->assertTrue($manager->notifications()->where('type', HseReportWorkflowNotification::class)->where('data->event', 'needs_approval')->exists());

        // Officers cannot approve; managers can, with a closure summary the reporter sees.
        $this->actingAs($officer)->post($this->url($report), ['action' => 'approve', 'closure_summary' => 'x'])->assertForbidden();
        $this->actingAs($manager)->post($this->url($report), ['action' => 'approve'])->assertSessionHasErrors('closure_summary');
        $this->post($this->url($report), ['action' => 'approve', 'closure_summary' => 'Guard rail replaced.'])->assertSessionHasNoErrors();

        $report->refresh();
        $this->assertSame('closed', $report->status);
        $this->assertSame('Guard rail replaced.', $report->closure_summary);
        $this->assertSame($manager->id, (int) $report->approved_by);
        $this->assertSame(4, $report->statusHistories()->count());
        $this->assertTrue($employee->notifications()->where('type', HseReportStatusChangedNotification::class)->where('data->new_status', 'closed')->exists());
    }

    public function test_incidents_must_be_investigated_with_causes_before_actions(): void
    {
        $officer = $this->user('hse_officer');
        $report = $this->report($this->user('employee'), ['status' => 'under_review', 'report_type' => 'incident']);

        $this->actingAs($officer)->post($this->url($report), ['action' => 'triage', 'owner_id' => $officer->id, 'report_type' => 'incident', 'risk_level' => 'medium', 'hipo' => false]);
        $this->assertSame('under_investigation', $report->fresh()->status);

        $this->post($this->url($report), ['action' => 'complete_investigation'])->assertSessionHasErrors('workflow');
        $this->assertSame('under_investigation', $report->fresh()->status);

        $report->update(['direct_cause' => 'human_error', 'root_cause' => 'lack_of_resources']);
        $this->post($this->url($report), ['action' => 'complete_investigation'])->assertSessionHasNoErrors();
        $this->assertSame('actions_in_progress', $report->fresh()->status);
    }

    public function test_report_owner_must_be_on_the_hse_team(): void
    {
        $employee = $this->user('employee');
        $report = $this->report($employee, ['status' => 'under_review']);

        $this->actingAs($this->user('hse_officer'))
            ->post($this->url($report), ['action' => 'triage', 'owner_id' => $employee->id, 'report_type' => 'hazard', 'risk_level' => 'low', 'hipo' => false])
            ->assertSessionHasErrors('owner_id');
        $this->assertSame('under_review', $report->fresh()->status);
    }

    public function test_returned_report_is_fixed_by_the_author_and_goes_back_to_the_team(): void
    {
        $employee = $this->user('employee');
        $officer = $this->user('hse_officer');
        $report = $this->report($employee);

        // Employees cannot edit a report that was not returned to them.
        $this->actingAs($employee)->get(route('hse-reports.edit', $report))->assertForbidden();

        $this->actingAs($officer)->post($this->url($report), ['action' => 'return'])->assertSessionHasErrors('note');
        $this->post($this->url($report), ['action' => 'return', 'note' => 'Add the exact location.'])->assertSessionHasNoErrors();
        $this->assertSame('returned', $report->fresh()->status);
        $this->assertSame('Add the exact location.', $report->fresh()->workflow_note);

        $this->actingAs($employee)->get(route('hse-reports.edit', $report))
            ->assertInertia(fn (Assert $page) => $page->where('employeeMode', true));
        $this->put(route('hse-reports.update', $report), [
            'title' => 'Oil spill', 'report_type' => 'hazard', 'location' => 'Gate 3, north side', 'description' => 'Spill near the gate',
            'risk_level' => 'high', 'event_date' => now()->toDateString(), 'direct_cause' => 'ignored for employees',
        ])->assertRedirect(route('hse-reports.show', $report));

        $report->refresh();
        $this->assertSame('new', $report->status);
        $this->assertSame('Gate 3, north side', $report->location);
        $this->assertNull($report->direct_cause);
        $this->assertNull($report->workflow_note);
        $this->assertTrue($officer->notifications()->where('type', HseReportCreatedNotification::class)->exists());
    }

    public function test_rejecting_needs_a_reason_and_is_shown_to_the_reporter(): void
    {
        $employee = $this->user('employee');
        $report = $this->report($employee);

        $this->actingAs($this->user('hse_officer'))->post($this->url($report), ['action' => 'reject', 'note' => 'Duplicate of HSE-2026-000001'])->assertSessionHasNoErrors();

        $this->assertSame('rejected', $report->fresh()->status);
        $this->actingAs($employee)->get(route('hse-reports.show', $report))
            ->assertInertia(fn (Assert $page) => $page->where('report.workflow_note', 'Duplicate of HSE-2026-000001')->where('workflow.actions', []));
    }

    public function test_open_actions_block_approval_and_a_reopened_action_brings_the_report_back(): void
    {
        $officer = $this->user('hse_officer');
        $manager = $this->user('hse_manager');
        $report = $this->report($this->user('employee'), ['status' => 'actions_in_progress', 'owner_id' => $officer->id]);
        $report->actions()->create(['description' => 'Train the team', 'status' => 'open', 'created_by' => $officer->id]);

        $this->actingAs($officer)->post($this->url($report), ['action' => 'submit_for_approval'])->assertSessionHasErrors('workflow');

        $action = $report->actions()->firstOrFail();
        $this->post(route('hse-reports.actions.toggle', [$report, $action]));
        $this->assertSame('pending_approval', $report->fresh()->status);

        $this->post(route('hse-reports.actions.toggle', [$report, $action]));
        $this->assertSame('actions_in_progress', $report->fresh()->status);

        $this->post(route('hse-reports.actions.toggle', [$report, $action]));
        $this->actingAs($manager)->post($this->url($report), ['action' => 'send_back', 'note' => 'Add a follow-up audit.'])->assertSessionHasNoErrors();
        $this->assertSame('actions_in_progress', $report->fresh()->status);
        $this->assertTrue($officer->notifications()->where('type', HseReportWorkflowNotification::class)->where('data->event', 'sent_back')->exists());
    }

    public function test_hse_manager_has_hse_permissions_but_not_admin_pages(): void
    {
        $manager = $this->user('hse_manager');
        $report = $this->report($this->user('employee'));

        $this->actingAs($manager)->get(route('hse-reports.edit', $report))->assertOk();
        $this->get(route('analytics.index'))->assertOk();
        $this->get(route('hse-reports.index'))->assertInertia(fn (Assert $page) => $page->where('isStaff', true)->where('showAuthor', true));
        $this->post($this->url($report), ['action' => 'accept'])->assertSessionHasNoErrors();

        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/options')->assertForbidden();
        $this->get('/admin/join-requests')->assertForbidden();
    }

    public function test_overdue_reports_are_listed_and_escalated_once_a_day(): void
    {
        $manager = $this->user('hse_manager');
        $owner = $this->user('hse_officer');
        $late = $this->report($this->user('employee'), ['status' => 'under_review', 'owner_id' => $owner->id, 'stage_started_at' => now()->subDays(2)]);
        $this->report($this->user('employee'), ['status' => 'under_review', 'stage_started_at' => now()->subHours(2)]);

        $this->actingAs($manager)->get(route('hse-reports.index', ['overdue' => 1]))
            ->assertInertia(fn (Assert $page) => $page->has('reports.data', 1)->where('reports.data.0.id', $late->id)->where('reports.data.0.is_overdue', true));

        $this->artisan('hse:escalate-overdue-reports')->assertSuccessful();
        $this->artisan('hse:escalate-overdue-reports')->assertSuccessful();

        $this->assertSame(1, $manager->notifications()->where('type', HseReportWorkflowNotification::class)->count());
        $this->assertSame(1, $owner->notifications()->where('type', HseReportWorkflowNotification::class)->count());
    }

    private function url(HseReport $report): string
    {
        return route('hse-reports.workflow', $report);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_approved' => true]);
    }

    private function report(User $owner, array $overrides = []): HseReport
    {
        static $n = 0;
        $n++;

        return HseReport::create($overrides + [
            'user_id' => $owner->id,
            'report_number' => 'HSE-WF-' . $n,
            'title' => 'Test report',
            'report_type' => 'hazard',
            'location' => 'Test area',
            'description' => 'Test description',
            'risk_level' => 'medium',
            'status' => 'new',
            'stage_started_at' => now(),
            'event_date' => now()->toDateString(),
            'reported_at' => now(),
        ]);
    }
}
