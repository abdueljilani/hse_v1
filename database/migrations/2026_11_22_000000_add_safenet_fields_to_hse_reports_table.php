<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hse_reports', function (Blueprint $table) {
            $table->string('department')->nullable()->after('location');
            $table->date('event_date')->nullable()->after('department');
            $table->time('event_time')->nullable()->after('event_date');
            $table->string('event_class')->nullable()->after('risk_level');
            $table->boolean('hipo')->default(false)->after('event_class');
            $table->string('direct_cause')->nullable()->after('description');
            $table->text('direct_cause_comment')->nullable()->after('direct_cause');
            $table->string('underlying_cause')->nullable()->after('direct_cause_comment');
            $table->text('underlying_cause_comment')->nullable()->after('underlying_cause');
            $table->string('root_cause')->nullable()->after('underlying_cause_comment');
            $table->text('root_cause_comment')->nullable()->after('root_cause');
            $table->boolean('confirmed_by_investigation')->default(false)->after('root_cause_comment');
            $table->foreignId('notify_user_id')->nullable()->after('corrective_action')->constrained('users')->nullOnDelete();
            $table->foreignId('reported_by_id')->nullable()->after('notify_user_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('hse_reports', function (Blueprint $table) {
            $table->dropForeign(['notify_user_id']);
            $table->dropForeign(['reported_by_id']);
            $table->dropColumn([
                'department', 'event_date', 'event_time', 'event_class', 'hipo',
                'direct_cause', 'direct_cause_comment', 'underlying_cause', 'underlying_cause_comment',
                'root_cause', 'root_cause_comment', 'confirmed_by_investigation',
                'notify_user_id', 'reported_by_id',
            ]);
        });
    }
};
