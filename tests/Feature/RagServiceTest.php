<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Organization;
use App\Services\Embeddings\EmbeddingProvider;
use App\Services\RagService;
use App\Services\RetrievalService;
use App\Services\RetrievedChunk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Day 16 — RAG service: grounded answers from retrieved chunks.
 *
 * NOTE: these tests run against the Day 14 mock embedding
 * provider and the Day 16 mock chat client, so "answering" here
 * means quoting the top retrieved chunk verbatim — not reasoning.
 * The mock answers extractively by quoting; a real LLM (Day 17)
 * changes answer quality without changing this service.
 *
 * The "irrelevant question" words (quantum, entanglement, zebra,
 * photosynthesis) were checked against the seeded chunk words:
 * their crc32 buckets do not collide with any chunk word bucket,
 * so every seeded chunk scores exactly 0 against them.
 */
class RagServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): RagService
    {
        return app(RagService::class);
    }

    private function embed(string $text): array
    {
        return app(EmbeddingProvider::class)->embed($text);
    }

    private function makeDocument(Organization $org, string $title, string $status = 'ready'): Document
    {
        return Document::factory()->create([
            'organization_id' => $org->id,
            'title' => $title,
            'status' => $status,
        ]);
    }

    /**
     * @param  array|null|false  $embedding  array = use as-is, null = store null (unembedded), false = embed the content
     */
    private function makeChunk(Document $document, int $index, string $content, array|false|null $embedding = false): DocumentChunk
    {
        return DocumentChunk::factory()->create([
            'document_id' => $document->id,
            'chunk_index' => $index,
            'content' => $content,
            'embedding' => $embedding === false ? $this->embed($content) : $embedding,
            'metadata' => ['embedding_model' => 'mock-bow-384', 'embedding_dimensions' => 384],
        ]);
    }

    /**
     * Org A: a refund doc and a password doc (both ready).
     * Org B: a ready refund doc with the strongest possible
     * refund signal — it must never appear in Org A answers.
     *
     * @return array{orgA: Organization, orgB: Organization, refundChunks: array<DocumentChunk>}
     */
    private function seedWorld(): array
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        $refundDoc = $this->makeDocument($orgA, 'Refund policy');
        $refundChunks = [
            $this->makeChunk($refundDoc, 0, 'refund refund refund money back purchase return'),
            $this->makeChunk($refundDoc, 1, 'refund refund policy thirty days purchase receipt'),
        ];

        $passwordDoc = $this->makeDocument($orgA, 'Password help');
        $this->makeChunk($passwordDoc, 0, 'password reset login');
        $this->makeChunk($passwordDoc, 1, 'password change security');

        $orgBDoc = $this->makeDocument($orgB, 'Org B refunds');
        $this->makeChunk($orgBDoc, 0, 'refund refund refund refund refund refund');

        return ['orgA' => $orgA, 'orgB' => $orgB, 'refundChunks' => $refundChunks];
    }

    public function test_answer_quotes_top_chunk_and_lists_correct_sources(): void
    {
        $world = $this->seedWorld();

        $result = $this->service()->answer($world['orgA'], 'how do I get a refund');

        $this->assertTrue($result->answeredFromContext);
        $this->assertNotEmpty($result->sources);
        $this->assertSame(count($result->sources), $result->chunksUsed);

        // The mock quotes the top-ranked chunk verbatim.
        $topChunk = DocumentChunk::findOrFail($result->sources[0]->chunkId);
        $this->assertStringContainsString($topChunk->content, $result->answer);

        // Sources are the refund chunks of Org A, in score order.
        $this->assertSame('Refund policy', $result->sources[0]->documentTitle);
        $this->assertContains($result->sources[0]->chunkIndex, [0, 1]);
        $this->assertSame($world['refundChunks'][$result->sources[0]->chunkIndex]->id, $result->sources[0]->chunkId);

        foreach ($result->sources as $source) {
            $this->assertGreaterThan(0, $source->score);
            $this->assertSame($world['orgA']->id, Document::findOrFail($source->documentId)->organization_id);
        }
    }

    public function test_answer_with_no_matching_chunks_returns_dont_know_with_no_sources(): void
    {
        $world = $this->seedWorld();

        $result = $this->service()->answer($world['orgA'], 'quantum entanglement zebra photosynthesis');

        $this->assertSame(RagService::DONT_KNOW, $result->answer);
        $this->assertSame([], $result->sources);
        $this->assertSame(0, $result->chunksUsed);
        $this->assertFalse($result->answeredFromContext);
    }

    public function test_answer_for_org_with_no_documents_returns_dont_know(): void
    {
        $org = Organization::factory()->create();

        $result = $this->service()->answer($org, 'how do I get a refund');

        $this->assertSame(RagService::DONT_KNOW, $result->answer);
        $this->assertSame([], $result->sources);
        $this->assertFalse($result->answeredFromContext);
    }

    public function test_every_citation_in_the_answer_maps_to_a_returned_source(): void
    {
        $world = $this->seedWorld();

        $result = $this->service()->answer($world['orgA'], 'how do I get a refund');

        preg_match_all('/\[(\d+)\]/', $result->answer, $matches);
        $citations = array_map('intval', $matches[1]);

        // The mock cites at least the top chunk.
        $this->assertNotEmpty($citations);

        foreach ($citations as $number) {
            $this->assertGreaterThanOrEqual(1, $number);
            $this->assertLessThanOrEqual(count($result->sources), $number);

            // The cited source's chunk content is quoted verbatim.
            $source = $result->sources[$number - 1];
            $chunk = DocumentChunk::findOrFail($source->chunkId);
            $this->assertStringContainsString($chunk->content, $result->answer);
        }
    }

    public function test_answer_never_contains_other_org_chunks(): void
    {
        $world = $this->seedWorld();

        $result = $this->service()->answer($world['orgA'], 'how do I get a refund');

        foreach ($result->sources as $source) {
            $this->assertNotSame('Org B refunds', $source->documentTitle);
        }

        // Org B's chunk content (six refunds) must not be quoted.
        $this->assertStringNotContainsString('refund refund refund refund refund refund', $result->answer);
    }

    public function test_same_question_twice_is_deterministic(): void
    {
        $world = $this->seedWorld();

        $first = $this->service()->answer($world['orgA'], 'how do I get a refund');
        $second = $this->service()->answer($world['orgA'], 'how do I get a refund');

        $this->assertSame($first->answer, $second->answer);
        $this->assertSame(
            array_map(fn ($source) => [$source->chunkId, $source->score], $first->sources),
            array_map(fn ($source) => [$source->chunkId, $source->score], $second->sources),
        );
    }

    public function test_empty_question_throws(): void
    {
        $world = $this->seedWorld();

        $this->expectException(\InvalidArgumentException::class);

        $this->service()->answer($world['orgA'], '   ');
    }

    public function test_build_context_includes_every_chunk_with_source_headers(): void
    {
        $world = $this->seedWorld();

        $chunks = $this->service()->retrieve($world['orgA'], 'how do I get a refund');
        $context = $this->service()->buildContext($chunks);

        // Only the two refund chunks have score > 0, but
        // buildContext itself formats whatever it is given —
        // all four retrieved chunks, headers included.
        $this->assertStringContainsString('[1] Refund policy (chunk #', $context);
        $this->assertStringContainsString('refund refund refund money back purchase return', $context);
        $this->assertStringContainsString('refund refund policy thirty days purchase receipt', $context);
        $this->assertStringContainsString('[4] Password help (chunk #', $context);
        $this->assertStringNotContainsString('Note:', $context);
    }

    public function test_build_context_cap_drops_whole_chunks_and_notes_the_count(): void
    {
        // Deterministic by construction: four 60-char chunks in a
        // 3-char-titled doc. Each block is 91 chars, so a 150-char
        // cap fits exactly one; the other three are dropped whole.
        $doc = new Document(['title' => 'Doc']);
        $chunks = [
            new RetrievedChunk(new DocumentChunk(['chunk_index' => 0, 'content' => str_repeat('a', 60)]), $doc, 0.90),
            new RetrievedChunk(new DocumentChunk(['chunk_index' => 1, 'content' => str_repeat('b', 60)]), $doc, 0.80),
            new RetrievedChunk(new DocumentChunk(['chunk_index' => 2, 'content' => str_repeat('c', 60)]), $doc, 0.70),
            new RetrievedChunk(new DocumentChunk(['chunk_index' => 3, 'content' => str_repeat('d', 60)]), $doc, 0.60),
        ];

        config()->set('ai.rag.max_context_chars', 150);

        $context = $this->service()->buildContext($chunks);

        // First block fits whole; the rest are dropped whole —
        // not even partially: no 'b', 'c', or 'd' content appears.
        $this->assertStringContainsString('[1] Doc (chunk #0, score 0.90)', $context);
        $this->assertStringContainsString(str_repeat('a', 60), $context);
        $this->assertStringNotContainsString(str_repeat('b', 60), $context);
        $this->assertStringNotContainsString(str_repeat('c', 60), $context);
        $this->assertStringNotContainsString(str_repeat('d', 60), $context);

        // ... and the drop is noted, with the right count.
        $this->assertStringContainsString('Note: 3 more retrieved source(s) omitted', $context);
    }

    public function test_answer_with_tiny_context_cap_still_uses_the_first_chunk(): void
    {
        $world = $this->seedWorld();

        // Cap smaller than a single block: at least the first
        // chunk is always included, so the answer still grounds.
        config()->set('ai.rag.max_context_chars', 10);

        $result = $this->service()->answer($world['orgA'], 'how do I get a refund');

        $this->assertTrue($result->answeredFromContext);
        $this->assertSame(1, $result->chunksUsed);
        $this->assertSame('Refund policy', $result->sources[0]->documentTitle);
    }

    public function test_generate_answer_with_no_sources_returns_dont_know_without_calling_the_client(): void
    {
        $answer = $this->service()->generateAnswer('any question', 'some context', []);

        $this->assertSame(RagService::DONT_KNOW, $answer);
    }

    public function test_retrieve_delegates_to_retrieval_service(): void
    {
        $world = $this->seedWorld();

        $viaRag = $this->service()->retrieve($world['orgA'], 'how do I get a refund');
        $direct = app(RetrievalService::class)->retrieve($world['orgA'], 'how do I get a refund');

        $this->assertSame(
            array_map(fn ($r) => $r->chunk->id, $direct),
            array_map(fn ($r) => $r->chunk->id, $viaRag),
        );
    }
}
