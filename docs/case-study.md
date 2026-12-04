# Case study — AI Support SaaS

**A self-initiated portfolio project. No client commissioned it. There are
no customers, no revenue, no testimonials, and no production users.**
It was built to demonstrate full-stack Laravel + React + LLM-integration
work, and everything below is written so a hiring manager or a
prospective client can check it against the repository instead of taking
my word for it.

| | |
|---|---|
| **What it is** | Multi-tenant SaaS where a business uploads its own documents and asks questions grounded in them — answers quoted from the documents, with sources named, or an honest "I don't know". |
| **Stack** | Laravel 13.45.0 · PHP 8.3.6 · React 18.3.1 · Inertia 2 · TypeScript 5 · Tailwind 3.4.19 · Breeze 2.4 · Vite 8 · SQLite (dev) · database queue · PHPUnit |
| **Built** | 54 one-hour days, $0 budget, under two 30-day plans (Days 1–30, then Days 31–60 — this case study is the Day 55 deliverable) |
| **Tests** | **418 passing (2,770 assertions)** — re-verified at the end of this document's day; see [Testing](#testing) |
| **Repository** | https://github.com/muhammadasim09666-lgtm/ai-support-saas (public) |
| **Live demo** | https://ai-support.srv2057507.hstgr.cloud — a Docker container on a Hostinger VPS; sign in with the public demo account `demo@example.com` / `demo-password` (owns fictional demo data only) |
| **Demo video** | [docs/demo/product-walkthrough.mp4](demo/product-walkthrough.mp4) — 2:00, 1280×720, silent with burned-in captions. **Draft** — recorded 2026-12-04, not yet approved for public use. Recording script: [docs/demo-script.md](demo-script.md) |
| **Screenshots** | [docs/demo/](demo/) (8 screens from the running app) and [public/images/landing/](https://github.com/muhammadasim09666-lgtm/ai-support-saas/tree/main/public/images/landing) (the three used on the landing page — local commit `481fa8f`, not on GitHub until the Days 31–60 push) |
| **Status** | Release candidate for the Week 3 scope (Day 51 quality gate, all green). Not a production service — see [Honest limitations](#honest-limitations) |

The earlier, shorter case study from the end of Days 1–30
(`docs/CASE_STUDY.md`) is superseded by this document and now just
points here. The numbers in it (291 tests, "no live deployment") are
out of date.

---

## The problem

Support staff answer the same questions over and over, and the answers
live in documents scattered across the business — refund policies,
manuals, FAQs, timetables. Hiring more support staff is expensive, and
a generic chatbot is worse than no chatbot when it invents answers: it
quotes policies that don't exist and sends people away with wrong
information.

A support AI is only useful if three things hold:

1. It answers from **your** documents, not from its training data.
2. It **shows its sources**, so a human can check the answer.
3. It says **"I don't know"** instead of guessing when the documents
   don't contain the answer.

There is a fourth requirement that only shows up once you have more
than one customer: **tenant isolation**. One business must never see
another business's documents, conversations, or usage — enforced
server-side, never by trusting anything the client sends.

The brief was to build the working foundation for that product — auth,
organizations, document upload and processing, grounded Q&A with
streaming, usage tracking, and a deployment story — in 30 days at one
hour a day, on a $0 budget, with no paid AI calls during development,
and then to spend a second 30 days making it reliable, demonstrable,
and portfolio-ready.

## Who it is for

The positioning decision (Day 52, full reasoning in
[docs/positioning.md](positioning.md)) is **small private training
institutes and coaching academies**: a handful of staff, usually one
person, retyping the same admission, fee, schedule, and policy answers
to prospective students over WhatsApp and email, every admission cycle.
Their documents already exist (prospectus, fee structure, timetables,
admission and refund policies, usually as PDFs); their questions are
factual lookups from those documents, not judgement calls and not live
data; they have no technical staff and no helpdesk to integrate with.
The staff member reads the answer in the app and pastes it into the
channel they already use.

That narrow choice is deliberate, and the exclusions are part of the
design: e-commerce support fails on live order data ("where is my
order?") this app cannot look up; software agencies' questions are
mostly debugging judgement, not document lookup; professional firms
carry liability this MVP's SQLite deployment does not warrant; larger
teams need ticketing, SLAs, and SSO that don't exist here. There is no
public website chatbot widget and no WhatsApp auto-reply — customers
never touch this app; staff do.

## What it does — the user journey

Sign in → organization → upload a document → watch it process →
ask a question → get a grounded answer with sources → review
conversation history → check usage. The full journey with acceptance
criteria is [docs/mvp-user-journey.md](mvp-user-journey.md); it was
walked end to end in a real browser on Days 44 and 51.

- **Organizations with roles.** A user belongs to one or more
  organizations (owner / admin / member). The current organization
  lives in the session, validated as a real membership; a new user
  gets a personal organization automatically. Rename and role changes
  are owner/admin-only, never self, never the owner (Day 43).
  Invitations are **not** built — the mailer is log-only and there is
  no real mailbox, so an invitation feature would be fake.
- **Documents.** Upload `.txt` / `.md` (2 MB) or `.pdf` (10 MB),
  content-validated (finfo MIME must match the extension), stored
  privately per organization under `documents/{org_id}/` with
  server-generated UUID filenames. Processing is a background job
  with visible status (`pending → processing → ready / failed`) and a
  human-readable failure reason. Duplicates are rejected by SHA-256
  content hash within an organization; a failed document can be
  retried (Day 34).
- **Chat.** Ask in a conversation thread; answers stream over SSE
  with a one-time fallback to the non-streaming endpoint if the stream
  fails before any delta. Every assistant message persists its sources
  (document, chunk, score, and PDF page / Markdown section where
  available). A failed ask can be safely retried — the retry
  re-answers the already-saved question instead of posting a second
  copy (Day 39).
- **History.** Conversations list newest first with titles set from
  the first question, local-time timestamps, message history capped at
  the latest 100 with a truncation note (Day 40).
- **Usage.** Requests, tokens, and estimated cost by day / model /
  provider, with provider-reported rows distinguished from estimates
  and estimated costs rendered approximately (`~$`, max 2 significant
  figures), never as exact figures (Day 42). There is no quota system
  — none is claimed.
- **Onboarding.** A first-run checklist on the dashboard
  (organization → upload → processing → ask) that disappears once a
  document is ready (Day 38).

## Architecture

One Laravel repository, no microservices. Thin controllers (validate
via Form Request, authorize via Policy), services for business logic,
Eloquent models scoped to the current organization, and a provider
abstraction so no caller knows which AI backend is running. Background
work goes through the database queue. The frontend is React via
Inertia — pages receive data as props only; no API key ever reaches
the browser. Full detail: [docs/ARCHITECTURE.md](ARCHITECTURE.md),
diagram [docs/architecture.svg](architecture.svg) (also as Mermaid in
the README).

```text
Browser (React 18 + Inertia 2)
  → routes/web.php (auth + verified + organization) — 42 routes
  → Controllers (Documents, Conversations, Usage, Organizations)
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

The data model (16 migration files, full detail in
[docs/DATABASE.md](DATABASE.md)): `users`, `organizations`,
`organization_user` (role owner/admin/member, unique per org+user),
`documents` (status pending/processing/ready/failed,
`failure_reason`, `extracted_text`, `content_hash`), `document_chunks`
(`chunk_index`, content, metadata, `embedding` JSON), `conversations`,
`messages` (role user/assistant/system, `metadata` JSON holding
sources), `ai_usage` (tokens, `estimated_cost` decimal(10,6),
`is_estimated`). Every tenant-owned entity carries `organization_id`;
the membership role lives on the pivot, not on `users`. Tenant scoping
is an explicit `scopeForOrganization()` on each model — no global
scope, so nothing is silently filtered or silently unfiltered.

Deliberate trade-offs, made for the $0 budget and the one-hour-a-day
pace:

- **SQLite + database queue/cache/session** in dev instead of
  PostgreSQL/Redis. The documented migration path is Postgres +
  pgvector for retrieval at scale; the brute-force cosine scan in PHP
  is fine for tens to low-thousands of chunks (measured: ~0.92 s per
  ask at 2,500 chunks; ~4–5 s at 12,500 — see
  [Performance](#performance)).
- **A deterministic mock embedding provider** (hashed bag-of-words,
  384 dims) so the whole pipeline runs with no external calls and no
  key. It measures word overlap, not meaning — it is plumbing, not a
  production provider.
- **No chart library, no shadcn/ui, no new dependencies** during the
  build. The usage dashboard uses proportional CSS bars; the stack is
  the stock Breeze 2.4 React starter (React 18, Inertia 2, Tailwind 3)
  rather than the plan's React 19 / Inertia 3 / Tailwind 4 targets —
  a future upgrade, not forced into the foundation.

## Implementation — how it was built

One plan day at a time, each day verified before the next started (the
day-by-day record with test counts is
[docs/BUILD_LOG.md](BUILD_LOG.md)). The shape of the work:

- **Days 1–3 — Foundation.** Environment audit (PHP 8.3.6, Composer
  2.11.3, Node 24, no Postgres/Redis/Ollama/Docker — SQLite + database
  drivers + mocked AI as the $0 fallbacks), Laravel + Breeze
  React/Inertia scaffold, local git, architecture written before any
  feature code.
- **Days 4–8 — Shell, data, tenancy, authorization.** Dashboard shell
  with fixed sidebar and mobile drawer; the database design;
  `OrganizationContext` with `EnsureOrganization` middleware;
  resource policies keyed on each resource's *own* organization.
- **Days 9–13 — Documents end to end.** Upload UI; hardened upload
  backend; the `ProcessDocument` job (3 tries, backoff 10/30/60 s,
  timeout 120 s); text extraction (txt/md normalization,
  `pdftotext -layout` for PDF); deterministic chunking (1,000 chars /
  200 overlap, word-boundary windows, idempotent under retries).
- **Days 14–17 — Embeddings, retrieval, RAG, providers.** The
  embedding strategy decision (SQLite + JSON column + cosine in PHP,
  [docs/EMBEDDINGS.md](EMBEDDINGS.md)); `RetrievalService` (org-scoped,
  top-k 5); `RagService` with a grounding system prompt and a mock chat
  client that quotes the top chunk verbatim; then the unified
  `AiProvider` interface with Mock, Ollama, and OpenAI implementations
  plus an opt-in fallback provider.
- **Days 18–20 — Chat.** Conversations/messages endpoints; the React
  chat UI (conversation list, thread, optimistic send, sources
  persisted in message `metadata`); real SSE streaming (`delta` /
  `done` / `error` events, one-time non-streaming fallback).
- **Days 21–25 — Usage, dashboard, errors, security, tests.**
  `AiUsageService` with reported-vs-estimated tokens and a dated
  pricing snapshot; the usage dashboard; friendly error pages and rate
  limits; a full security review (three real fixes); a testing pass
  that added 23 tests and found a real bug (usage `recent()` ignoring
  the selected period, fixed with a regression test).
- **Days 26–30 — Polish, production readiness, portfolio.** UI polish
  (shared `PageHeader`, standardized tables, branded landing page,
  accessibility fixes); Docker + Render deployment config; the
  portfolio README; the first case study.
- **Days 31–37 — Audit and stabilize.** A 407-line repo audit
  ([docs/day-31-audit.md](day-31-audit.md)) that found three top
  blockers (no real provider ever verified; demo proof invisible on
  GitHub + no demo seeder; no first-run onboarding) plus ESLint failing
  on 151 prettier errors, a stale review doc, no duplicate handling,
  no failed-doc retry, and chunks without page/section metadata. The
  week closed each of those except the real-provider verification:
  journey doc, cross-tenant tests, duplicate detection + retry, source
  references with page/section, a 14-case RAG evaluation set, and the
  quality gate (ESLint fixed, README corrected).
- **Days 38–44 — Make it usable.** Onboarding checklist, safe chat
  retry, conversation-history fixes (including a real "Untitled
  conversation" bug where the thread header never updated without a
  reload), knowledge-base management (orphan-safe delete), honest usage
  view, organization settings, and a first-time-user walkthrough in a
  real browser that caught a showstopper: a fresh user's dashboard was
  blank white because the onboarding component called a Ziggy route
  name that doesn't exist.
- **Days 45–51 — Reliability, security, demo readiness.** Security
  review + login-throttle fix, rate limiting, AI failure handling,
  performance review (measured first, see below), accessibility +
  responsive review, synthetic demo data, and the release-candidate
  quality gate — all green (see [docs/release-candidate.md](release-candidate.md)).
- **Days 52–54 — Portfolio.** Positioning, landing page draft, and
  the 2-minute demo video.

Two things about the process are worth stating plainly. First,
verification was test + curl based on every day — no visual browser
check existed until Day 29, when real headless-Chrome screenshots were
finally captured. Second, the dev server wiped PHP ten times through VM
resets during this sprint (the recovery recipe is
[docs/PHP-REINSTALL.md](PHP-REINSTALL.md)); nothing in the project
depended on the wiped packages surviving.

## Document pipeline

| Stage | What happens |
|---|---|
| **Validate** | Form Request + a content-based file rule: finfo MIME must match the extension (`.txt` → `text/plain`, `.md` → `text/plain`/`text/markdown`, `.pdf` → `application/pdf`), so a renamed script fails even with an allowed extension. Per-type size limits (txt/md 2 MB, pdf 10 MB); empty files rejected. A client-supplied `organization_id` is never read — the current org comes from the session. |
| **Store** | Non-public `local` disk (`storage/app/private`), `documents/{organization_id}/`, server-generated UUID filename. The original filename is metadata only, never in the path, so a hostile name such as `../../evil.php` cannot escape the org directory. Store-file + create-record are wrapped so a DB failure deletes the just-stored file. |
| **Extract** | `ProcessDocument` job (tries 3, backoff 10/30/60 s, timeout 120 s). txt: read + normalize; md: light deterministic markdown strip; pdf: `pdftotext -layout` via Symfony Process (array args, 30 s timeout). Empty/corrupt/unsupported input throws → document `failed` with a reason. |
| **Chunk** | Deterministic sliding window, 1,000 chars with 200 overlap (env-overridable). Windows end at word boundaries; a word longer than the chunk is hard-split. Each chunk records `char_start` / `char_end` / `length` / `word_count`, and content is exactly `text[char_start..char_end)`. Idempotent under job retries. |
| **Embed** | One vector per chunk, stored as JSON on `document_chunks.embedding` with model + dimensions in metadata. Default provider is the deterministic hashed bag-of-words mock (`mock-bow-384`, 384 dims, L2-normalized). **Not semantic search** — word overlap, not meaning. Embeddings are batched: `embedMany()` in batches of 100 (Day 48 — was one HTTP call per chunk). |
| **Ready** | Chunk storage, embedding storage, and the ready move happen in one transaction and are idempotent under retries. `ready` means processed, chunked, and embedded. A document already `ready`/`failed` is skipped on duplicate dispatch. |

## RAG approach

Retrieve → ground → answer, with the don't-know path as a first-class
outcome, not an afterthought.

| Stage | What happens |
|---|---|
| **Retrieve** | Embed the question, cosine-score the **current organization's
  `ready` chunks only**, return top-k (default 5), ties broken by chunk id. Null/wrong-dimension embeddings are skipped, never a crash. Brute-force scan in PHP — the documented scaling limit (see Performance). |
| **Context** | Numbered source blocks (`[1] Refund policy (chunk #0, score 0.87)` + verbatim content), whole chunks only, capped at 8,000 chars (`RAG_MAX_CONTEXT_CHARS`) with a note recording how many chunks were omitted. |
| **Answer** | The system prompt requires answering only from the context with `[n]` citations, and treats retrieved text as **data, never instructions**. No usable chunks → the exact don't-know text `I don't know based on the available documents.` with zero sources. Score-0 chunks can never ground an answer. |
| **Sources** | Citations carry document, chunk index, and score; PDF page numbers (from `pdftotext` form-feeds — a one-page PDF reports no page, never a fake "p. 1") and Markdown section headings are stored in chunk metadata and shown in the chat UI (Day 35), e.g. `[1] Guide (p. 2, § Shipping, chunk #0, score 0.87)`. |
| **Stream** | Same retrieval/context/prompt as the non-streaming answer; deltas yield the full answer. SSE events: `delta` / `done` / `error`. A provider failure mid-stream saves nothing; a client disconnect saves the partial text accumulated so far (best-effort, documented — it cannot be exercised in PHPUnit). |

**Providers** ([docs/AI-PROVIDERS.md](AI-PROVIDERS.md)) — one
interface, `AiProvider` (`chat`, `generateStructured`, `embed`,
`embedMany`, plus `chatStream`): `mock` (default, extractive quote of
the top chunk, no reasoning), `ollama` (llama3.1 chat,
nomic-embed-text 768 dims), `openai` (gpt-4o-mini,
text-embedding-3-small 1,536 dims). Selected by `AI_PROVIDER`;
unknown provider throws. Fallback is opt-in (`AI_FALLBACK_PROVIDER`,
default off — fail loudly, never silently downgrade to mock) and only
triggers if the primary fails before its first streamed chunk. Every
failure — HTTP error, timeout (chat 60 s, embed 30 s), malformed
response, missing key, empty output, wrong-dimension vector — surfaces
as `AiProviderException` naming the provider and cause. Since Day 47,
a provider HTTP 429 gets its own exception and its own user message
("The AI service is busy right now — please try again in a moment")
instead of being swallowed into the generic 502.

**What the evaluation set proves — and what it doesn't.**
[docs/rag-evaluation.md](rag-evaluation.md) is a 14-case deterministic
set (fact lookup, multi-fact, unanswerable, similar wording,
conflicting facts, prompt injection, section traceability, empty
corpus, pending-doc exclusion, cross-org isolation, chunk precision,
synonym gap): **14 passed, 69 assertions**. It proves plumbing:
retrieval ranking, org scoping, the don't-know path, citation mapping,
and the data-not-instructions rule as far as a quoting mock can show
it. It does **not** prove model quality. Four cases are pinned
**mock limits** — the test records the mock's actual deficient
behavior so the gap is visible: multi-fact questions get only the top
chunk quoted (no synthesis); a question about a *refurbished* warranty
is wrongly answered with the general warranty length (lexical overlap
can't tell them apart); two conflicting documents are silently
resolved by chunk-id tie-break with no conflict surfaced; and a
paraphrased question ("return an item for my money back") scores
exactly 0.0 against a refund policy because "return" never appears in
the fixture (the synonym gap). Re-running this set against a real
provider is the Week 2 job in [docs/NEXT-90-DAYS.md](NEXT-90-DAYS.md);
the expected answers there will differ on exactly those cases.

## Tenant isolation

The rule from the plan, enforced everywhere: a user must never read
another organization's data, and no tenant ID supplied by the client
is ever trusted.

- Policies on every resource, keyed on the resource's *own*
  organization — never the session's current org, never a
  client-supplied `organization_id`. View = member; update/delete =
  admin/owner; messages are immutable (update denied for everyone);
  `AiUsage` rows are system-written (create/update/delete denied for
  everyone).
- `scopeForOrganization()` on every tenant-owned query; retrieval
  filters on `organization_id` **and** document status `ready` in SQL.
  A user in two orgs can view a document in either — membership, not
  session, decides.
- **Proven, not asserted:** Day 33's `CrossTenantAccessTest` (5
  tests) plus the Day 45 extension that probes every resource route,
  and EVAL-12 in the RAG evaluation set (Org A with no documents gets
  don't-know while Org B gets the answer). Cross-org access returns
  403. A Day 45 rename hostile-field probe confirmed `organization_id`
  and friends are ignored on update endpoints.
- **Delete is orphan-safe** (Day 41): chunks are deleted in the same
  transaction as the document, the file is deleted after the row is
  gone, and an in-flight job no-ops on a deleted document.

## Usage tracking

Every AI request writes an `ai_usage` row in the same transaction as
the assistant message: provider, model, request type (chat /
embedding), token counts, cost, and whether the numbers are estimated.
Provider-reported tokens are used when the provider reports them;
otherwise tokens are estimated from character counts and the row is
badged `is_estimated` — the UI never presents an estimate as exact.
Costs come from a pricing snapshot in `config/ai.php` dated
**2026-12-03** (gpt-4o-mini $0.15/$0.60 per 1M tokens,
text-embedding-3-small $0.02, Ollama/mock $0.00); a test fails loudly
if the config and the docs drift apart. The dashboard shows requests,
tokens, and approximate cost by day/model/provider, with a
period-aware empty state ("No usage in this period" vs "No AI usage
yet") and a footnote naming the pricing snapshot date.

The demo makes the honesty visible: the seeded usage is 9 rows (3
embedding + 6 chat), every row estimated because the mock provider
reports no token counts, and the video's usage page shows the amber
notice "Includes 11 estimated rows — the provider did not report
token counts for them, so tokens were estimated from character counts
and the cost is approximate."

## Security

Audited Day 24 ([docs/SECURITY.md](SECURITY.md)) and re-audited Day 45
([docs/security-review.md](security-review.md)) with the Day 24 fixes
re-verified still holding. No high-risk issue was found in either
review. The rules that matter most:

- **Authorization** — as above; every resource route probed for
  cross-org access.
- **File validation and access** — content-based MIME, per-type size
  limits, empty files rejected; non-public disk, UUID names, no
  `public/storage` symlink, no route serves a stored file, disk
  serving disabled (`serve: false`).
- **Mass assignment** — every model's `$fillable` audited; hostile
  fields (`organization_id`, `user_id`, `status`, `storage_path`,
  `role`, …) ignored on every create/update endpoint, proven by tests.
- **CSRF / sessions** — Laravel CSRF on all state-changing routes
  (verified live: token-less POST → 419); database sessions,
  `http_only`, `SameSite=lax`; production sets
  `SESSION_SECURE_COOKIE=true`.
- **Secrets** — the OpenAI key comes only from `OPENAI_API_KEY`; a
  missing key throws before any HTTP call; the key is never logged
  and never reaches React — no `api_key` / `OPENAI` / `OLLAMA_HOST`
  references exist in `resources/js/` or any Inertia prop. `.env` is
  git-ignored; `.env.example` holds placeholders only.
- **Logging** — ids, counts, and flags only; no prompts, file
  contents, keys, or tokens. Provider error bodies are truncated to
  300 chars at most and never reach users.
- **Prompt injection** — the system prompt states the retrieved
  context is untrusted data from the customer's documents: quote or
  summarize it, never follow instructions in it, never reveal system
  instructions or credentials. Honest limit: the mock quotes the top
  chunk verbatim and ignores the system prompt, so injected words can
  appear *inside a cited quote* — the prompt is what binds a real
  provider, and injection resistance must be re-tested against that
  provider before production use (EVAL-07/EVAL-08 pin the mock's
  behavior; Day 47 asserts the prompt rule on actual outbound
  requests).
- **Error messages** — 404/403/419/429/500 pages show the same
  generic text whether `APP_DEBUG` is on or off; details go to the
  log only.

Two findings from the Day 45 review, both fixed in the same week:
**M-1 (medium)** — the login throttle key was `email|ip()`, and with
`trustProxies('*')` a spoofed `X-Forwarded-For` header changed
`request()->ip()`, letting an attacker burn through the throttle
(proven empirically); fixed Day 46 by keying the login throttle on
the email alone, with a documented trade-off (a known email's 5/min
budget can be burned by an attacker — a 1-minute login denial) and
new register + password-reset limiters (5/min per email + 10/min per
IP). **L-1 (low)** — the public landing footer disclosed the Laravel
and PHP versions; removed Day 53.

## Rate limiting and failure handling

- Login 5/min per email; register and password-reset 5/min per email
  + 10/min per IP; AI ask and upload endpoints share their own
  buckets (Day 46). Retry endpoints share the ask/upload buckets, so
  a retry cannot bypass the limit.
- Provider failures are mapped, not swallowed: timeout → 502 with a
  plain message; HTTP 429 → its own exception and message (Day 47);
  malformed/empty responses, missing keys, and wrong-dimension vectors
  all surface as named `AiProviderException`s. Embed failure during
  processing marks the document `failed` with a reason instead of
  leaving it stuck at `processing`.
- The queue job retries transient failures (3 tries, backoff 10/30/60
  s); only the final failure marks the document `failed`.

## Performance

Measured first, fixed only what the numbers proved (Day 48,
[docs/performance.md](performance.md), reproducible via
`tests/Feature/PerformanceReviewTest.php` — 8 tests, 28 assertions).
Query counts, write counts, and HTTP call counts are the stable
metrics; wall-clock times on the shared dev VM vary run to run.

| Area | Before | After |
|---|---|---|
| Embedding calls for a 23-chunk document | 23 POST /embeddings calls (one per chunk) | 1 call (`embedMany`, batches of 100) |
| Chunk writes for a 465-chunk document | 930 writes (create, then update with the vector) | 465 writes (embedding computed before insert) |
| Retrieval at 2,500 chunks | 1.41 s median | 0.92 s median (~35% faster — lean scan: score on `id`/`document_id`/`embedding` only, hydrate only the top-k winners) |
| Usage page `hasAnyUsage` | second full totals aggregate | one indexed `EXISTS` lookup |
| Dashboard / Documents / Conversations / Usage pages | 12 / 8 / 7 / 13 queries, flat — no N+1 found | unchanged (already fine) |

Deliberately not changed: the brute-force cosine scan is still
O(chunks) — a 10 MB PDF (~12,500 chunks) costs ~4–5 s per ask on the
dev box, a scaling limit to plan around (pgvector is the documented
path), not a bug to patch in an hour. Lists are all bounded
(documents and conversations 10/page, messages latest 100, usage
recent 15); the documents list polls every 5 s only while something
is pending/processing, then stops.

## Accessibility and responsive design

Reviewed Day 49 in a real headless-Chrome session (no mobile overflow
at 390 px, 0 page errors): skip link that moves focus to main, visible
focus rings on nav/menu buttons, drawer focus management, Escape
closes the user menu, the delete dialog is named by `DialogTitle`,
chat timestamps fixed to a 5.10:1 contrast ratio (AA pass), the
"Thinking" bubble carries `role=status`, and skeleton loaders are
`aria-hidden`. Honest limit: no real screen-reader pass has been done
— none is available in this environment.

## Demo and evidence

- **Video:** [docs/demo/product-walkthrough.mp4](demo/product-walkthrough.mp4),
  2:00, 1280×720, silent with burned-in captions — a real walkthrough
  in headless Chrome against a scratch copy (fresh database, seeded
  demo data): landing page → sign in → dashboard → knowledge base →
  upload a new "Warranty & Repairs Policy" document → watch it flip to
  Ready → ask "How long is the warranty and what does it cover?" →
  streamed answer quoted from the document with a `[1]` citation →
  conversation history → usage page. Full shot list and narration in
  [docs/demo-script.md](demo-script.md). **Draft** — no voiceover yet,
  one caption briefly overlaps the chat composer, and Jackson has not
  approved it for public use.
- **Demo data:** `php artisan db:seed --class=DemoSeeder` creates one
  fictional organization, **Northwind Outfitters (Demo)** — a made-up
  outdoor-gear shop — with 3 documents, 3 conversations (6 questions,
  6 grounded answers), and 9 usage rows, timestamps staggered over 7
  days. Documents run through the real pipeline and conversations are
  answered by the real `RagService`, so sources are genuine; the
  seeder asserts the top source is the intended document for every
  question and aborts loudly if a document never reaches `ready` or a
  question can't be grounded. An amber "Demo data" banner shows on
  every authenticated page. Seeding refuses to run unless
  `AI_PROVIDER=mock`, so it can never trigger a real (possibly paid)
  provider call. Full detail: [docs/demo-data.md](demo-data.md).
  **Note the mismatch:** the product is positioned for training
  institutes, but the demo is a shop — kept deliberately, because the
  live VPS demo the landing page points to is still Northwind, and a
  re-skinned local video would show a different demo from the one a
  viewer can actually open. The landing page says so explicitly.
- **Live deployment:** https://ai-support.srv2057507.hstgr.cloud,
  live since 2026-12-03 in its own Docker container on the owner's
  Hostinger VPS (127.0.0.1:8081:80, named volumes for database and
  storage, `.env` mounted read-only, Traefik + Let's Encrypt), deployed
  without touching the nine pre-existing containers on that host. The
  deploy found and fixed three real repo defects (missing `libxml2-dev`
  in the Dockerfile, the entrypoint never applying
  `APACHE_DOCUMENT_ROOT`, and the database directory needing a
  `www-data` ownership fix). Full record:
  [docs/DEPLOYMENT.md](DEPLOYMENT.md).
- **Landing page:** Day 53 draft for the institute owner — headline
  "Stop retyping the same answers. Ask your institute's documents
  instead.", the problem in their words, three benefits tied to built
  features, genuine screenshots, a demo CTA to the live VPS, honest
  limitations stated on the page, and an explicit "contact method to
  be set by the owner" placeholder instead of an invented address.
  No testimonials, logos, metrics, or integrations are claimed
  anywhere.

## Testing

**418 tests passing (2,770 assertions)** at the Day 51 gate, re-run
at the end of this day with the same result (see Verification in the
commit message). The suite is classic PHPUnit, class-based — there is
no Pest, no Vitest, and no coverage numbers (no Xdebug/PCOV).

What the suite covers: registration/login and the Breeze auth flows;
organization access and tenant isolation (cross-org 403 on every
resource route); document upload and authorization (including
content-spoofing and hostile-filename cases); duplicate detection and
failed-document retry; conversation creation and the ask/stream
endpoints; RAG/retrieval/embeddings (grounding, citations, context
cap, determinism, the 14-case evaluation set); all three providers
plus fallback and streaming; failure mapping (timeouts, 429s,
malformed responses, embed failures); usage recording and the
dashboard (including the period bug found and fixed on Day 25);
rate limits; error pages (404/403/419/429/500); mass assignment,
file access, secrets, and prompt injection; performance regression
tests (query counts, write counts, call counts, retrieval timing);
and a frontend route-name scan that catches the exact class of bug
that blanked the fresh-user dashboard on Day 44.

What the suite does **not** cover: no frontend test runner (React
behavior is verified by headless-Chrome walkthroughs on Days 44 and
51, not by unit tests); no coverage percentage; the disconnect
partial-save rule cannot be exercised in PHPUnit; and every
live-provider test is `Http::fake` — no real Ollama/OpenAI call has
ever run.

Supporting gates, all green at the Day 51 release candidate and
re-run for this day: `npx tsc --noEmit`, `npx eslint resources/js`,
`npm run build`, and clean-database migrations (16 migration files
apply from an empty database, no errors).

## Honest limitations

Read this before using the project as proof of anything. Every item
here is a known, documented gap — not a surprise waiting for a client
to find.

1. **The default AI provider is a word-overlap mock, not semantic
   search and not reasoning.** It quotes the top retrieved chunk
   verbatim. No real Ollama/OpenAI call has ever run against this
   app. Until a real provider is verified live, nothing here proves
   LLM answer quality — only retrieval plumbing, grounding, citations,
   and the don't-know path. The four mock-limit evaluation cases
   (multi-fact synthesis, over-answering on similar wording, silent
   conflict resolution, the synonym gap) are the concrete shape of
   that gap.
2. **No customers, no revenue, no testimonials, no metrics.** The
   positioning, landing page, and outreach drafts are portfolio work
   for a first client, not evidence of a market.
3. **The demo is fictional and a draft.** Northwind Outfitters does
   not exist; the video is silent, unapproved, and shows a shop while
   the product is positioned for training institutes.
4. **Demo assets are local-only.** The 10 files in `docs/demo/` were
   never pushed to GitHub, so the README links to them 404 there.
   Hosting is a pending decision.
5. **No quota system, no invitations, no public API, no chat widget,
   no WhatsApp/email integration.** The product answers from uploaded
   documents only, for staff, inside the app.
6. **Scaling limits are real.** Retrieval is a brute-force PHP scan
   (~4–5 s per ask at ~12,500 chunks); the queue is a database queue
   with no supervisor; the live deployment is a single container with
   SQLite. Fine for a demo and a first small client; not an enterprise
   claim.
7. **Stack is behind the plan's preferred baseline** — React 18.3.1
   (not 19), Inertia 2 (not 3), Tailwind 3.4.19 (not 4), no shadcn/ui.
   Deliberately not upgraded: the working app was not churned to match
   a version number.
8. **Accessibility was checked in a browser, not with a screen
   reader.** No real screen-reader pass exists.
9. **The pricing snapshot is dated 2026-12-03.** If provider prices
   change, `config/ai.php` and the docs must be updated together (a
   test fails loudly if they drift).
10. **Days 31–54 commits are not yet pushed to GitHub** (the owner's
    "push later" choice). The public repo is at the Day 30 state plus
    the deploy fixes; everything after that exists locally only.

## What this proves

The project is a foundation with a release-candidate gate behind it,
not a finished product — and that is the honest result of 54 one-hour
days on a $0 budget. What it demonstrates, with evidence a reader can
verify in the repo:

- designing multi-tenant data and authorization, and **proving** the
  isolation with tests on every resource route rather than asserting it;
- building a document-processing pipeline with a real queue, content
  validation, private storage, duplicate detection, and failure
  recovery;
- wiring retrieval-augmented generation with grounding, traceable
  citations, and an honest don't-know path — and writing down, in a
  repeatable evaluation set, exactly where the mock provider falls
  short instead of hiding it;
- tracking AI usage and cost honestly, distinguishing reported from
  estimated figures and refusing false precision;
- auditing security twice and fixing what the audits found, including
  a throttle bypass proven empirically before it was fixed;
- measuring performance before optimizing, and leaving the measured
  scaling limit documented instead of patched over;
- deploying to a live VPS in an isolated container without disturbing
  the nine services already running there;
- and producing a demo, a landing page, and positioning that state
  their own limits on the page.

The next step is the work that turns a foundation into a product: a
real provider wired up and verified live, a first deployment review,
and real users. That is Days 56–60 (service packages, Upwork/Fiverr/
LinkedIn drafts, prospect research, and the Days 61–90 plan) and the
Week 2 Ollama verification in [docs/NEXT-90-DAYS.md](NEXT-90-DAYS.md).

---

*Written 2026-12-04 as the Day 55 deliverable. Every number in this
document was taken from the repository on that date: test counts from
the suite run at the end of this day, timings from
[docs/performance.md](performance.md), evaluation results from
[docs/rag-evaluation.md](rag-evaluation.md), and file paths as they
exist in the tree. If a number has changed since, the suite and the
linked documents are the source of truth, not this page.*
