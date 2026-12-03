<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Day 12 — store the text extracted from a document so Day 13 can
 * chunk it. `extracted_text` is the raw usable text (markdown
 * lightly stripped, PDFs via pdftotext); it is only ever written
 * by DocumentProcessingService, never by user input. A document
 * whose extraction fails never gets a value here — the job marks
 * it failed with a reason instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->longText('extracted_text')->nullable()->after('failure_reason');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('extracted_text');
        });
    }
};
