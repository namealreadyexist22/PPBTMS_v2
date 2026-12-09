<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A project rebudgeted from last year's PPMP (not awarded by year end): the line it came from and
 * its fiscal year. It is charged to this year's budget like any other project; this only marks it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppmp_items', function (Blueprint $table) {
            $table->uuid('rebudgeted_from')->nullable()->index();
            $table->unsignedSmallInteger('rebudgeted_from_year')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ppmp_items', function (Blueprint $table) {
            $table->dropIndex(['rebudgeted_from']);
            $table->dropColumn(['rebudgeted_from', 'rebudgeted_from_year']);
        });
    }
};
