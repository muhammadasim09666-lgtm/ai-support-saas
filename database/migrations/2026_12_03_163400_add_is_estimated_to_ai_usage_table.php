<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Day 21 — flag estimated usage rows.
 *
 * is_estimated distinguishes provider-reported token counts
 * (false) from character-count estimates (true). Day 18 rows
 * were all estimates but were written before this column
 * existed, so they read as false (the default) — there is no
 * live database yet, only test databases, so no backfill is
 * needed or attempted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_usage', function (Blueprint $table) {
            $table->boolean('is_estimated')->nullable()->default(false)->after('estimated_cost');
        });
    }

    public function down(): void
    {
        Schema::table('ai_usage', function (Blueprint $table) {
            $table->dropColumn('is_estimated');
        });
    }
};
