<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\OpenAiAiProvider;
use App\Services\AiUsageService;
use App\Services\DocumentChunker;
use App\Services\DocumentProcessingService;
use App\Services\DocumentTextExtractor;
use App\Services\Embeddings\AiProviderEmbeddingAdapter;
use App\Services\Embeddings\MockEmbeddingProvider;
use App\Services\OrganizationContext;
use App\Services\RetrievalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Day 48 — performance review: measure first, fix only what the
 * numbers prove is a problem.
 *
 * What this file pins (all thresholds are generous — these are
 * regression guards against order-of-magnitude regressions, not
 * benchmarks):
 * - every main page loads with a bounded, flat query count (no
 *   N+1: the count must not grow with the number of rows listed);
 * - retrieval stays fast with a 2,500-chunk corpus (one 2 MB
 *   document's worth of chunks);
 * - processing a large document embeds once per document through
 *   the provider (embedMany), not once per chunk, and writes each
 *   chunk exactly once.
 *
 * Timings and memory are printed (fwrite to STDERR) when the
 * suite runs with --verbose so the numbers land in
 * docs/performance.md; the assertions themselves only pin counts
 * and correctness, which are stable across machines.
 */
class PerformanceReviewTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrg(User $user, string $name = 'Acme'): Organization
    {
        return OrganizationContext::createFor($user, $name, 'owner');
    }

    /** Count the SQL queries a callback runs. */
    private function countQueries(callable $callback): int
    {
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });

        $callback();

        return $count;
    }

    /** Print a measurement line (visible with --verbose). */
    private function measure(string $label, string $detail): void
    {
        fwrite(STDERR, "\n[perf] {$label}: {$detail}");
    }

    public function test_dashboard_query_count_is_bounded(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        Document::factory()->count(10)->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'status' => 'ready',
        ]);
        Conversation::factory()->count(10)->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);
        AiUsage::factory()->count(20)->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);

        $start = microtime(true);
        $queries = $this->countQueries(
            fn () => $this->actingAs($user)->get(route('dashboard'))->assertOk()
        );
        $seconds = microtime(true) - $start;

        $this->measure('dashboard', "{$queries} queries in ".number_format($seconds, 3).'s with 10 docs, 10 conversations, 20 usage rows');
        $this->assertLessThanOrEqual(15, $queries, 'Dashboard query count grew — check for N+1 or redundant aggregates.');
    }

    public function test_documents_index_does_not_n_plus_one(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $docs = Document::factory()->count(25)->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'status' => 'ready',
        ]);

        foreach ($docs as $doc) {
            DocumentChunk::factory()->count(3)->sequence(
                fn ($sequence) => ['chunk_index' => $sequence->index]
            )->create(['document_id' => $doc->id]);
        }

        $queries = $this->countQueries(
            fn () => $this->actingAs($user)->get(route('documents'))->assertOk()
        );

        $this->measure('documents index', "{$queries} queries for 25 documents with 3 chunks each (page 1 of 3)");
        // withCount('chunks') + with('user') keep this flat; an N+1
        // would be 25+ queries.
        $this->assertLessThanOrEqual(8, $queries);
    }

    public function test_conversations_index_and_show_query_counts_are_bounded(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        $conversations = Conversation::factory()->count(10)->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);

        foreach ($conversations as $conversation) {
            Message::factory()->count(5)->create([
                'conversation_id' => $conversation->id,
            ]);
        }

        $indexQueries = $this->countQueries(
            fn () => $this->actingAs($user)->get(route('conversations'))->assertOk()
        );
        $this->measure('conversations index', "{$indexQueries} queries for 10 conversations with 5 messages each");
        $this->assertLessThanOrEqual(8, $indexQueries);

        $showQueries = $this->countQueries(
            fn () => $this->actingAs($user)->get(route('conversations.show', $conversations->first()))->assertOk()
        );
        $this->measure('conversations show', "{$showQueries} queries for a thread with 5 messages");
        // 9 measured: route binding + org resolution (x3, one per
        // layer: middleware, shared props, policy) + 2 membership
        // exists checks + message count + messages. All flat —
        // none of them grows with the thread size.
        $this->assertLessThanOrEqual(10, $showQueries);
    }

    public function test_usage_dashboard_query_count_is_bounded(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        AiUsage::factory()->count(60)->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'created_at' => now()->subDays(rand(0, 29)),
        ]);

        $queries = $this->countQueries(
            fn () => $this->actingAs($user)->get(route('usage'))->assertOk()
        );

        $this->measure('usage dashboard', "{$queries} queries for 60 usage rows over 30 days");
        $this->assertLessThanOrEqual(15, $queries);
    }

    public function test_retrieval_scales_to_2500_chunks(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user);
        $mock = new MockEmbeddingProvider;

        // 5 ready documents x 500 chunks = 2,500 chunks, the
        // chunk count of one 2 MB document (1,000/200 window).
        $vectors = [
            $mock->embed('refund policy thirty days'),
            $mock->embed('shipping delivery tracking'),
            $mock->embed('warranty coverage repair'),
            // Unique to the zebra chunk below: no other chunk gets
            // this vector, so the query must rank it first.
            $mock->embed('zebra zebra zebra refund policy'),
        ];

        $rows = [];
        $now = now()->toDateTimeString();

        for ($d = 0; $d < 5; $d++) {
            $doc = Document::factory()->create([
                'organization_id' => $org->id,
                'user_id' => $user->id,
                'status' => 'ready',
            ]);

            for ($i = 0; $i < 500; $i++) {
                $isZebra = $i === 0 && $d === 3;

                $rows[] = [
                    'document_id' => $doc->id,
                    'chunk_index' => $i,
                    'content' => $isZebra
                        ? str_repeat('zebra refund policy ', 50)
                        : 'filler text about the product '.str_repeat('word ', 100),
                    'metadata' => json_encode(['char_start' => $i * 800, 'char_end' => ($i + 1) * 800, 'length' => 800, 'word_count' => 120]),
                    'embedding' => json_encode($vectors[$isZebra ? 3 : $i % 3]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('document_chunks')->insert($rows);

        // The seed rows are freed before measuring: the earlier
        // version measured peak-minus-before, which charged the
        // bulk insert's own allocations to retrieval.
        unset($rows);

        $service = app(RetrievalService::class);

        // Warm-up: first call pays container resolution.
        $service->retrieve($org, 'zebra refund policy');

        $start = microtime(true);
        $before = memory_get_usage();
        $results = $service->retrieve($org, 'zebra refund policy');
        $seconds = microtime(true) - $start;
        $delta = memory_get_usage() - $before;

        $this->measure(
            'retrieval (2,500 chunks)',
            number_format($seconds, 3).'s, memory +'.number_format($delta / 1024 / 1024, 1).' MB, top score '.number_format($results[0]->score, 3)
        );

        $this->assertCount(5, $results);
        $this->assertStringContainsString('zebra', $results[0]->chunk->content);
        $this->assertLessThan(5.0, $seconds, 'Retrieval over 2,500 chunks took too long.');
    }

    public function test_large_document_processing_writes_each_chunk_once(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        // ~400 KB of text -> ~500 chunks at the 1,000/200 window.
        $paragraph = 'Refund policy. We refund within thirty days of purchase. Shipping takes three to five business days. Warranty covers manufacturing defects for one year. ';
        $content = str_repeat($paragraph, 2400); // ~400 KB
        Storage::disk('local')->put('documents/1/large.txt', $content);

        $document = Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'storage_path' => 'documents/1/large.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => mb_strlen($content),
            'status' => 'pending',
        ]);

        $writes = 0;
        DB::listen(function ($query) use (&$writes) {
            if (str_starts_with(strtolower($query->sql), 'insert into "document_chunks"')
                || str_starts_with(strtolower($query->sql), 'update "document_chunks"')) {
                $writes++;
            }
        });

        $start = microtime(true);
        // The job marks pending -> processing before calling the
        // service; mirror that here.
        $document->markProcessing();
        app(DocumentProcessingService::class)->process($document->fresh());
        $seconds = microtime(true) - $start;

        $document->refresh();
        $chunkCount = $document->chunks()->count();

        $this->measure(
            'large document (400 KB)',
            "{$chunkCount} chunks in ".number_format($seconds, 3)."s with {$writes} chunk writes"
        );

        $this->assertSame('ready', $document->status);
        $this->assertGreaterThan(400, $chunkCount);
        // One write per chunk (the insert); a second update per
        // chunk means the embedding is stored after the insert
        // instead of with it.
        $this->assertLessThanOrEqual($chunkCount + 5, $writes);
    }

    public function test_embedding_provider_is_called_once_per_document(): void
    {
        [$document, $calls] = $this->processWithFakeOpenAi(
            str_repeat('Refund policy. We refund within thirty days. ', 400) // ~18 KB -> ~23 chunks
        );

        $document->refresh();
        $chunkCount = $document->chunks()->count();

        $this->measure('openai embed calls', "{$calls} POST /embeddings for {$chunkCount} chunks");
        $this->assertSame('ready', $document->status);
        $this->assertGreaterThan(10, $chunkCount);
        $this->assertSame(1, $calls, 'Embedding used one HTTP call per chunk instead of one batched call per document.');
    }

    public function test_embedding_batches_at_100_inputs_per_call(): void
    {
        // ~110 KB -> ~135 chunks: one giant embedMany would exceed
        // nothing at this size, but OpenAI rejects >2,048 inputs,
        // so batches of 100 keep a 2 MB document safe too.
        [$document, $calls] = $this->processWithFakeOpenAi(
            str_repeat('Refund policy. We refund within thirty days. ', 2400)
        );

        $document->refresh();
        $chunkCount = $document->chunks()->count();

        $this->measure('openai embed batches', "{$calls} POST /embeddings for {$chunkCount} chunks");
        $this->assertSame('ready', $document->status);
        $this->assertGreaterThan(100, $chunkCount);
        $this->assertSame(2, $calls, 'Expected ceil(chunks / 100) batched calls.');
    }

    /**
     * Process $content through the real pipeline with a faked
     * OpenAI provider. Returns the document and the number of
     * POST /embeddings calls the provider received. The fake
     * returns one vector per input, in order, so batch sizes are
     * observable from the call count.
     *
     * @return array{Document, int}
     */
    private function processWithFakeOpenAi(string $content): array
    {
        Storage::fake('local');

        $calls = 0;
        Http::fake([
            'https://api.openai.com/v1/embeddings' => function ($request) use (&$calls) {
                $calls++;
                $inputs = $request['input'];
                $vectors = array_map(
                    fn ($i) => array_fill(0, 1536, 0.01 * ($i + 1)),
                    array_keys($inputs)
                );

                return Http::response([
                    'data' => array_map(
                        fn ($i, $v) => ['embedding' => $v, 'index' => $i],
                        array_keys($vectors),
                        $vectors
                    ),
                    'usage' => ['total_tokens' => count($inputs) * 10],
                ], 200);
            },
        ]);

        $user = User::factory()->create();
        $org = $this->makeOrg($user);

        Storage::disk('local')->put('documents/1/medium.txt', $content);

        $document = Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'storage_path' => 'documents/1/medium.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => mb_strlen($content),
            'status' => 'pending',
        ]);

        $service = new DocumentProcessingService(
            app(DocumentTextExtractor::class),
            app(DocumentChunker::class),
            new AiProviderEmbeddingAdapter(new OpenAiAiProvider('test-key')),
            new OpenAiAiProvider('test-key'),
            app(AiUsageService::class),
        );

        $document->markProcessing();
        $service->process($document->fresh());

        return [$document, $calls];
    }
}
