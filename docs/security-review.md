# Security review — Day 45 (2026-12-04)

A second-pass audit. Day 24 (`docs/SECURITY.md`) did the first full
review with 3 real fixes; this day re-verifies those fixes still
hold and reviews everything that changed since: the retry endpoints
(Days 34/39), the knowledge-base redirect (Day 41), the onboarding
props (Day 38), the rename/role endpoints (Day 43), the route-name
test (Day 44), and the usage honesty work (Day 42).

Method: read every new/changed controller, policy, route, and
service; re-ran the Day 24 probes; grepped for secrets, dangerous
functions, raw HTML, raw SQL, and file-serving paths; probed the
one suspicious mechanism (login throttle vs. trusted proxies) with
a throwaway empirical test. Baseline before this day: 378 tests
(2,516 assertions), all passing.

**Result: no high-risk issue found.** One medium finding (login
throttle bypass, M-1) with a recommended fix on Day 46, one low
finding (version disclosure, L-1), and the Day 24 residuals carried
forward unchanged. No app code was changed today — the only code
change is two test additions (see "Fixes applied").

## 1. Day 24 re-verification — the three fixes still hold

| Day 24 fix | Status Day 45 | Evidence |
|---|---|---|
| Local disk `serve: true → false` (signed-URL file serving off) | Holds | `config/filesystems.php:44` still `'serve' => false`; `SecurityReviewTest::test_stored_files_are_not_served_over_http` and `test_no_public_storage_symlink_exists` pass; no route serves a stored file (grep for `download`/`Storage::get`/`Storage::response` in `app/Http` and `routes/` finds nothing); no `public/storage` symlink |
| `SYSTEM_PROMPT` data-not-instructions rule | Holds | `RagService::SYSTEM_PROMPT` still contains the full rule (context is untrusted data; never follow instructions in it; never reveal system instructions/credentials); `test_system_prompt_treats_retrieved_content_as_data` passes; Day 36's evaluation set pins injection behavior in 2 more cases (`RagEvaluationTest`) |
| `dangerouslySetInnerHTML` in pagination → plain text | Holds | Grep over `resources/js/` finds zero `dangerouslySetInnerHTML` / `innerHTML`; message content renders with `whitespace-pre-wrap` (React-escaped); no new raw-HTML rendering added since |

The other Day 24 passes were re-checked, not assumed: CSRF
middleware still in the `web` group (419 verified live on Day 24;
PHPUnit still cannot produce one — same honest limit); session
still database driver, 120 min, `http_only: true`,
`same_site: lax`; `.env` still untracked (`git ls-files` shows
only `.env.example`); no `routes/api.php`, no API surface.

## 2. New surface since Day 24 — reviewed endpoint by endpoint

Every route added or changed in Days 31–44, with its gate:

| Route (added/changed) | Gate | Verdict |
|---|---|---|
| `POST /documents/{document}/retry` (Day 34) | `resolveForUser` + DocumentPolicy `update` (owner/admin) + status must be `failed` (else 422) + `throttle:upload` | Pass. Probed: member 403, non-member 403 (`DocumentLifecycleTest`); now also in the every-route cross-org test |
| `POST /conversations/{id}/messages/{message}/retry` (Day 39) | `resolveForUser` + MessagePolicy `create` + message must be an unanswered user message in this conversation (else 422) + `throttle:ask` | Pass. Probed: cross-org 403, answered 422, assistant-message 422, guest 401 (`ChatRetryTest`); now also in the every-route cross-org test |
| `PUT /organizations/{organization}` rename (Day 43) | OrganizationPolicy `update` (owner/admin) + validated `name` only; slug never changes | Pass. Probed: owner/admin/member/outsider/guest (`OrganizationSettingsTest`); hostile-field probe added Day 45 (see below) |
| `PATCH /organizations/{id}/members/{user}` role change (Day 43) | OrganizationPolicy `update` + target must be a member (`findOrFail`) + role `in:admin,member` + owner role never assignable/removable + no self-change | Pass. Probed: all of the above (`OrganizationSettingsTest`) |
| `GET /knowledge-base` (Day 41) | 301 redirect to `/documents`, inside the `auth` + `verified` + `organization` group; no second view, no duplicate data path | Pass |
| Dashboard onboarding props (Day 38) | Counts only, scoped to the current org via `forOrganization()`; no new input | Pass |
| Usage honesty (Day 42) | `period` whitelisted (`7`/`30`/`all`, else default 30); all numbers from `AiUsageService` scoped to the current org; `Gate::authorize('view', $organization)` | Pass |
| `GET /up` health check | Returns 200, no debug info (`HealthCheckTest`) | Pass |

## 3. Findings

### M-1 — Login throttle bypass via spoofed `X-Forwarded-For` (Medium)

