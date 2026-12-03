<?php

namespace App\Services\Ai;

use App\Services\Embeddings\MockEmbeddingProvider;

/**
 * Day 17 — the mock AiProvider: the Day 14 mock embeddings and
 * the Day 16 mock chat client behind the unified interface.
 *
 * Deterministic, zero-cost, no external calls — the default
 * provider while building. It delegates to the existing mocks,
 * so their behaviour is unchanged: embeddings are hashed
 * bag-of-words (NOT semantic search), chat is extractive
 * quoting of the retrieved context (it does not reason or
 * understand).
 *
 * generateStructured() is a stand-in, not real structured
 * generation: it asks the mock chat client for its extractive
 * answer and fills the requested schema from it. Properties
 * named 'answer', 'text', 'response' or 'summary' get that
 * answer; every other string property gets '' and numbers,
 * booleans and arrays get 0 / false / [] — explicit defaults,
 * never invented content. A real provider (Ollama, OpenAI)
 * returns genuinely structured output instead.
 */
class MockAiProvider implements AiProvider
{
    protected MockEmbeddingProvider $embeddings;

    protected MockChatClient $chat;

    public function __construct(
        string $model = 'mock-bow-384',
        int $dimensions = 384,
    ) {
        $this->embeddings = new MockEmbeddingProvider($model, $dimensions);
        $this->chat = new MockChatClient;
    }

    public function name(): string
    {
        return 'mock';
    }

    public function chat(string $systemPrompt, string $userPrompt): string
    {
        return $this->chat->complete($systemPrompt, $userPrompt);
    }

    /**
     * Day 20 — stream the mock's extractive answer in
     * deterministic word-sized chunks (see
     * MockChatClient::completeStream). Concatenation equals
     * chat()'s output exactly.
     *
     * @return iterable<string>
     */
    public function chatStream(string $systemPrompt, string $userPrompt): iterable
    {
        return $this->chat->completeStream($systemPrompt, $userPrompt);
    }

    public function generateStructured(string $systemPrompt, string $userPrompt, array $schema): array
    {
        $answer = $this->chat->complete($systemPrompt, $userPrompt);

        return $this->fillSchema($schema, $answer);
    }

    public function embed(string $text): array
    {
        return $this->embeddings->embed($text);
    }

    public function embedMany(array $texts): array
    {
        return $this->embeddings->embedMany($texts);
    }

    public function embeddingModel(): string
    {
        return $this->embeddings->model();
    }

    public function embeddingDimensions(): int
    {
        return $this->embeddings->dimensions();
    }

    public function chatModel(): string
    {
        return 'mock';
    }

    /**
     * The mock reports no token counts — it has no API and no
     * real tokens. AiUsageService estimates instead (Day 21).
     */
    public function lastUsage(): ?TokenUsage
    {
        return null;
    }

    /** Same as lastUsage(): the mock reports no embedding counts either. */
    public function lastEmbeddingUsage(): ?TokenUsage
    {
        return null;
    }

    /**
     * Fill a JSON-schema-shaped schema with deterministic
     * stand-in values. Nested objects recurse. Only an
     * 'answer'-like string property receives the mock's
     * extractive answer; everything else gets its type's
     * explicit empty default.
     */
    protected function fillSchema(array $schema, string $answer): array
    {
        $properties = $schema['properties'] ?? null;

        if (! is_array($properties)) {
            return [];
        }

        $filled = [];

        foreach ($properties as $name => $definition) {
            $filled[$name] = $this->fillProperty($name, $definition, $answer);
        }

        return $filled;
    }

    protected function fillProperty(string $name, mixed $definition, string $answer): mixed
    {
        if (! is_array($definition)) {
            return null;
        }

        $type = $definition['type'] ?? null;

        return match ($type) {
            'object' => $this->fillSchema($definition, $answer),
            'array' => [],
            'string' => in_array($name, ['answer', 'text', 'response', 'summary'], true)
                ? $answer
                : '',
            'integer', 'number' => 0,
            'boolean' => false,
            default => null,
        };
    }
}
