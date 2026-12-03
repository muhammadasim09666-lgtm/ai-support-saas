<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Day 19 — persist RAG sources on assistant messages.
     *
     * Day 18 returned the answer's sources only in the ask
     * response, so they vanished on reload. The assistant message
     * now stores them in `metadata` as
     * `['sources' => [['document_id', 'document_title',
     * 'chunk_index', 'chunk_id', 'score'], ...]]` — the same
     * shape as the ask endpoint's `sources` array — so the
     * show page can render them from props. `metadata` is
     * nullable: messages created before this migration (and all
     * user messages) have null metadata and render no sources.
     * Nothing secret is stored here: sources are document titles
     * and chunk references the member is already allowed to see.
     */
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->json('metadata')->nullable()->after('content');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('metadata');
        });
    }
};
