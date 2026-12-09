<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The evaluator's note on a PAP or a budget line: what the department should fix. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_paps', fn (Blueprint $table) => $table->text('review_note')->nullable());
        Schema::table('budget_lines', fn (Blueprint $table) => $table->text('review_note')->nullable());
    }

    public function down(): void
    {
        Schema::table('budget_paps', fn (Blueprint $table) => $table->dropColumn('review_note'));
        Schema::table('budget_lines', fn (Blueprint $table) => $table->dropColumn('review_note'));
    }
};