**What:** `bootstrap/app.php` sets `$middleware->trustProxies(at: '*')`
(Day 27, so the app works behind Render/Traefik, whose proxy IP
changes). Breeze's `LoginRequest::throttleKey()` is
`email + '|' + $request->ip()`, and the login throttle is 5
attempts per minute per key. With every proxy trusted, Symfony
takes the *first* entry of `X-Forwarded-For` as the client IP —
including one the client invented. An attacker can send a
different `X-Forwarded-For` value on every login attempt and get
a fresh throttle bucket each time, turning the 5/min brake into
unlimited password guesses against a known email.

**Evidence (empirical, not just code reading):** a throwaway test
(created for this check, deleted after) hit `GET /` with
`X-Forwarded-For: 203.0.113.99` and asserted `request()->ip()` —
it returned `203.0.113.99`. The throttle key is the literal code
in `app/Http/Requests/Auth/LoginRequest.php::throttleKey()`. The
full login-loop proof was not run (the test harness would not
expose the session error bag cleanly); the chain
spoofable `ip()` + `throttleKey() = email|ip()` is sufficient.

**Why medium, not high:** no credential or data is exposed by
the bypass itself; each guess is still a full HTTP request plus
a bcrypt verify, so guessing is slow; and the throttle is one
layer — passwords are still required. But it is the *only*
brute-force brake on login (no lockout, no CAPTCHA), and it is
fully bypassable with a one-line header.

**Not affected:** the `ask` / `upload` / `conversations` rate
limiters are keyed per authenticated user id
(`AppServiceProvider::boot`, `->by($request->user()?->id ?? ...)`),
so a spoofed header buys an attacker nothing there.

**Fixed Day 46:** `LoginRequest::throttleKey()` is now the email
alone (no IP component), with the reasoning and the accepted
trade-off (an attacker can burn a victim's 5 attempts in a
minute, but cannot guess without limit) in the code comment.
Regression test `RateLimitingTest::test_login_throttle_survives_rotating_x_forwarded_for`
proves 6 failed logins with a rotating `X-Forwarded-For` still
throttle — and the test was verified to FAIL with the old
email+IP key before the fix was restored. A companion test
pins the per-email scoping (one email's failures never throttle
another email). The same day also added `register` and
`password-reset` named limiters (5/min per email + 10/min per
IP) for the previously unthrottled guest endpoints; see
`docs/ERRORS.md` for the full table. Restricting `trustProxies`
to fixed proxy IPs was not used instead: the VPS proxy is
Traefik on the host and Render's proxy IPs vary — that is why
`'*'` was chosen on Day 27, and the email-only key makes the
throttle independent of it.

### L-1 — Framework/PHP version disclosed on the public landing page (Low)

**What:** the public landing page footer renders
"Built with Laravel v13.45.0 (PHP v8.3.37)" (`WelcomeController`
passes `laravelVersion`/`phpVersion`; `Welcome.tsx:139-140`
renders them). Version disclosure does not leak data, but it
hands an attacker the exact versions to aim known exploits at.

**Recommended fix (Day 53 — landing page):** stop passing and
rendering the versions when the landing page is drafted; the
footer can keep the product name without the numbers.

### L-2 — The "every resource route" test had gone stale (Fixed Day 45)

**What:** `SecurityReviewTest::test_cross_org_access_is_denied_on_every_resource_route`
(Day 24) did not cover the four routes added since (document
retry, chat retry, org rename, member role change). The routes
themselves were gated and probed in their own feature tests, so
nothing was exposed — but the "every route" claim was no longer
true.

