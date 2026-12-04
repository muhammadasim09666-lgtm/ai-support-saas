<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;

/**
 * Day 17 — OpenAI provider (paid, via api.openai.com).
 *
 * Chat via POST /v1/chat/completions, embeddings via POST
 * /v1/embeddings. Structured generation uses the chat
 * completions endpoint with response_format json_object and a
 * prompt carrying the schema (json_object mode requires the
 * word "JSON" in the request).
 *
 * The API key comes ONLY from config ai.openai.api_key (env
 * OPENAI_API_KEY). A missing or blank key throws
 * AiProviderException from the constructor — before any HTTP
 * call is attempted — so a misconfigured app fails loudly at
 * startup instead of sending an unauthenticated request. The
 * key is sent only as an Authorization header and is never
 * logged or included in any exception message.
 *
 * text-embedding-3-small returns 1536-dimensional vectors. A
 * vector of any other length is a provider failure, never
 * silently stored.
 */
class OpenAiAiProvider implements AiProvider
{
    /**
     * Day 21 — usage reported by the most recent call, or null
     * when the API reported none. Reset at the start of every
     * call so a failure never leaves stale counts behind.
     */
    protected ?TokenUsage $lastUsage = null;

    protected ?TokenUsage $lastEmbeddingUsage = null;

    public function __construct(
        protected string $apiKey,
        protected string $chatModel = 'gpt-4o-mini',
        protected string $embeddingModel = 'text-embedding-3-small',
        protected int $embeddingDimensions = 1536,
        protected string $baseUrl = 'https://api.openai.com/v1',
        protected int $chatTimeout = 60,
        protected int $embedTimeout = 30,
    ) {
        if (trim($this->apiKey) === '') {
            throw new AiProviderException(
                'OpenAI API key is not configured. Set OPENAI_API_KEY in .env — no request was attempted.'
            );
        }

        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function name(): string
    {
        return 'openai';
    }

    public function chat(string $systemPrompt, string $userPrompt): string
    {
        $this->lastUsage = null;

        $data = $this->post('/chat/completions', [
            'model' => $this->chatModel,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ], $this->chatTimeout);

        // Day 21 — the API reports prompt/completion tokens; a
        // response without a usage object reports nothing.
        $this->lastUsage = TokenUsage::fromCounts(
            $data['usage']['prompt_tokens'] ?? null,
            $data['usage']['completion_tokens'] ?? null,
        );

        $content = $data['choices'][0]['message']['content'] ?? null;

        if (! is_string($content) || trim($content) === '') {
            throw new AiProviderException(
                "OpenAI chat returned no message content (model '{$this->chatModel}')."
            );
        }

        return $content;
    }

    /**
     * Day 20 — stream a chat turn from OpenAI.
     *
     * POST /v1/chat/completions with stream: true returns
     * server-sent events: lines starting with `data: `, each
     * carrying a JSON object whose choices[0].delta.content is
     * the next piece of the answer, and a final `data: [DONE]`
     * line. Empty deltas (e.g. the first chunk, which carries
     * only the role) are skipped. Lines are read incrementally
     * through StreamLineReader, so the caller sees each piece
     * as it arrives.
     *
     * Lazy: no HTTP call happens until the caller starts
     * iterating. Any failure — connection, non-2xx status,
     * malformed JSON in a data line, or a stream with no
     * content at all — throws AiProviderException naming
     * OpenAI. The key is never included in an exception
     * message.
     *
     * @return iterable<string>
     */
    public function chatStream(string $systemPrompt, string $userPrompt): iterable
    {
        $this->lastUsage = null;

        $stream = $this->postStream('/chat/completions', [
            'model' => $this->chatModel,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'stream' => true,
            // Day 21 — ask the API to send the usage object as a
            // final chunk (no delta content, only `usage`), so a
            // streamed answer reports tokens exactly like a
            // non-streamed one. Without this the stream carries
            // no usage at all.
            'stream_options' => ['include_usage' => true],
        ], $this->chatTimeout);

        $sawContent = false;

        foreach (StreamLineReader::lines($stream) as $line) {
            $line = trim($line);

            // SSE comment lines (': ...'), event lines and blank
            // lines carry no content.
            if ($line === '' || ! str_starts_with($line, 'data:')) {
                continue;
            }

            $data = trim(substr($line, 5));

            if ($data === '[DONE]') {
                continue;
            }

            $decoded = $this->decodeStreamLine($data, 'chat');

            // Day 21 — the usage chunk (sent because of
            // stream_options.include_usage): no delta, only
            // usage. Capture it and keep reading.
            if (isset($decoded['usage']) && is_array($decoded['usage'])) {
                $this->lastUsage = TokenUsage::fromCounts(
                    $decoded['usage']['prompt_tokens'] ?? null,
                    $decoded['usage']['completion_tokens'] ?? null,
                );

                continue;
            }

            $content = $decoded['choices'][0]['delta']['content'] ?? null;

            if (is_string($content) && $content !== '') {
                $sawContent = true;

                yield $content;
            }
        }

        if (! $sawContent) {
            throw new AiProviderException(
                "OpenAI chat stream returned no message content (model '{$this->chatModel}')."
            );
        }
    }

    public function generateStructured(string $systemPrompt, string $userPrompt, array $schema): array
    {
        $this->lastUsage = null;

        $prompt = $userPrompt."\n\nRespond with valid JSON matching this JSON Schema:\n".json_encode($schema);

        $data = $this->post('/chat/completions', [
            'model' => $this->chatModel,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $prompt],
            ],
            'response_format' => ['type' => 'json_object'],
        ], $this->chatTimeout);

        // Day 21 — structured generation is a chat call, so its
        // usage lands in the chat slot.
        $this->lastUsage = TokenUsage::fromCounts(
            $data['usage']['prompt_tokens'] ?? null,
            $data['usage']['completion_tokens'] ?? null,
        );

