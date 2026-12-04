<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Log;

/**
 * Day 17 — opt-in fallback between two AiProviders.
 *
 * Only exists when config ai.fallback_provider names a provider
 * (default: null = no fallback). Each call tries the primary
 * once; on AiProviderException it logs the failure and tries
 * the fallback once. If the fallback also fails, the exception
 * surfaces — it names both providers and chains the fallback's
 * failure as the previous exception. With no fallback
 * configured, a provider failure surfaces directly as
 * AiProviderException: the application fails loudly and never
 * silently downgrades to the mock, which would change answer
 * quality without anyone knowing.
 *
 * One caveat, logged at construction: if the fallback embeds
 * with different dimensions than the primary, chunks embedded
 * through the fallback will not match queries embedded by the
 * primary (retrieval already skips wrong-dimension chunks, so
 * they simply stop matching until re-embedded). A fallback
 * should therefore use the same embedding model as the primary.
 */
class FallbackAiProvider implements AiProvider
{
    /**
     * Day 21 — which provider ran the most recent call, so
     * lastUsage() reports the counts of the provider that
     * actually answered. Null before any call, and after a call
     * where both providers failed (neither produced usage).
     */
    protected ?AiProvider $lastUsed = null;

    public function __construct(
        protected AiProvider $primary,
        protected AiProvider $fallback,
    ) {
        if ($fallback->embeddingDimensions() !== $primary->embeddingDimensions()) {
            Log::warning('AI fallback embedding dimensions differ from the primary provider.', [
                'primary' => $primary->name(),
                'primary_dimensions' => $primary->embeddingDimensions(),
                'fallback' => $fallback->name(),
                'fallback_dimensions' => $fallback->embeddingDimensions(),
            ]);
        }
    }

    public function name(): string
    {
        return $this->primary->name();
    }

    public function chat(string $systemPrompt, string $userPrompt): string
    {
        return $this->attempt(
            fn (AiProvider $provider) => $provider->chat($systemPrompt, $userPrompt),
            'chat'
        );
    }

    /**
     * Day 20 — stream a chat turn with the same fallback rule
     * as chat(), with one streaming-specific limit: the
     * fallback only triggers if the primary fails BEFORE its
     * first chunk. Once a chunk has been yielded, the caller
     * has already shown it — retrying the fallback would
     * re-stream the answer from the start and duplicate the
     * visible text — so a mid-stream primary failure
     * propagates as-is instead.
     *
     * @return iterable<string>
     */
    public function chatStream(string $systemPrompt, string $userPrompt): iterable
    {
        $this->lastUsed = null;

        $yielded = false;

        try {
            foreach ($this->primary->chatStream($systemPrompt, $userPrompt) as $chunk) {
                $yielded = true;

                yield $chunk;
            }

            $this->lastUsed = $this->primary;

            return;
        } catch (AiProviderException $primaryFailure) {
            if ($yielded) {
                throw $primaryFailure;
            }

            Log::warning("AI provider '{$this->primary->name()}' failed during chatStream; trying fallback '{$this->fallback->name()}'.", [
                'error' => $primaryFailure->getMessage(),
            ]);
        }

        try {
            foreach ($this->fallback->chatStream($systemPrompt, $userPrompt) as $chunk) {
                yield $chunk;
            }

            $this->lastUsed = $this->fallback;
        } catch (AiProviderException $fallbackFailure) {
            // Day 23 — if both providers timed out, the combined
            // failure is a timeout too, so the caller can answer
            // "took too long" instead of a generic failure.
            $message = "AI provider '{$this->primary->name()}' failed and fallback '{$this->fallback->name()}' also failed during chatStream: {$fallbackFailure->getMessage()}";

            if ($primaryFailure instanceof AiProviderTimeoutException
                && $fallbackFailure instanceof AiProviderTimeoutException
            ) {
                throw new AiProviderTimeoutException($message, 0, $fallbackFailure);
            }

            // Day 47 — same rule for rate limits: both
            // rate-limited means the combined failure is a
            // rate limit too.
            if ($primaryFailure instanceof AiProviderRateLimitException
                && $fallbackFailure instanceof AiProviderRateLimitException
            ) {
                throw new AiProviderRateLimitException($message, 0, $fallbackFailure);
            }

            throw new AiProviderException(
                $message,
                0,
                $fallbackFailure,
            );
        }
    }

    public function generateStructured(string $systemPrompt, string $userPrompt, array $schema): array
    {
        return $this->attempt(
            fn (AiProvider $provider) => $provider->generateStructured($systemPrompt, $userPrompt, $schema),
            'generateStructured'
        );
    }

    public function embed(string $text): array
    {
        return $this->attempt(
            fn (AiProvider $provider) => $provider->embed($text),
            'embed'
        );
    }

    public function embedMany(array $texts): array
    {
        return $this->attempt(
            fn (AiProvider $provider) => $provider->embedMany($texts),
            'embedMany'
        );
    }

    public function embeddingModel(): string
    {
        return $this->primary->embeddingModel();
    }

    public function embeddingDimensions(): int
    {
        return $this->primary->embeddingDimensions();
    }

    public function chatModel(): string
    {
        return $this->primary->chatModel();
    }

    /**
     * Day 21 — usage from whichever provider actually ran the
     * last call, or null when no provider ran successfully.
     * Note the row's provider/model names still come from the
     * primary (name()/chatModel() above): with a fallback
     * configured, a row may carry the fallback's counts under
     * the primary's name — see docs/USAGE.md.
     */
    public function lastUsage(): ?TokenUsage
    {
        return $this->lastUsed?->lastUsage();
    }

    /** Day 21 — same as lastUsage(), for the last embed call. */
    public function lastEmbeddingUsage(): ?TokenUsage
    {
        return $this->lastUsed?->lastEmbeddingUsage();
    }

    /**
     * Try the primary once, then the fallback once. Only
     * AiProviderException triggers the fallback — any other
     * exception (a programming error) propagates immediately.
     */
    protected function attempt(callable $call, string $operation): mixed
    {
        $this->lastUsed = null;

        try {
            $result = $call($this->primary);

            $this->lastUsed = $this->primary;

            return $result;
        } catch (AiProviderException $primaryFailure) {
            Log::warning("AI provider '{$this->primary->name()}' failed during {$operation}; trying fallback '{$this->fallback->name()}'.", [
                'error' => $primaryFailure->getMessage(),
            ]);
        }

        try {
            $result = $call($this->fallback);

            $this->lastUsed = $this->fallback;

            return $result;
        } catch (AiProviderException $fallbackFailure) {
            // Day 23 — if both providers timed out, the combined
            // failure is a timeout too, so the caller can answer
            // "took too long" instead of a generic failure.
            $message = "AI provider '{$this->primary->name()}' failed and fallback '{$this->fallback->name()}' also failed during {$operation}: {$fallbackFailure->getMessage()}";

            if ($primaryFailure instanceof AiProviderTimeoutException
                && $fallbackFailure instanceof AiProviderTimeoutException
            ) {
                throw new AiProviderTimeoutException($message, 0, $fallbackFailure);
            }

            // Day 47 — same rule for rate limits: both
            // rate-limited means the combined failure is a
            // rate limit too.
            if ($primaryFailure instanceof AiProviderRateLimitException
                && $fallbackFailure instanceof AiProviderRateLimitException
            ) {
                throw new AiProviderRateLimitException($message, 0, $fallbackFailure);
            }

            throw new AiProviderException(
                $message,
                0,
                $fallbackFailure,
            );
        }
    }
}
