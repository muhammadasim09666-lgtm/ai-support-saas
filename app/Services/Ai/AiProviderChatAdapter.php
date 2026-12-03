<?php

namespace App\Services\Ai;

/**
 * Day 17 — ChatClient adapter over the unified AiProvider.
 *
 * RagService type-hints ChatClient (Day 16) and must not
 * change when providers are added. This adapter is the whole
 * of that contract now: complete() is AiProvider::chat().
 */
class AiProviderChatAdapter implements ChatClient
{
    public function __construct(
        protected AiProvider $provider,
    ) {}

    public function complete(string $systemPrompt, string $userPrompt): string
    {
        return $this->provider->chat($systemPrompt, $userPrompt);
    }

    /**
     * Day 20 — stream a chat turn through the unified provider.
     *
     * @return iterable<string>
     */
    public function completeStream(string $systemPrompt, string $userPrompt): iterable
    {
        return $this->provider->chatStream($systemPrompt, $userPrompt);
    }

    /** Day 21 — usage reported by the underlying provider's last chat call. */
    public function lastUsage(): ?TokenUsage
    {
        return $this->provider->lastUsage();
    }
}
