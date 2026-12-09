<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Traveling Expenses lines: the airfare and TEV parts of the amount, for the evaluators */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_lines', function (Blueprint $table) {
            $table->decimal('airfare', 15, 2)->nullable()->after('amount');
            $table->decimal('tev', 15, 2)->nullable()->after('airfare');
        });
    }

    public function down(): void
    {
        Schema::table('budget_lines', function (Blueprint $table) {
            $table->dropColumn(['airfare', 'tev']);
        });
    }
};
