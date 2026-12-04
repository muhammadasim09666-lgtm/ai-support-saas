# Month review — AI Support SaaS MVP (Day 30, 2026-12-03)

**What this is:** the review the 30-day plan asks for on Day 30.
Every verdict below is answered with evidence from the code, the
tests, or the docs — not from memory. Where the evidence is thin,
the verdict says so.

**The month in one paragraph.** In 30 one-hour days on a $0
budget, the project went from an empty folder to a working,
tested, documented AI Support SaaS MVP in one Laravel repository:
multi-tenant organizations with roles, a hardened document
pipeline (validate → store privately → extract → chunk → embed →
ready), grounded RAG chat with citations and an honest don't-know
path, real SSE streaming, per-organization AI usage tracking with
a dated pricing snapshot, rate limits and friendly error pages,
Docker deployment config (VPS live since 2026-12-03; the
Render config is superseded), a portfolio README, a case
study, and a real demo (8 screenshots + 32-second video) that
caught a real UI bug. The code is on GitHub
(https://github.com/muhammadasim09666-lgtm/ai-support-saas,
261 files pushed 2026-12-03). What the month did **not**
produce: a real AI provider call, a client,
or any income. [Updated Day 37, 2026-12-04: the live deployment
arrived the same evening as Day 30 — the app is live at
https://ai-support.srv2057507.hstgr.cloud on a Hostinger VPS
(own Docker container, Traefik, Let's Encrypt).] Those are the
next 90 days' work — see
[docs/NEXT-90-DAYS.md](NEXT-90-DAYS.md).

**Numbers that are real:** 291 tests passing (1,848 assertions),
15 migrations, 270 tracked files in local git (261 pushed —
the 9 demo binaries were excluded from the push), 30 plan days
+ 1 bug-fix commit, 0 dollars spent, 0 production users.

---

## Technical checks

### Can I build Laravel + React applications?

**Yes — with evidence.** A full Breeze React/Inertia app:
`routes/web.php` (auth + verified + organization middleware),
thin controllers (`DocumentsController`,
`ConversationsController`, `UsageController`,
`OrganizationsController`), React pages under
`resources/js/Pages/` (Dashboard, Documents, Conversations,
Usage, Organizations), shared `AuthenticatedLayout` with a
fixed sidebar and mobile drawer, and a branded landing page
(`WelcomeController`). 15 migrations define the data model
(`docs/DATABASE.md`). `npm run build` passes with `tsc` first —
no type errors.

**Honest limit:** the stack is React 18.3.1 / Inertia 2 /
Tailwind 3, not the plan's React 19 / Inertia 3 / Tailwind 4,
and there is no shadcn/ui. The React/TSX layer has no test
runner (no Vitest) — it is covered only by `tsc` and by
server-side Inertia props tests that assert exactly what each
page receives.

### Can I integrate an LLM?

**Yes, as code — not yet as a live call.** One interface,
`AiProvider` (`chat`, `generateStructured`, `embed`,
`embedMany`, `chatStream`), with three implementations:
`MockAiProvider`, `OllamaAiProvider` (llama3.1 chat,
nomic-embed-text), `OpenAiAiProvider` (gpt-4o-mini,
text-embedding-3-small), plus an opt-in `FallbackAiProvider`
that only triggers before the first streamed chunk.
`tests/Feature/AiProvidersTest.php` has 42 tests asserting
request shapes, timeouts, malformed responses, wrong-dimension
vectors, missing-key behavior, and streaming (NDJSON/SSE).
Every failure surfaces as `AiProviderException` naming the
provider and cause. Full detail in
[docs/AI-PROVIDERS.md](AI-PROVIDERS.md).

**Honest limit:** all of it is tested with `Http::fake`
bodies only. No Ollama server and no OpenAI key exist on this
dev server, so live-provider behavior has **never been
verified** — no real chat call, no real embedding call, no
real streaming call. The default provider is an extractive
mock that quotes the top chunk verbatim; it does no reasoning
at all. "Can integrate an LLM" is proven at the code level
only.

### Can I build RAG?

**Yes.** The full pipeline runs end to end and is tested at
every stage: `DocumentTextExtractor` (txt/md normalization,
`pdftotext -layout` for PDF), `DocumentChunker`
(deterministic 1,000-char / 200-overlap sliding window,
word-boundary windows, idempotent under retries),
`EmbeddingProvider` (one vector per chunk, JSON on
`document_chunks.embedding`), `RetrievalService` (org-scoped,
ready-only chunks, cosine top-k 5, ties by chunk id), and
`RagService` (numbered source blocks, whole chunks only,
8,000-char context cap, `[n]` citations, exact don't-know
text `I don't know based on the available documents.` when
nothing relevant exists). Tests: `ChunkingTest` (13),
`EmbeddingsTest` (15), `RetrievalTest` (15), `RagServiceTest`
(12). The demo proves it in the browser: two questions in
one thread answered from two different documents, each with
its source cited (`docs/DEMO.md`).

**Honest limit:** the default embedding provider
(`mock-bow-384`, 384 dims) is a deterministic hashed
bag-of-words — it measures **word overlap, not meaning**.
That is not semantic search, and the README and case study
say so in plain terms. Retrieval is a brute-force cosine scan
in PHP (fine for tens to low-thousands of chunks; pgvector is
the documented migration path). The grounding system prompt
treats retrieved text as data, never instructions — but the
mock ignores the prompt and quotes chunks verbatim, so
injected words can appear inside a cited quote; injection
must be re-tested against a real provider before production
use (see [docs/SECURITY.md](SECURITY.md), residual risks).

### Can I implement queues?

**Yes.** The database queue drives document processing:
`ProcessDocument` (3 tries, backoff 10/30/60 s, timeout
120 s) runs verify → extract → chunk → embed → `ready`, with
failures marking the document `failed` and a human-readable
reason shown in the UI. `ProcessDocumentTest` (6) covers the
job; `ErrorHandlingTest` covers the permanently-failing job
landing in `failed_jobs`. The demo's three documents were
processed by the real job. `docs/DEPLOYMENT.md` wires
`queue:work` into the container entrypoint.

**Honest limit:** there is no queue supervisor, and the
database queue is the $0 dev choice (no Redis). [Updated Day
37: the app runs in a VPS container, not on Render, so there
is no spin-down — but the worker is still backgrounded in the
container with no supervisor, so if it dies an upload sits at
`pending` until the container restarts.]

### Can I track AI usage?

**Yes.** `AiUsageService` is the single writer: one
`AiUsage` row per successful request, with provider-reported
token counts when the provider reports any
(`is_estimated: false`) and a `ceil(chars / 4)` estimate
flagged `is_estimated: true` otherwise — a row is never a
mix, and token counts are never invented. Costs come from a
pricing snapshot dated 2026-12-03 in `config/ai.php`
(gpt-4o-mini $0.15 in / $0.60 out per 1M tokens,
text-embedding-3-small $0.02 in, Ollama/mock $0.00),
rounded to 6 decimals. The `/usage` dashboard shows totals,
by-day (zero-filled), by-model, by-provider, by-request-type,
and the 15 most recent requests, all org-scoped with a
7/30/all filter that every section respects. Tests:
`AiUsageServiceTest` (15), `UsageDashboardTest` (10).
Full detail in [docs/USAGE.md](USAGE.md).

**Honest limit:** estimates are character-count guesses, not
real tokens — every row the mock provider produces is an
estimate. The pricing snapshot is dated and will go stale;
nothing fetches prices from the network. The dashboard's
"recent requests" once ignored the selected period (a real
bug, found on Day 25 and fixed with a regression test).

### Can I secure tenant data?

**Yes — audited, with three real fixes.** Five policies
(`OrganizationPolicy`, `DocumentPolicy`,
`ConversationPolicy`, `MessagePolicy`, `AiUsagePolicy`),
keyed on each resource's *own* organization, never the
session's current org and never a client-supplied
`organization_id`. `scopeForOrganization()` on every
tenant-owned query. Cross-org access returns 403, re-probed
on every resource route (`TenantIsolationTest` 16,
`AuthorizationTest` 7, `SecurityReviewTest` 17). The Day 24
audit found and fixed three real issues: the stock `local`
disk had `serve: true`, so signed URLs could have served
private files (verified live before and after the fix);
the grounding prompt lacked the data-not-instructions rule;
and the app's only two `dangerouslySetInnerHTML` usages now
render as plain text. Files are content-validated (finfo
MIME must match the extension), stored under UUID names on a
non-public disk, and never served by any route. Mass
assignment is audited and probed with hostile fields on every
create/update endpoint. CSRF verified live (token-less POST
→ 419). Secrets: the OpenAI key comes only from env, is never
logged, and never reaches React. Full audit in
[docs/SECURITY.md](SECURITY.md).

**Honest limit:** the mock prompt-injection limit above
(injected words can appear inside a cited quote). Session
cookie security (`SESSION_SECURE_COOKIE`,
`SESSION_ENCRYPT`) is a deployer setting, not code. Any
authenticated user can create organizations (by design, Day
7). There is no org-deletion UI and no member management yet.

### Can I test the application?

**Yes.** 291 tests passing (1,848 assertions) in ~9 seconds,
passing in random order with no inter-test dependencies. The
coverage matrix is in [docs/TESTING.md](TESTING.md): auth
flows, tenant isolation, document upload (including
content-spoofing and hostile-filename cases), conversation
creation and the ask/stream endpoints, RAG/retrieval/
embeddings (grounding, citations, context cap, determinism),
all three providers plus fallback and streaming, usage
recording and the dashboard, error handling (404/403/419/
429/500 pages, rate limits, timeouts, empty output), and the
Day 24 security audit. The Day 25 testing pass added 23 tests
and found a real bug (`recent()` ignoring the period). The
Day 29 demo found a second real bug (the `/usage` sidebar
showing no org name) that was fixed after Day 29 with a
regression test (commit `04977ae`) — the demo process itself
works as a verification step.

**Honest limit:** no line/branch coverage numbers (no
Xdebug/PCOV installed; `phpunit.xml` already has the
`<source>` include for `app`, so coverage works whenever a
driver is added). No frontend test runner (no Vitest). The
Day 20 disconnect partial-save rule cannot be exercised in
PHPUnit. No real end-to-end 500 exists in a test. CSRF 419
cannot be produced in PHPUnit (verified live instead).

---

## Product checks

### Does the MVP solve one clear problem?

**Yes.** The problem is stated in one sentence in the README
and the case study: a business's support answers live in
scattered documents, and a generic chatbot invents answers.
The MVP answers from the business's own documents, shows the
exact source chunk, and says "I don't know" instead of
guessing. Every feature serves that sentence — upload,
process, ask with citations, track usage. Nothing in the
product is a second product: no billing, no email campaigns,
no analytics suite. The scope stayed honest for 30 days.

### Can I demonstrate it in 3 minutes?

**Yes.** The demo is 32 seconds of video plus a 2-minute
narration script (`docs/DEMO.md`): landing → login →
dashboard → documents → two questions answered from two
different documents with sources → usage dashboard. Eight
real screenshots, each checked visually, no mockups. The
script and the seeding steps to reproduce it are written
down, so the demo can be re-run, not just re-watched.

**Honest limit:** the video is silent (captions burned in,
no voiceover recorded). The demo runs on a local dev server —
there is no public URL yet. It does not show a file being
uploaded in the UI (documents were seeded through the
backend; the upload form is visible but the pick-a-file step
is not demonstrated). And the demo answers come from the
`mock` provider — the demo proves retrieval, grounding,
citations, and streaming, not language-model reasoning.

### Can someone understand the value without seeing the code?

**Yes.** The landing page says it in one line ("Answers from
your own documents."), the README's Problem/Solution sections
need no code knowledge, the case study walks the product
before the architecture, and the demo video shows the whole
loop in half a minute. A non-technical reader can follow all
of it.

**Honest limit:** the demo screenshots and video are not on
GitHub — the push tool rejects binaries, so they were
excluded from the 2026-12-03 push and the README's links to
`docs/demo/*` currently 404 on GitHub. A GitHub visitor
today sees the case study and the architecture diagram but
not the running product. Hosting those 9 files is the first
Week 1 job in [docs/NEXT-90-DAYS.md](NEXT-90-DAYS.md).

---

## 30-Day Definition of Done — scored

The plan's checklist, scored item by item. "Done" means the
thing exists and is verified by a test, a doc, or a live
check named in the evidence column. Version deltas are
stated, not hidden.

| # | Item | Verdict | Evidence |
|---|---|---|---|
| 1 | Laravel 13 | ✅ Done | Laravel 13.45.0, PHP 8.3.6 (`composer.json`, README stack table) |
| 2 | React 19 | ❌ Not done | **React 18.3.1 installed** (Breeze 2.4 starter). React 19 was the plan's target; the installed starter is the official Laravel 13 React/Breeze path. Upgrade is a Week 5–8 item. |
| 3 | TypeScript | ✅ Done | TypeScript 5.x; `npm run build` runs `tsc` first, no type errors |
| 4 | Inertia | ✅ Done | Inertia.js 2.x (React adapter). **Delta:** v2, not the plan's v3. Works; upgrade is a Week 5–8 item. |
| 5 | Tailwind | ✅ Done | Tailwind CSS 3.x (PostCSS). **Delta:** v3, not the plan's v4. |
| 6 | shadcn/ui | ❌ Not done | **Not installed.** No component library; UI is hand-built Tailwind. Add it in Weeks 5–8 if it earns its place. |
| 7 | Authentication | ✅ Done | Breeze 2.4 (login/register/verify/reset/profile); `Auth/*` tests |
| 8 | Organizations | ✅ Done | `organizations` + `organization_user` pivot (role owner/admin/member); personal org on registration; switcher |
| 9 | Tenant isolation | ✅ Done | `scopeForOrganization()` everywhere; cross-org 403 re-probed on every resource route (`TenantIsolationTest`, `SecurityReviewTest`) |
| 10 | Authorization | ✅ Done | 5 policies; `AuthorizationTest` (7) + `SecurityReviewTest` (17) |
| 11 | Documents | ✅ Done | Upload UI + hardened backend (content MIME validation, UUID storage, private disk); `DocumentsTest` (19) |
| 12 | Queue processing | ✅ Done | Database queue; `ProcessDocument` (tries 3, backoff 10/30/60 s); `ProcessDocumentTest` (6) |
| 13 | Text extraction | ✅ Done | txt/md normalization, `pdftotext -layout` for PDF; `TextExtractionTest` (9) |
| 14 | Chunking | ✅ Done | `DocumentChunker`: deterministic 1,000/200 sliding window, word boundaries, idempotent under retries; `ChunkingTest` (13) |
| 15 | Embeddings | ✅ Done | Strategy doc (`docs/EMBEDDINGS.md`); JSON vectors on `document_chunks`; mock provider `mock-bow-384` (384 dims). **Limit:** the provider is word-overlap, not semantic search. |
| 16 | Retrieval | ✅ Done | `RetrievalService`, org-scoped, cosine top-k 5; `RetrievalTest` (15); `rag:retrieve` command |
| 17 | RAG | ✅ Done | `RagService`: grounding prompt, citations, don't-know path, 8,000-char context cap; `RagServiceTest` (12) |
| 18 | AI chat | ✅ Done | Ask endpoints + React thread UI + real SSE streaming; `ChatBackendTest` (16), `ChatUiTest` (9), `ChatStreamingTest` (9) |
| 19 | AI usage tracking | ✅ Done | `AiUsageService`, reported vs estimated, dated pricing snapshot; `AiUsageServiceTest` (15) |
| 20 | Usage dashboard | ✅ Done | `/usage`: totals, by-day/model/provider/type, recent 15, period filter; `UsageDashboardTest` (10). Sidebar bug found by screenshots, fixed after Day 29 (`04977ae`). |
| 21 | Error handling | ✅ Done | Friendly 404/403/419/429/500 pages, rate limits, timeout message, empty-output guards; `ErrorHandlingTest` (16) |
| 22 | Security tests | ✅ Done | `SecurityReviewTest` (17) + Day 24 audit with 3 real fixes (`docs/SECURITY.md`) |
| 23 | Core automated tests | ✅ Done | **291 tests passing (1,848 assertions)**, random-order clean; matrix in `docs/TESTING.md` |
| 24 | README | ✅ Done | Portfolio README (problem, solution, features, architecture, RAG, security, usage, stack, setup, testing, deployment, limits) — Day 28 |
| 25 | Architecture diagram | ✅ Done | Mermaid flowchart in the README + hand-authored `docs/architecture.svg` (same diagram, verified by rendering) — Day 28/29 |
| 26 | Demo | ✅ Done | 8 real screenshots + 32 s captioned video + full script in `docs/DEMO.md` — Day 29. **Limit:** assets are local-only; not on GitHub (binaries excluded from the push). |

**Score: 24 done, 0 partial, 2 not done** (React 19,
shadcn/ui). The two misses are stack-version choices, not
missing features — the foundation is the stock Breeze 2.4
React starter, and the plan's newer targets are an upgrade
task, not a rebuild.

---

## What was NOT achieved

Plain list — no softening:

- **Live deployment — arrived after Day 30.** [Updated Day
  37, 2026-12-04: the app is live since 2026-12-03 at
  https://ai-support.srv2057507.hstgr.cloud (Hostinger VPS, own
  Docker container, Traefik + Let's Encrypt). The Dockerfile
  was built on the VPS — two defects found and fixed there
  (missing `libxml2-dev`; the entrypoint not applying
  `APACHE_DOCUMENT_ROOT`). Render was superseded; no card was
  ever added. `docs/DEPLOYMENT.md` records the live deploy.]
- **No real-provider verification.** Ollama and OpenAI are
  implemented and tested with faked HTTP only. No real chat
  call, no real embedding call, no real streaming call has
  ever run. The mock is not semantic search.
- **No clients, no income.** $0 earned, $0 spent. No
  proposals sent, no profiles live for this specialization
  yet (the dashboard track's packs are written but not live
  either). Nothing in this review claims otherwise.
- **Demo assets not on GitHub.** The 8 screenshots + video
  (1.1 MB, 9 files) were excluded from the 2026-12-03 push
  because the push tool rejects binaries. The README's demo
  links 404 on GitHub until those files are hosted elsewhere.
- **Stack deltas:** React 18 (not 19), Inertia 2 (not 3),
  Tailwind 3 (not 4), no shadcn/ui, SQLite + database
  queue/cache/session (not Postgres/Redis).
- **No coverage numbers, no frontend test runner.** No
  Xdebug/PCOV, no Vitest. The disconnect partial-save rule is
  untestable in PHPUnit; there is no end-to-end 500 test.
- **No Postgres/object-storage migration.** [Updated Day 37:
  on the live VPS deploy the SQLite file and uploads live in
  named Docker volumes, so they survive container restarts and
  redeploys. The migration itself is still not done — Postgres
  + object storage remain future work (options A/B/C in
  `docs/DEPLOYMENT.md`).]
- **The `/usage` sidebar bug was found, not prevented.** The
  screenshots caught it on Day 29 and it was fixed after
  (commit `04977ae`) with a regression test. Count that as a
  win for the demo process — it is exactly what a demo is
  for — but the test suite did not catch it, because no test
  asserted the merged Inertia props until the fix added one.

---

## What the month proved (and what it didn't)

**Proved, with evidence:** a full-stack developer can design
multi-tenant data and authorization, build a document
pipeline with a real queue, wire a retrieval-augmented
generation flow with grounding, citations, and an honest
don't-know path, track AI usage and cost, audit security and
fix what the audit finds, and ship deployment config with
the caveats written down instead of hidden — all in 30
one-hour days for $0.

**Not proved:** that anyone will pay for it, that a real
provider behaves as the faked tests assume, that the Docker
image builds and runs, or that the product holds up under
real users. Those are the next 90 days.

**Process note worth keeping:** verification was test + curl
on every day, and it caught real bugs (the `recent()` period
bug on Day 25, the `serve: true` file-serving hole on Day 24,
the `/usage` sidebar bug on Day 29). The dev server wiped PHP
seven times through VM resets; the recovery recipe is in
`docs/PHP-REINSTALL.md`, and nothing in the project depended
on the wiped packages surviving. The day-by-day record is
[docs/BUILD_LOG.md](BUILD_LOG.md).

---

## Links

- Repository: https://github.com/muhammadasim09666-lgtm/ai-support-saas
- Case study: [docs/CASE_STUDY.md](CASE_STUDY.md)
- Feature list: [docs/FEATURES.md](FEATURES.md)
- Demo: [docs/DEMO.md](DEMO.md) (screenshots + video are local-only for now)
- Next 90 days: [docs/NEXT-90-DAYS.md](NEXT-90-DAYS.md)
- Build log: [docs/BUILD_LOG.md](BUILD_LOG.md)
