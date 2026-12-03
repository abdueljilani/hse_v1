<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Review workflow: new → under review → (investigation) → actions → pending approval → closed,
 * with reject / return-to-reporter, a report owner, stage timers (SLA) and a closure summary.
 */
return new class extends Migration
{
    private const OLD_TO_NEW = ['in_progress' => 'under_review', 'processed' => 'actions_in_progress'];

    public function up(): void
    {
        Schema::table('hse_reports', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->after('reported_by_id')->constrained('users')->nullOnDelete();
            $table->timestamp('stage_started_at')->nullable()->after('status');
            $table->timestamp('last_escalated_at')->nullable()->after('stage_started_at');
            $table->text('workflow_note')->nullable()->after('last_escalated_at');
            $table->text('closure_summary')->nullable()->after('workflow_note');
            $table->foreignId('approved_by')->nullable()->after('closure_summary')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->index(['owner_id', 'status']);
        });

        Schema::table('hse_report_status_histories', function (Blueprint $table) {
            $table->text('note')->nullable()->after('new_status');
        });

        foreach (self::OLD_TO_NEW as $old => $new) {
            DB::table('hse_reports')->where('status', $old)->update(['status' => $new]);
            DB::table('hse_report_status_histories')->where('old_status', $old)->update(['old_status' => $new]);
            DB::table('hse_report_status_histories')->where('new_status', $old)->update(['new_status' => $new]);
        }
        DB::table('hse_reports')->whereNull('stage_started_at')->update(['stage_started_at' => DB::raw('updated_at')]);

        Schema::table('hse_reports', function (Blueprint $table) {
            $table->string('status')->default('new')->change();
        });
    }

    public function down(): void
    {
        $newToOld = [
            'new' => 'in_progress', 'returned' => 'in_progress', 'under_review' => 'in_progress',
            'under_investigation' => 'in_progress', 'actions_in_progress' => 'processed',
            'pending_approval' => 'processed', 'rejected' => 'closed',
        ];
        foreach ($newToOld as $new => $old) {
            DB::table('hse_reports')->where('status', $new)->update(['status' => $old]);
            DB::table('hse_report_status_histories')->where('old_status', $new)->update(['old_status' => $old]);
            DB::table('hse_report_status_histories')->where('new_status', $new)->update(['new_status' => $old]);
        }

        Schema::table('hse_reports', function (Blueprint $table) {
            $table->string('status')->default('in_progress')->change();
            $table->dropIndex(['owner_id', 'status']);
            $table->dropConstrainedForeignId('owner_id');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['stage_started_at', 'last_escalated_at', 'workflow_note', 'closure_summary', 'approved_at']);
        });

        Schema::table('hse_report_status_histories', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
