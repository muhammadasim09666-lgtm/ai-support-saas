<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Day 10 — record why a document failed processing. The status
 * lifecycle lives on the Document model (pending → processing →
 * ready | failed); `failure_reason` is the human-readable half of
 * the `failed` state so the UI can explain it instead of showing a
 * bare badge.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('failure_reason')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('failure_reason');
        });
    }
};
