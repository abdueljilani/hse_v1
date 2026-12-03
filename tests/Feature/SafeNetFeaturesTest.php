<?php

namespace Tests\Feature;

use App\Models\HseOption;
use App\Models\HseReport;
use App\Models\HseReportAction;
use App\Models\HseReportAttachment;
use App\Models\HseReportAudit;
use App\Models\User;
use App\Notifications\HseActionNotification;
use App\Notifications\HseReportStatusChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Safe.Net form, attachments, corrective actions, admin lists, edit history and notifications. */
class SafeNetFeaturesTest extends TestCase
{
    use RefreshDatabase;

    // ---------- Report form & permissions ----------

    public function test_employee_submission_ignores_analysis_fields(): void
    {
        $employee = $this->user('employee');
        $admin = $this->user('admin');

        $this->actingAs($employee)->post(route('hse-reports.store'), $this->validInput() + [
            'direct_cause' => 'human_error',
            'corrective_action' => 'should be ignored',
            'confirmed_by_investigation' => true,
            'notify_user_id' => $admin->id,
            'reported_by_id' => $admin->id,
        ])->assertRedirect(route('hse-reports.index'));

        $report = HseReport::firstOrFail();
        $this->assertNull($report->direct_cause);
        $this->assertNull($report->corrective_action);
        $this->assertFalse($report->confirmed_by_investigation);
        $this->assertNull($report->notify_user_id);
        $this->assertSame($employee->id, (int) $report->reported_by_id);
    }

