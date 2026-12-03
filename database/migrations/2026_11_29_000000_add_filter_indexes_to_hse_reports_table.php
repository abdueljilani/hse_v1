<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Indexes for the columns the report list, exports and analytics filter and sort on. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hse_reports', function (Blueprint $table) {
            $table->index(['status', 'created_at']);
            $table->index('created_at');
            $table->index('reported_at');
            $table->index('risk_level');
            $table->index('report_type');
        });
    }

    public function down(): void
    {
        Schema::table('hse_reports', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropIndex(['created_at']);
            $table->dropIndex(['reported_at']);
            $table->dropIndex(['risk_level']);
            $table->dropIndex(['report_type']);
        });
    }
};