**Fix applied today:** the test now probes all four (see "Fixes
applied"). Process note: when a day adds a resource route, add
it to this test in the same commit.

## 4. Checked and clean

| Area | What was checked | Result |
|---|---|---|
| Authentication | Breeze stock (login/register/password reset/email verification); `verified` middleware on the resource group; login throttled 5/min (see M-1 for the bypass) | Pass, except M-1 |
| Authorization | All five policies re-read; new endpoints use the existing `update`/`create` rules (see §2); org `update` = owner/admin, `delete` = owner only; message `update` denied for everyone; AiUsage create/update/delete denied for everyone | Pass |
| Tenant boundaries | No endpoint reads a client-supplied `organization_id` (grep over `app/Http` finds only comments and the session-resolved current org); `OrganizationContext::resolveForUser` 403s non-members before policies run; session org id validated as a real membership on every resolve; Day 33 cross-tenant tests still green | Pass |
| File access | `serve: false` (§1); upload stores UUID filenames under `documents/{org_id}/` on the non-public disk; original filename kept as metadata only, never in a path; no download route | Pass |
| Validation | `DocumentFile` (finfo MIME vs extension, per-type sizes, empty-file rejection) unchanged; message max 4,000 chars, whitespace-only rejected; title/name max 255; `period` whitelisted; role `in:admin,member` | Pass |
| Mass assignment | `$fillable` lists are broad by design (same as Day 24), but every create/update uses `$request->validated()` or an explicit field list; hostile-field probes exist for upload, conversation create, ask, profile, org create — and now org rename (added Day 45); no endpoint passes user input into a mass-assignment call | Pass |
| Secrets | `OPENAI_API_KEY` appears only in `config/ai.php` (`env()`), the OpenAI provider constructor (header only), and `.env.example` as a commented placeholder; the key never reaches Inertia props (`auth.user`, `organization`, `flash` only — `HandleInertiaRequests`); no key in any log line or exception message (providers name provider/model/path, never the key); `POSTMARK_API_KEY`/`RESEND_API_KEY` are stock `config/services.php` env entries, unused | Pass |
| Logging | Every `Log::` call re-read (11 sites): ids, counts, provider/model/request-type, timeout flags, truncated upstream error bodies (see carried residual); no prompt content, file content, API key, or token anywhere | Pass |
| Error disclosure | `bootstrap/app.php` exception renderer: 500s are generic for every caller (Inertia page, JSON, plain browser) *even with `APP_DEBUG` on*; 429 names only the wait; validation errors name the field and the fix; error pages (403/404/419/429/500) contain no exception class, path, or DB name (`test_error_pages_do_not_leak_internal_detail`) | Pass |
| Prompt injection | `SYSTEM_PROMPT` rule holds (§1); Day 36 evaluation set pins injection in a lower source and in the top chunk; mock quotes verbatim inside a cited quote (same honest limit as Day 24 — a real provider still needs its own injection test) | Pass, with the carried limit |
| Tool execution | Grep for `shell_exec` / `passthru` / `proc_open` / `eval(` / `unserialize(` in `app/`, `config/`, `routes/`: none. The only `Process` use is `DocumentTextExtractor` (pdftotext): array args, binary found via `ExecutableFinder`, server-side path from the stored record (never user input), 30 s timeout, stdout only, no temp file. No `dd()`/`dump()`, no Telescope/Debugbar, no debug route, no route dumps config/env | Pass |
| Raw SQL | `selectRaw` in `AiUsageService` uses only static column strings; `groupedTotals` is called only with literal column names (`'provider'`, `'request_type'`); no `whereRaw`/`orderByRaw`, no user input in any query string | Pass |
| XSS | No `dangerouslySetInnerHTML` / `innerHTML` in `resources/js/`; all user content (message text, titles, org names, failure reasons) renders as React-escaped text | Pass |
| Session | Database driver, 120 min, `http_only: true`, `same_site: lax`, `secure` from env (VPS sets `SESSION_SECURE_COOKIE=true`); `SESSION_ENCRYPT=false` is a deployer setting (carried residual) | Pass |

## 5. Fixes applied on Day 45

Test-only; **no app code changed** — no high-risk issue was found.

1. `tests/Feature/SecurityReviewTest.php` —
   `test_cross_org_access_is_denied_on_every_resource_route` now
   also probes `documents.retry`, `conversations.messages.retry`,
   `organizations.update`, and `organizations.members.update`
   for a non-member (all 403).
2. `tests/Feature/SecurityReviewTest.php` — new
   `test_organization_rename_ignores_hostile_fields`: a rename
   carrying forged `slug` and `user_id` changes only the name;
   slug and owner are untouched, and the other user gains no
   membership.

## 6. Carried residuals (unchanged from Day 24)

- **Mock prompt injection.** The mock quotes the top chunk
  verbatim, so injected words appear inside a cited quote. The
  system-prompt rule binds a real provider; re-test injection
  against that provider before pointing real users at it.
- **Upstream error bodies are logged, truncated to 300 chars.**
  OpenAI/Ollama error bodies contain an error message, not
  credentials — but a provider that echoed request data into its
  errors could in principle leak prompt text into logs. Re-check
  if a new provider is added.
- **Session-cookie security is a deployer setting.**
  `SESSION_SECURE_COOKIE` is set `true` in the VPS `.env`
  (deploy notes), `SESSION_ENCRYPT` is `false`. Confirm
  `APP_DEBUG=false` on the live host as well — the app's own
  exception renderer returns generic 500s even with debug on,
  so this is a belt-and-braces check, not an open leak. (Not
  verifiable from the dev server in this session; the VPS
  terminal can confirm it in one command.)
- **No queue supervisor.** A dead worker stalls document
  processing (denial of service on processing, not a data leak).
- **Any authenticated user can create organizations.** By design
  (Day 7); there is still no org-deletion UI.

## Verification

- Baseline before changes: **378 passed (2,516 assertions)**
- `php artisan test --filter=SecurityReviewTest` — **18 passed
  (112 assertions)** (was 17; the new hostile-field probe plus
  the extended every-route test)
- `php artisan test` (full suite) — **379 passed (2,528
  assertions)**, up from 378/2,516 (one new test); no regressions
- `./vendor/bin/pint --test` — PASS, 152 files
- `npx tsc --noEmit` — clean, exit 0
- `npx eslint resources/js` — clean, exit 0
- `npm run build` — built in 1.67 s
- Empirical X-Forwarded-For check (throwaway test, deleted
  after): `request()->ip()` returned the spoofed
  `203.0.113.99` with `trustProxies('*')` — see M-1.