    public function test_staff_submission_keeps_analysis_fields(): void
    {
        $officer = $this->user('hse_officer');

        $this->actingAs($officer)->post(route('hse-reports.store'), $this->validInput() + [
            'direct_cause' => 'human_error',
            'root_cause' => 'lack_of_resources',
            'hipo' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('hse_reports', ['direct_cause' => 'human_error', 'root_cause' => 'lack_of_resources', 'hipo' => true]);
    }

    public function test_other_option_accepts_free_text(): void
    {
        $this->actingAs($this->user('hse_officer'))
            ->post(route('hse-reports.store'), $this->validInput() + ['department' => 'Warehouse B', 'root_cause' => 'Supplier delay'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hse_reports', ['department' => 'Warehouse B', 'root_cause' => 'Supplier delay']);
    }

    public function test_search_matches_location_by_its_translated_name(): void
    {
        $officer = $this->user('hse_officer');
        $this->actingAs($officer)->post(route('hse-reports.store'), ['location' => 'office'] + $this->validInput())->assertSessionHasNoErrors();
        $this->actingAs($officer)->post(route('hse-reports.store'), ['location' => 'road'] + $this->validInput())->assertSessionHasNoErrors();

        $this->actingAs($officer)->get(route('hse-reports.index', ['search' => 'مكتب']))
            ->assertInertia(fn (Assert $page) => $page->has('reports.data', 1)->where('reports.data.0.location', 'office'));
    }

    public function test_free_text_is_rejected_when_list_has_no_other_option(): void
    {
        HseOption::where('group', 'department')->where('key', 'other')->firstOrFail()->delete();

        $this->actingAs($this->user('hse_officer'))
            ->post(route('hse-reports.store'), $this->validInput() + ['department' => 'not_a_department'])
            ->assertSessionHasErrors('department');
    }

    public function test_employee_can_delete_own_report_only_while_new_or_returned(): void
    {
        $employee = $this->user('employee');
        $report = $this->report($employee, ['status' => 'actions_in_progress']);

        $this->actingAs($employee)->delete(route('hse-reports.destroy', $report))->assertForbidden();
        $this->assertDatabaseHas('hse_reports', ['id' => $report->id]);

        $report->update(['status' => 'returned']);
        $this->delete(route('hse-reports.destroy', $report))->assertRedirect(route('hse-reports.index'));
        $this->assertDatabaseMissing('hse_reports', ['id' => $report->id]);
    }

    public function test_staff_see_report_author_and_employees_do_not(): void
    {
        $employee = $this->user('employee');
        $this->report($employee);

        $this->actingAs($this->user('admin'))->get(route('hse-reports.index'))
            ->assertInertia(fn (Assert $page) => $page->where('showAuthor', true)->where('reports.data.0.user.name', $employee->name));

        $this->actingAs($employee)->get(route('hse-reports.index'))
            ->assertInertia(fn (Assert $page) => $page->where('showAuthor', false)->missing('reports.data.0.user'));
    }

    public function test_employees_do_not_receive_the_author_or_the_user_list(): void
    {
        $employee = $this->user('employee');
        $report = $this->report($employee);

        $this->actingAs($employee)->get(route('hse-reports.show', $report))
            ->assertInertia(fn (Assert $page) => $page->where('report.user', null));
        $this->actingAs($employee)->get(route('hse-reports.create'))
            ->assertInertia(fn (Assert $page) => $page->where('users', []));
    }

    public function test_future_event_dates_are_rejected(): void
    {
        $this->actingAs($this->user('hse_officer'))
            ->post(route('hse-reports.store'), ['event_date' => now()->addDays(3)->toDateString()] + $this->validInput())
            ->assertSessionHasErrors('event_date');
    }

    public function test_saving_an_unchanged_event_time_records_nothing(): void
    {
        $report = $this->report($this->user('employee'), ['event_time' => '10:30:00']);
        $before = HseReportAudit::count();

        $this->actingAs($this->user('hse_officer'))
            ->put(route('hse-reports.update', $report), $this->updateInput($report, ['event_time' => '10:30']))
            ->assertRedirect();

        $this->assertSame($before, HseReportAudit::count());
    }

    public function test_other_option_cannot_be_deleted_while_reports_use_free_text(): void
    {
        $this->report($this->user('employee'), ['department' => 'Warehouse B']);
        $other = HseOption::where('group', 'department')->where('key', 'other')->firstOrFail();

        $this->actingAs($this->user('admin'))->delete(route('admin.options.destroy', $other))
            ->assertSessionHasErrors('option');
        $this->assertModelExists($other);
    }

    // ---------- Attachments ----------

    public function test_attachments_are_stored_served_to_allowed_users_and_removed_with_the_report(): void
    {
        Storage::fake(HseReportAttachment::DISK);
        $employee = $this->user('employee');
        $other = $this->user('employee');

        $this->actingAs($employee)->post(route('hse-reports.store'), $this->validInput() + [
            'attachments' => [UploadedFile::fake()->create('site.jpg', 40, 'image/jpeg'), UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf')],
        ])->assertRedirect();

        $report = HseReport::firstOrFail();
        $attachment = $report->attachments()->where('original_name', 'site.jpg')->firstOrFail();
        $this->assertCount(2, $report->attachments);
        Storage::disk(HseReportAttachment::DISK)->assertExists($attachment->path);

        $this->get(route('hse-reports.attachments.show', [$report, $attachment]))->assertOk();
        $this->actingAs($other)->get(route('hse-reports.attachments.show', [$report, $attachment]))->assertForbidden();

        $report->delete();
        Storage::disk(HseReportAttachment::DISK)->assertMissing($attachment->path);
        $this->assertDatabaseCount('hse_report_attachments', 0);
    }

    public function test_dangerous_attachment_types_are_rejected(): void
    {
        Storage::fake(HseReportAttachment::DISK);

        $this->actingAs($this->user('employee'))->post(route('hse-reports.store'), $this->validInput() + [
            'attachments' => [UploadedFile::fake()->create('script.php', 1, 'application/x-php')],
        ])->assertSessionHasErrors('attachments.0');

        $this->assertDatabaseCount('hse_reports', 0);
    }

    public function test_employee_cannot_add_attachments_after_the_report_is_accepted(): void
    {
        Storage::fake(HseReportAttachment::DISK);
        $employee = $this->user('employee');
        $report = $this->report($employee, ['status' => 'actions_in_progress']);

        $this->actingAs($employee)
            ->post(route('hse-reports.attachments.store', $report), ['attachments' => [UploadedFile::fake()->create('late.jpg', 40, 'image/jpeg')]])
            ->assertForbidden();
    }

    // ---------- Corrective actions ----------

    public function test_staff_assign_an_action_and_the_assignee_completes_it(): void
    {
        $officer = $this->user('hse_officer');
        $assignee = $this->user('employee');
        $report = $this->report($this->user('employee'));

        $this->actingAs($officer)->post(route('hse-reports.actions.store', $report), [
            'description' => 'Install barrier', 'assigned_to' => $assignee->id, 'due_date' => now()->addWeek()->toDateString(),
        ])->assertRedirect();

        $action = HseReportAction::firstOrFail();
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $assignee->id, 'type' => HseActionNotification::class]);

        // The assignee may now open the report and complete the action.
        $this->actingAs($assignee)->get(route('hse-reports.show', $report))->assertOk();
        $this->post(route('hse-reports.actions.toggle', [$report, $action]), ['completion_note' => 'Done'])->assertRedirect();

        $action->refresh();
        $this->assertSame('done', $action->status);
        $this->assertSame('Done', $action->completion_note);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $officer->id, 'type' => HseActionNotification::class]);
    }

    public function test_employees_cannot_manage_or_complete_other_peoples_actions(): void
    {
        $employee = $this->user('employee');
        $report = $this->report($employee);
        $action = $report->actions()->create(['description' => 'Fix', 'status' => 'open', 'assigned_to' => $this->user('employee')->id]);

        $this->actingAs($employee);
        $this->post(route('hse-reports.actions.store', $report), ['description' => 'x'])->assertForbidden();
        $this->post(route('hse-reports.actions.toggle', [$report, $action]))->assertForbidden();
        $this->delete(route('hse-reports.actions.destroy', [$report, $action]))->assertForbidden();
    }

    public function test_overdue_reminder_is_sent_once_per_day(): void
    {
        $assignee = $this->user('employee');
        $report = $this->report($this->user('employee'));
        $report->actions()->create(['description' => 'Late', 'status' => 'open', 'assigned_to' => $assignee->id, 'due_date' => now()->subDays(2)->toDateString()]);
        $report->actions()->create(['description' => 'Not late', 'status' => 'open', 'assigned_to' => $assignee->id, 'due_date' => now()->addDay()->toDateString()]);

        $this->artisan('hse:remind-overdue-actions')->expectsOutputToContain('1')->assertSuccessful();
        $this->artisan('hse:remind-overdue-actions')->expectsOutputToContain('0')->assertSuccessful();

        $this->assertSame(1, $assignee->notifications()->count());
    }

    public function test_my_actions_page_lists_only_the_users_actions(): void
    {
        $employee = $this->user('employee');
        $report = $this->report($this->user('employee'));
        $report->actions()->create(['description' => 'Mine', 'status' => 'open', 'assigned_to' => $employee->id]);
        $report->actions()->create(['description' => 'Not mine', 'status' => 'open', 'assigned_to' => $this->user('employee')->id]);

        $this->actingAs($employee)->get(route('actions.index', ['scope' => 'all']))
            ->assertInertia(fn (Assert $page) => $page->component('Actions/Index')
                ->where('filters.scope', 'mine')
                ->has('actions.data', 1)
                ->where('actions.data.0.description', 'Mine'));
    }

    // ---------- Admin-managed lists ----------

    public function test_admin_manages_list_items_and_used_items_cannot_be_deleted(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('admin.options.store'), ['group' => 'department', 'label_ar' => 'المالية', 'label_en' => 'Finance'])->assertRedirect();

        $option = HseOption::where('key', 'finance')->firstOrFail();
        $this->assertContains('finance', HseOption::activeKeys()['department']);

        $this->report($admin, ['department' => 'finance']);
        $this->delete(route('admin.options.destroy', $option))->assertSessionHasErrors('option');
        $this->assertDatabaseHas('hse_options', ['id' => $option->id]);

        $this->patch(route('admin.options.update', $option), ['is_active' => false])->assertRedirect();
        $this->assertNotContains('finance', HseOption::activeKeys()['department']);
        $this->assertContains('finance', HseOption::keysFor('department'), 'hidden items stay valid for old reports');
    }

