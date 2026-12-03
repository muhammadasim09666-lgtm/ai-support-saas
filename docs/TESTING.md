# Testing (Day 25)

How the suite is organized, what it covers, and what it deliberately
does not cover. Run it with `php artisan test` (see "Running the suite").

## Running the suite

```bash
php artisan test                 # in order, ~9s, 290 tests (2026-12-03)
php artisan test --order-by=random   # order-independence check (see below)
php artisan test --filter=DocumentsTest
```

- `php artisan migrate:fresh` first if you want a clean dev database;
  the suite itself uses `RefreshDatabase` and never touches the dev DB.
- `npm run build` runs `tsc` first — that is the only automated check
  on the React/TSX layer (see "What the suite does not cover").
- `./vendor/bin/pint --test` for style.

## Coverage matrix

The plan's Day 25 areas, mapped to the files that cover them. Counts
are from 2026-12-03 (290 tests, 1839 assertions).

| Plan area | Test file(s) | Covered |
|---|---|---|
| Registration / login | `Auth/RegistrationTest` (3), `Auth/AuthenticationTest` (5) | Render + happy path; invalid input rejected field-by-field with no user created; login throttle after 5 failed attempts (6th = "Too many login attempts", still a guest); logout; wrong password stays a guest |
| Organization access | `TenantIsolationTest` (16), `AuthorizationTest` (7) | Personal org on registration + first visit; create (owner + becomes current, name required, 255 cap, guest 302); duplicate names get unique slugs (acme, acme-2, acme-3); index props (orgs + roles + current flag); show props (members + viewer role); switch (member works, non-member 403 + current unchanged, missing org 404); stale/forged session org falls back to the user's first org |
| Tenant isolation | `TenantIsolationTest`, `AuthorizationTest`, `SecurityReviewTest` (17) | Cross-org 403 re-probed on every resource route (documents show/destroy, conversation show + both ask endpoints, org show/switch, usage page session-scoped); scoped queries + dashboard props never leak Org B rows; policies follow member/admin/owner rules; policy checks the resource's org, not the session's current org |
| Document upload | `DocumentsTest` (19), `TextExtractionTest` (9), `ProcessDocumentTest` (6) | Pending record under current org, forged org id ignored; content-based MIME vs extension (PHP-in-.txt and text-in-.pdf rejected, real PDF accepted); per-type size limits; empty file rejected; hostile filename stored under a generated UUID name; failed upload leaves no stored file; upload title required + 255 cap; list paginates at 10/page |
| Document authorization | `AuthorizationTest`, `SecurityReviewTest`, `DocumentsTest` | Admin/owner delete, plain member 403, non-member delete 403; hostile mass-assignment fields ignored (organization_id, user_id, status, storage_path, extracted_text, failure_reason) |
| Conversation creation | `ChatBackendTest` (16), `ChatUiTest` (9) | Create lands in current org (forged org id ignored); title optional, 255 cap enforced; list shows only current org's conversations + message counts; list paginates at 10/page |
| AI usage recording | `AiUsageServiceTest` (15), `ChatBackendTest`, `ChatStreamingTest` (9), `UsageDashboardTest` (10) | Reported counts stored exactly with priced cost; estimated fallback (~4 chars/token, `is_estimated`); unknown model costs $0.00; embedding row once per processed document, none for failed docs; totals/by-provider/by-request-type/by-model/by-day aggregate org-scoped; recent list capped at 15 and period-scoped (Day 25 fix, see below) |
| Protected routes | `DashboardShellTest` (2), `ErrorHandlingTest` (16), `SecurityReviewTest` | Every shell route 302 for guests, 200 for verified members; unknown route → friendly 404 (Inertia + Blade); cross-org show → friendly 403; 429 before any controller work; 419/500 pages leak nothing |
| Auth flows (Breeze stock) | `Auth/EmailVerificationTest` (4), `Auth/PasswordResetTest` (5), `Auth/PasswordConfirmationTest` (3), `Auth/PasswordUpdateTest` (2), `ProfileTest` (6) | Verify screen + valid/invalid hash + resend notification; reset link request + valid token reset + invalid token rejected (password untouched); password confirm valid/invalid; password update requires current password; profile update/delete + duplicate-email rejection |
| RAG / retrieval / embeddings | `RagServiceTest` (12), `RetrievalTest` (15), `EmbeddingsTest` (15), `ChunkingTest` (13) | Grounded answers quote the top chunk with correct `[n]` citations; don't-know with empty sources; context cap drops whole chunks with a "N more" note; org-scoped retrieval, ready-only chunks, top-k + min-score (incl. the [-1, 1] boundary), tie-break by chunk id; null/wrong-dimension embeddings skipped; chunker word-boundary + overlap + determinism + metadata; invalid config throws (size ≤ 0, overlap < 0 or ≥ size) and overlap = size-1 is valid |
| Providers | `AiProvidersTest` (42) | Mock/Ollama/OpenAI chat + embed + structured (request shapes asserted); connection failure / 404 / malformed response / wrong-dimension vectors → `AiProviderException`; missing OpenAI key throws before any HTTP call; fallback uses the fallback provider, both-failing names both; streaming (NDJSON/SSE) incl. malformed lines, fallback before-first-chunk only, no retry after a chunk |
| Streaming + chat UI | `ChatStreamingTest` (9), `ChatUiTest` (9) | Deltas concatenate to exactly the non-streaming answer; done event carries sources + saved messages; usage row + auto-title; same question twice → identical deltas; don't-know streams as one chunk; provider dying mid-stream → delta then error event, partial text NOT saved; show props carry sources per message (persisted in metadata) |
| Error handling | `ErrorHandlingTest` (16) | See `docs/ERRORS.md`: 404/403/419/429/500 pages, rate limits (ask 30/min, upload 10/min), timeout message, empty-output guards, structured-JSON validation, missing-file → failed + reason, permanently failing job → `failed_jobs` row |
| Security | `SecurityReviewTest` (17) | See `docs/SECURITY.md`: mass assignment, cross-org re-probe, file access (`serve: false`), CSRF middleware, secrets, logging, prompt injection |
| Database design | `DatabaseDesignTest` (3), `Unit/DocumentStatusTest` (6) | 15 migrations run clean; duplicate membership rejected; status lifecycle transitions (pending → processing → ready, terminal ready/failed) |

