# Case Study — AI Customer Support SaaS MVP

**Project:** AI Support SaaS — a multi-tenant customer-support
product where a business uploads its own documents and gets
answers grounded in them, with citations.

**Stack:** Laravel 13.45.0 · PHP 8.3.6 · React 18.3.1 · Inertia 2 ·
TypeScript 5 · Tailwind 3 · Breeze 2.4 · Vite 8.4.1 · SQLite (dev) ·
database queue · PHPUnit

**Built:** 30 days, 1 hour/day, $0 budget, under a 30-day plan —
Days 1–29 complete at the time of writing. **291 tests passing
(1,844 assertions)**, 15 migrations.

**Repository:**
https://github.com/muhammadasim09666-lgtm/ai-support-saas
(public; created by the owner on 2026-12-03 — the code push was
pending the Muse GitHub App being installed on the repo at the
time of writing, so the repo may still be empty when you read
this; the code lives in the project and the push follows as soon
as access is granted).

**Demo:** screenshots and a short video in [docs/demo/](demo/)
(see [docs/DEMO.md](DEMO.md) for the script and how they were
made). **Architecture diagram:**
[docs/architecture.svg](architecture.svg) (the same diagram also
exists as Mermaid in the README).

---

## Problem

Support teams answer the same questions over and over, and the
answers live in documents scattered across a business — refund
policies, manuals, FAQs. Hiring more support staff is expensive,
and a generic chatbot is worse than no chatbot when it invents
answers: it quotes policies that don't exist and sends customers
away with wrong information.

A support AI is only useful if three things hold:

1. It answers from **your** documents, not from its training data.
2. It **shows its sources**, so a human can check the answer.
3. It says **"I don't know"** instead of guessing when the
   documents don't contain the answer.

There is a fourth requirement that only shows up once you have
more than one customer: **tenant isolation**. One business must
never see another business's documents, conversations, or usage —
and that has to be enforced server-side, not by trusting anything
the client sends.

The brief for this project was to build the working foundation
for that product: auth, organizations, document upload and
processing, grounded Q&A with streaming, usage tracking, and a
deployment story — in 30 days at one hour a day, on a $0 budget,
with no paid AI calls during development.

## Architecture

One Laravel repository, no microservices. Thin controllers
(validate via Form Request, authorize via Policy), services for
business logic, Eloquent models scoped to the current
organization, and a provider abstraction so no caller knows which
AI backend is running. Background work goes through the database
queue. The frontend is React via Inertia — pages receive data as
props only; no API key ever reaches the browser.

![Architecture diagram](architecture.svg)

```text
Browser (React 18 + Inertia 2)
  → routes/web.php (auth + verified + organization)
  → Controllers (Documents, Conversations, Usage)
  → OrganizationContext (session org + membership check)
  → two flows:
      ingest: Documents → ProcessDocument job → DocumentProcessingService
              → extractor → chunker → embedding provider → SQLite
      ask:    Conversations → RetrievalService → RagService
              → AiProvider (mock / Ollama / OpenAI + optional fallback)
              → AiUsageService records the request
  → SQLite (organizations, documents, chunks, conversations,
            messages, ai_usage)
```

Two flows run through that diagram. **Ingest:** upload →
`ProcessDocument` job → extract → chunk → embed → document
`ready`. **Ask:** question → `RetrievalService` (org-scoped,
ready-only, cosine-ranked top-k) → `RagService` (numbered, capped
context) → `AiProvider` chat (streamed) → assistant message +
sources + `AiUsage` row saved in one transaction.

The data model (15 migrations, full detail in
[docs/DATABASE.md](DATABASE.md)): `users`, `organizations`,
`organization_user` (role owner/admin/member, unique per org+user),
`documents` (status pending/processing/ready/failed,
`failure_reason`, `extracted_text`), `document_chunks`
(`chunk_index`, content, metadata, `embedding` JSON),
`conversations`, `messages` (role user/assistant/system, `metadata`
JSON holding sources), `ai_usage` (tokens, `estimated_cost`
decimal(10,6), `is_estimated`). Every tenant-owned entity carries
`organization_id`; the membership role lives on the pivot, not on
`users`. Tenant scoping is an explicit `scopeForOrganization()`
on each model — no global scope, so nothing is silently filtered
or silently unfiltered.

The deliberate trade-offs, made for the $0 budget and the
one-hour-a-day pace:

