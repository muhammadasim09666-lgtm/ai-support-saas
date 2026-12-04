# Day 48 — Performance review (2026-12-04)

Measure first, fix only what the numbers prove. All measurements were
taken on the dev VM (SQLite, mock provider unless stated) with
`tests/Feature/PerformanceReviewTest.php` — run it to reproduce them.
Wall-clock times on this shared box vary a lot run to run (the
dashboard ranged 0.04–0.78 s across runs); **query counts, write
counts, and HTTP call counts are the stable metrics** and the ones the
tests pin. Absolute times below are order-of-magnitude, medians where
repeated.

## What was measured — and what was fine

| Area | Measurement | Verdict |
|---|---|---|
| Dashboard (10 docs, 10 conversations, 20 usage rows) | 12 queries | Fine — 7 small indexed aggregates + recent conversations; flat, does not grow with data |
| Documents index (25 docs × 3 chunks) | 8 queries | Fine — `withCount('chunks')` + `with('user')`; no N+1 |
| Conversations index (10 × 5 messages) | 7 queries | Fine |
| Conversations show (5-message thread) | 9 queries | Fine — route binding + org resolution (×3, one per layer: middleware, shared props, policy) + 2 membership `exists` checks + count + messages. All flat; none grows with thread size |
| Usage dashboard (60 rows / 30 days) | 13 queries | Fine — one `GROUP BY` per breakdown; `byDay` is one grouped query + PHP zero-fill, not one query per day |
| Organizations index / show | 1 eager-loaded query each | Fine (read-verified; no count test) |
| Lists | Documents 10/page, conversations 10/page, messages latest 100, usage recent 15 | All bounded — no unbounded list exists |
| Frontend requests | Documents list/detail poll every 5 s **only while something is pending/processing**; the timer stops when settled. No other page polls. Chat uses one SSE stream per ask. | Fine — no change needed |
| Queue | Database queue, one worker (`queue:work --sleep=3 --tries=3 --timeout=120`), no supervisor (known Day 31 limit) | Fine for now; job is idempotent under retries |

## What was fixed (measured first)

### 1. Embedding: one HTTP call per chunk → batched calls

Measured with a faked OpenAI provider: processing a 23-chunk document
made **23 POST /embeddings calls** — one per chunk. `embedMany()` (one
call, many inputs) already existed on every provider and was never
used by the pipeline.

Fix (`DocumentProcessingService`): the pipeline now calls `embedMany`
in batches of **100 inputs** (constant `EMBED_BATCH_SIZE`). 100 is
deliberate, not arbitrary: OpenAI rejects more than 2,048 inputs per
`/embeddings` request, and a small batch stays inside the 30 s embed
timeout for a large document (a 2 MB text is ~2,500 chunks). Usage
accounting is unchanged — each batch's reported tokens are summed,
and any batch reporting nothing makes the row estimated, exactly as
the per-chunk code did.

After: **1 call for 23 chunks, 2 calls for 137 chunks.**

### 2. Chunk writes: two per chunk → one

Measured: processing a 400 KB text (465 chunks) ran **930 chunk
writes** — the pipeline created each row, embedded, then updated it
with the vector. The embedding is now computed before the insert, so
each chunk is created complete.

After: **465 writes for 465 chunks.** Processing time for the same
document is noisy on this box (0.55–2.0 s across runs) and well
inside the 120 s job timeout either way; the write count is the exact
metric.

### 3. Retrieval: lean scan (1.41 s → 0.92 s at 2,500 chunks)

Measured: with a 2,500-chunk corpus (one 2 MB document's worth),
`retrieve()` took **1.41 s median** (1.384–1.474 s, 3 runs). The
service hydrated every chunk as a full Eloquent model — content +
metadata JSON + parent document — and kept 5 of them.

Fix (`RetrievalService`): scoring now reads only `id`,
`document_id`, `embedding`; only the top-k winners are hydrated
with content and documents. Return type, ordering (score desc,
ties by chunk id), dimension-mismatch warnings, and the
`minScore` filter are unchanged.

After: **0.92 s median** (0.895–0.983 s, 3 runs) — ~35% faster at
2,500 chunks. The split before the fix was fetch+hydrate 0.064 s,
cosine loop 0.132 s; the rest is query embedding, sorting, and
object construction plus VM noise.

### 4. Usage page: second totals aggregate → EXISTS

`hasAnyUsage` ran a second full totals aggregate (same scan as the
period totals, without the cutoff). It is now `AiUsageService::
hasAnyUsage()`, one indexed `EXISTS` lookup. Same answer, cheaper
query; the page's query count is unchanged (13) because one query
replaced another.

## Deliberately not changed

- **Org resolution repeats the same membership query 2–3× per
  request** (middleware, shared props, policy). Each is a
  sub-millisecond indexed lookup; memoizing it would save ~0.2 ms
  per page and risks stale state across tests and long-running
  workers. Left alone.
- **Dashboard aggregates not consolidated.** Seven small indexed
  counts could be one conditional-aggregate query; the page is
  already fast and the counts are flat. Not worth the churn.
- **No vector store, no Redis, no redesign.** The brute-force
  cosine scan is still O(chunks) — that is the documented scaling
  limit (see `docs/EMBEDDINGS.md`, pgvector path). A 10 MB PDF
  (~12,500 chunks) would cost ~4–5 s per ask on this box; that is
  a scaling limit to plan around, not a bug to patch in an hour.

## Verification

- `php artisan test` — **410 passed (2,654 assertions)**, up from
  402 / 2,626. New: `tests/Feature/PerformanceReviewTest.php`
  (8 tests, 28 assertions) — query-count bounds per page,
  retrieval at 2,500 chunks, chunk-write count, provider-call
  count + the 100-input batch cap.
- `./vendor/bin/pint --test` — PASS, 156 files.
- `npx tsc --noEmit` — clean. `npx eslint resources/js` — clean.
- `npm run build` — built in 2.55 s.
- No migrations, no new dependencies, no config changes.