## What the Day 25 audit found

**One real bug, fixed:** `AiUsageService::recent()` ignored the
selected period — `UsageController` passed no `$since`, so a row
older than the selected window still appeared in "recent requests"
even though the controller's docblock and the Day 22 report said
every section respects the period. Fix: `recent()` takes an
optional `?Carbon $since` (via the existing `scopedQuery`) and the
controller passes the period's `$since`; regression test
`UsageDashboardTest::test_recent_requests_respect_the_selected_period`
(period=7 shows only the two in-window rows, newest first).

**One test-hygiene bug, fixed:** `ErrorHandlingTest::test_upload_endpoint_is_rate_limited`
posted a real upload with no `Storage::fake()`, so every full-suite
run left one real file under `storage/app/private/documents/`.
Fixed by faking storage (and the queue) in that test; a full run
now leaves zero files. Verified per file: DocumentsTest,
ProcessDocumentTest and SecurityReviewTest leave none; the Day 12
`test-fixtures/` directory is still cleaned in tearDown and no
leftovers remain after a full run.

**Gaps filled (23 new tests, all in existing files):** org index/show
props, duplicate-name slugs, org name 255 cap, guest org creation,
switch-to-missing-org 404, stale-session fallback, dashboard recent
cap (5, newest first), usage `period=all` on a fresh org (one
zero-filled day), recent cap (15), conversation title 255 cap,
exactly-4000-character message accepted, document pagination
(10/page) + title validation, registration validation, login
throttle, verification resend, invalid reset token, profile
duplicate email, min-score [-1, 1] boundary, chunker overlap =
size-1 valid.

**Deliberately left open (with reasons):**

- The Day 20 disconnect partial-save rule (client leaves mid-answer
  → partial text saved) cannot be exercised in PHPUnit — there is no
  real client disconnect there. It stays documented in code + docs,
  not faked into a test.
- No line/branch coverage numbers: `php -m` shows no Xdebug/PCOV
  and installing one is out of scope (no new dependencies).
  `phpunit.xml` already has a `<source>` include for `app`, which
  is the coverage config waiting for a driver — add Xdebug/PCOV
  later and `php artisan test --coverage` will just work.
- The React/TSX layer has no test runner: no Vitest is installed
  and adding one is out of scope. React is covered only by `tsc`
  (runs first in `npm run build`) plus the server-side Inertia
  props tests, which assert exactly what each page receives.
- Live Ollama/OpenAI streaming is code + `Http::fake` bodies only —
  no Ollama server or OpenAI key exists on this dev server.
- No real end-to-end 500 in a test (no test-only route) — the 500
  page is covered by driving the exception handler directly with a
  marker exception (see `docs/ERRORS.md`).
- CSRF 419 cannot be produced in PHPUnit — Laravel's CSRF
  middleware deliberately skips verification while running unit
  tests. Verified live instead (see `docs/SECURITY.md`).

## Random-order check

`php artisan test --order-by=random` passes with no failures, so
the suite has no inter-test dependencies (shared state, leaked
files, queue state). Recorded runs (2026-12-03):

- In order: 290 passed (1839 assertions), ~9s.
- Random order seed 1796301739 (267 tests, before the Day 25
  additions): 267 passed.
- Random order seed 1796301933 (290 tests, after): 290 passed, ~9s.

## Test-writing gotchas (learned the hard way on Day 25)

- `Model::create()` ignores non-`$fillable` attributes — an
  explicit `created_at` passed to `::create()` is silently dropped
  and Eloquent stamps every row with the same second, which makes
  `latest()` ordering undefined. Use factories (forceFill) or set
  the attribute and `save()` when a test needs distinct timestamps.
- Routes in the `auth` + `verified` + `organization` group run
  `EnsureOrganization` before the controller, so a personal
  organization may already exist when the controller's validation
  runs — do not assert a zero row count after a rejected POST on
  those routes without accounting for it.
- Rows created in the same second tie on `created_at`; give seeded
  rows explicit, spaced timestamps whenever a test asserts order
  (the usage tests already do this — see `seedWorld()` in
  `UsageDashboardTest`).
- Upload tests must fake storage (`Storage::fake('local')`) and the
  queue (`Queue::fake()`) or a successful upload writes a real file
  to the dev disk and runs the processing job inline.
