<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;

/**
 * Day 17 — Ollama provider (local, $0).
 *
 * Talks to a local Ollama server over HTTP (default
 * http://127.0.0.1:11434 — see config/ai.php 'ollama'). Chat
 * via POST /api/chat, embeddings via POST /api/embed, both with
 * stream disabled so the whole reply comes back in one JSON
 * body. Structured generation uses Ollama's JSON mode
 * ('format' => 'json') plus a prompt that carries the schema.
 *
 * nomic-embed-text returns 768-dimensional vectors. If the
 * server returns a vector of any other length, that is a
 * provider failure — a mismatched model must never silently
 * store wrong-sized embeddings (retrieval skips them, and the
 * document would silently stop matching).
 *
 * Every failure — server down, non-2xx status, malformed JSON,
 * missing fields — becomes an AiProviderException naming
 * Ollama and the cause, with a hint to check the server is
 * running. Nothing here retries: retries and fallback live in
 * FallbackAiProvider, not in each provider.
 */
class OllamaAiProvider implements AiProvider
{
    /**
     * Day 21 — usage reported by the most recent call, or null
     * when the server reported none. Reset at the start of
     * every call so a failure never leaves stale counts behind.
     */
    protected ?TokenUsage $lastUsage = null;

    protected ?TokenUsage $lastEmbeddingUsage = null;

    public function __construct(
        protected string $host,
        protected string $chatModel = 'llama3.1',
        protected string $embeddingModel = 'nomic-embed-text',
        protected int $embeddingDimensions = 768,
        protected int $chatTimeout = 60,
        protected int $embedTimeout = 30,
    ) {
        $this->host = rtrim($host, '/');
    }

    public function name(): string
    {
        return 'ollama';
    }

    public function chat(string $systemPrompt, string $userPrompt): string
    {
        $this->lastUsage = null;

        $data = $this->post('/api/chat', [
            'model' => $this->chatModel,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'stream' => false,
        ], $this->chatTimeout);

        // Day 21 — Ollama reports prompt_eval_count (prompt
        // tokens evaluated) and eval_count (tokens generated);
        // an older response without them reports nothing.
        $this->lastUsage = TokenUsage::fromCounts(
            $data['prompt_eval_count'] ?? null,
            $data['eval_count'] ?? null,
        );

        $content = $data['message']['content'] ?? null;

        if (! is_string($content) || trim($content) === '') {
            throw new AiProviderException(
                "Ollama chat returned no message content (model '{$this->chatModel}')."
            );
        }

        return $content;
    }

    /**
     * Day 20 — stream a chat turn from Ollama.
     *
     * POST /api/chat with stream: true returns NDJSON: one JSON
     * object per line, each carrying message.content for the
     * next piece of the answer, and a final line with
     * done: true. Lines are read incrementally through
     * StreamLineReader, so the caller sees each piece as it
     * arrives instead of waiting for the whole reply. The
     * concatenated chunks equal chat()'s output for the same
     * prompts (modulo the model's own non-determinism — a real
     * LLM does not return byte-identical text across calls).
     *
     * Lazy: no HTTP call happens until the caller starts
     * iterating. Any failure — connection, non-2xx status,
     * malformed JSON line, or a stream with no content at all —
     * throws AiProviderException naming Ollama, with the hint
     * to check the server is running.
     *
     * @return iterable<string>
     */
    public function chatStream(string $systemPrompt, string $userPrompt): iterable
    {
        $this->lastUsage = null;

        $stream = $this->postStream('/api/chat', [
            'model' => $this->chatModel,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'stream' => true,
        ], $this->chatTimeout);

        $sawContent = false;

        foreach (StreamLineReader::lines($stream) as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $data = $this->decodeStreamLine($line, 'chat');

            // The final line carries done: true and no content —
            // Day 21: it also carries the eval counts.
            if (($data['done'] ?? false) === true) {
                $this->lastUsage = TokenUsage::fromCounts(
                    $data['prompt_eval_count'] ?? null,
                    $data['eval_count'] ?? null,
                );

                continue;
            }

            $content = $data['message']['content'] ?? null;

            if (is_string($content) && $content !== '') {
                $sawContent = true;

                yield $content;
            }
        }

        if (! $sawContent) {
            throw new AiProviderException(
                "Ollama chat stream returned no message content (model '{$this->chatModel}')."
            );
        }
    }

