# MVP user journey (Day 32, 2026-12-04)

**One journey, end to end.** A business user signs in, picks or
creates an organization, uploads a knowledge document, watches it
process, asks a question, gets an answer with sources, reviews the
conversation later, and checks AI usage. That is the whole product.
Everything in the app either serves this journey or is explicitly
listed below as supporting scaffolding.

**How to read the statuses:** `done` = the step works as specified
and is covered by tests; `partial` = the step works but has a named
gap; `missing` = the step does not exist. Every verdict was checked
against the route list, the controller, and the React page named in
the evidence column — not taken from the Day 31 audit on trust.
Baseline at write time: 291 tests (1,848 assertions), `tsc` clean,
Pint clean, ESLint red (151 prettier errors — Day 37 scope).

**Scope note:** this document defines the journey. It does not
build onboarding (Day 38), fix documents (Day 34), add source
metadata (Day 35), or verify a real provider (Days 36/47). Those
days own those gaps; they are named here so the journey doc stays
honest.

## The journey

### Step 1 — Sign in — done

The user reaches the branded landing page (`/`, `WelcomeController`,
`Pages/Welcome.tsx` — "Answers from your own documents.", Upload /
Ask / Track cards, "Get started — it's free" and "Log in" buttons)
and signs in with email + password, or registers a new account.

- Routes: `GET /login`, `POST /login`
  (`Auth\AuthenticatedSessionController`), `GET /register`,
  `POST /register` (`Auth\RegisteredUserController`) — Breeze 2.4.
