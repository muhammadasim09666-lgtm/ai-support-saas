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

        $extractedText = $this->extractor->extract($document);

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

        DB::transaction(function () use ($document, $chunks, &$reportedInputTokens, &$allChunksReported, &$totalChunkChars) {
            // Idempotent under job retries: a retry after a partial
            // insert must not hit the unique (document_id,
            // chunk_index) constraint or duplicate rows, so the
            // previous chunks are removed before the new ones are
            // written — in the same transaction as the ready move.
            $document->chunks()->delete();

            foreach ($chunks as $index => $chunk) {
                $stored = $document->chunks()->create([
                    'chunk_index' => $index,
                    'content' => $chunk['content'],
                    'metadata' => [
                        'char_start' => $chunk['char_start'],
                        'char_end' => $chunk['char_end'],
                        'length' => $chunk['length'],
                        'word_count' => $chunk['word_count'],
                    ],
                ]);

                // Day 14: embed every chunk. The mock cannot fail
                // on normal text, so a missing/empty vector here
                // means a real bug — throw so the job marks the
                // document failed instead of ready with unembedded
                // chunks. The model + dimensions are recorded on
                // the chunk's metadata so a later model change is
                // detectable and old vectors are never silently
                // mixed with new ones.
                $vector = $this->embeddings->embed($stored->content);

                // Day 21 — capture this chunk's reported usage
                // right after the call; the next embed overwrites
                // the slot. Null means the provider reported
                // nothing for this chunk (the mock always does).
                $chunkUsage = $this->embeddings->lastUsage();

                if ($chunkUsage !== null) {
                    $reportedInputTokens += $chunkUsage->inputTokens;
                } else {
                    $allChunksReported = false;
                }

                $totalChunkChars += mb_strlen($chunk['content']);

                if ($vector === [] || count($vector) !== $this->embeddings->dimensions()) {
                    throw new \RuntimeException(
                        "Embedding chunk {$index} of document {$document->id} returned an invalid vector."
                    );
                }

                $stored->update([
                    'embedding' => $vector,
                    'metadata' => array_merge($stored->metadata, [
                        'embedding_model' => $this->embeddings->model(),
                        'embedding_dimensions' => $this->embeddings->dimensions(),
                    ]),
                ]);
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
