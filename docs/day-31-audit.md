# Day 31 — Repository audit (2026-12-04)

**Scope:** audit the actual repository before Days 32–60. Nothing was
assumed from the Days 1–30 plan; every verdict below was checked
against the code, the tests, or the docs named in the evidence column.
Audit only — no app code, config, or migration was changed.

**Repository:** `~/workspace/ai-support-saas`, branch `main`, clean
tree at local commit `3794428` ("fix: entrypoint chowns the SQLite dir
to www-data …"). GitHub:
https://github.com/muhammadasim09666-lgtm/ai-support-saas — snapshot
`cc3b0639d434fd01141042e17e88f5dbb7b8b9d7`, 263 files (local HEAD and
the GitHub snapshot are different SHAs for the same content; the
snapshot-push flow creates new SHAs).

**Live state:** deployed 2026-12-03 on the Hostinger VPS
(`srv2057507.hstgr.cloud`, 148.230.125.180) at
https://ai-support.srv2057507.hstgr.cloud — own Docker container
(`ai-support-saas`, `127.0.0.1:8081:80`), named volumes
`ai-support-saas-db` + `ai-support-saas-storage`, Traefik route with
Let's Encrypt. Verified live 2026-12-03: `/` 200, `/login` 200,
valid TLS, secure session cookies; landing + login pages render
fully. A transient `ERR_CONNECTION_TIMED_OUT` the same evening was
proven to be the network path to Hostinger (Hostinger's own terminal
gateway timed out at the same time), not the server — container was
Up throughout, no restart, nothing changed. See
`docs/DEPLOYMENT.md`.

## Baseline (run during this audit)

| Check | Result |
|---|---|
| `php artisan test` | **291 passed (1,848 assertions), 9.24 s** — re-run 2026-12-04, matches the Day 30 baseline |
| `npx tsc --noEmit` | clean, exit 0 |
| `./vendor/bin/pint --test` | PASS, 140 files |
| `npx eslint resources/js …` (no `--fix`) | **FAIL, exit 1 — 151 errors in 18 files, all `prettier/prettier` (formatting only; no logic or rule violations)**. The `lint` script includes `--fix`, so `npm run lint` would rewrite them. |
| `php artisan route:list` | 38 routes |
| Migrations | 15 (users/cache/jobs stock + 12 app tables/columns) |
| Test files | 31 files, 291 test methods (grep count matches the suite) |

## Verified versions (not the plan's preferred baseline)

| Piece | Plan target | Actually installed | Source |
|---|---|---|---|
| PHP | 8.3 | **8.3.6** | `php -v` |
| Laravel | 13 | **13.45.0** (`^13.17` in `composer.json`) | `php artisan --version` |
| React | 19 | **18.3.1** (`^18.2.0` in `package.json`) | `node_modules/react/package.json` |
| Inertia | 3 | **2.x** — adapter 2.3.29, `inertia-laravel ^2.0` | `node_modules/@inertiajs/react/package.json` |
| Tailwind | 4 | **3.4.19** (`^3.2.1` in `package.json`; `tailwind.config.js`, v3-style) | `node_modules/tailwindcss/package.json` |
| shadcn/ui | yes | **Not installed** — no `components.json`, no `resources/js/components/ui` | filesystem |
| TypeScript / Vite | — | TS 5.x, Vite 8 | `package.json` |
| Database | Postgres preferred | **SQLite** (`DB_CONNECTION=sqlite`), database queue/cache/session, no Redis | `.env.example`, `config/database.php` |
| Queue | Redis if configured | **Database queue**; entrypoint runs `queue:work` in the container, no supervisor | `docker-entrypoint.sh` |
| AI provider | Ollama / OpenAI | **Mock by default** (`AI_PROVIDER=mock`); Ollama + OpenAI implemented, never called live | `config/ai.php`, `docs/REVIEW.md` |

Per the plan, do **not** upgrade a working app just to match the
baseline. The React 19 / Inertia 3 / Tailwind 4 / shadcn deltas are
recorded here, not treated as blockers.

## Status by area

### Authentication — done

Breeze 2.4 React: login, register, email verification, password
reset/confirm/update, profile edit/delete, logout. `Auth/*` feature
tests cover the flows. Login is throttled by Breeze's
`LoginRequest` (5 attempts per email+IP). No gaps found at audit
level.

Evidence: `app/Http/Controllers/Auth/`, `routes/web.php`,
`tests/Feature/Auth/` (6 files).

### Tenancy — done

Organizations + `organization_user` pivot with roles
`owner`/`admin`/`member`; personal org on registration; org
switcher with stale-session fallback to the first org.
`OrganizationContext` (session service) + `EnsureOrganization`
middleware; five policies (`Organization`, `Document`,
`Conversation`, `Message`, `AiUsage`) keyed on each resource's
**own** organization, never the session's current org and never a
client-supplied `organization_id`; `scopeForOrganization()` on
tenant-owned queries.

Evidence: `TenantIsolationTest` (15 tests), `AuthorizationTest`
(7 — incl. cross-org document/conversation/message/usage 403s,
forged `organization_id`, policy-checks-resource-org),
`SecurityReviewTest` (17). **Day 33 note:** the cross-tenant
access tests the plan asks for largely already exist — Day 33 is
verify + extend (e.g. chunk-level and usage-row probes), not
build-from-scratch.

Known limit: any authenticated user can create organizations (by
design, Day 7). No org-deletion UI, no member management yet
(member list is visible to members only).

### Documents — done, with two gaps

Upload UI + hardened backend: finfo content-based MIME validation
(must match extension), per-type size limits (txt/md 2 MB, pdf
10 MB — dev server caps at 8 MB via `post_max_size`, see
`docs/PHP-REINSTALL.md`), UUID filenames under
`documents/{org_id}/` on the non-public local disk
(`serve: false`, verified Day 24), status lifecycle contract
(`pending → processing → ready`, `→ failed` with
`failure_reason`, illegal transitions throw). List paginates at
10/page; delete is admin/owner-only and removes the stored file.

Evidence: `DocumentsTest` (19 tests, incl. MIME spoofing, hostile
filename, oversized, empty file, failed-upload-leaves-no-file),
`app/Models/Document.php` (transition table).

Gaps:
- **No duplicate handling.** Uploading the same file twice creates
  two records; no content hash or dedup check exists
  (Day 34 scope).
- **No retry affordance for a failed document.** The job retries
  3× with backoff, but a permanently `failed` document can only
  be deleted and re-uploaded — no re-process button (Day 34
  scope).

### Processing — done

Database queue; `ProcessDocument` (`tries = 3`, backoff
`[10, 30, 60] s`, `timeout = 120 s`) runs verify → extract →
chunk → embed → `ready`; transient failures rethrow for retry,
final failure marks the document `failed` with a reason and lands
in `failed_jobs`; chunking is idempotent under retries
(unique `document_id` + `chunk_index`). The container entrypoint
starts `queue:work --sleep=3 --tries=3 --timeout=120` in the
background.

Evidence: `ProcessDocumentTest` (6), `ErrorHandlingTest`
(permanently-failing job), `docs/ERRORS.md`.

Known limit: **no queue supervisor** — if the worker dies, nothing
restarts it and uploads sit at `pending`/`processing`. No Redis.

### RAG — done at code level, not proven live

Full pipeline runs end to end and is tested at every stage:
`DocumentTextExtractor` (txt/md normalization, `pdftotext
-layout` for PDF) → `DocumentChunker` (deterministic 1,000-char /
200-overlap sliding window, word boundaries) → embeddings
(one vector per chunk, JSON on `document_chunks.embedding`) →
`RetrievalService` (org-scoped, ready-only chunks, cosine,
top-k 5, `rag:retrieve` artisan command) → `RagService`
(numbered source blocks, whole chunks only, 8,000-char context
cap, `[n]` citations, exact don't-know text `I don't know based
on the available documents.`). Sources persist in message
`metadata` and render in the chat UI.

Evidence: `ChunkingTest` (13), `EmbeddingsTest` (15),
`RetrievalTest` (15), `RagServiceTest` (12),
`tests/Feature/AiProvidersTest.php` (42), `docs/RAG.md`,
`docs/EMBEDDINGS.md`, `docs/AI-PROVIDERS.md`. The Day 29 demo
proves it in the browser (two questions, two documents, sources
cited).

Honest limits (carried from `docs/REVIEW.md`, re-verified):
- **The default embedding provider (`mock-bow-384`, 384 dims) is
  a deterministic hashed bag-of-words — word overlap, not
  semantic search.** Retrieval quality against meaning has never
  been measured.
- **No real provider call has ever run.** Ollama and OpenAI are
  implemented and tested with `Http::fake` bodies only. No
  Ollama server and no OpenAI key exist on this dev server.
- **No page/section metadata on chunks.** `document_chunks` stores
  `content`, `chunk_index`, `metadata` (embedding model/dims)
  and `embedding` — no page numbers or section headings, so Day
  35's "page/section details when available" is currently
  **missing** (PDF page info is not captured by the extractor).
- **Mock prompt-injection residual.** The mock quotes the top
  chunk verbatim and ignores the system prompt, so injected words
  can appear inside a cited quote. The system prompt's
  data-not-instructions rule binds a real provider only; it must
  be re-tested against a real provider before production use
  (`docs/SECURITY.md`, residual risks).

### Chat — done

Conversations + messages endpoints, ask (non-streaming) and SSE
streaming (`POST /conversations/{id}/messages/stream`,
delta/done/error events; UI falls back once to non-streaming only
if failure occurs before any delta). Provider failure → 502 with
the user message saved. Conversation list paginates at 10, titles
are optional (derived from the first message; UI falls back to
"Untitled conversation"). Org ownership enforced on every
request (policies + scoped queries).

Evidence: `ChatBackendTest` (16), `ChatUiTest` (9),
`ChatStreamingTest` (9), `ConversationsController.php`.

### Usage tracking — done

`AiUsageService` is the single writer: one `AiUsage` row per
successful request, provider-reported token counts when reported
(`is_estimated: false`) and a `ceil(chars / 4)` estimate flagged
`is_estimated: true` otherwise — never a mix, never invented.
Costs from a pricing snapshot dated 2026-12-03 in `config/ai.php`
(gpt-4o-mini $0.15/$0.60 per 1M, text-embedding-3-small $0.02,
Ollama/mock $0.00). `/usage` shows totals, by-day (zero-filled),
by-model, by-provider, by-request-type, recent 15, with a
7/30/all period filter every section respects and an amber
estimated-rows banner.

Evidence: `AiUsageServiceTest` (15), `UsageDashboardTest` (10),
`docs/USAGE.md`.

Honest limit: every row the mock provider produces is an
estimate (character-count guesses, not real tokens); the pricing
snapshot will go stale and nothing fetches prices.

### UI — partial

Done: branded landing page ("Answers from your own documents.",
Upload/Ask/Track cards), dashboard with real org-scoped counts
and 5 recent conversations, Documents/Conversations/Usage/
Organizations pages, shared `PageHeader` + `utils/format.ts`,
friendly Inertia + Blade error pages (404/403/419/429/500),
accessibility fixes (aria-expanded, aria-current, labels).
`tsc` clean; Pint clean.

Partial / missing:
- **Knowledge Base and Settings are honest placeholder pages.**
  `Pages/KnowledgeBase/Index.tsx` explains the knowledge base
  *is* the documents and links to `/documents`;
  `Pages/Settings/Index.tsx` points at Profile/Organizations.
  Neither is a feature (Day 26, deliberate).
- **No first-run onboarding.** A new user lands on a dashboard
  of zeros; there is no welcome/setup path (create/select org →
  upload first document → next action). Registration auto-creates
  a personal org, but nothing guides the first upload or first
  question (Day 38 scope).
- **No member management / org deletion / invitations.**
  `MAIL_MAILER=log` in `.env.example` — invitations are blocked
  until real mail exists (Day 43 rule already anticipates this).
- **No demo data.** `DatabaseSeeder` only creates the stock
  `Test User`; factories exist for all models but no demo
  seeder/organization (Day 50 scope).
- **ESLint failing** — 151 `prettier/prettier` errors in 18
  files (see Baseline). Formatting only, but the Day 51
  quality gate cannot pass as-is.
- **No frontend test runner** — no Vitest; React is covered only
  by `tsc` + server-side Inertia props tests.
- Minor, carried: generous empty space below the footer on
  desktop (visual check 2026-12-03).

## Security / rate limits / errors — done, re-verify on Day 45

Day 24 audit (`docs/SECURITY.md`) with 3 real fixes: local disk
`serve: true → false` (verified live before/after), grounding
prompt data-not-instructions rule, two `dangerouslySetInnerHTML`
usages now plain text. Rate limits in `config/rate_limits.php`
(ask 30/min shared across both ask endpoints, upload 10/min,
conversations 10/min; login throttled by Breeze). Friendly error
pages + `AiProviderTimeoutException` + empty-output guards
(`docs/ERRORS.md`). Mass assignment audited with hostile fields.
CSRF 419 verified live (cannot be produced in PHPUnit).

Residuals (unchanged): mock prompt-injection limit above;
upstream provider error bodies are logged truncated (first 300
chars); session-cookie security is a deployer setting
(`SESSION_SECURE_COOKIE` unset in `.env.example` — set `true`
on the VPS); no queue supervisor.

## Docs and portfolio — mostly done, two stale spots

Done: portfolio README (~410 lines), `docs/BUILD_LOG.md`
(763 lines), `docs/CASE_STUDY.md`, `docs/FEATURES.md`,
`docs/DEMO.md` + 8 real screenshots + 32 s captioned video
(local-only, 9 files in `docs/demo/`), `docs/architecture.svg`,
`docs/NEXT-90-DAYS.md` (90-day plan, Weeks 1–4 Ship it).

Stale / broken:
- **`docs/REVIEW.md` is out of date on deployment.** It still
  says "No live deployment. The Dockerfile has never been
  built" and "no public URL yet" — superseded by the 2026-12-03
  VPS deploy. `docs/DEPLOYMENT.md` was updated; `REVIEW.md`
  was not. (Day 37 fix.)
- **Demo assets are not on GitHub.** The 9 files in `docs/demo/`
  were excluded from the push (snapshot-push rejects binaries),
  so the README/case-study links to `docs/demo/*` 404 on
  GitHub. A GitHub visitor today sees the case study and the
  architecture diagram but not the running product. Hosting
  them is the first Week 1 job in `docs/NEXT-90-DAYS.md` and
  the Day 53 landing-page dependency.

## Three highest-priority blockers for Days 32–60

1. **No real AI provider has ever been verified.** The product's
   core claim — answers grounded in the customer's documents —
   runs on a word-overlap mock that does no reasoning. No Ollama
   call, no OpenAI call, no real embedding, no real streaming
   has ever run. Until a real provider is proven end to end
   (Days 36 + 47 evaluation/failure work, and the Week 2
   Ollama verification in `docs/NEXT-90-DAYS.md`), every demo,
   case study, and proposal is showing retrieval + quoting, not
   language-model reasoning. Nothing should be sold or promised
   on the strength of the mock.
2. **The portfolio's proof is invisible on GitHub, and there is
   no repeatable demo environment.** README demo links 404, and
   there is no demo seeder — reproducing the demo means
   hand-seeding through the backend as Day 29 did. Host the 9
   demo files and build the Day 50 synthetic demo seeder before
   the Week 4 portfolio push (Days 53–55), or the landing page
   and case study will link at nothing.
3. **No first-run onboarding; two nav destinations are
   placeholders.** A new user gets a dashboard of zeros and no
   guided path to their first answer, and Knowledge Base /
   Settings are explanatory placeholders. Day 38 onboarding is
   the fix, and the Day 32 journey doc must be honest about
   which steps exist today (sign in → org → upload → process →
   ask → sources → history → usage all exist as routes; the
   guidance between them does not).

## Day 32–60 backlog notes (what each day actually faces)

- **Day 32 (journey):** all seven steps exist as working routes;
  the doc's job is acceptance criteria + naming what is missing
  (onboarding guidance, KB/Settings as placeholders).
- **Day 33 (tenant isolation):** tests largely exist — verify,
  extend with chunk/usage probes, don't rebuild.
- **Day 34 (document lifecycle):** add duplicate handling and a
  failed-document retry/re-process path; verify the lifecycle
  end to end on the live deploy if possible.
- **Day 35 (RAG sources):** source names + `[n]` citations exist;
  page/section metadata does **not** — needs extractor/chunk
  work, or an honest "not available" statement.
- **Day 36 (RAG eval set):** no evaluation set exists — build
  the 10–15 cases + fixtures from scratch; include the
  prompt-injection case (the mock's known residual).
- **Day 37 (quality gate):** fix the 151 ESLint errors first
  (`npm run lint` with `--fix`); update stale `REVIEW.md`
  deploy claims; re-run suite + `tsc` + build.
- **Day 38 (onboarding):** missing entirely — the biggest
  product gap after the provider.
- **Day 39 (UI states):** mostly done (empty/loading/error states
  exist on the main pages); audit pass + safe retry actions,
  esp. failed documents.
- **Day 40 (conversations):** list/titles/timestamps/pagination
  exist; polish + verify ownership on every request.
- **Day 41 (knowledge base):** chunk cleanup is already handled
  (FK `cascadeOnDelete` on `document_chunks.document_id`);
  the work is the delete-with-confirmation UX + orphan tests.
- **Day 42 (usage/quota):** dashboard is done and honest; verify
  + add quota framing if wanted — no false precision exists
  today.
- **Day 43 (org settings):** name/profile/member list exist;
  invitations blocked (mail = `log`); member management and org
  deletion are missing.
- **Day 44 (first-time-user test):** no prior run exists — do it
  for real, on the live URL if possible.
- **Day 45 (security review):** Day 24 audit exists — re-run it
  against current code, don't rewrite it; fix any new
  high-risk items.
- **Day 46 (rate limits):** limits exist and are tested — verify
  behavior + configurability, extend only where measured.
- **Day 47 (AI failure handling):** provider-failure paths exist
  (502, timeout message, empty-output guards) — test the full
  matrix against the mock + faked providers.
- **Day 48 (performance):** no prior review exists; brute-force
  cosine scan in PHP is the known scaling limit (fine to
  low-thousands of chunks; pgvector is the documented path).
- **Day 49 (a11y/responsive):** Day 26 did a first pass
  (aria labels, focus states); needs a real keyboard/mobile
  check.
- **Day 50 (demo data):** no seeder exists — build it; label
  demo data clearly.
- **Day 51 (release candidate):** gate is currently red on
  ESLint; suite + `tsc` + Pint are green; production build is
  proven by the VPS Docker build (24/24), not by a local
  `npm run build` run.
- **Days 52–60 (portfolio/pipeline):** positioning, landing
  page, demo, case study, packages, Upwork/Fiverr/LinkedIn,
  prospects — all drafts-to-be; nothing is published or sent,
  and the plan forbids publishing/sending without approval.
  `docs/NEXT-90-DAYS.md` already contains draft Upwork
  positioning, 3 service packages ($80/$150/$300), a LinkedIn
  post draft and a Fiverr gig idea — reuse, don't duplicate.

## Definition of Done (Days 31–60 plan) — pre-scored from evidence

| Item | Status at Day 31 |
|---|---|
| Actual Day 1–30 progress audited | ✅ This document |
| One coherent end-to-end product journey | Partial — journey works, not yet documented (Day 32) |
| Tenant-isolation tests | ✅ Exist (Day 33 to extend) |
| Secure document processing with visible status | ✅ Done (duplicate handling + retry missing) |
| RAG answers with genuine source references | ✅ Done (page/section detail missing) |
| Clear no-answer behavior | ✅ Exact don't-know text, tested |
| Conversation history | ✅ Done |
| Honest AI usage display | ✅ Done |
| Useful loading, empty and error states | Partial — main pages covered; KB/Settings are placeholders |
| Basic rate limits and security review | ✅ Done (Day 45/46 to re-verify) |
| Synthetic demo data | ❌ Missing (Day 50) |
| Relevant automated checks passing | Partial — suite + `tsc` + Pint green; ESLint red (151 errors) |
| Updated README/setup instructions | ✅ Done (demo links 404 on GitHub — hosting pending) |
| Landing page draft | Partial — branded in-app landing exists; no public marketing landing page (Day 53) |
| Demo video or script | ✅ Done (local-only; Day 54 to re-record/refresh) |
| Technical case study | ✅ Done (`docs/CASE_STUDY.md`) |
| Three scoped service packages | Partial — drafts in `docs/NEXT-90-DAYS.md`, not yet `docs/service-packages.md` (Day 56) |
| Upwork profile/proposal drafts | Partial — drafts in `docs/NEXT-90-DAYS.md` (Day 57) |
| Fiverr gig draft | Partial — idea in `docs/NEXT-90-DAYS.md` (Day 58) |
| LinkedIn post draft | ✅ Draft exists in `docs/NEXT-90-DAYS.md` (Day 58 to finalize) |
| Ten qualified prospects | ❌ Missing (Day 59) |
| Day-60 review and Days 61–90 plan | ❌ Missing (Day 60) |