    public function generateStructured(string $systemPrompt, string $userPrompt, array $schema): array
    {
        $this->lastUsage = null;

        $prompt = $userPrompt."\n\nRespond with valid JSON matching this JSON Schema:\n".json_encode($schema);

        $data = $this->post('/api/chat', [
            'model' => $this->chatModel,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $prompt],
            ],
            'stream' => false,
            'format' => 'json',
        ], $this->chatTimeout);

        // Day 21 — structured generation is a chat call, so its
        // usage lands in the chat slot.
        $this->lastUsage = TokenUsage::fromCounts(
            $data['prompt_eval_count'] ?? null,
            $data['eval_count'] ?? null,
        );

        $content = $data['message']['content'] ?? null;

        if (! is_string($content) || trim($content) === '') {
            throw new AiProviderException(
                "Ollama structured generation returned no message content (model '{$this->chatModel}')."
            );
        }

        $decoded = $this->decodeJson($content);

        // Day 23 — JSON that parses is not enough: the model
        // must return every property the schema asked for, or
        // the caller reads a missing key. Nested objects are
        // checked the same way, one level at a time.
        $this->assertSchemaProperties($decoded, $schema, 'Ollama structured generation');

        return $decoded;
    }

    public function embed(string $text): array
    {
        return $this->embedMany([$text])[0];
    }

    public function embedMany(array $texts): array
    {
        $this->lastEmbeddingUsage = null;

        $keys = array_keys($texts);
        $values = array_values($texts);

        $data = $this->post('/api/embed', [
            'model' => $this->embeddingModel,
            'input' => $values,
        ], $this->embedTimeout);

        // Day 21 — newer Ollama versions report prompt_eval_count
        // on /api/embed (input tokens only, no output tokens);
        // older ones report nothing.
        $this->lastEmbeddingUsage = TokenUsage::fromCounts(
            $data['prompt_eval_count'] ?? null,
        );

        $embeddings = $data['embeddings'] ?? null;

        if (! is_array($embeddings) || count($embeddings) !== count($values)) {
            throw new AiProviderException(
                'Ollama embed returned '.count($values).' requested vectors but '.
                (is_array($embeddings) ? count($embeddings) : 0).' came back '.
                "(model '{$this->embeddingModel}')."
            );
        }

        foreach ($embeddings as $vector) {
            $this->assertVector($vector);
        }

        // Preserve the caller's keys, as the interface promises.
        return array_combine($keys, $embeddings);
    }

    public function embeddingModel(): string
    {
        return $this->embeddingModel;
    }

    public function embeddingDimensions(): int
    {
        return $this->embeddingDimensions;
    }

    public function chatModel(): string
    {
        return $this->chatModel;
    }

    /** Day 21 — usage from the most recent chat-family call, or null. */
    public function lastUsage(): ?TokenUsage
    {
        return $this->lastUsage;
    }

    /** Day 21 — usage from the most recent embed call, or null. */
    public function lastEmbeddingUsage(): ?TokenUsage
    {
        return $this->lastEmbeddingUsage;
    }

    /**
     * One POST to the Ollama server. Any transport failure,
     * non-2xx status, or non-JSON body becomes an
     * AiProviderException with an actionable message.
     *
     * @return array<string, mixed>
     */
    protected function post(string $path, array $payload, int $timeout): array
    {
        try {
            $response = Http::timeout($timeout)->post($this->host.$path, $payload);
        } catch (\Throwable $e) {
            // Day 23 — a timeout is its own failure type so the
            // caller can answer "took too long" instead of a
            // generic provider failure.
            if (AiProviderTimeoutException::isTimeout($e)) {
                throw new AiProviderTimeoutException(
                    "Ollama request to '{$path}' timed out after {$timeout}s. ".
                    "Is Ollama running at {$this->host}?",
                    0,
                    $e,
                );
            }

            throw new AiProviderException(
                "Ollama request to '{$path}' failed: {$e->getMessage()}. ".
                "Is Ollama running at {$this->host}?",
                0,
                $e,
            );
        }

        if (! $response->successful()) {
            // Day 47 — a 429 is its own failure type so the
            // caller can answer "busy — try again in a moment"
            // instead of a generic provider failure.
            if ($response->status() === 429) {
                throw new AiProviderRateLimitException(
                    "Ollama request to '{$path}' was rate limited (HTTP 429): ".
                    mb_substr($response->body(), 0, 300)
                );
            }

            throw new AiProviderException(
                "Ollama request to '{$path}' failed with HTTP {$response->status()}: ".
                mb_substr($response->body(), 0, 300)
            );
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new AiProviderException(
                "Ollama request to '{$path}' returned a non-JSON response."
            );
        }

        return $data;
    }

    /**
     * One streaming POST to the Ollama server. Returns the raw
     * PSR-7 body stream — the caller reads it line by line
     * (StreamLineReader) instead of buffering the whole reply.
     * Transport failures and non-2xx statuses become
     * AiProviderException before any line is read.
     */
    protected function postStream(string $path, array $payload, int $timeout): StreamInterface
    {
        try {
            $response = Http::timeout($timeout)
                ->withOptions(['stream' => true])
                ->post($this->host.$path, $payload);
        } catch (\Throwable $e) {
            if (AiProviderTimeoutException::isTimeout($e)) {
                throw new AiProviderTimeoutException(
                    "Ollama request to '{$path}' timed out after {$timeout}s. ".
                    "Is Ollama running at {$this->host}?",
                    0,
                    $e,
                );
            }

            throw new AiProviderException(
                "Ollama request to '{$path}' failed: {$e->getMessage()}. ".
                "Is Ollama running at {$this->host}?",
                0,
                $e,
            );
        }

        if (! $response->successful()) {
            // Day 47 — a 429 is its own failure type (see post()).
            if ($response->status() === 429) {
                throw new AiProviderRateLimitException(
                    "Ollama request to '{$path}' was rate limited (HTTP 429): ".
                    mb_substr($response->body(), 0, 300)
                );
            }

            throw new AiProviderException(
                "Ollama request to '{$path}' failed with HTTP {$response->status()}: ".
                mb_substr($response->body(), 0, 300)
            );
        }

        return $response->toPsrResponse()->getBody();
    }

    /**
     * Decode one JSON line of a streamed response, or fail
     * loudly — a malformed line means the stream cannot be
     * trusted to continue.
     *
     * @return array<string, mixed>
     */
    protected function decodeStreamLine(string $line, string $operation): array
    {
        try {
            $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new AiProviderException(
                "Ollama {$operation} stream returned a malformed JSON line: {$e->getMessage()}",
                0,
                $e,
            );
        }

        if (! is_array($decoded)) {
            throw new AiProviderException(
                "Ollama {$operation} stream returned a JSON line that is not an object."
            );
        }

        return $decoded;
    }

    /** Decode a JSON string into an associative array, or fail loudly. */
    protected function decodeJson(string $content): array
    {
        try {
            $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new AiProviderException(
                'Ollama structured generation returned invalid JSON: '.$e->getMessage(),
                0,
                $e,
            );
        }

        if (! is_array($decoded)) {
            throw new AiProviderException(
                'Ollama structured generation returned JSON that is not an object.'
            );
        }

        return $decoded;
    }

    /**
     * Day 23 — every property the schema declares must be
     * present in the decoded output (nested objects recurse).
     * A model that returns valid JSON missing a field would
     * otherwise fail later, at the caller, with a confusing
     * missing-key error instead of a provider failure here.
     */
    protected function assertSchemaProperties(array $decoded, array $schema, string $operation): void
    {
        $properties = $schema['properties'] ?? null;

        if (! is_array($properties)) {
            return;
        }

        foreach ($properties as $name => $definition) {
            if (! array_key_exists($name, $decoded)) {
                throw new AiProviderException(
                    "{$operation} returned JSON missing the '{$name}' property."
                );
            }

            if (is_array($definition)
                && ($definition['type'] ?? null) === 'object'
                && is_array($decoded[$name])
            ) {
                $this->assertSchemaProperties($decoded[$name], $definition, $operation);
            }
        }
    }

    /** A vector must be a list of floats of the expected length. */
    protected function assertVector(mixed $vector): void
    {
        if (! is_array($vector)) {
            throw new AiProviderException(
                "Ollama embed returned a vector that is not an array (model '{$this->embeddingModel}')."
            );
        }

        if (count($vector) !== $this->embeddingDimensions) {
            throw new AiProviderException(
                'Ollama embed returned a '.count($vector).'-dimensional vector, expected '.
                "{$this->embeddingDimensions} (model '{$this->embeddingModel}')."
            );
        }
    }
}
