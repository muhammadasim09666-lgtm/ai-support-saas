<?php

return [

    /*
    |--------------------------------------------------------------------------
    | AI provider (Day 17: the unified abstraction)
    |--------------------------------------------------------------------------
    |
    | Which provider answers chat questions AND embeds text.
    | 'mock' is the default while building: no API keys, no
    | external calls, $0 budget. 'ollama' talks to a local
    | Ollama server, 'openai' to api.openai.com. One name
    | selects the whole provider — chat, structured generation
    | and embeddings all come from it, so the two can never
    | silently diverge. See docs/AI-PROVIDERS.md.
    |
    | 'fallback_provider' is an optional second provider tried
    | once when the primary fails (FallbackAiProvider). Null
    | (the default) means no fallback: a provider failure
    | surfaces as AiProviderException instead of silently
    | downgrading to the mock.
    |
    */

    'provider' => env('AI_PROVIDER', 'mock'),

    'fallback_provider' => env('AI_FALLBACK_PROVIDER') ?: null,

    /*
    |--------------------------------------------------------------------------
    | Ollama (Day 17)
    |--------------------------------------------------------------------------
    |
    | Local provider: chat_model answers questions, embedding_model
    | (nomic-embed-text, 768 dimensions) embeds text. Host is the
    | Ollama server; 'host' must not end with a slash. Timeouts
    | are per-request seconds.
    |
    */

    'ollama' => [
        'host' => env('OLLAMA_HOST', 'http://127.0.0.1:11434'),
        'chat_model' => env('OLLAMA_CHAT_MODEL', 'llama3.1'),
        'embedding_model' => env('OLLAMA_EMBEDDING_MODEL', 'nomic-embed-text'),
        'embedding_dimensions' => 768,
        'chat_timeout' => (int) env('OLLAMA_CHAT_TIMEOUT', 60),
        'embed_timeout' => (int) env('OLLAMA_EMBED_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | OpenAI (Day 17)
    |--------------------------------------------------------------------------
    |
    | Paid provider. api_key comes ONLY from env OPENAI_API_KEY —
    | never hard-code it, never commit it. A missing key throws
    | AiProviderException before any HTTP call is attempted.
    | text-embedding-3-small returns 1536-dimensional vectors.
    |
    */

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'chat_model' => env('OPENAI_CHAT_MODEL', 'gpt-4o-mini'),
        'embedding_model' => env('OPENAI_EMBEDDING_MODEL', 'text-embedding-3-small'),
        'embedding_dimensions' => 1536,
        'chat_timeout' => (int) env('OPENAI_CHAT_TIMEOUT', 60),
        'embed_timeout' => (int) env('OPENAI_EMBED_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Embeddings (Day 14, selection moved on Day 17)
    |--------------------------------------------------------------------------
    |
    | 'model' and 'dimensions' below are the MOCK provider's
    | settings only (mock-bow-384, 384 dims). The embedding
    | provider is no longer selected separately: it follows
    | 'provider' above, via the AiProvider abstraction (Day 17).
    | The old 'driver' key was removed — setting it does nothing.
    |
    | 'model' and 'dimensions' are recorded on every chunk's
    | metadata (embedding_model / embedding_dimensions) alongside
    | the stored vector, so a later model change is detectable and
    | old embeddings can be re-embedded instead of silently mixed
    | with new ones. If you change 'dimensions', change 'model' to
    | match — the mock derives nothing from the name.
    |
    */

    'embeddings' => [
        'model' => env('EMBEDDING_MODEL', 'mock-bow-384'),
        'dimensions' => (int) env('EMBEDDING_DIMENSIONS', 384),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retrieval (Day 15)
    |--------------------------------------------------------------------------
    |
    | 'top_k' is how many chunks RetrievalService returns at most
    | when the caller does not pass an explicit limit. 'min_score'
    | is the lowest cosine similarity a chunk needs to be returned
    | at all — null means no threshold. Both are overridable per
    | call. Retrieval is a brute-force scan in PHP over the
    | organization's embedded chunks (no vector index on SQLite) —
    | see docs/EMBEDDINGS.md. Fine for tens to low-thousands of
    | chunks; pgvector is the migration path when it stops being
    | fine.
    |
    */

    'retrieval' => [
        'top_k' => (int) env('RETRIEVAL_TOP_K', 5),
        'min_score' => env('RETRIEVAL_MIN_SCORE') === null
            ? null
            : (float) env('RETRIEVAL_MIN_SCORE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | RAG (Day 16)
    |--------------------------------------------------------------------------
    |
    | 'max_context_chars' caps the context block RagService builds
    | from retrieved chunks. Whole chunks only: if the next chunk
    | would exceed the cap it (and all later chunks) is dropped
    | and a trailing note records how many were dropped. At least
    | the first chunk is always included.
    |
    */

    'rag' => [
        'max_context_chars' => (int) env('RAG_MAX_CONTEXT_CHARS', 8000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pricing (Day 21)
    |--------------------------------------------------------------------------
    |
    | USD per 1,000,000 tokens, input and output separately, used
    | by AiUsageService to price provider-reported token counts.
    | Prices are a SNAPSHOT taken 2026-12-03 from the providers'
    | public pricing pages — update the numbers here when a
    | provider changes its prices; nothing fetches them from the
    | network. Local models (Ollama) and the mock cost $0.00.
    | A model with no entry here costs $0.00 and logs a warning
    | once (AiUsageService::costFor), so a misconfigured price
    | is visible instead of silently free.
    |
    */

    'pricing' => [
        'gpt-4o-mini' => [
            'input' => (float) env('AI_PRICE_GPT_4O_MINI_INPUT', 0.15),
            'output' => (float) env('AI_PRICE_GPT_4O_MINI_OUTPUT', 0.60),
        ],
        'text-embedding-3-small' => [
            'input' => (float) env('AI_PRICE_TEXT_EMBEDDING_3_SMALL_INPUT', 0.02),
            'output' => 0.0,
        ],
        'llama3.1' => ['input' => 0.0, 'output' => 0.0],
        'nomic-embed-text' => ['input' => 0.0, 'output' => 0.0],
        'mock' => ['input' => 0.0, 'output' => 0.0],
        'mock-bow-384' => ['input' => 0.0, 'output' => 0.0],
    ],
];
