<?php

namespace App\Services;

use App\Models\DocumentChunk;
use App\Models\Organization;
use App\Services\Embeddings\EmbeddingProvider;
use App\Services\Embeddings\VectorMath;
use Illuminate\Support\Facades\Log;

/**
 * Day 15 — retrieval: question → relevant chunks.
 *
 * Pipeline (per the plan): embed the user's question with the
 * bound EmbeddingProvider, cosine-score it against the stored
 * embeddings of the organization's chunks (VectorMath), return
 * the top-k hits sorted by score descending.
 *
 * Scoping is enforced in SQL, not by filtering afterwards:
 * only chunks whose parent document belongs to the given
 * organization AND has status 'ready' are ever loaded. Chunks
 * with a null embedding (not yet processed) or an embedding of
 * the wrong dimension (stale model) are skipped with a warning
 * log — one bad chunk never crashes the whole retrieval.
 *
 * Determinism: identical query + identical data → identical
 * results in identical order. Score ties break by chunk id
 * ascending, so ordering never depends on database row order.
 *
 * Performance: this is a brute-force scan in PHP — every
 * embedded chunk of the org is loaded, scored, and sorted.
 * There is no vector index on SQLite. That is fine for tens to
 * low-thousands of chunks (milliseconds) and exactly wrong at
 * large scale; pgvector is the documented migration path (see
 * docs/EMBEDDINGS.md). Do not pretend this is indexed search.
 * Day 48 — the scan is lean: scoring reads only id /
 * document_id / embedding, and only the top-k winners are
 * hydrated with content and documents. The cosine loop itself
 * is still O(chunks); see docs/performance.md for the measured
 * numbers.
 *
 * No LLM is involved here: this service returns chunks + scores
 * only. Answer generation is Day 16's RAG service.
 */
class RetrievalService
{
    public function __construct(
        protected EmbeddingProvider $embeddings,
    ) {}

    /**
     * Retrieve the most relevant chunks for a query.
     *
     * @param  Organization  $organization  chunks are scoped to this org only
     * @param  string  $query  the user's question (empty/whitespace-only throws)
     * @param  int|null  $topK  max results; null falls back to config ai.retrieval.top_k
     * @param  float|null  $minScore  lowest cosine similarity to return; null falls back to config ai.retrieval.min_score (null = no threshold)
     * @return list<RetrievedChunk> sorted by score descending
     */
    public function retrieve(Organization $organization, string $query, ?int $topK = null, ?float $minScore = null): array
    {
        if (trim($query) === '') {
            throw new \InvalidArgumentException('Retrieval query must not be empty.');
        }

        $topK ??= (int) config('ai.retrieval.top_k', 5);
        $minScore ??= config('ai.retrieval.min_score');

        if ($topK < 1) {
            throw new \InvalidArgumentException("top-k must be at least 1, got {$topK}.");
        }

        if ($minScore !== null && ($minScore < -1.0 || $minScore > 1.0)) {
            throw new \InvalidArgumentException("min-score must be between -1 and 1, got {$minScore}.");
        }

        $queryVector = $this->embeddings->embed($query);

        // Day 48 — score on a lean select: only the id, the
        // document link, and the embedding are needed to rank.
        // The old code hydrated every chunk as a full Eloquent
        // model (content + metadata JSON + document) and only
        // kept 5 of them — at 2,500 chunks that was ~8 MB of
        // models for a top-5 answer. The winners are hydrated
        // with their documents afterwards.
        $scored = DocumentChunk::query()
            ->whereHas('document', function ($query) use ($organization) {
                $query->where('organization_id', $organization->id)
                    ->where('status', 'ready');
            })
            ->select('id', 'document_id', 'embedding')
            ->get();

        $ranked = [];

        foreach ($scored as $row) {
            if ($row->embedding === null) {
                continue;
            }

            if (count($row->embedding) !== count($queryVector)) {
                Log::warning('Skipping chunk with mismatched embedding dimensions during retrieval.', [
                    'chunk_id' => $row->id,
                    'chunk_dimensions' => count($row->embedding),
                    'query_dimensions' => count($queryVector),
                ]);

                continue;
            }

            $score = VectorMath::cosineSimilarity($queryVector, $row->embedding);

            if ($minScore !== null && $score < $minScore) {
                continue;
            }

            $ranked[] = ['id' => $row->id, 'score' => $score];
        }

        // Score descending; ties break by chunk id ascending so
        // the order is deterministic and independent of row order.
        usort($ranked, fn (array $a, array $b) => $b['score'] <=> $a['score'] ?: $a['id'] <=> $b['id']);

        $top = array_slice($ranked, 0, $topK);

        if ($top === []) {
            return [];
        }

        $chunks = DocumentChunk::with('document')
            ->whereIn('id', array_column($top, 'id'))
            ->get()
            ->keyBy('id');

        $results = [];

        foreach ($top as $entry) {
            $chunk = $chunks->get($entry['id']);

            if ($chunk === null) {
                continue;
            }

            $results[] = new RetrievedChunk($chunk, $chunk->document, $entry['score']);
        }

        return $results;
    }
}
