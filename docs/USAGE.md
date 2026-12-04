# AI usage tracking (Day 21)

Every production AI request is measured: one `AiUsage` row per
request, with provider-reported token counts when the provider
reports any, otherwise a character-count estimate flagged as
such, priced from a dated snapshot table in `config/ai.php`.

## The two kinds of rows

| | Reported | Estimated |
|---|---|---|
| `is_estimated` | `false` | `true` |
| Token counts | Exactly what the provider's API returned | `ceil(chars / 4)` |
| Cost | Priced from `config/ai.php` `pricing` | Priced the same way, on the estimated counts |

A row is never a mix: when a provider reports nothing, the
whole row is estimated. Token counts are never invented — a
missing `usage` object in an API response means "not
reported", and the service estimates instead.

## What each provider reports

`AiProvider::lastUsage()` returns a `TokenUsage` value object
(input/output tokens) from the most recent chat-family call
(`chat`, `chatStream`, `generateStructured`), or `null`.
`lastEmbeddingUsage()` is the same for the most recent
`embed`/`embedMany` call. The two slots are separate on
purpose: retrieval embeds the question before the chat call,
and a don't-know answer never calls chat at all, so a shared
slot would mislabel embedding tokens as chat tokens.

| Provider | Chat | Embeddings |
|---|---|---|
| OpenAI | `usage.prompt_tokens` / `usage.completion_tokens` from chat completions; streaming sends `stream_options: {include_usage: true}` and captures the usage chunk | `usage.total_tokens` → input tokens, output 0 |
| Ollama | `prompt_eval_count` / `eval_count` from `/api/chat` (and from the final `done: true` line when streaming) | `prompt_eval_count` from `/api/embed` when the server sends it (newer versions); older versions report nothing → `null` |
| Mock | Always `null` — it has no API and no real tokens | Always `null` |

A failed call resets its slot to `null` first, so stale
counts can never leak into a later row. `FallbackAiProvider`
reports the usage of whichever provider actually ran the
call; the row's `provider`/`model` names still come from the
primary (`name()`/`chatModel()`), so with a fallback
configured a row may carry the fallback's counts under the
primary's name.

The old `ChatClient` and `EmbeddingProvider` interfaces expose
the same through `lastUsage()` on their adapters, so
`RagService`, `RetrievalService` and `DocumentProcessingService`
callers can reach usage without type-hinting `AiProvider`.

## AiUsageService — the single writer

```php
$service->record(
    $organization, $user,           // org + user (user nullable)
    $provider, $model,              // e.g. 'openai', 'gpt-4o-mini'
    $requestType,                   // 'chat' | 'embedding' | 'structured'
    $provider->lastUsage(),         // ?TokenUsage — null → estimate
    $inputChars, $outputChars,      // only used when $reported is null
);
```

- Reported: exact counts stored, `is_estimated` false.
- Estimated: `ceil(chars / 4)` each way (the Day 18 rule,
  now centralized here), `is_estimated` true.
- Cost: `costFor($model, $in, $out)` — input/1M × input price
  + output/1M × output price, rounded to 6 decimals to fit
  `decimal(10,6)`.
- Negative counts or character counts throw
  `InvalidArgumentException` (also enforced by
  `TokenUsage`'s constructor).
- Unknown request types are accepted and stored as-is; the
  dashboard only breaks out the known three.

No row is recorded for a failed request: callers only call
`record()` after a successful answer (chat) or a document
that reached `ready` (embeddings).

## What is recorded per request type

- **chat** (streaming and non-streaming): one row per
  successful ask, via `ConversationsController` — reported
  counts from `AiProvider::lastUsage()` read after the RAG
  call, with question + context chars as the estimation
  fallback. The disconnect partial-save path (Day 20) records
  the same way; a stream that dies before the provider's
  usage chunk arrives records an estimated row.
- **embedding**: one row per processed document, via
  `DocumentProcessingService` after the document reaches
  `ready` — reported counts summed across the chunk embeds
  when every chunk reported, otherwise estimated from the
  total chunk text. A failed document records nothing. The
  retrieval embed (one question per ask) is NOT recorded
  separately; it is part of the chat request's cost and is
  folded into the chat row's estimate.
- **structured**: no production caller uses
  `generateStructured` yet, so no rows of this type exist —
  the service and pricing already support it for when one
  lands.

## Pricing

`config/ai.php` `pricing` — USD per 1,000,000 tokens, input
and output separately. Snapshot **2026-12-03** from the
providers' public pricing pages:

| Model | Input / 1M | Output / 1M |
|---|---|---|
| `gpt-4o-mini` | $0.15 | $0.60 |
| `text-embedding-3-small` | $0.02 | — (input only) |
| `llama3.1`, `nomic-embed-text`, `mock`, `mock-bow-384` | $0.00 | $0.00 |

Update the numbers in config when a provider changes its
prices — nothing fetches them from the network. Each entry is
env-overridable (`AI_PRICE_GPT_4O_MINI_INPUT`, ...). A model
with no entry costs $0.00 and logs a warning once per model
per process (`AiUsageService::costFor`), so a misconfigured
price is visible instead of silently free.

## Query helpers (for Day 22's dashboard)

All org-scoped, SQLite-friendly, optional `?Carbon $since`
(lower bound on `created_at`):

- `totalsForOrganization($org, $since)` →
  `['requests', 'input_tokens', 'output_tokens',
  'total_tokens', 'estimated_cost' (float),
  'estimated_requests' (int)]`.
- `byProvider($org, $since)` → one entry per provider with
  the same aggregates, most requests first.
- `byRequestType($org, $since)` → one entry per request
  type, same shape.

## Honest display (Day 42)

- Every aggregate also carries `estimated_requests` — how
  many rows in it the provider did not report token counts
  for. The Usage page renders any cost containing estimated
  rows as approximate: `~$` plus at most 2 significant
  figures (`formatUsdApprox`), while reported-only costs
  render exactly (`formatUsd`). A `$0.00` cost is exact, never
  `~$0.00`. The totals card and the amber banner say the cost
  is approximate whenever estimated rows are present, and the
  page footnotes the pricing snapshot date (Dec 3, 2026).
- The page distinguishes "no usage ever" from "no usage in
  this period" (`has_any_usage` prop): a 7-day view of an org
  with older usage says "No usage in this period", not "No AI
  usage yet".
- Recent rows keep their per-row Estimated/Reported badge,
  and their timestamps render in the viewer's local time
  (`formatDateTime`, Day 40 follow-up).

## Schema note

`ai_usage.is_estimated` (migration
`2026_12_03_163400`, boolean, nullable, default false) flags
estimated rows. Day 18 rows were all estimates but were
written before the column existed, so they read as false —
there is no live database yet, only test databases, so no
backfill was needed or attempted.
