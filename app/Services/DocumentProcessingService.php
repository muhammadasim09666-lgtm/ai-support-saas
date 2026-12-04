<?php

namespace App\Services;

use App\Models\Document;
use App\Services\Ai\AiProvider;
use App\Services\Ai\TokenUsage;
use App\Services\Embeddings\EmbeddingProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Day 14 — document processing pipeline.
 *
 * Step 1 (Day 11): verify the stored file is really there and
 * readable. Step 2 (Day 12): extract the text and store it on the
 * document. Step 3 (Day 13): split the text into overlapping
 * chunks, store them as DocumentChunk rows. Step 4 (Day 14):
 * embed every chunk with the configured EmbeddingProvider (the
 * deterministic mock today) and store the vector on the chunk —
 * then mark the document `ready`.
 *
 * `ready` means processed, chunked, and embedded — still not
 * searchable by AI until retrieval lands (Day 15), and the mock
 * embeddings carry word-overlap signal only, not meaning
 * (see docs/EMBEDDINGS.md). Nothing in this service marks a
 * document ready before every chunk has a stored embedding.
 *
 * Usage (Day 21): after a document reaches `ready`, one
 * 'embedding' AiUsage row is recorded through AiUsageService —
 * the provider's reported token counts summed across the
 * chunk embeds when every chunk reported (OpenAI reports
 * total_tokens per embed call), otherwise a chars/4 estimate
 * of the total chunk text flagged is_estimated. A document
 * that fails processing records nothing.
 */
class DocumentProcessingService
{
    /**
     * Day 48 — texts per embedMany call. OpenAI rejects more
     * than 2,048 inputs per /embeddings request; 100 keeps every
     * batch small and inside the embed timeout.
     */
    private const EMBED_BATCH_SIZE = 100;

    public function __construct(
        protected DocumentTextExtractor $extractor,
        protected DocumentChunker $chunker,
        protected EmbeddingProvider $embeddings,
        protected AiProvider $provider,
        protected AiUsageService $usage,
    ) {}

    /**
     * Run the pipeline: verify → extract → chunk → embed → ready.
     *
     * The job (Day 11) already moved the document to `processing`
     * before calling this; this method owns the move to `ready`.
     * Chunk storage, embedding storage, and the ready transition
     * happen in one transaction, so a failure leaves no partial
     * chunks behind and no chunk without an embedding.
     */
    public function process(Document $document): void
    {
        $this->verifyStoredFile($document);

        // Day 35 — the text plus its structure (PDF page starts,
        // Markdown section headings) so each chunk can carry its
        // page/section in metadata. The text is exactly what
        // extract() returns; chunk char offsets line up with it.
        $structure = $this->extractor->extractWithStructure($document);
        $extractedText = $structure['text'];

        $document->update(['extracted_text' => $extractedText]);

        Log::info('Extracted text from document.', [
            'document_id' => $document->id,
            'mime_type' => $document->mime_type,
            'characters' => mb_strlen($extractedText),
        ]);

        $chunks = $this->chunker->chunk($extractedText);

        // The extractor already rejects empty text, so zero chunks
        // from non-empty text should not happen — but a document
        // must never be marked ready with nothing retrievable.
        if (count($chunks) === 0) {
            throw new \RuntimeException(
                "Text chunking produced no chunks for document {$document->id}."
            );
        }

        // Day 21 — accumulate embedding usage as chunks are
        // embedded, so one 'embedding' row can be recorded for
        // the whole document afterwards. A row is either fully
        // provider-reported (every chunk reported counts) or
        // fully estimated from the total chunk text — never a
        // mix of the two, because is_estimated is a per-row
        // flag. Retrieval embeds (a question per ask) are NOT
        // recorded here; they belong to the chat row's estimate.
        $reportedInputTokens = 0;
        $allChunksReported = true;
        $totalChunkChars = 0;

        DB::transaction(function () use ($document, $chunks, $structure, &$reportedInputTokens, &$allChunksReported, &$totalChunkChars) {
            // Idempotent under job retries: a retry after a partial
            // insert must not hit the unique (document_id,
            // chunk_index) constraint or duplicate rows, so the
            // previous chunks are removed before the new ones are
            // written — in the same transaction as the ready move.
            $document->chunks()->delete();

            // Day 48 — batched provider calls for the whole
            // document. embed() per chunk meant one HTTP call per
            // chunk for OpenAI/Ollama (23 calls for a 23-chunk
            // document, measured); embedMany sends many chunk texts
            // in a single request. The batch is capped at 100:
            // OpenAI's /embeddings endpoint rejects more than
            // 2,048 inputs per request, and a small batch stays
            // inside the 30 s embed timeout for a large document
            // (a 2 MB text is ~2,500 chunks — one giant call
            // would risk both limits). The mock is local, so its
            // cost is unchanged — the win is entirely on real
            // providers.
            $texts = [];

            foreach ($chunks as $index => $chunk) {
                $texts[$index] = $chunk['content'];
            }

            $vectors = [];

            foreach (array_chunk($texts, self::EMBED_BATCH_SIZE, true) as $batch) {
                foreach ($this->embeddings->embedMany($batch) as $index => $vector) {
                    $vectors[$index] = $vector;
                }

                // Day 21 — each batched call reports usage for its
                // own request (or nothing, for the mock); sum the
                // batches, and any batch that reports nothing makes
                // the whole row estimated.
                $batchUsage = $this->embeddings->lastUsage();

                if ($batchUsage !== null) {
                    $reportedInputTokens += $batchUsage->inputTokens;
                } else {
                    $allChunksReported = false;
                }
            }

            if (count($vectors) !== count($chunks)) {
                throw new \RuntimeException(
                    'Embedding returned '.count($vectors).' vectors for '.count($chunks)." chunks of document {$document->id}."
                );
            }

            foreach ($chunks as $index => $chunk) {
                // Day 35 — page/section for this chunk, from its
                // char offset into the extracted text. Keys are
                // stored only when the source actually has them:
                // a txt file has neither, a one-page PDF has no
                // page, a chunk before the first heading has no
                // section. Nothing is ever guessed.
                $metadata = [
                    'char_start' => $chunk['char_start'],
                    'char_end' => $chunk['char_end'],
                    'length' => $chunk['length'],
                    'word_count' => $chunk['word_count'],
                ];

                $page = $this->pageForOffset($structure['pages'], $chunk['char_start']);

                if ($page !== null) {
                    $metadata['page'] = $page;
                }

                $section = $this->sectionForOffset($structure['sections'], $chunk['char_start']);

                if ($section !== null) {
                    $metadata['section'] = $section;
                }

                // Day 14: embed every chunk. The mock cannot fail
                // on normal text, so a missing/empty vector here
                // means a real bug — throw so the job marks the
                // document failed instead of ready with unembedded
                // chunks. The model + dimensions are recorded on
                // the chunk's metadata so a later model change is
                // detectable and old vectors are never silently
                // mixed with new ones.
                $vector = $vectors[$index] ?? [];

                if ($vector === [] || count($vector) !== $this->embeddings->dimensions()) {
                    throw new \RuntimeException(
                        "Embedding chunk {$index} of document {$document->id} returned an invalid vector."
                    );
                }

                // Day 48 — one write per chunk: the embedding is
                // computed before the insert (above), so the row
                // is created complete. The old code created the
                // row, embedded, then updated it — 930 writes for
                // a 465-chunk document, measured.
                $metadata['embedding_model'] = $this->embeddings->model();
                $metadata['embedding_dimensions'] = $this->embeddings->dimensions();

                $document->chunks()->create([
                    'chunk_index' => $index,
                    'content' => $chunk['content'],
                    'metadata' => $metadata,
                    'embedding' => $vector,
                ]);

                $totalChunkChars += mb_strlen($chunk['content']);
            }

            $document->markReady();
        });

        // Day 21 — one 'embedding' row for the processed
        // document, recorded only after it reached `ready`. A
        // usage-recording failure must not fail the job (the
        // document is already processed and ready) — log it and
        // move on.
        try {
            $this->usage->record(
                $document->organization,
                $document->user,
                $this->provider->name(),
                $this->embeddings->model(),
                'embedding',
                $allChunksReported
                    ? new TokenUsage($reportedInputTokens, 0)
                    : null,
                $totalChunkChars,
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to record embedding usage for document.', [
                'document_id' => $document->id,
                'error' => $e->getMessage(),
            ]);
        }

