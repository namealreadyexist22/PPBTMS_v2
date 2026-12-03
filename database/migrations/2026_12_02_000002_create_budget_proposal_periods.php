<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When departments write and submit their Budget Proposals for a fiscal year (the budget call: opens on,
 * deadline), set by the budget officer. Outside it proposals are locked, except one the evaluator returned.
 * A year without one stays open.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_proposal_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('fiscal_year')->unique();
            $table->date('opens_on');
            $table->date('closes_on');   // the deadline, included
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_proposal_periods');
    }
};
