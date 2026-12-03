<?php

namespace App\Services\Embeddings;

use App\Services\Ai\AiProvider;
use App\Services\Ai\TokenUsage;

/**
 * Day 17 — EmbeddingProvider adapter over the unified
 * AiProvider.
 *
 * DocumentProcessingService and RetrievalService type-hint
 * EmbeddingProvider (Days 14–15) and must not change when
 * providers are added. This adapter is the whole of that
 * contract now: embed/embedMany/model/dimensions delegate to
 * the bound AiProvider.
 */
class AiProviderEmbeddingAdapter implements EmbeddingProvider
{
    public function __construct(
        protected AiProvider $provider,
    ) {}

    public function embed(string $text): array
    {
        return $this->provider->embed($text);
    }

    public function embedMany(array $texts): array
    {
        return $this->provider->embedMany($texts);
    }

    public function model(): string
    {
        return $this->provider->embeddingModel();
    }

    public function dimensions(): int
    {
        return $this->provider->embeddingDimensions();
    }

    /** Day 21 — usage reported by the underlying provider's last embed call. */
    public function lastUsage(): ?TokenUsage
    {
        return $this->provider->lastEmbeddingUsage();
    }
}