    public function test_only_admins_can_manage_lists(): void
    {
        $this->actingAs($this->user('hse_officer'))->get(route('admin.options.index'))->assertForbidden();
        $this->post(route('admin.options.store'), ['group' => 'department', 'label_ar' => 'x', 'label_en' => 'x'])->assertForbidden();
    }

    // ---------- Edit history ----------

    public function test_edits_are_recorded_with_old_and_new_values(): void
    {
        $officer = $this->user('hse_officer');
        $report = $this->report($this->user('employee'));

        $this->actingAs($officer)->put(route('hse-reports.update', $report), $this->updateInput($report, ['risk_level' => 'critical', 'department' => 'maintenance']))
            ->assertRedirect(route('hse-reports.show', $report));

        $audit = HseReportAudit::where('hse_report_id', $report->id)->where('event', 'updated')->firstOrFail();
        $this->assertSame(['medium', 'critical'], $audit->changes['risk_level']);
        $this->assertSame([null, 'maintenance'], $audit->changes['department']);
        $this->assertSame($officer->name, $audit->user_name);
    }

    public function test_saving_without_changes_keeps_reported_at_and_records_nothing(): void
    {
        $report = $this->report($this->user('employee'), ['reported_at' => '2026-11-22 12:12:09']);
        $before = HseReportAudit::count();

        $this->actingAs($this->user('hse_officer'))
            ->put(route('hse-reports.update', $report), $this->updateInput($report, ['reported_at' => '2026-11-22T12:12:00.000Z']))
            ->assertRedirect();

        $this->assertSame('2026-11-22 12:12:09', $report->fresh()->getRawOriginal('reported_at'));
        $this->assertSame($before, HseReportAudit::count());
    }

