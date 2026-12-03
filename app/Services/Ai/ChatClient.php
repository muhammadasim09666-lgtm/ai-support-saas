<?php

namespace App\Services\Ai;

/**
 * Day 16 — minimal chat-completion contract.
 *
 * One method, plain text in and out — shaped like the chat
 * endpoint of any LLM provider, so a real provider (Ollama,
 * OpenAI, Day 17) can replace the mock behind this interface
 * without RagService changing at all.
 *
 * Implementations must never invent sources: the system prompt
 * RagService passes instructs grounding, and the mock enforces
 * it by quoting only the provided context.
 */
interface ChatClient
{
    /**
     * Complete a chat turn: $systemPrompt sets the behaviour
     * (grounding rules), $userPrompt carries the question and
     * the retrieved context. Returns the assistant's reply text.
     */
    public function complete(string $systemPrompt, string $userPrompt): string;

    /**
     * Stream a chat turn (Day 20): same prompts and same full
     * answer as complete(), yielded as string chunks in order.
     * Concatenating the chunks gives exactly complete()'s
     * return value. Lazy — nothing is generated until the
     * caller starts iterating.
     *
     * @return iterable<string>
     */
    public function completeStream(string $systemPrompt, string $userPrompt): iterable;

    /**
     * Token usage the provider's API reported for the most
     * recent complete/completeStream call, or null when it
     * reported nothing (Day 21). Delegates to the underlying
     * AiProvider's lastUsage().
     */
    public function lastUsage(): ?TokenUsage;
}
