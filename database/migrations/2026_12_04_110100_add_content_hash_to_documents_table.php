<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Day 34 — content hash for duplicate detection.
 *
 * Uploads are deduplicated by SHA-256 of the file CONTENT (not the
 * filename), scoped to the organization. The column is nullable so
 * pre-Day-34 rows keep working — they simply never match a
 * duplicate check (no backfill: hashing would mean reading every
 * stored file, and old rows are rare). The composite index makes
 * the per-upload lookup cheap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('content_hash', 64)->nullable()->after('size_bytes');
            $table->index(['organization_id', 'content_hash']);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'content_hash']);
            $table->dropColumn('content_hash');
        });
    }
};
