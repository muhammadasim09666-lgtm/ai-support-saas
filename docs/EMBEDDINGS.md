# Embeddings — Day 14 decision

## The pipeline

```text
Document
  ↓  (Day 12: extract)
Text
  ↓  (Day 13: chunk, 1000 chars / 200 overlap)
Chunks
  ↓  (Day 14: embed — this document)
Embeddings
  ↓
Vector storage
  ↓  (Day 15: retrieval — cosine similarity over stored vectors)
Top relevant chunks
```

## The decision

**Chosen: SQLite + a JSON `embedding` column on `document_chunks`,
with cosine similarity computed in PHP, and a deterministic mock
embedding provider while building.**

Storage: `document_chunks.embedding` is a nullable JSON array of
floats (see the Day 14 migration). The embedding model and
dimensions are recorded on every chunk's `metadata`
(`embedding_model`, `embedding_dimensions`) alongside the vector,
so a later model change is detectable and old vectors are never
silently mixed with new ones. Retrieval (Day 15) loads the chunks
of one organization and scores them in PHP with
`Services\Embeddings\VectorMath::cosineSimilarity()`.

Provider: `Services\Embeddings\EmbeddingProvider` is the contract
(`embed()`, `embedMany()`, `model()`, `dimensions()`). Since
Day 17 it is a thin adapter over the unified `Services\Ai\AiProvider`
(see `docs/AI-PROVIDERS.md`): one name, `config('ai.provider')`,
selects chat, structured generation and embeddings together
(mock | ollama | openai), and the old separate embedding-driver
config is retired.

## Options considered

| Option | Verdict | Why |
| --- | --- | --- |
| **(a) pgvector on PostgreSQL** | Rejected for now; the migration target | The right production answer (real vector index, `ORDER BY embedding <=> $query` in SQL), but PostgreSQL is not installed, there is no $0 hosted Postgres on this server, and it would add a second database to operate. Kept as the migration path below. |
| **(b) Local Ollama embeddings (nomic-embed-text)** | Rejected for now; first real provider on Day 17 | The best $0 real embeddings (local, private, free) — but Ollama is not installed, cannot be installed here (no Docker, apt installs are wiped by VM resets), and there is no model on disk. Becomes the default real provider once an environment with Ollama exists. |
| **(c) OpenAI embeddings API** | Rejected for now; a Day 17 option | Real semantic vectors and zero local setup — but it costs money per token, needs an API key (none exists, and keys must never be committed), and makes every upload depend on an external call. Only worth it when the product earns enough to pay for it. |
| **(d) SQLite + JSON column, cosine in PHP** | **Chosen** | $0, zero new infrastructure, works on the existing dev database, and is exactly right for the current scale (tens to low-thousands of chunks: load, score, sort in PHP is milliseconds). No second vector database, per the plan. |

The deciding constraints were the real ones: $0 budget, SQLite
dev database, no PostgreSQL/Redis/Ollama/Docker installed, no API
keys, and apt installs wiped by VM resets. Any option needing a
new service or a key fails on at least one of those.

## The mock provider — what it is and is not

`Services\Embeddings\MockEmbeddingProvider` is a **hashed
bag-of-words** embedding, 384 dimensions by default
(`config/ai.php`: `EMBEDDING_MODEL=mock-bow-384`,
`EMBEDDING_DIMENSIONS=384`):

- Text is lowercased and split into words (unicode letters and
  numbers only).
- Each word is hashed with `crc32` (stable across processes)
  into one of 384 buckets and counted.
- The vector is L2-normalized to length 1.0. Wordless text
  embeds to the zero vector.

**What it can do:** give retrieval a real word-overlap signal to
test against. Chunks sharing words with the question score
higher; chunks sharing none score 0. Same text always yields the
same vector, so retrieval tests are deterministic.

**What it CANNOT do: semantic search.** It knows nothing about
meaning, synonyms, or word order. "refund policy" and "policy
refund" embed identically; "return" does not match "refund" even
though a human would connect them. Any relevance result built on
this provider is a plumbing test, not a quality result. Do not
quote mock-based retrieval scores as product quality, and do not
ship the mock as the production embedding provider.

## Migration path to pgvector

When the chunk count outgrows in-PHP scoring (roughly: tens of
thousands of chunks, or a production Postgres deployment):

1. Provision PostgreSQL with the `pgvector` extension and add a
   `vector(1536)` (or the real model's dimension) column to
   `document_chunks` — the JSON column is dropped, or kept
   alongside during a transition.
2. Add the real provider (Day 17's Ollama or OpenAI provider)
   and re-embed every chunk with it — the recorded
   `embedding_model` / `embedding_dimensions` metadata tells
   exactly which chunks are stale.
3. Move scoring into SQL (`ORDER BY embedding <=> $query LIMIT $k`,
   scoped to the organization) with an IVFFlat/HNSW index.
4. Nothing above the provider interface changes: the pipeline
   still calls `embed()`, retrieval still calls
   `cosineSimilarity()` only for the SQLite path — the SQL path
   replaces the PHP loop, not the contract.

## Retrieval (Day 15)

`RetrievalService::retrieve(Organization $organization, string $query, ?int $topK = null, ?float $minScore = null)`
returns a list of `RetrievedChunk` (chunk + parent document +
cosine score), sorted by score descending:

1. Embed the query with the bound `EmbeddingProvider`.
2. Load the organization's chunks — scoped in SQL through the
   parent document (`organization_id` matches, `status = 'ready'`).
3. Skip chunks with a null embedding or a wrong-dimension
   embedding (logged as a warning); score the rest with
   `VectorMath::cosineSimilarity`.
4. Apply the `min_score` filter, sort score descending with
   ties broken by chunk id ascending (deterministic order), and
   take the top-k.

Defaults live in `config/ai.php` under `retrieval`
(`top_k` 5, `min_score` null = no threshold; env-overridable
via `RETRIEVAL_TOP_K` / `RETRIEVAL_MIN_SCORE`). An empty or
whitespace-only query throws `InvalidArgumentException`; an
organization with no ready chunks gets an empty array, not an
error.

Scale note: retrieval is a brute-force scan — every embedded
chunk of the org is loaded into PHP, scored, and sorted. There
is no vector index on SQLite. That is fine for tens to
low-thousands of chunks (milliseconds) and exactly wrong at
large scale; the pgvector migration above is the path out. Do
not present brute-force timings as indexed-search performance.

A read-only artisan command prints the top chunks by hand:
`php artisan rag:retrieve {organization-id-or-slug} {query} [--top-k=N]`.
No LLM is involved in retrieval — it returns chunks + scores
only. Answer generation is Day 16's RAG service.