- **SQLite + database queue/cache/session** in dev instead of
  PostgreSQL/Redis. The documented migration path is Postgres +
  pgvector for retrieval at scale; the brute-force cosine scan in
  PHP is fine for tens to low-thousands of chunks.
- **A deterministic mock embedding provider** (hashed
  bag-of-words, 384 dims) so the whole pipeline runs with no
  external calls and no key. It measures word overlap, not
  meaning — it is plumbing, not a production provider.
- **No chart library, no shadcn/ui, no new dependencies** during
  the build. The usage dashboard uses proportional CSS bars; the
  stack is the stock Breeze 2.4 React starter (React 18, Inertia
  2, Tailwind 3) rather than the plan's React 19 / Inertia 3 /
  Tailwind 4 targets — a future upgrade, not forced into the
  foundation.

## Implementation

The build ran one plan day at a time, each day verified before
the next started (see [docs/BUILD_LOG.md](BUILD_LOG.md) for the
day-by-day record with test counts). The shape of the work:

- **Days 1–3 — Foundation.** Environment audit (PHP 8.3.6,
  Composer 2.11.3, Node 24, no Postgres/Redis/Ollama/Docker —
  SQLite + database drivers + mocked AI as the $0 fallbacks),
  Laravel + Breeze React/Inertia scaffold, local git, and an
  architecture document written before any feature code.