    // ---------- Notifications ----------

    public function test_author_is_notified_of_status_changes_and_can_open_the_notification(): void
    {
        $employee = $this->user('employee');
        $report = $this->report($employee);

        $this->actingAs($this->user('hse_officer'))
            ->post(route('hse-reports.workflow', $report), ['action' => 'accept']);

        $notification = $employee->notifications()->where('type', HseReportStatusChangedNotification::class)->firstOrFail();
        $this->assertSame('under_review', $notification->data['new_status']);

        $this->actingAs($employee)->get(route('notifications.open', $notification->id))->assertRedirect(route('hse-reports.show', $report));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_users_cannot_open_other_users_notifications(): void
    {
        $owner = $this->user('employee');
        $report = $this->report($owner);
        $owner->notify(new HseReportStatusChangedNotification($report, 'new'));
        $id = $owner->notifications()->value('id');

        $this->actingAs($this->user('employee'))->get(route('notifications.open', $id))->assertNotFound();
    }

    // ---------- Analytics ----------

    public function test_analytics_include_safenet_breakdowns_and_action_stats(): void
    {
        $officer = $this->user('hse_officer');
        $report = $this->report($officer, ['department' => 'hse', 'root_cause' => 'lack_of_resources', 'hipo' => true]);
        $this->report($officer, ['department' => 'hse']);
        $report->actions()->create(['description' => 'a', 'status' => 'done']);
        $report->actions()->create(['description' => 'b', 'status' => 'open', 'due_date' => now()->subDay()->toDateString()]);

        $this->actingAs($officer)->get(route('analytics.index'))
            ->assertInertia(fn (Assert $page) => $page->component('Analytics/Index')
                ->where('hipoCount', 1)
                ->where('breakdowns.department.0', ['key' => 'hse', 'count' => 2])
                ->where('breakdowns.root_cause.0', ['key' => 'lack_of_resources', 'count' => 1])
                ->where('actionStats.done', 1)
                ->where('actionStats.overdue', 1)
                ->where('actionStats.completion_rate', 50));
    }

    // ---------- Helpers ----------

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
            'report_number' => 'HSE-TEST-' . $n,
            'title' => 'Test report',
            'report_type' => 'hazard',
            'location' => 'Test area',
            'description' => 'Test description',
            'risk_level' => 'medium',
            'status' => 'new',
            'event_date' => now()->toDateString(),
            'reported_at' => now(),
        ]);
    }

    private function validInput(): array
    {
        return [
            'title' => 'Oil spill',
            'report_type' => 'hazard',
            'location' => 'Gate 3',
            'description' => 'Spill near the gate',
            'risk_level' => 'high',
            'event_date' => now()->toDateString(),
        ];
    }

    private function updateInput(HseReport $report, array $overrides = []): array
    {
        return $overrides + [
            'report_number' => $report->report_number,
            'title' => $report->title,
            'report_type' => $report->report_type,
            'location' => $report->location,
            'description' => $report->description,
            'risk_level' => $report->risk_level,
            'event_date' => $report->event_date?->format('Y-m-d'),
            'status' => $report->status,
            'reported_at' => $report->reported_at?->toIso8601String(),
        ];
    }
}
