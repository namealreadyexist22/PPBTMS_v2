<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Form A physical targets from the PPMP: a procurement project counts toward one performance indicator
 * of its PAP (e.g. 10 desktops -> "Digitalization of ORG"), its quantity in the quarter its procurement
 * activity ends. And how an indicator's total is read: the sum of its quarters (cumulative), or the
 * level kept every quarter (maintained: 8 systems in Q1-Q4 is 8, not 32).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppmp_items', function (Blueprint $table) {
            $table->foreignId('budget_pap_indicator_id')->nullable()->after('ppmp_pap_id')
                ->constrained('budget_pap_indicators')->nullOnDelete();
        });

        Schema::table('budget_pap_indicators', function (Blueprint $table) {
            $table->string('target_type', 20)->default('cumulative')->after('indicator');
        });
    }

    public function down(): void
    {
        Schema::table('ppmp_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('budget_pap_indicator_id');
        });
        Schema::table('budget_pap_indicators', fn (Blueprint $table) => $table->dropColumn('target_type'));
    }
};