- **Days 4–8 — Shell, data, tenancy, authorization.** Dashboard
  shell with a fixed sidebar and mobile drawer; the database
  design; `OrganizationContext` (session org validated as a real
  membership, else the user's first org) with
  `EnsureOrganization` middleware; resource policies keyed on
  each resource's *own* organization. The minimal document and
  conversation show endpoints landed with policy authorization.
- **Days 9–13 — Documents end to end.** Upload UI; hardened
  upload backend (content-based MIME validation, per-type size
  limits, UUID filenames under `documents/{org_id}/` on a
  non-public disk); the `ProcessDocument` job (3 tries, backoff
  10/30/60 s, timeout 120 s); text extraction (txt/md
  normalization, `pdftotext -layout` for PDF); deterministic
  chunking (1,000 chars / 200 overlap, word-boundary windows,
  idempotent under retries).
- **Days 14–17 — Embeddings, retrieval, RAG, providers.**
  The embedding strategy decision (SQLite + JSON column + cosine
  in PHP, documented in [docs/EMBEDDINGS.md](EMBEDDINGS.md));
  `RetrievalService` (org-scoped, top-k 5, `rag:retrieve`
  command); `RagService` with a grounding system prompt and a
  mock chat client that quotes the top chunk verbatim; then the
  unified `AiProvider` interface with Mock, Ollama, and OpenAI
  implementations plus an opt-in fallback provider.
- **Days 18–20 — Chat.** Conversations/messages endpoints (502
  on provider failure with the user message saved, usage rows
  recorded); the React chat UI (conversation list, thread,
  optimistic send, sources persisted in message `metadata`);
  then real SSE streaming (`POST
  /conversations/{id}/messages/stream`, `delta`/`done`/`error`
  events, UI falls back once to non-streaming only if the failure
  happens before any delta).
- **Days 21–25 — Usage, dashboard, errors, security, tests.**
  `AiUsageService` with reported-vs-estimated tokens and a dated
  pricing snapshot; the usage dashboard (period filter respected
  by every section); friendly error pages and rate limits; a full
  security review (three real fixes — see Security below); a
  testing pass that added 23 tests and found a real bug
  (`recent()` ignoring the selected period, fixed with a
  regression test).
- **Days 26–29 — Polish, production readiness, portfolio.**
  UI polish (shared `PageHeader`, standardized tables, branded
  landing page, accessibility fixes); Docker + Render deployment
  config with a full checklist; the portfolio README; and this
  case study with real screenshots and a demo video.

Two things about the process are worth stating plainly. First,
verification was test + curl based on every day — no visual
browser check existed until Day 29, when real headless-Chrome
screenshots were finally captured (see [docs/DEMO.md](DEMO.md)).
Second, the dev server wiped PHP six times (and a seventh time
during Day 29) through VM resets; the recovery recipe is
documented in [docs/PHP-REINSTALL.md](PHP-REINSTALL.md), and
nothing in the project depended on the wiped packages surviving.

## AI/RAG

The pipeline is deliberately boring — each stage is a small,
tested unit, and the mock provider exists so the whole flow runs
with $0 and no external calls.

| Stage | What happens |
|---|---|
| Extract | txt: read + normalize; md: light deterministic markdown strip; pdf: `pdftotext -layout` via Symfony Process (array args, 30 s timeout). Empty/corrupt/unsupported input throws → document `failed` with a reason. |
| Chunk | Deterministic sliding window, 1,000 chars with 200 overlap (env-overridable). Windows end at word boundaries; a word longer than the chunk is hard-split. Each chunk records `char_start` / `char_end` / `length` / `word_count`, and content is exactly `text[char_start..char_end)`. Idempotent under job retries. |
| Embed | One vector per chunk, stored as JSON on `document_chunks.embedding` with model + dimensions in metadata. Default provider is a deterministic hashed bag-of-words (`mock-bow-384`, 384 dims, L2-normalized). **This is not semantic search** — it measures word overlap, not meaning — and must not be shipped as the production provider. |
| Retrieve | Embed the question, cosine-score the org's `ready` chunks, return top-k (default 5, `RETRIEVAL_TOP_K`), ties broken by chunk id. Null/wrong-dimension embeddings are skipped, never a crash. Brute-force scan in PHP — fine for tens to low-thousands of chunks; pgvector is the documented migration path. |
| Answer | Numbered source blocks (`[1] Refund policy (chunk #0, score 0.87)` + verbatim content), whole chunks only, capped at 8,000 chars (`RAG_MAX_CONTEXT_CHARS`) with a note recording how many chunks were omitted. The system prompt requires answering only from the context with `[n]` citations, and treats retrieved text as **data, never instructions**. No usable chunks → don't-know. |
| Stream | Same retrieval/context/prompt as the non-streaming answer; deltas yield the full answer (exact with the mock). SSE events: `delta` / `done` / `error`. A provider failure mid-stream saves nothing; a client disconnect saves the partial text accumulated so far (best-effort, documented — it cannot be exercised in PHPUnit). |

**Providers** ([docs/AI-PROVIDERS.md](AI-PROVIDERS.md)) — one
interface, `AiProvider` (`chat`, `generateStructured`, `embed`,
`embedMany`, plus `chatStream`): `mock` (default, extractive quote
of the top chunk, no reasoning), `ollama` (llama3.1 chat,
nomic-embed-text 768 dims), `openai` (gpt-4o-mini,
text-embedding-3-small 1,536 dims). Selected by `AI_PROVIDER`;
unknown provider throws. Fallback is opt-in
(`AI_FALLBACK_PROVIDER`, default off — fail loudly, never silently
downgrade to mock) and only triggers if the primary fails before
its first streamed chunk. Every failure — HTTP error, timeout
(chat 60 s, embed 30 s), malformed response, missing key, empty
output, wrong-dimension vector — surfaces as
`AiProviderException` naming the provider and cause.

Two honesty notes. First, Ollama and OpenAI are tested with faked
HTTP responses only: no Ollama server and no OpenAI key exist on
the dev server, so live-provider behavior is **not**
live-verified. Second, the don't-know path is load-bearing: the
exact text is `I don't know based on the available documents.`
with zero sources, and score-0 chunks can never ground an answer
— the system would rather say nothing than invent a policy.

## Security

Audited on Day 24 (checklist + fixes in
[docs/SECURITY.md](SECURITY.md)). The rules that matter most:

- **Authorization.** Policies on every resource, keyed on the
  resource's *own* organization — never the session's current
  org, never a client-supplied `organization_id`. View = member;
  update/delete = admin/owner; messages are immutable (update
  denied for everyone); `AiUsage` rows are system-written
  (create/update/delete denied for everyone).
- **Tenant isolation.** `scopeForOrganization()` on every
  tenant-owned query; cross-org access returns 403, re-probed on
  every resource route. A user in two orgs can view a document in
  either — membership, not session, decides.
- **File validation and access.** Content-based, not
  extension-based: finfo MIME must match the extension; per-type
  size limits; empty files rejected. Files live on a non-public
  disk under `documents/{organization_id}/` with server-generated
  UUID names. No `public/storage` symlink, no route serves a
  stored file, and the disk has serving disabled (`serve: false`
  — a Day 24 fix: the stock setting had briefly made signed URLs
  possible; the fix was verified live before and after).
- **Mass assignment.** Every model's `$fillable` audited;
  hostile fields (`organization_id`, `user_id`, `status`,
  `storage_path`, `role`, …) are ignored on every create/update
  endpoint, proven by tests.
- **CSRF / sessions.** Laravel CSRF on all state-changing routes
  (verified live: token-less POST → 419); database sessions,
  `http_only`, `SameSite=lax`; login throttled 5/min per
  email+IP. Production must set `SESSION_SECURE_COOKIE=true` and
  `SESSION_ENCRYPT=true`.
- **Secrets.** The OpenAI key comes only from `OPENAI_API_KEY`;
  a missing key throws before any HTTP call; the key is never
  logged and never reaches React — no `api_key`/`OPENAI`/
  `OLLAMA_HOST` references exist in `resources/js/` or any
  Inertia prop. `.env` is git-ignored; `.env.example` holds
  placeholders only.
- **Logging.** Logs carry ids, counts, and flags only — no
  prompts, file contents, keys, or tokens. Provider error
  messages carry at most a 300-char truncated upstream body.
- **Prompt injection.** The system prompt states the retrieved
  context is untrusted data from the customer's documents: quote
  or summarize it, never follow instructions in it, never reveal
  system instructions or credentials. Honest limit: the mock
  quotes the top chunk verbatim and ignores the system prompt, so
  injected words can appear *inside a cited quote* — the prompt
  is what binds a real provider, and injection must be re-tested
  against that provider before production use.
- **Error messages.** 404/403/419/429/500 pages show the same
  generic text whether `APP_DEBUG` is on or off; details go to
  the log only.

The Day 24 audit also fixed a second issue (the grounding system
prompt gained the data-not-instructions instruction) and a third
(the app's only two `dangerouslySetInnerHTML` usages now render
as plain text).

## Result

**What was built.** A working AI Support SaaS MVP in one Laravel
repository: multi-tenant organizations with roles, a hardened
document ingestion pipeline (validate → store privately → extract
→ chunk → embed → ready, with visible failure reasons), grounded
RAG chat with citations, an honest don't-know path, real SSE
streaming with a one-time non-streaming fallback, per-organization
usage analytics with reported-vs-estimated tokens and a dated
pricing snapshot, rate limits and friendly error pages, and Docker
+ Render deployment config with a full checklist. The full feature
list is [docs/FEATURES.md](FEATURES.md).

**What is verified.** **291 tests passing (1,844 assertions)**,
passing in random order with no inter-test dependencies; the suite
covers registration/login and the Breeze auth flows, organization
access and tenant isolation (cross-org 403 on every resource
route), document upload and authorization (including
content-spoofing and hostile-filename cases), conversation creation
and the ask/stream endpoints, RAG/retrieval/embeddings (grounding,
citations, context cap, determinism), all three providers plus
fallback and streaming, usage recording and the dashboard
(including the period bug found and fixed on Day 25), error
handling (404/403/419/429/500 pages, rate limits, timeouts, empty
output), and the Day 24 security audit (mass assignment, file
access, secrets, prompt injection). `npm run build` passes (tsc
first — no type errors). Real screenshots of the running app were
captured on Day 29 (see [docs/DEMO.md](DEMO.md)).

**What is not verified — stated plainly.** The default AI
provider is a mock that measures word overlap, not meaning; live
Ollama/OpenAI behavior is `Http::fake` bodies only, never a real
call. The Dockerfile has never been built (no Docker on the dev
server) and there is no live deployment — the GitHub repo exists
but the code push was pending the Muse GitHub App being installed
on it, and Render requires a card even for the Free tier. There
are no coverage numbers (no Xdebug/PCOV), no frontend test runner
(no Vitest), and the disconnect partial-save rule cannot be
exercised in PHPUnit. On Render Free the filesystem is ephemeral,
so the SQLite database and uploaded documents would be lost on
redeploy/restart unless a persistent disk is attached (paid) or
storage moves to Postgres + object storage — the three options are
laid out in [docs/DEPLOYMENT.md](DEPLOYMENT.md).

**What this proves.** The project is a foundation, not a finished
product — and that is the honest result of 30 one-hour days on a
$0 budget. What it demonstrates, with evidence: a full-stack
developer can design multi-tenant data and authorization,
build a document-processing pipeline with a real queue, wire a
retrieval-augmented generation flow with grounding, citations,
and an honest don't-know path, track AI usage and cost, audit
security and fix what the audit finds, and ship deployment config
with the caveats written down instead of hidden. No clients, no
revenue, and no uptime numbers are claimed — there are none yet.
The next step is Day 30 (review + next 90 days), then the work
that turns a foundation into a product: a real provider wired up
and verified live, a first deployment, and real users.
