<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\RetrievalService;
use Illuminate\Console\Command;

/**
 * Day 15 — see retrieval by hand: print the top chunks for a
 * question, with scores. Read-only; it embeds the query and
 * scores stored chunks, it never calls an LLM (Day 16 owns
 * answers).
 */
class RetrieveChunks extends Command
{
    protected $signature = 'rag:retrieve
        {organization : Organization id or slug}
        {query : The question to retrieve chunks for}
        {--top-k= : Maximum chunks to return (defaults to config ai.retrieval.top_k)}';

    protected $description = 'Retrieve the most relevant document chunks for a question.';

    public function handle(RetrievalService $retrieval): int
    {
        $identifier = $this->argument('organization');

        $organization = is_numeric($identifier)
            ? Organization::find($identifier)
            : Organization::where('slug', $identifier)->first();

        if ($organization === null) {
            $this->error("Organization not found: {$identifier}");

            return self::FAILURE;
        }

        $topK = $this->option('top-k') !== null
            ? (int) $this->option('top-k')
            : null;

        $results = $retrieval->retrieve($organization, $this->argument('query'), $topK);

        if ($results === []) {
            $this->info('No relevant chunks found.');

            return self::SUCCESS;
        }

        foreach ($results as $index => $result) {
            $this->line(sprintf(
                '%d. [%.4f] %s (chunk #%d)',
                $index + 1,
                $result->score,
                $result->document->title,
                $result->chunk->chunk_index,
            ));
            $this->line('   '.mb_substr($result->chunk->content, 0, 200));
        }

        return self::SUCCESS;
    }
}