- Page: `Pages/Auth/Login.tsx` (email, password, remember-me,
  forgot-password link, LOG IN button — verified rendering live
  2026-12-03). Registration auto-creates a personal organization
  for the new account (`RegisteredUserController`, "every new
  account starts with a personal organization").
- Login is throttled (Breeze `LoginRequest`, 5 attempts per
  email+IP). Email verification, password reset/confirm/update,
  profile edit/delete, and logout all exist (`routes/auth.php`).

Acceptance criteria:
- [x] A user with correct credentials reaches the dashboard; a
      wrong password is rejected with a plain message, never a
      stack trace.
- [x] A new account lands in the app with a personal organization
      already created — no manual setup before Step 2.
- [x] Login throttling blocks repeated guessing (Breeze default).

Gap: none at journey level. (Password-reset email delivery depends
on mail config; `MAIL_MAILER=log` in `.env.example` — real mail is
a deployment setting, not a journey step.)

### Step 2 — Select or create an organization — done

The sidebar shows the current organization name and role with a
"Switch" link (`AuthenticatedLayout.tsx`, org block). The
Organizations page lists the user's organizations with the current
one flagged, lets them create one (creator becomes owner, new org
becomes current), view members, and switch.

- Routes: `GET /organizations`, `POST /organizations`,
  `GET /organizations/{organization}`,
  `POST /organizations/{organization}/switch`
  (`OrganizationsController@index|store|show|switch`), all behind
  `auth` + `verified` + `organization` middleware.
- Pages: `Pages/Organizations/Index.tsx` (list + create form +
  switch), `Pages/Organizations/Show.tsx` (name, slug, role,
  member list).
- Tenancy: switching is members-only (non-member gets 403, current
  org unchanged); a forged `organization_id` never selects an org
  (`OrganizationContext::resolveForUser`, policies keyed on the
  resource's own organization).

Acceptance criteria:
- [x] A user with one org never has to choose — the personal org
      from registration is current.
- [x] Creating an org makes it current and redirects to the
      dashboard.
- [x] Switching changes the session org; every later step
      (documents, conversations, usage) is scoped to it.
- [x] A non-member cannot switch into, view, or act on another
      org (403, covered by `TenantIsolationTest` / `AuthorizationTest`).

Gap: no member management (invite/remove/change role) and no org
deletion — Day 43 scope. Not needed to complete the journey.

### Step 3 — Upload a document — done, with two gaps

On `/documents` the user sees an upload card ("Add knowledge
documents to this organization. They start as pending and are
processed into the knowledge base automatically.") with a title
field and file picker, then the document list below it.

- Routes: `POST /documents` (`DocumentsController@store`,
  `throttle:upload`, 10/min), `GET /documents` (list).
- Backend (`DocumentsController@store` + `StoreDocumentRequest`):
  content-based finfo MIME validation (must match extension),
  per-type size limits (txt/md 2 MB, pdf 10 MB — dev server caps
  at 8 MB via `post_max_size`), empty-file and upload-error
  rejection, UUID filename under `documents/{org_id}/` on the
  non-public local disk (`serve: false`), file stored first and
  record created in a transaction (no orphan file on failure),
  `ProcessDocument` dispatched only after commit. New record
  starts as `pending`.
- UI: `Pages/Documents/Index.tsx` + `Components/DocumentUploadForm.tsx`;
  success flash ("Document uploaded — it is pending processing."),
  validation errors inline.

Acceptance criteria:
- [x] txt, md, and pdf upload; anything else, a MIME spoof, a
      hostile filename, an oversized file, or an empty file is
      rejected with a plain message (`DocumentsTest`, 19 tests).
- [x] The stored file is never web-accessible directly and its
      stored name never contains user input.
- [x] Upload is fast — processing happens in the background, never
      in the web request.

Gaps (Day 34 scope, not journey-blockers) — **[Fixed Day 34,
2026-12-04:** duplicate handling by SHA-256 content hash
(same bytes in the same org are rejected) and a failed-document
Retry button (`POST /documents/{document}/retry`, stale chunks
cleared in a transaction) both shipped — `DocumentLifecycleTest`,
12 tests.]

### Step 4 — Processing status — done

The same `/documents` list shows every document with a status
badge (`pending` → `processing` → `ready`, or `failed` with the
failure reason in red under the filename). The detail page
(`GET /documents/{document}`, `Pages/Documents/Show.tsx`) shows
the same status and reason. Status refreshes on page reload /
navigation (no live polling — acceptable for the MVP).

- Backend: `ProcessDocument` job (`tries = 3`, backoff
  `[10, 30, 60] s`, `timeout = 120 s`) runs verify → extract →
  chunk → embed → `ready`; transient failures rethrow for retry,
  final failure marks `failed` with a reason and lands in
  `failed_jobs`; chunking is idempotent under retries (unique
  `document_id` + `chunk_index`). Container entrypoint runs
  `queue:work --sleep=3 --tries=3 --timeout=120` in the
  background.
- Evidence: `ProcessDocumentTest` (6), `ErrorHandlingTest`
  (permanently-failing job), `docs/ERRORS.md`.

Acceptance criteria:
- [x] A document visibly moves pending → processing → ready, and
      the user can tell which state it is in at a glance.
- [x] A failed document says *why* it failed, on the list and on
      the detail page — not just a red badge.
- [x] Only `ready` documents are searchable (retrieval filters
      `ready`-only chunks).

Gap: no queue supervisor — if the worker dies, nothing restarts
it and uploads sit at `pending`/`processing` (Day 31 blocker
note; operational, not a journey step). The retry button for
failed documents shipped on Day 34 (see Step 3).

### Step 5 — Ask a question — done

From `/conversations` the user starts a conversation and asks in
the thread (`Pages/Conversations/Show.tsx`): composer with a
4,000-character limit and counter, Enter to send, optimistic
user bubble, "Thinking…" indicator, live SSE streaming of the
answer with a one-time fallback to the non-streaming endpoint if
the stream fails before any delta, and a Retry button when the
provider fails.

- Routes: `POST /conversations` (create, JSON 201),
  `POST /conversations/{conversation}/messages`
  (`storeMessage`, `throttle:ask`), `POST
  /conversations/{conversation}/messages/stream`
  (`storeMessageStream`, SSE delta/done/error events).
- Backend (`ConversationsController`): the user message is saved
  first, so a failed answer never erases the question; provider
  failure → 502 with a plain message and no assistant message or
  usage row; a successful ask saves the assistant message, the
  auto-title (from the first message, ≤ 50 chars, word boundary),
  and one `AiUsage` row in a single transaction.
- Validation: empty / whitespace-only / over-4,000-char messages
  rejected with plain messages (422, inline under the composer).

Acceptance criteria:
- [x] A question in a ready-document org returns an answer in
      the thread, streamed live, without a page reload.
- [x] A provider failure leaves the question saved, shows a
      plain retryable message, and records no usage.
- [x] Rate limiting (30 asks/min, shared across both ask
      endpoints) shows "sending too quickly — wait a moment"
      instead of a stack trace.

Gap: none at journey level. (The mock provider behind the answer
is the product-level blocker — see "Honest limits" below.)

### Step 6 — Answer with sources — done, with one gap

Every assistant message shows its sources under the answer
(`SourcesList` in `Pages/Conversations/Show.tsx`): document title,
chunk number, and retrieval score. Sources persist in the
assistant message's `metadata`, so they render on reload as well
as on the live answer. When nothing relevant is found, the answer
is the exact don't-know text: `I don't know based on the available
documents.`

- Backend: `RagService` — numbered source blocks, whole chunks
  only, 8,000-char context cap, org-scoped retrieval over
  `ready` chunks only, cosine top-k 5 (`RetrievalService`),
  deterministic 1,000/200 chunking (`DocumentChunker`), one
  384-dim vector per chunk (`mock-bow-384` by default).
- Evidence: `RagServiceTest` (12), `RetrievalTest` (15),
  `ChunkingTest` (13), `EmbeddingsTest` (15), `docs/RAG.md`,
  `docs/EMBEDDINGS.md`. The Day 29 demo proves it in the
  browser (two questions, two documents, sources cited).

Acceptance criteria:
- [x] Every grounded answer names the document(s) it came from,
      with a traceable chunk reference.
- [x] Sources shown live match sources shown after reload (same
      persisted shape).
- [x] No relevant source → the don't-know text, never an invented
      citation. Citations are never invented: a `[n]` always maps
      to a retrieved chunk.

Gap (Day 35 scope) — **[Fixed Day 35, 2026-12-04:** chunks now
carry PDF page numbers and Markdown section headings in metadata,
shown in citations, sources, and the chat UI (e.g. `[1] Guide
(p. 2, § Shipping, chunk #0, score 0.87)`); a one-page PDF reports
no page, txt chunks carry neither — never a fabricated detail.
`RagSourceReferencesTest`, 8 tests.]

### Step 7 — Conversation history — done

`/conversations` lists the org's conversations newest first,
10 per page, with title (or "Untitled conversation"), message
count, and timestamps; clicking one opens the full thread
(`GET /conversations/{conversation}`, `Pages/Conversations/Show.tsx`)
with all messages and their persisted sources.

- Routes: `GET /conversations` (`ConversationsController@index`),
  `GET /conversations/{conversation}` (`show`).
- Evidence: `ChatBackendTest` (16), `ChatUiTest` (9),
  `ChatStreamingTest` (9). Org ownership enforced on every
  request (policies + scoped queries).

Acceptance criteria:
- [x] Past conversations are findable, paginated, and reopenable
      with full history and sources intact.
- [x] A user in Org A cannot open, list, or ask into Org B's
      conversations (403).

Minor note (carried from Day 29): a thread can show "Untitled
conversation" until the auto-title applies on reload. Cosmetic;
Day 40 polish may confirm or fix.

### Step 8 — Usage view — done

`/usage` shows the org's AI usage: totals, by-day bars
(zero-filled), by-model, by-provider, by-request-type, and the
recent 15 requests, with a 7/30/all period filter that every
section respects and an amber banner marking estimated rows.

- Route: `GET /usage` (`UsageController@index`,
  `?period=7|30|all`, default 30).
- Page: `Pages/Usage/Index.tsx`.
- Backend: `AiUsageService` is the single writer — one row per
  successful request, provider-reported tokens when reported
  (`is_estimated: false`), otherwise a `ceil(chars / 4)` estimate
  flagged `is_estimated: true`. Costs come from a pricing
  snapshot dated 2026-12-03 in `config/ai.php`; nothing fetches
  live prices.
- Evidence: `AiUsageServiceTest` (15), `UsageDashboardTest` (10),
  `docs/USAGE.md`.

Acceptance criteria:
- [x] After asking, the usage page shows the request, its tokens,
      and its estimated cost — no silent spend.
- [x] Estimated rows are visibly marked as estimates; reported
      rows are not mixed with them. No false precision.
- [x] Usage is per-organization: Org A never sees Org B's rows.

Gap: the pricing snapshot will go stale and nothing fetches
prices (Day 42 note). Every row the mock provider produces is an
estimate, so "estimated cost" is honest but coarse until a real
provider reports real tokens.

## What is missing between the steps (the honest gaps)

The eight steps all exist as working routes, but nothing guides
a user from one to the next:

1. **No first-run onboarding — FIXED Day 38.** A new user lands on a dashboard
   of zeros (four stat cards, recent conversations — all empty)
   with no "upload your first document" path. The dashboard links
   to Documents/Conversations/Usage, but there is no checklist,
   no next-action prompt, and no "your first answer" guidance.
   **Day 38 owns this** — it is the biggest product gap after
   the provider. [Fixed Day 38: the dashboard now shows a
   `GettingStarted` checklist (organization → upload first
   document with the real per-type limits → ask a question,
   previewed as the next action) driven by the server-computed
   `onboarding` stage; it renders nothing once a document is
   ready, so a set-up user is never nagged. 6 tests in
   `tests/Feature/OnboardingTest.php`.]
2. **Two nav destinations are placeholders.** Knowledge Base
   (`Pages/KnowledgeBase/Index.tsx`) honestly explains the
   knowledge base *is* the documents and links to `/documents`;
   Settings (`Pages/Settings/Index.tsx`) honestly points at
   Profile/Organizations. Neither is a feature. **Days 38/43
   own them.** They are deliberately kept (see "Removed" below)
   because they answer the user's question instead of 404ing.
   [Fixed Day 41 for Knowledge Base: there are no separate
   collections, so `/knowledge-base` now redirects (301) to
   `/documents`, the placeholder component and the sidebar entry
   are removed, and the Documents list/detail show chunk counts
   as knowledge-base metadata. One list, no duplicate view.
   Settings is still a placeholder — Day 43 owns it.]
3. **No live status refresh.** Document status updates on reload
   / navigation, not live. Acceptable for the MVP; a user who
   uploads and waits must refresh to see `ready`.

## Honest limits (carried from the Day 31 audit)

- **The default AI provider is a mock.** `mock-bow-384` is a
  deterministic hashed bag-of-words — word overlap, not semantic
  search — and the mock quotes the top chunk verbatim. No Ollama
  call, no OpenAI call, no real embedding, no real streaming has
  ever run. The journey proves retrieval + quoting, not
  language-model reasoning. Nothing should be sold or promised
  on the strength of the mock (Days 36/47 + the Week 2 Ollama
  verification in `docs/NEXT-90-DAYS.md`).
- **Mock prompt-injection residual.** The mock ignores the
  system prompt, so injected words inside a document can appear
  inside a cited quote. The data-not-instructions rule binds a
  real provider only; re-test against a real provider before
  production use (`docs/SECURITY.md`).

## Removed in this session (Day 32)

The plan asks to remove features that do not support the flow.
Exactly one thing qualified — dead code, not a feature:

- **`resources/js/Components/ResponsiveNavLink.tsx`** — stock
  Breeze top-nav link, imported nowhere. The app uses the
  sidebar layout (`AuthenticatedLayout.tsx` + `SidebarLink.tsx`);
  the responsive top nav it belonged to no longer exists.
- **`resources/js/Components/NavLink.tsx`** — stock Breeze top-nav
  link, imported only by `ResponsiveNavLink.tsx`. Dead once its
  only consumer was removed.

Both were removed with `git rm`; `tsc --noEmit` stays clean and
the suite stays green (see Verification in the session report).
Nothing user-facing changed.

## Candidates for removal (listed, NOT removed)

These were evaluated and deliberately kept — removing them would
be scope creep, a security-boundary change, or a loss of honest
signposting:

- **`confirm-password` routes + page** (`routes/auth.php`,
  `Pages/Auth/ConfirmPassword.tsx`, `ConfirmablePasswordController`).
  Stock Breeze scaffolding; no route currently requires the
  `password.confirm` middleware, so the page is unreachable in
  normal use. Kept: it is auth scaffolding, and touching auth
  boundaries is out of Day 32 scope. Revisit on Day 45
  (security review) — either wire it to a sensitive action or
  remove it then.
- **`GET /up`** (Laravel health check). Not part of the user
  journey, but it is the deploy's health probe (Render
  `healthCheckPath`, and the VPS deploy's liveness check). Keep.
- **`sanctum/csrf-cookie`**. Stock Sanctum route Breeze's SPA
  auth relies on. Keep.
- **Knowledge Base / Settings placeholder pages.** Not features,
  but they answer instead of 404ing and they are Day 38/43
  scope. Do not remove.
- **Profile pages** (`/profile`, password update, account
  delete). Account management, not the journey core — but a user
  who cannot change their password or delete their account has
  no complete product. Keep.
- **Email verification / password-reset routes.** Auth support
  for Step 1. Keep.

## Out-of-journey surface (inventory — everything else, and why it stays)

| Surface | Why it stays |
|---|---|
| Landing page `/` | Step 1 entry; the public face of the product |
| Dashboard `/dashboard` | Journey hub (stats + recent conversations link to every step) |
| Auth (login/register/verify/reset/profile/logout) | Step 1 + account management |
| Organizations | Step 2 |
| Documents | Steps 3–4 |
| Conversations | Steps 5–7 |
| Usage | Step 8 |
| Knowledge Base / Settings placeholders | Honest signposts, Day 38/43 scope |
| Error pages (404/403/419/429/500, Inertia + Blade) | Journey failure states (Day 23) |
| `/up` health check | Deploy liveness probe |
| Rate limits (`config/rate_limits.php`: ask 30/min, upload 10/min, conversations 10/min) | Abuse protection for Steps 3 and 5 (Day 46 to re-verify) |

Nothing else exists. There are no dead routes beyond the two
removed components and the dormant confirm-password page above;
`php artisan route:list` shows 38 routes, all accounted for here
or in the candidates table.

## Definition of Done (Days 31–60 plan) — status after Day 32

| Item | Status |
|---|---|
| One coherent end-to-end product journey | ✅ This document — all 8 steps verified against code |
| Secure document processing with visible status | ✅ Done (duplicate handling + retry added Day 34) |
| RAG answers with genuine source references | ✅ Done (page/section detail added Day 35) |
| Clear no-answer behavior | ✅ Exact don't-know text, tested |
| Conversation history | ✅ Done |
| Honest AI usage display | ✅ Done |
| Tenant-isolation tests | ✅ Exist (Day 33 to extend) |

## Day 44 walkthrough (2026-12-04) — first-time user, real browser

Walked the whole journey as a brand-new user in headless Chrome
against a scratch copy (fresh DB, real queue worker, mock provider):
register → personal org auto-created → upload a .txt → ask → answer
with source → conversation history → usage. Everything worked
except three frictions, all fixed the same day:

1. **The fresh-user dashboard was a blank white page.** Day 38's
   onboarding card called `route('organizations')`, a name that
   does not exist (the real name is `organizations.index`).
   Ziggy throws on an unknown name, React unmounts, and the
   first screen of the product was empty. Fixed, and a regression
   test (`FrontendRouteNamesTest`) now asserts every Ziggy route
   name used by the frontend exists server-side.
2. **The Documents list never updated itself.** After upload the
   row sat on "pending" until the user reloaded by hand. The list
   (and the document detail page) now re-fetch every 5 seconds
   while anything is pending/processing, and stop once settled.
   Verified live: the Ready badge appeared ~5 s after upload
   with no reload.
3. **Upload dates showed raw server time** (`2026-12-04
   07:59:51`, UTC) instead of the viewer's local time. The
   Documents list and detail page now use the shared
   `formatDateTime` helper (Day 40), like Conversations and
   Usage already did.

Still open after the walkthrough (not fixed Day 44): the upload
form requires a typed title even though the filename would do;
the dashboard greets a brand-new user with "Welcome back"; the
Usage by-day chart lists 30 rows even when 29 are zero.
