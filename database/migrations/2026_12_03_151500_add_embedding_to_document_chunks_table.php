<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Day 14 — vector storage for chunk embeddings.
     *
     * The embedding is a JSON array of floats (the mock provider
     * produces 384 dimensions; see config/ai.php). JSON on SQLite
     * is the $0 dev choice: no PostgreSQL/pgvector, no second
     * vector database (see docs/EMBEDDINGS.md for the decision and
     * the pgvector migration path). Retrieval (Day 15) loads the
     * chunks of one organization and scores them with cosine
     * similarity in PHP.
     */
    public function up(): void
    {
        Schema::table('document_chunks', function (Blueprint $table) {
            $table->json('embedding')->nullable()->after('metadata');
        });
    }

    public function down(): void
    {
        Schema::table('document_chunks', function (Blueprint $table) {
            $table->dropColumn('embedding');
        });
    }
};