        $content = $data['choices'][0]['message']['content'] ?? null;

        if (! is_string($content) || trim($content) === '') {
            throw new AiProviderException(
                "OpenAI structured generation returned no message content (model '{$this->chatModel}')."
            );
        }

        $decoded = $this->decodeJson($content);

        // Day 23 — JSON that parses is not enough: the model
        // must return every property the schema asked for, or
        // the caller reads a missing key. Nested objects are
        // checked the same way, one level at a time.
        $this->assertSchemaProperties($decoded, $schema, 'OpenAI structured generation');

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

        $data = $this->post('/embeddings', [
            'model' => $this->embeddingModel,
            'input' => $values,
        ], $this->embedTimeout);

        // Day 21 — the embeddings API reports total_tokens for
        // the whole request as input tokens; embeddings have no
        // output tokens.
        $this->lastEmbeddingUsage = TokenUsage::fromCounts(
            $data['usage']['total_tokens'] ?? null,
        );

        $items = $data['data'] ?? null;

        if (! is_array($items) || count($items) !== count($values)) {
            throw new AiProviderException(
                'OpenAI embed returned '.count($values).' requested vectors but '.
                (is_array($items) ? count($items) : 0).' came back '.
                "(model '{$this->embeddingModel}')."
            );
        }

        $embeddings = [];

        foreach ($items as $item) {
            $vector = $item['embedding'] ?? null;
            $this->assertVector($vector);
            $embeddings[] = $vector;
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
     * One authenticated POST to the OpenAI API. Any transport
     * failure, non-2xx status, or non-JSON body becomes an
     * AiProviderException. The key is never included in a
     * message, log line, or the request body.
     *
     * @return array<string, mixed>
     */
    protected function post(string $path, array $payload, int $timeout): array
    {
        try {
            $response = Http::timeout($timeout)
                ->withToken($this->apiKey)
                ->post($this->baseUrl.$path, $payload);
        } catch (\Throwable $e) {
            // Day 23 — a timeout is its own failure type so the
            // caller can answer "took too long" instead of a
            // generic provider failure.
            if (AiProviderTimeoutException::isTimeout($e)) {
                throw new AiProviderTimeoutException(
                    "OpenAI request to '{$path}' timed out after {$timeout}s.",
                    0,
                    $e,
                );
            }

            throw new AiProviderException(
                "OpenAI request to '{$path}' failed: {$e->getMessage()}.",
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
                    "OpenAI request to '{$path}' was rate limited (HTTP 429): ".
                    mb_substr($response->body(), 0, 300)
                );
            }

            throw new AiProviderException(
                "OpenAI request to '{$path}' failed with HTTP {$response->status()}: ".
                mb_substr($response->body(), 0, 300)
            );
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new AiProviderException(
                "OpenAI request to '{$path}' returned a non-JSON response."
            );
        }

        return $data;
    }

    /**
     * One streaming POST to the OpenAI API. Returns the raw
     * PSR-7 body stream — the caller reads it line by line
     * (StreamLineReader) instead of buffering the whole reply.
     * Transport failures and non-2xx statuses become
     * AiProviderException before any line is read. The key is
     * sent only as an Authorization header, never logged.
     */
    protected function postStream(string $path, array $payload, int $timeout): StreamInterface
    {
        try {
            $response = Http::timeout($timeout)
                ->withToken($this->apiKey)
                ->withOptions(['stream' => true])
                ->post($this->baseUrl.$path, $payload);
        } catch (\Throwable $e) {
            if (AiProviderTimeoutException::isTimeout($e)) {
                throw new AiProviderTimeoutException(
                    "OpenAI request to '{$path}' timed out after {$timeout}s.",
                    0,
                    $e,
                );
            }

            throw new AiProviderException(
                "OpenAI request to '{$path}' failed: {$e->getMessage()}.",
                0,
                $e,
            );
        }

        if (! $response->successful()) {
            // Day 47 — a 429 is its own failure type (see post()).
            if ($response->status() === 429) {
                throw new AiProviderRateLimitException(
                    "OpenAI request to '{$path}' was rate limited (HTTP 429): ".
                    mb_substr($response->body(), 0, 300)
                );
            }

            throw new AiProviderException(
                "OpenAI request to '{$path}' failed with HTTP {$response->status()}: ".
                mb_substr($response->body(), 0, 300)
            );
        }

        return $response->toPsrResponse()->getBody();
    }

    /**
     * Decode one JSON payload from a streamed data line, or
     * fail loudly — a malformed line means the stream cannot
     * be trusted to continue.
     *
     * @return array<string, mixed>
     */
    protected function decodeStreamLine(string $data, string $operation): array
    {
        try {
            $decoded = json_decode($data, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new AiProviderException(
                "OpenAI {$operation} stream returned a malformed JSON line: {$e->getMessage()}",
                0,
                $e,
            );
        }

        if (! is_array($decoded)) {
            throw new AiProviderException(
                "OpenAI {$operation} stream returned a JSON line that is not an object."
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
                'OpenAI structured generation returned invalid JSON: '.$e->getMessage(),
                0,
                $e,
            );
        }

        if (! is_array($decoded)) {
            throw new AiProviderException(
                'OpenAI structured generation returned JSON that is not an object.'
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
                "OpenAI embed returned a vector that is not an array (model '{$this->embeddingModel}')."
            );
        }

        if (count($vector) !== $this->embeddingDimensions) {
            throw new AiProviderException(
                'OpenAI embed returned a '.count($vector).'-dimensional vector, expected '.
                "{$this->embeddingDimensions} (model '{$this->embeddingModel}')."
            );
        }
    }
}
