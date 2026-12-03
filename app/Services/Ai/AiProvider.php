<?php

namespace App\Services\Ai;

/**
 * Day 17 — the unified AI provider abstraction.
 *
 * One interface for everything AI in the application: chat,
 * structured generation, and embeddings. Before Day 17 there
 * were two separate contracts — EmbeddingProvider (embeddings)
 * and ChatClient (chat) — each bound independently, which meant
 * the chat provider and the embedding provider could silently
 * diverge and every new provider had to be wired up twice. Now
 * a provider is ONE class implementing this interface, selected
 * once by config('ai.provider'), and the two old interfaces are
 * thin adapters over it (AiProviderEmbeddingAdapter,
 * AiProviderChatAdapter) — RagService, RetrievalService and
 * DocumentProcessingService keep type-hinting the old interfaces
 * and change not at all.
 *
 * Guarantees every implementation must keep:
 * - chat() returns the assistant's reply text (never empty for
 *   a successful call; an empty reply is a provider failure).
 * - generateStructured() returns an array matching the
 *   requested JSON-schema-shaped $schema (associative array of
 *   the schema's properties).
 * - embed() is deterministic for a given provider + model: the
 *   same text always yields the same vector.
 * - Every embedding has exactly embeddingDimensions() floats,
 *   L2-normalized, unless the text carries no embeddable
 *   content (zero vector — cosine similarity with it is 0.0).
 * - embedMany() preserves input order AND keys.
 * - Every failure — HTTP error, timeout, connection failure,
 *   malformed response, missing key, invalid output — throws
 *   AiProviderException (never a raw HTTP exception, never a
 *   silent empty result).
 * - chatStream() yields the same full text chat() would return
 *   for the same prompts (Day 20), in order, as string chunks.
 *   A streaming failure mid-way throws AiProviderException
 *   from the generator — the caller has already received the
 *   chunks yielded before the throw.
 * - lastUsage() reports the token counts the provider's API
 *   returned for the most recent chat-family call (chat,
 *   chatStream, generateStructured) — or null when the provider
 *   reported nothing. lastEmbeddingUsage() is the same for the
 *   most recent embed/embedMany call. The two channels are
 *   separate on purpose: retrieval embeds a question before the
 *   chat call, and a don't-know answer never calls chat at all,
 *   so a single shared slot would mislabel embedding tokens as
 *   chat tokens (or vice versa). A failed call leaves the slot
 *   null, never stale: each call resets its slot first.
 */
interface AiProvider
{
    /** Provider name: 'mock', 'ollama', 'openai' — used in logs and errors. */
    public function name(): string;

    /**
     * Complete a chat turn: $systemPrompt sets the behaviour
     * (grounding rules), $userPrompt carries the question and
     * the retrieved context. Returns the assistant's reply text.
     */
    public function chat(string $systemPrompt, string $userPrompt): string;

    /**
     * Stream a chat turn: same prompts and same full answer as
     * chat(), but yielded as string chunks in order, as they
     * arrive. Concatenating the chunks gives exactly chat()'s
     * return value. The iterable is lazy — no HTTP call happens
     * until the caller starts iterating.
     *
     * @return iterable<string>
     */
    public function chatStream(string $systemPrompt, string $userPrompt): iterable;

    /**
     * Generate a structured answer matching $schema, a
     * JSON-schema-shaped array, e.g.
     * ['type' => 'object', 'properties' => ['answer' => ['type' => 'string']]].
     * Returns the decoded data as an associative array.
     */
    public function generateStructured(string $systemPrompt, string $userPrompt, array $schema): array;

    /** Embed one text into a vector of embeddingDimensions() floats. */
    public function embed(string $text): array;

    /** Embed many texts, preserving input order and keys. */
    public function embedMany(array $texts): array;

    /** Model identifier for embeddings, e.g. 'nomic-embed-text'. */
    public function embeddingModel(): string;

    /** Number of floats in every embedding vector this provider returns. */
    public function embeddingDimensions(): int;

    /** Model identifier for chat, e.g. 'gpt-4o-mini'. */
    public function chatModel(): string;

    /**
     * Token usage the provider's API reported for the most
     * recent chat-family call (chat, chatStream, or
     * generateStructured), or null when it reported nothing —
     * the mock always returns null, and a response without a
     * usage object is null too. Read it immediately after the
     * call: the next call resets it.
     */
    public function lastUsage(): ?TokenUsage;

    /**
     * Token usage the provider's API reported for the most
     * recent embed/embedMany call, or null when it reported
     * nothing. Kept separate from lastUsage() so embedding
     * counts can never be mistaken for chat counts.
     */
    public function lastEmbeddingUsage(): ?TokenUsage;
}