        Log::info('Chunked document.', [
            'document_id' => $document->id,
            'chunks' => count($chunks),
            'chunk_size' => $this->chunker->chunkSize(),
            'chunk_overlap' => $this->chunker->chunkOverlap(),
            'embedding_model' => $this->embeddings->model(),
            'embedding_dimensions' => $this->embeddings->dimensions(),
        ]);
    }

    /**
     * Day 35 — the page a chunk starting at $charOffset belongs
     * to. $pageStarts are the char offsets where each page
     * begins (page 1 starts at 0); the page is how many starts
     * are at or before the offset. A single-page document has
     * nothing to disambiguate, so it reports no page at all —
     * never a "p. 1" that adds nothing.
     */
    protected function pageForOffset(array $pageStarts, int $charOffset): ?int
    {
        if (count($pageStarts) <= 1) {
            return null;
        }

        $page = 0;

        foreach ($pageStarts as $start) {
            if ($start <= $charOffset) {
                $page++;
            } else {
                break;
            }
        }

        return $page > 0 ? $page : null;
    }

    /**
     * Day 35 — the Markdown heading covering a chunk starting
     * at $charOffset: the last heading whose text starts at or
     * before the offset. A chunk before the first heading has
     * no section.
     */
    protected function sectionForOffset(array $sections, int $charOffset): ?string
    {
        $section = null;

        foreach ($sections as $entry) {
            if ($entry['offset'] <= $charOffset) {
                $section = $entry['heading'];
            } else {
                break;
            }
        }

        return $section;
    }

    /**
     * The stored file must exist, be non-empty, and be readable.
     * Anything else is a hard failure: the job marks the document
     * failed with this message.
     */
    protected function verifyStoredFile(Document $document): void
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($document->storage_path)) {
            throw new \RuntimeException(
                "Stored file not found for document {$document->id}: {$document->storage_path}"
            );
        }

        if ($disk->size($document->storage_path) === 0) {
            throw new \RuntimeException(
                "Stored file is empty for document {$document->id}: {$document->storage_path}"
            );
        }

        $stream = $disk->readStream($document->storage_path);

        if ($stream === false) {
            throw new \RuntimeException(
                "Stored file is not readable for document {$document->id}: {$document->storage_path}"
            );
        }

        fclose($stream);
    }
}
