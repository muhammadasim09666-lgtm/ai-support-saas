# Build log — AI Support SaaS MVP

Day-by-day record of how this project was built, moved verbatim out of `README.md` on Day 28 (2026-12-03) so the README could become portfolio-shaped. Each entry is dated and states what was verified that day; the test counts are the counts as of that day. Where a line has since gone stale (a "next step" that is now done, a status that has since changed), it is fixed in place and marked **[updated Day 28]** — the history is kept, not rewritten.

## Day 1 — Environment report (2026-12-03, this VM)

| Tool | Status | Version / note |
| --- | --- | --- |
| PHP | ✅ present | 8.3.6 (cli, NTS, OPcache) |
| Composer | ✅ present | 2.11.3 |
| Node.js | ✅ present | v24.22.1 |
| npm | ✅ present | 10.9.4 |
| Git | ✅ present | 2.43.0 |
| Laravel CLI | ❌ not installed | Not needed — used `composer create-project` |
| PostgreSQL (`psql`) | ❌ not installed | **Fallback: SQLite** for dev (plan's Postgres comes later / on deploy) |
| Redis (`redis-cli`) | ❌ not installed | **Fallback: database queue/cache/session** |
| Docker | ❌ not installed | Not installed, per task scope |
| Ollama | ❌ not installed | **Fallback: mocked AI** (plan cost-control rule: $0, local/mocked first) |
| `pdo_sqlite` PHP ext | ✅ present | SQLite works |

Nothing was installed with `apt`, no `curl | bash` installer was run, and
no `laravel/boost` was installed. `.env` is git-ignored (see `.gitignore`).

## Local setup

Local Git only so far — no remote, no push. **[updated Day 28:**
the GitHub repo still does not exist; on 2026-12-03 Muse tried to
create it and GitHub returned 403 (the Muse GitHub app cannot create
repos on this account), so Jackson was asked to create the empty
public repo himself and the push is waiting on that. See the main
README's Deployment section.**]** From a copy of this
project:

```bash
cd ai-support-saas
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm install
npm run build        # or: npm run dev
php artisan serve    # http://127.0.0.1:8000
```

AI config lives in `.env.example` (commented placeholders only — no keys).
**[updated Day 28:** the provider abstraction landed Day 17
(Mock/Ollama/OpenAI); the default `mock` provider makes no external
calls, and no real provider has been called from this server.**]**
See `AI_PROVIDER`, `OLLAMA_HOST`, `OPENAI_API_KEY`.

## Tests

```bash
php artisan test
```

Day 2 result: **25 passed (61 assertions)** — Breeze auth/profile tests
(registration, login, password reset/confirmation/update, email
verification, profile) + example tests. SQLite in-memory via `phpunit.xml`.

## Verification (Day 2, 2026-12-03)

- `php artisan --version` → Laravel 13.45.0
- `npm run build` (`tsc && vite build`) → ✅ built in ~1.6s
- `php artisan test` → ✅ 25 passed
- `php artisan serve` + curl: `/` → 200 (Inertia `Welcome`, `#app`
  present), `/login` → 200, `/register` → 200, `/dashboard` → 302
  (guest redirected to login, as expected)
- Static snapshots of the served pages:
  `~/workspace/your_files/ai-support-saas-day2-welcome.html` and
  `~/workspace/your_files/ai-support-saas-day2-login.html`
  (raw served HTML; needs `public/build` assets to render fully)
- **Not verified visually in a browser** — checks were curl + test based.

## Fixes made during Day 2 (deviations from a clean scaffold)

1. **Vite peer conflict (Breeze scaffold):** the scaffold pinned
   `vite ^8.0.0` with `@vitejs/plugin-react ^4.2.0` (peer Vite ≤ 7) while
   `laravel-vite-plugin ^3.1` requires Vite 8 → `npm install` failed
   with `ERESOLVE`. Fixed by bumping `@vitejs/plugin-react` to `^6.0.0`
   (peer Vite 8) and `@types/node` `^18` → `^22.12.0` (Vite 8 needs
   `@types/node ^20.19 || >=22.12`).
2. **Missing `resources/js/bootstrap.js`:** Breeze's `app.tsx` imports
   `./bootstrap` but the file was absent → `vite build` failed. Restored
   the standard Laravel axios bootstrap file and added `axios` as a
   devDependency.

## Known limitations

- Dev database is SQLite, not PostgreSQL; queue/cache/session are
  database-backed, not Redis.
- AI provider: the mock provider is the default and makes no external
  calls. **[updated Day 28:** the provider abstraction landed Day 17
  (Mock/Ollama/OpenAI behind one interface); Ollama is not installed
  on this server and OpenAI has never been called for real — both
  providers are tested with faked HTTP responses only.**]**
- No shadcn/ui components yet; Breeze's own Tailwind components are in
  use. `resources/js` uses Breeze's PascalCase layout
  (`Components/`, `Layouts/`, `Pages/`, `types/`) rather than the plan's
  lowercase `components/hooks/layouts/lib/pages/types` — `hooks/` and
  `lib/` do not exist yet.
- Local Git repository initialised on Day 3 (`git init`, first commit
  below). **[updated Day 28:** still no remote and nothing pushed —
  the GitHub repo does not exist yet; Muse tried to create it on
  2026-12-03 and GitHub returned 403, so Jackson was asked to create
  the empty public repo himself and the push is waiting on that.**]**
- The scaffold ships a stock `AGENTS.md` whose setup block suggests
  installing Laravel Boost and a `curl`-based PHP installer. Those were
  **not** run and must not be run for this project (Jackson declined
  them); the file is left untouched pending a Day 3 decision.

## Day 3 — Git + architecture (2026-12-03)

- `git init` (branch `main`), local identity Jackson
  <muhammadasim09666@gmail.com> (repo-local config only).
- `.env` verified ignored (`git check-ignore -v .env` → `.gitignore:3`);
  `.env`, `node_modules/`, `vendor/`, `public/build`,
  `.phpunit.result.cache`, and `database/*.sqlite` are untracked.
  `.env.example` holds placeholders only — no real keys.
- Folder skeleton only: `app/Services/`, `app/Jobs/`,
  `app/Policies/` (`.gitkeep` each). No feature code, models, or
  migrations — architecture only.
- Added [docs/ARCHITECTURE.md](ARCHITECTURE.md) (starter-kit
  layout, planned models, request flow, security/cost rules).
- Initial commit: `feat: Day 1-2 Laravel + React foundation; chore:
  Day 3 git + architecture`. Verified after commit: `npm run build`
  ✅, `php artisan test` ✅ 25 passed (61 assertions),
  `git status` clean.

## Day 4 — Dashboard shell (2026-12-03)

- Reworked `AuthenticatedLayout` into a SaaS app shell: fixed left
  sidebar on desktop (`lg:`), slide-in drawer + backdrop on mobile
  (hamburger toggle), sticky header with the user menu (Profile +
  Log Out, Breeze routes), main content area.
- Sidebar nav, in order: Dashboard, Knowledge Base, Documents,
  Conversations, Usage, Settings — with active-state highlighting
  per route. New `Components/SidebarLink.tsx` (Breeze `NavLink`
  pattern, sidebar styling).
- Routes (all `auth` + `verified`): `/dashboard`, `/knowledge-base`,
  `/documents`, `/conversations`, `/usage`, `/settings`. The five new
  pages are placeholders only (`Pages/*/Index.tsx` + shared
  `Components/Placeholder.tsx`) labelled with the plan day they land
  on — no feature code yet.
- New test `tests/Feature/DashboardShellTest.php`: guests are
  redirected to login from all six routes; authenticated users get
  200 on all six. Suite now **27 passed (79 assertions)**.
- Verified: `npm run build` ✅, `php artisan test` ✅, guest curl
  302 → `/login` on all six routes. **Not verified visually in a
  browser** — curl + test based only.

## Day 5 — Dashboard UI (2026-12-03)

- Thin `DashboardController` (`app/Http/Controllers/DashboardController.php`)
  now serves `GET /dashboard` (was a route closure) and returns the
  `Dashboard` Inertia page with `stats` + `recent_conversations` props.
- Stats are honest zeros — no fake data: `documents_count 0`,
  `conversations_count 0`, `ai_requests_count 0`, `estimated_cost 0.00`,
  `recent_conversations []`. The Document / Conversation / AiUsage
  tables do not exist yet, so the controller queries nothing; real
  wiring lands on Day 9 (documents), Day 18 (conversations) and
  Day 21 (AI usage / cost). A real `users` count was considered and
  left out — it would have broken the 4-card KPI grid for no benefit.
- Reusable components: `Components/StatCard.tsx` (label, value, hint,
  link to its section), `Components/RecentConversations.tsx` (list
  when data exists, empty state otherwise), `Components/DashboardSkeleton.tsx`
  (pulse skeleton shown while Inertia navigates, via Inertia 2
  `router.on('start'/'finish')` events).
- Dashboard page: responsive 4-card KPI grid (Documents,
  Conversations, AI requests, Estimated cost) + Recent conversations
  panel with an empty state ("No conversations yet — they appear here
  once chat lands on Days 18–19", with a link to Conversations).
  Day 4 shell (sidebar/header/user menu) untouched.
- New test `tests/Feature/DashboardTest.php`: guests get 302 to
  login; authenticated users get 200 and the page receives the zero
  stats props. Suite now **29 passed (101 assertions)**.
- Verified: `npm run build` ✅, `php artisan test` ✅, guest curl
  `/dashboard` 302 → `/login`, `/login` 200. **Not verified visually
  in a browser** — curl + test based only.

## Day 6 — Database design (2026-12-03)

- 7 new migrations (existing `users` migration untouched): `organizations`,
  `organization_user` (pivot, role owner/admin/member, unique per
  org+user), `documents` (status pending/processing/ready/failed,
  default pending), `document_chunks` (chunk_index, content, metadata
  json, unique per document+index), `conversations`, `messages`
  (role user/assistant/system), `ai_usage` (tokens + decimal(10,6)
  estimated_cost). Every tenant-owned entity carries `organization_id`.
- 6 new models (`Organization`, `Document`, `DocumentChunk`,
  `Conversation`, `Message`, `AiUsage`) + org relations added to
  `User`; membership role lives on the pivot, no role/status columns
  on `users`. `AiUsage` uses the singular `ai_usage` table.
- `docs/DATABASE.md` added: table/column notes, relationship map,
  tenant-scoping rules, and deferred decisions (no embedding column
  until Day 14; dashboard stats stay at zero until org scoping on
  Day 7 — global counts would be wrong for multi-tenant data).
- New test `tests/Feature/DatabaseDesignTest.php`: all 8 tables exist,
  a full org → user → document → chunk → conversation → message →
  ai_usage chain creates through relationships, pivot stores a role,
  duplicate membership is rejected. Suite now **32 passed
  (123 assertions)**. `php artisan migrate:fresh` runs clean on the
  dev SQLite DB; `migrate:status` shows all 10 migrations ran.
  Pint clean.

## Day 7 — Organizations and tenancy (2026-12-03)

- Org context: `Services/OrganizationContext.php` — current org id in
  session (`current_organization_id`), validated as a real membership
  on every resolve (stale/forged values fall back to the user's first
  org); `ensureFor()` creates a personal org ("{FirstName}'s
  Organization", unique slug, owner) only when the user has none.
  `Middleware/EnsureOrganization.php` (`organization` alias) runs on
  the auth route groups and guarantees an org before any page loads.
- Registration also creates the personal org
  (`RegisteredUserController`); the middleware fallback is idempotent,
  so no user is ever double-created.
- `Policies/OrganizationPolicy.php` (registered explicitly via
  `Gate::policy` in `AppServiceProvider`): view = any member, update =
  admin/owner, delete = owner only.
- Tenant scoping: `Models/Concerns/BelongsToOrganization.php` gives
  `Document`, `Conversation` and `AiUsage` an explicit
  `scopeForOrganization()` — no global scope, so seeders/tests can
  still query across tenants. `User` gained `belongsToOrganization()`
  and `roleIn()` helpers.
- Minimal org surface (all `auth` + `verified` + `organization`):
  `OrganizationsController` — list (`/organizations`), create (name
  only, creator becomes owner, becomes current), view (`/organizations/{organization}`,
  policy 403 for non-members), switch (POST, member-only, 403
  otherwise). Inertia pages `Organizations/Index.tsx` (list + create
  form + switch buttons) and `Organizations/Show.tsx` (details +
  members). The sidebar now shows the current org name/role, linking
  to the org list. Current org is shared on every Inertia page as
  `organization` (`types/index.d.ts`).
- Dashboard payoff: `DashboardController` now counts the CURRENT
  org's real documents/conversations/ai_usage and lists its recent
  conversations — still 0 for a fresh org, now real scoped zeros.
- New test `tests/Feature/TenantIsolationTest.php`: registration and
  first visit create a personal org (owner); User A gets 403 viewing
  and switching to Org B while their own org works; scoped queries
  and dashboard props never include Org B's records (2 docs / 1
  conversation / 2 usage rows / $1.75 for A vs B's data excluded);
  policy rules (member view-only, admin update, owner delete);
  `belongsToOrganization`/`roleIn` helpers; org creation + name
  validation. Suite now **41 passed (187 assertions)**.
- Verified: `php artisan migrate:fresh` ✅, `npm run build` ✅
  (3.22s), `php artisan test` ✅, Pint ✅, guest curl `/dashboard`
  and `/organizations` 302 → `/login`, `/login` 200. **Not verified
  visually in a browser** — curl + test based only.

## Day 8 — Authorization (2026-12-03)

- Policies (all registered explicitly via `Gate::policy` in
  `AppServiceProvider`, same as Day 7): `DocumentPolicy` and
  `ConversationPolicy` — view = member of the resource's own org,
  create = member of the target org, update/delete = admin/owner.
  `MessagePolicy` — view/create = member of the parent conversation's
  org, update = denied for everyone (messages are immutable),
  delete = admin/owner. `AiUsagePolicy` — view = member of the usage
  record's org, create/update/delete = denied for everyone (usage
  rows are system-written, Day 21). Membership is always read from
  the `organization_user` pivot via `belongsToOrganization()` /
  `roleIn()`; policies check the RESOURCE's org, not the session's
  current org — a user in two orgs may view a document in either.
- Membership validation: `OrganizationContext::resolveForUser($user,
  $orgId)` resolves a client-supplied organization id to an
  Organization only when the user is a member — missing org 404s,
  non-member aborts 403. Both show controllers resolve the resource's
  org through it before authorizing.
- Minimal HTTP enforcement: `DocumentsController@show`
  (`/documents/{document}`) and `ConversationsController@show`
  (`/conversations/{conversation}`), `auth` + `verified` +
  `organization`, `Gate::authorize('view', ...)` (403 for
  non-members), with minimal Inertia show pages. Index placeholder
  routes untouched; no upload/edit/delete/chat UI — authorization
  only. New test factories for Organization, Document,
  DocumentChunk, Conversation, Message, AiUsage.
- New test `tests/Feature/AuthorizationTest.php`: guests 302 on show
  routes; non-members 403 (HTTP) and Gate-denied; members 200 but
  denied update/delete; admin/owner allowed update/delete; message
  update denied for everyone; AiUsage create/update/delete denied
  for everyone; forged organization_id rejected 403 by the helper;
  a user whose current org is A can still view an Org B document
  they are a member of (resource-org rule).
- Verified: PHP 8.3.6 + Composer 2.11.3 reinstalled after the VM
  reset wiped them; `php artisan migrate:fresh` ✅ (all 10 migrations
  Ran), `php artisan test` ✅ **48 passed (252 assertions)** — the
  Day 7 baseline of 41 plus the 7 new `AuthorizationTest` tests
  (65 assertions), `npm run build` ✅ (1.82s, `tsc` + vite), Pint ✅
  (83 files; 5 style issues fixed in the new factories), guest curl
  `/dashboard` 302 → `/login`, `/login` 200. **Day 8 is verified.**
  **Not verified visually in a browser** — curl + test based only.

## Day 9 — Documents UI (2026-12-03)

- `DocumentsController` gained `index`, `store` and `destroy` (show
  landed Day 8). Index replaces the Day 4 placeholder closure:
  `GET /documents` lists only the current org's documents via
  `scopeForOrganization()`, newest first, 10 per page, with title,
  filename, status, size, uploader name and date, plus a link to the
  Day 8 show page. `POST /documents` and `DELETE
  /documents/{document}` added; the index keeps the Day 4 route name
  `documents` so the sidebar and dashboard links keep working.
- Upload (minimal, Day 10 hardens it): title required + file
  required, `.txt`/`.md`/`.pdf` up to 10 MB, stored on the local
  disk under `documents/{organization_id}/` — the org always comes
  from the session, a client-supplied `organization_id` is never
  read. Records are created as `pending`; no processing yet
  (Day 11). Delete removes the stored file AND the record, admin /
  owner only via `DocumentPolicy` (plain members get 403), with a
  confirm step and a success flash.
- Reusable components: `Components/StatusBadge.tsx` (pending amber,
  processing blue, ready green, failed red),
  `Components/DocumentUploadForm.tsx` (title + file, Inertia
  `useForm`, upload progress bar, inline validation errors, title
  prefilled from the file name). The list reuses the Day 4
  `Placeholder` empty state, shows a success flash banner, and
  scrolls horizontally on mobile. Flash is now shared on every
  Inertia page (`HandleInertiaRequests` + `types/index.d.ts`).
- New test `tests/Feature/DocumentsTest.php` (8 tests): guests 302;
  the index shows only the current org's documents (a cross-org
  document never appears); upload creates a `pending` record with
  the file stored under the current org; a forged `organization_id`
  in the upload is ignored; upload without a file and with an
  unsupported type fail validation; admin/owner delete removes
  record + file while a plain member gets 403; a non-member gets
  403 deleting another org's document. Suite now **56 passed
  (311 assertions)**.
- Verified: `php artisan migrate:fresh` ✅, `php artisan test` ✅,
  `npm run build` ✅ (2.31s, `tsc` + vite), Pint ✅ (84 files),
  guest curl `/documents` 302 → `/login`, `/login` 200.
  **Not verified visually in a browser** — curl + test based only.

## Day 10 — Document upload backend (2026-12-03)

- **PHP was gone again** (second VM wipe today): the system
  os-intent replay restored PHP 8.3.6 + all extensions itself; only
  Composer was still missing, reinstalled as 2.11.3 via the official
  installer (download + SHA-384 verify + `php`, not a curl|bash
  pipe — apt only has Composer 2.7.1). Recovery commands are now
  saved in `docs/PHP-REINSTALL.md` so the next wipe is one
  copy-paste. Confirmed `php.ini`: `upload_max_filesize` 2M,
  `post_max_size` 8M — PHP caps single files at 2M before Laravel
  sees them, so the app's 10 MB pdf rule is the contract, not the
  effective ceiling on this server (php.ini is not edited — it
  would not survive a reset either).
- Hardened upload: new `StoreDocumentRequest` (authorization is the
  `DocumentPolicy` `create` rule on the session's current org; a
  client-supplied `organization_id` is never read) + new
  `Rules/DocumentFile` — content-based validation, not
  extension-based: the file's finfo-guessed MIME must match its
  extension (`.txt` → `text/plain`, `.md` → `text/plain` /
  `text/markdown`, `.pdf` → `application/pdf`), so a PHP script in a
  `.txt` name or text in a `.pdf` name is rejected; per-type size
  limits txt/md 2 MB, pdf 10 MB; empty (0-byte) files rejected; a
  failed upload (`UPLOAD_ERR_*`) is a validation error, never a 500.
- Secure storage: files land on the `local` disk
  (`storage/app/private`, non-public — no `public/storage` symlink,
  no route serves files) under `documents/{organization_id}/` with
  a server-generated name (UUID + validated extension). The
  original filename is metadata only, never in the stored path
  (Symfony also strips `../` from the client name). Store-file +
  create-record are wrapped so a DB failure deletes the stored file
  (no orphans); `destroy()` still deletes file + record.
- Status lifecycle (contract for Day 11's job): `Document` gained
  `STATUSES` / `TRANSITIONS` / `canTransitionTo()` /
  `transitionTo()` / `markProcessing()` / `markReady()` /
  `markFailed($reason)` — valid path pending → processing → ready,
  or pending/processing → failed; ready/failed are terminal and
  anything else throws `InvalidArgumentException`. New nullable
  `failure_reason` column (migration
  `2026_12_03_140000_add_failure_reason_to_documents_table`).
  Lifecycle documented in `docs/DATABASE.md` and
  `docs/ARCHITECTURE.md`. No processing/extraction/chunking yet
  (Days 11–13).
- Tests: `tests/Feature/DocumentsTest.php` +9 (spoofed PHP-in-.txt
  rejected, text-in-.pdf rejected, real PDF accepted, 3 MB txt and
  11 MB pdf rejected, empty file rejected, hostile `../../evil.txt`
  stored as `documents/{org}/<uuid>.txt` with nothing escaping the
  org dir, guest POST 302, failed upload leaves no stored file) and
  new `tests/Unit/DocumentStatusTest.php` (6 tests: full lifecycle,
  fail-with-reason, ready/failed terminal, processing never returns
  to pending, unknown status rejected). Suite now **71 passed
  (368 assertions)**.
- Verified: `php artisan migrate:fresh` ✅ (11 migrations incl. the
  new one), `php artisan test` ✅, `npm run build` ✅ (2.70s),
  Pint ✅ (88 files), guest curl `/documents` 302 → `/login`,
  `/login` 200, server stopped afterwards, port closed.
  **Not verified visually in a browser** — curl + test based only.

## Day 11 — Queues and jobs (2026-12-03)

- **PHP was gone a third time** (VM wipe, third today — ~12:56,
  ~13:54, ~14:05 PKT): reinstalled from the recipe in
  `docs/PHP-REINSTALL.md` (apt PHP 8.3.6 + all 12 extensions;
  Composer 2.11.3 via the official installer, SHA-384-verified,
  since apt only has 2.7.1). Total ~23 min: `apt-get update` ~17
  min (one Translation-en fetch failed, old index used, exit 0),
  PHP install ~20s, Composer ~6 min (slow getcomposer.org fetch).
  No os-intent replay restored PHP this time. The doc needed one
  small fix: updated the wipe count (twice → three times) and the
  index-update timing (~13 min → up to ~17 min); the recipe itself
  was correct as written.
- Queue config: `database` driver already wired
  (`QUEUE_CONNECTION=database` in `.env`/`.env.example`); the
  `jobs`, `job_batches`, and `failed_jobs` tables all come from the
  stock `0001_01_01_000002_create_jobs_table.php` migration — no
  new migration needed. No Redis: database queue is the $0 dev
  choice. Worker in dev: `php artisan queue:work --queue=default`
  (run manually, no supervisor on this server; production needs
  one — not set up here).
- New `Jobs/ProcessDocument` (ShouldQueue, `tries` 3, `backoff`
  [10, 30, 60]s, `timeout` 120s) + new
  `Services/DocumentProcessingService`. The job is dispatched from
  `DocumentsController@store` after the create transaction
  commits. Retry contract: a transient failure rethrows and the
  document stays `processing`; only on the final attempt is it
  marked `failed` with the reason, and `failed()` does the same
  once retries are exhausted (guarded, never throws). A document
  already `ready`/`failed` is skipped.
- Deliberately NOT done: the pipeline's only step is verifying the
  stored file exists, is non-empty, and is readable. No extraction
  (Day 12), no chunking (Day 13), and no document is marked `ready`
  — after a successful run it stays `processing`, honestly awaiting
  Days 12–13.
- Tests: new `tests/Feature/ProcessDocumentTest.php` (6 tests:
  upload dispatches the job; real end-to-end worker run leaves the
  document `processing` with 0 chunks; missing file → `failed`
  with reason + a `failed_jobs` row; first failure rethrows and
  stays `processing` (retry); `failed()` marks failed and is safe
  to run twice; already-terminal documents are skipped). Two Day 10
  upload tests needed `Queue::fake()` — with the sync test queue
  the dispatched job used to run inline and move the record to
  `processing` before the assertion (dispatch itself is covered
  here). Suite now **77 passed (393 assertions)**.
- Verified: `php artisan migrate:fresh` ✅ (11 migrations),
  `php artisan test` ✅, `npm run build` ✅, Pint ✅, guest curl
  `/documents` 302 → `/login`. **Not verified visually in a
  browser** — curl + test based only.

## Day 12 — Text extraction (2026-12-03)

- **PHP was present this time** — no reinstall needed (fourth
  wipe did not happen; PHP 8.3.6 survived since Day 11).
  `pdftotext`/`pdfinfo` (poppler-utils) were already installed,
  so PDF extraction uses the system tool — no new dependency.
  `poppler-utils` was added to the reinstall recipe in
  `docs/PHP-REINSTALL.md` so a future VM wipe cannot silently
  break PDF extraction.
- New `Services/DocumentTextExtractor` (step 2 of
  `DocumentProcessingService::process()`): dispatch by the stored
  mime_type — txt: read + normalize (CRLF → `\n`, 3+ newlines
  collapse to two, invalid UTF-8 bytes replaced, trim); md:
  same, then a light deterministic markdown strip (fence lines,
  heading/blockquote/list markers, horizontal rules, `![alt](url)`
  → alt, `[text](url)` → text, `**`/`__`/`*…*`/`_…_` markers and
  backticks removed, wording kept — a `.md` filename selects the
  strip when finfo guessed `text/plain`); pdf: `pdftotext
  -layout` via Symfony Process (arguments as an array, never a
  shell string), 30s timeout. Empty result, unsupported mime, a
  corrupt PDF, or a missing `pdftotext` binary all throw a
  descriptive `RuntimeException`, so the job marks the document
  `failed` with the reason — empty text is never stored as a
  success. New nullable `extracted_text` longText column
  (migration `2026_12_03_143200`), added to
  `Document::$fillable`, documented in `docs/DATABASE.md`.
- Deliberately NOT done: no chunking (Day 13), no document is
  marked `ready` — after a successful extraction the document
  stays `processing`, honestly awaiting Day 13.
- Tests: new `tests/Feature/TextExtractionTest.php` (9 tests:
  txt extracts normalized text exactly; md strips markers but
  keeps prose (both `text/plain` + `.md` name and `text/markdown`
  mime); real PDF fixture `tests/Fixtures/sample.pdf` extracts
  "Hello PDF world"; corrupt PDF fails the job with a reason +
  a `failed_jobs` row and no extracted text; whitespace-only txt
  → "No extractable text"; missing `pdftotext` binary throws a
  clear error naming it; unsupported mime throws; invalid UTF-8
  bytes are replaced, never stored broken). Extraction tests use
  the REAL local disk (pdftotext is an external process), under
  `test-fixtures/` and deleted in tearDown — verified no
  leftovers. Suite now **86 passed (425 assertions)**.
- Verified: `php artisan migrate:fresh` ✅ (12 migrations incl.
  the new one), `php artisan test` ✅, `npm run build` ✅ (2.67s),
  Pint ✅ (94 files, 1 style fix in the new extractor),
  guest curl `/documents` 302 → `/login`, `/login` 200, server
  stopped afterwards, port closed.
  **Not verified visually in a browser** — curl + test based only.

## Day 13 — Chunking (2026-12-03)

- **PHP was present** — no reinstall needed (no fourth wipe;
  PHP 8.3.6 survived since Day 11).
- New `Services/DocumentChunker` (step 3 of
  `DocumentProcessingService::process()`): deterministic sliding
  window over characters. Defaults in `config/documents.php` —
  chunk size 1000, overlap 200, overridable via
  `DOCUMENT_CHUNK_SIZE` / `DOCUMENT_CHUNK_OVERLAP` (explicit
  constructor arguments win over config). Windows end at word
  boundaries (moved back to the last whitespace so words are
  never split mid-word; a single word longer than the chunk size
  is hard-split at the limit as a deterministic fallback); the
  next chunk starts `overlap` characters before the previous
  chunk's end, re-aligned backwards to the next word start, so
  the overlap is real shared text. Content is trimmed and
  `char_start` / `char_end` point at the trimmed span, so content
  is exactly `text[char_start .. char_end)`. Short text → 1
  chunk; empty text → 0 chunks. Invalid config (size ≤ 0,
  overlap < 0 or ≥ size) throws `InvalidArgumentException`.
- The service stores chunks as `document_chunks` rows
  (`chunk_index` from 0, content, metadata `char_start` /
  `char_end` / `length` / `word_count`) and then marks the
  document `ready` — the first day a document legitimately
  becomes ready. Chunk storage and the ready move run in one
  transaction and are idempotent under job retries (existing
  chunks are deleted first, then re-inserted, so a retry after a
  partial insert cannot hit the unique
  `(document_id, chunk_index)` constraint or duplicate rows).
  Zero chunks from non-empty text throws instead of marking
  ready with nothing retrievable (not constructible through the
  real pipeline — the extractor already rejects empty text —
  so the guard is defensive). `ready` means processed and
  chunked, NOT yet searchable by AI: no embeddings (Day 14) and
  no retrieval (Day 15).
- Tests: new `tests/Feature/ChunkingTest.php` (12 tests: short
  text → 1 chunk with exact content/offsets; empty text → 0
  chunks; config defaults 1000/200 and invalid config throws;
  long text → chunks ≤ size with `content` exactly
  `text[char_start .. char_end)`; consecutive chunks overlap
  with matching shared text (overlap > 0 and ≤ configured);
  no chunk splits a word mid-word (boundary checks against the
  source text); a 1500-char single word hard-splits into
  1000 + 700 (overlap still applies); determinism — same input
  chunked twice is identical; metadata covers the text in
  order; end-to-end processing stores chunks and marks `ready`;
  re-running the pipeline replaces chunks with the same count
  and contents, no duplicates). Two Day 11/12 tests were
  updated for the new final step (the worker test now expects
  `ready` + 1 chunk; direct service calls in the extraction
  tests now start from `processing`, since `pending` cannot go
  straight to `ready`). Suite now **98 passed (656
  assertions)**.
- Verified: `php artisan migrate:fresh` ✅ (12 migrations, no
  new migration needed), `php artisan test` ✅, `npm run build`
  ✅ (2.74s), Pint ✅ (97 files, 1 style fix), guest curl
  `/documents` 302 → `/login`, `/login` 200, server stopped
  afterwards, port closed.
  **Not verified visually in a browser** — curl + test based only.

## Day 14 — Embeddings strategy (2026-12-03)

- Environment first: PHP was gone a FOURTH time (VM reset ~14:59
  PKT). The system os-intent replay restored PHP 8.3.6 + all
  extensions itself (~8 min); Composer was still missing and the
  official installer's own phar download failed repeatedly
  ("Failed to decode zlib stream"), so Composer 2.11.3 was
  installed by direct curl download of the phar with its SHA-256
  verified against the published hash (04f8b003…13ec) — a valid
  SHA-512-signed phar. `docs/PHP-REINSTALL.md` now records the
  wipe count (four) and the direct-download fallback. `pdftotext`
  survived the reset.
- Decision (written in `docs/EMBEDDINGS.md`): **SQLite + JSON
  `embedding` column on `document_chunks`, cosine similarity in
  PHP, mock provider while building.** pgvector rejected for now
  (no PostgreSQL installed, second database to operate — it is
  the migration path when scale demands it); Ollama embeddings
  rejected for now (not installed, cannot be installed here —
  first real provider on Day 17); OpenAI embeddings rejected
  for now (costs money, needs a key). Deciding constraints: $0
  budget, SQLite dev DB, no Postgres/Redis/Ollama/Docker, no
  keys, apt installs wiped by VM resets.
- Storage: new nullable `embedding` json column on
  `document_chunks` (migration
  `2026_12_03_151500`), `embedding` array cast on
  `DocumentChunk`; model + dimensions recorded per chunk in
  `metadata` (`embedding_model`, `embedding_dimensions`).
- Provider contract: `Services\Embeddings\EmbeddingProvider`
  (`embed`, `embedMany`, `model`, `dimensions`), bound in
  `AppServiceProvider` from `config/ai.php` (`EMBEDDING_DRIVER`
  / `EMBEDDING_MODEL=mock-bow-384` /
  `EMBEDDING_DIMENSIONS=384`); unknown driver throws. Only the
  mock exists — Ollama/OpenAI providers belong to Day 17.
- Mock: deterministic hashed bag-of-words (crc32 word → bucket,
  counted, L2-normalized, 384 dims). It gives retrieval a real
  word-overlap signal to test against; it is NOT semantic
  search (no meaning, synonyms, or word order) and must not be
  shipped as the production provider.
- `Services\Embeddings\VectorMath::cosineSimilarity()`:
  1.0 identical, 0.0 orthogonal, -1.0 opposite, 0.0 with a zero
  vector, throws on mismatched dimensions; clamped to [-1, 1].
  Used by tests only for now — retrieval is Day 15.
- Pipeline: after chunking, every chunk is embedded and stored
  (same transaction as chunk storage + ready); an invalid vector
  throws so the job marks the document failed instead of ready
  with unembedded chunks. `ready` now means processed, chunked,
  and embedded — still not searchable until Day 15.
- Tests: new `tests/Feature/EmbeddingsTest.php` (15 tests:
  embedding column exists + casts to array; mock deterministic;
  different text → different vector; vectors normalized to 1.0
  at 384 dims; embedMany preserves keys/order; model reported;
  unknown driver throws; cosine 1.0 / 0.0 / -1.0 / zero-vector
  0.0 / mismatched dims throws; pipeline embeds every chunk of
  a real document with model+dimensions in metadata; re-run
  re-embeds identically, no duplicates). One failure during the
  run was test-side only (re-run test passed `fresh()` so the
  status reset was a no-op and the second process hit
  ready → ready; fixed by passing the same instance, matching
  the Day 13 pattern). Suite now **113 passed (702
  assertions)**.
- Verified: `php artisan migrate:fresh` ✅ (13 migrations incl.
  the new one), `php artisan test` ✅, `npm run build` ✅
  (3.97s), Pint ✅ (103 files, 1 style fix), guest curl
  `/documents` 302 → `/login`, `/login` 200, server stopped
  afterwards, port closed.
  **Not verified visually in a browser** — curl + test based only.

## Day 15 — Retrieval (2026-12-03)

- `app/Services/RetrievalService.php`: `retrieve(Organization, string $query, ?int $topK = null, ?float $minScore = null)`
  returns a list of `RetrievedChunk` (chunk + parent document +
  cosine score), sorted by score descending. Query is embedded
  with the bound `EmbeddingProvider`, chunks are scored with
  `VectorMath::cosineSimilarity`. Defaults in `config/ai.php`
  under `retrieval` (`top_k` 5, `min_score` null = no threshold;
  env-overridable via `RETRIEVAL_TOP_K` / `RETRIEVAL_MIN_SCORE`).
- Scoping enforced in SQL: only chunks whose parent document
  belongs to the given organization AND has status `ready`.
  Null-embedding and wrong-dimension chunks are skipped with a
  warning log, never a crash. Empty/whitespace-only query throws
  `InvalidArgumentException`; no matches → empty array. Score
  ties break by chunk id ascending, so identical query + data →
  identical results in identical order.
- Brute-force scan in PHP over the org's embedded chunks (no
  vector index on SQLite) — documented in `docs/EMBEDDINGS.md`
  with the pgvector migration path. Fine for tens to
  low-thousands of chunks; do not present it as indexed search.
- Read-only artisan command: `php artisan rag:retrieve
  {organization-id-or-slug} {query} [--top-k=N]` prints top
  chunks with scores. No LLM call, no answer text — that is
  Day 16. With the mock provider, ranking is word overlap, not
  meaning.
- Verified: `php artisan migrate:fresh` ✅ (13 migrations),
  `php artisan test` ✅ **127 passed (744 assertions)** (+14
  new `RetrievalTest`, 42 assertions), `npm run build` ✅
  (1.93s), Pint ✅ (107 files), guest curl `/documents` 302 →
  `/login` (re-checked below).
  **Not verified visually in a browser** — curl + test based only.

## Day 16 — RAG service (2026-12-03)

- `app/Services/RagService.php`: `retrieve()` / `buildContext()` / `generateAnswer()` / `answer()` — reusable RAG service, no controller/route/UI. `answer(Organization, string $question)` returns a `RagAnswer` DTO (answer text, `RagSource` list with document title + chunk index + score, `chunksUsed`, `answeredFromContext`).
- `buildContext()` assembles numbered source blocks, e.g. `[1] Refund policy (chunk #0, score 0.87)` + chunk content verbatim. Cap: `ai.rag.max_context_chars` (default 8000, env `RAG_MAX_CONTEXT_CHARS`) — whole chunks only, later chunks dropped with a note recording how many; at least the first chunk is always included.
- Grounding rules: system prompt (`RagService::SYSTEM_PROMPT`) instructs answer-only-from-context with `[n]` citations and the exact don't-know text when the context lacks the answer; score-0 chunks are discarded before building context; no relevant chunks → fixed `I don't know based on the available documents.` with zero sources. Citations map to `sources[n-1]` — nothing else can be cited.
- `app/Services/Ai/ChatClient.php` (one-method `complete()` interface) + `MockChatClient` (deterministic, extractive: quotes the top-ranked chunk verbatim with its citation, invents nothing; no source blocks → don't-know). Bound in `AppServiceProvider` from `ai.provider` (`mock`); Ollama/OpenAI land on Day 17 behind the same interface, no `RagService` change. The mock quotes, it does not reason or understand.
- Full flow documented in `docs/RAG.md`.
- Verified: `php artisan migrate:fresh` ✅ (13 migrations), `php artisan test` ✅ **139 passed (790 assertions)** (+12 new `RagServiceTest`, 46 assertions), `npm run build` ✅ (3.32s), Pint ✅ (113 files, 1 style fix), guest curl `/documents` 302 → `/login` (re-checked below).
  **Not verified visually in a browser** — curl + test based only.

## Day 17 — AI provider abstraction (2026-12-03)

- `app/Services/Ai/AiProvider.php`: one unified interface — `chat()`, `generateStructured()`, `embed()`, `embedMany()`, `embeddingModel()`, `embeddingDimensions()`, `chatModel()`, `name()`. The two old contracts survive as thin adapters over it (`AiProviderChatAdapter` → `ChatClient`, `AiProviderEmbeddingAdapter` → `EmbeddingProvider`), so `RagService`, `RetrievalService` and `DocumentProcessingService` did not change at all.
- Three implementations, one class per provider, no provider conditionals in callers: `MockAiProvider` (delegates to the Day 14/16 mocks; `generateStructured` fills the schema from the extractive answer — 'answer'-like properties get the quote, the rest get explicit empty defaults), `OllamaAiProvider` (`/api/chat` stream-off, `/api/embed`, JSON mode via `format: 'json'`; nomic-embed-text 768 dims), `OpenAiAiProvider` (`/v1/chat/completions`, `/v1/embeddings`, `response_format: json_object`; text-embedding-3-small 1536 dims). All failures surface as `AiProviderException` naming provider + cause; a wrong-dimension vector is a failure, never silently stored.
- Selection: `config('ai.provider')` / env `AI_PROVIDER` (`mock` | `ollama` | `openai`, default `mock`), bound once as a singleton in `AppServiceProvider`. The old separate embedding-driver config (`ai.embeddings.driver` / `EMBEDDING_DRIVER`) is retired — embeddings now follow `ai.provider`. OpenAI without a key throws from the constructor, before any HTTP call; the key is never logged.
- Fallback: opt-in via `AI_FALLBACK_PROVIDER` (default null = no fallback, fail loudly). `FallbackAiProvider` tries the primary once, then the fallback once; both failing surfaces an exception naming both. Fallback must differ from primary. Same-dimensions caveat logged at construction.
- Full design in `docs/AI-PROVIDERS.md` (selection, env vars, fallback rules, Ollama local setup, OpenAI key, dimensions table, re-embedding note). Ollama is not installed on this server and OpenAI was never called for real — both providers are tested with faked HTTP responses only.
- Verified: `php artisan migrate:fresh` ✅ (13 migrations), `php artisan test` ✅ **160 passed (845 assertions)** (+21 new `AiProvidersTest`, 55 assertions; 1 test updated for the retired embedding-driver config), `npm run build` ✅, Pint ✅, guest curl `/documents` 302 → `/login` (re-checked below).
  **Not verified visually in a browser** — curl + test based only.

## Day 18 — AI chat backend (2026-12-03)

- `ConversationsController` gained `index`, `store`, `storeMessage` (`show` extended): `GET /conversations` lists the current org's conversations only (newest first, paginate 10, `messages_count`); `POST /conversations` creates one in the current org (title optional, forged `organization_id` ignored, 201 JSON); `POST /conversations/{conversation}/messages` is the ask flow — validate (`message` required, ≤4000 chars, whitespace-only rejected), save the user message first, call `RagService::answer()`, then save the assistant message + auto-title (first message, ≤50 chars, cut at a word boundary) + an `AiUsage` row in one transaction; returns `{conversation, user_message, assistant_message, sources}` (201 JSON). `GET /conversations/{conversation}` now also returns `messages` (oldest first) for Day 19's UI.
- Failure behavior: if the RAG call throws (e.g. provider down), the response is 502 JSON with a plain message, the user message stays saved, and no assistant message and no usage row are recorded. Validation failures are 422; guests get 302 (web) / 401 (JSON).
- Usage recording is an **estimate**, not a provider count: tokens ≈ chars/4 (question + retrieved context as input, answer as output; `RagAnswer` gained a `contextChars` diagnostic for this — no grounding rule changed), `estimated_cost` 0.00 for the mock. Day 21 (`AiUsageService`) centralizes real usage tracking with provider-reported counts.
- Verified: `php artisan migrate:fresh` ✅ (13 migrations), `php artisan test` ✅ **174 passed (939 assertions)** (+14 new `ChatBackendTest`, 94 assertions), `npm run build` ✅, Pint ✅, guest curl `/conversations` 302 → `/login` (re-checked below).
  **Not verified visually in a browser** — curl + test based only.

## Day 19 — AI chat UI (2026-12-03)

- `Pages/Conversations/Index.tsx` now renders the real paginated conversations (title or 'Untitled conversation', messages_count, updated_at, link to each thread) with a 'New conversation' button that creates one via the JSON endpoint (window.axios, XSRF cookie handled by bootstrap.js) and navigates to it; empty state keeps the Placeholder; pagination links reuse the Documents pattern.
- `Pages/Conversations/Show.tsx` is now a real chat thread: user bubbles right-aligned (indigo), assistant bubbles left-aligned, timestamps, `whitespace-pre-wrap` (no raw HTML rendered), auto-scroll to the latest message, and a sticky composer (Enter sends, Shift+Enter newline, 4000-char limit with live count, send disabled when empty/whitespace-only/over limit/loading).
- Sources display: assistant messages show their sources ('Refund policy — chunk #0 (0.87)'). Sources are now **persisted**: a nullable `metadata` JSON column on messages (migration `2026_12_03_160000`, `metadata` array cast) holds `['sources' => [...]]` on the assistant message, written by `ConversationsController@storeMessage` in the same transaction as the answer; show props include `sources` per message (empty array for user messages, don't-know answers, and pre-Day 19 messages with null metadata). The ask endpoint's response shape is unchanged (sources still ride at the top level; its message objects carry no sources key).
- Send flow: optimistic user bubble appears immediately; on success it is replaced by the server's user + assistant messages (with sources); while waiting, the composer is disabled and a 'Thinking…' bubble with animated dots shows. 422 validation errors appear inline under the composer and the unsaved optimistic bubble is dropped; a 502/provider failure shows a thread-level banner ('Couldn't get an answer — your question was saved') with a Retry button. Retry re-posts the same text as a new ask — if the first attempt already saved the user message, the thread gets a second copy; that is the documented honest trade-off, not a silent de-duplication.
- No provider key reaches React: no key, env value, or config appears in any Inertia prop or fetch payload (checked: no `api_key`/`OPENAI`/`OLLAMA_HOST` references in `resources/js/` or `ConversationsController`).
- Verified: `php artisan migrate:fresh` ✅ (14 migrations), `php artisan test` ✅ **182 passed (1035 assertions)** (+8 new `ChatUiTest`, 96 assertions; no `ChatBackendTest` changes needed), `npm run build` ✅ (tsc runs first in the build script — no type errors), Pint ✅ (125 files), guest curl `/conversations` 302 → `/login` (re-checked below).
  **Not verified visually in a browser** — curl + test based only.

## Day 20 — Streaming (2026-12-03)

- `AiProvider::chatStream()` + `ChatClient::completeStream()` (new on both interfaces): same prompts and same full answer as `chat()`/`complete()`, yielded as string chunks in order. Mock yields its extractive answer in deterministic word-sized chunks, so concatenation equals the non-streaming answer exactly. Ollama streams `POST /api/chat` with `stream: true` (NDJSON lines, `message.content`, ending `done: true`); OpenAI streams `POST /v1/chat/completions` with `stream: true` (SSE `data:` lines, `choices[0].delta.content`, ending `data: [DONE]`); both read incrementally through a new `StreamLineReader` (buffers partial reads until a newline, never assembles the whole body). Any failure — connection, non-2xx, malformed JSON line, stream with no content — throws `AiProviderException` from the generator, naming the provider. Fallback streaming only triggers if the primary fails BEFORE its first chunk (a mid-stream retry would duplicate the visible text); the fallback then also fails → exception naming both.
- `RagService::streamAnswer()` returns a `RagStream` DTO (sources, chunksUsed, answeredFromContext, contextChars, lazy `stream`); retrieval, score-0 filtering, context building and `SYSTEM_PROMPT` are identical to `answer()`. No usable chunks → the stream yields the fixed don't-know text as a single chunk, sources [], chat client never called.
- New endpoint `POST /conversations/{conversation}/messages/stream` (`ConversationsController@storeMessageStream`, route name `conversations.messages.stream`): same auth/org scoping/validation as the non-streaming ask, all before any stream bytes. SSE events: `{"type":"delta","content":"..."}` per chunk, then `{"type":"done","user_message":{...},"assistant_message":{...},"sources":[...]}` after the assistant message (with sources in `metadata`) + usage row + auto-title are saved in one transaction (same write set as Day 18), or `{"type":"error","message":"<plain message>"}` on provider failure (user message stays saved, no assistant message, no usage row). Disconnect rule: if the client leaves mid-answer, the partial text accumulated so far is saved as the assistant message with sources + usage (best-effort; cannot be exercised in PHPUnit, documented not claimed as tested). The non-streaming endpoint is unchanged and stays as the fallback.
- `Pages/Conversations/Show.tsx` now sends via `fetch` + `ReadableStream` reader (CSRF via the same `XSRF-TOKEN` cookie axios reads — no hand-rolled token), appending each delta to a live streaming assistant bubble (blinking cursor, 'Responding…', auto-scrolls as it grows; the 'Thinking…' bubble hides once streaming starts). On `done`, the streaming bubble is replaced by the server's user + assistant messages with sources. Fallback rule: stream fails (network error, non-200 other than 422/403, or error event) BEFORE any delta → falls back ONCE to the Day 19 non-streaming axios flow; if deltas already arrived, no fallback — banner + Retry instead. Retry always uses the stream endpoint again. 422/403 are handled directly (no fallback — the non-streaming endpoint would reject identically). Composer/loading/422/retry behavior otherwise unchanged.
- Verified: `php artisan migrate:fresh` ✅ (14 migrations, no new migration), `php artisan test` ✅ **202 passed (1106 assertions)** (+11 new `AiProvidersTest` stream cases incl. mock concatenation equality, Ollama NDJSON parse + malformed line + 404 + empty stream, OpenAI SSE parse + malformed line, fallback before-first-chunk + both-fail + no-retry-after-a-chunk; +9 new `ChatStreamingTest` incl. deltas concatenate to the exact non-streaming answer, done event with sources + saved assistant message, persistence + usage + auto-title, determinism, don't-know single chunk, cross-org 403, guest 302, 422 with zero messages, provider failure before first delta → error event with nothing recorded, mid-stream failure → partial delta shown but nothing saved), `npm run build` ✅ (tsc runs first — no type errors), Pint ✅ (128 files), guest curl `/conversations` 302 → `/login` and stream endpoint as guest (valid CSRF) 302 → `/login` before any stream bytes (raw curl without CSRF gets 419, same as Day 18's POST endpoint — CSRF runs before auth).
  **Not verified visually in a browser** — curl + test based only. **Not live-verified against real providers** — Ollama/OpenAI streaming is code + `Http::fake` bodies only; no Ollama server and no OpenAI key exist on this dev server.

## Day 21 — AI usage tracking (2026-12-03)

- `TokenUsage` value object (`app/Services/Ai/TokenUsage.php`): input/output token counts from a provider's API response, `totalTokens()`, `fromCounts()` returning null when the response did not report usable counts (missing/non-integer/negative) — never invented. Negative counts throw.
- `AiProvider::lastUsage()` (chat-family calls) + `lastEmbeddingUsage()` (embed calls) — two separate slots on purpose, so retrieval embeds can never be mistaken for chat tokens (a don't-know answer never calls chat). Each call resets its slot first, so a failure leaves null, never stale counts. OpenAI parses `usage` from chat completions (prompt/completion tokens) and embeddings (`total_tokens` → input, output 0); streaming sends `stream_options: {include_usage: true}` and captures the usage chunk. Ollama parses `prompt_eval_count`/`eval_count` from `/api/chat` (and the final `done: true` streaming line) and `prompt_eval_count` from `/api/embed` when present. Mock always returns null. `FallbackAiProvider` reports the usage of whichever provider actually ran (tracked per call). `ChatClient`/`EmbeddingProvider` adapters expose the same via `lastUsage()`.
- `AiUsageService` (`app/Services/AiUsageService.php`) is now the single writer of `AiUsage` rows: `record($org, $user, $provider, $model, $requestType, ?TokenUsage $reported, $inputChars, $outputChars)` — reported counts stored exactly and priced, otherwise tokens estimated at ~4 chars/token (the Day 18 rule, now centralized) and the row flagged `is_estimated`. New nullable `is_estimated` boolean column on `ai_usage` (migration `2026_12_03_163400`, default false; Day 18 rows predate it and read as false — no live DB yet, no backfill needed). Pricing in `config/ai.php` `pricing` — USD per 1M tokens, snapshot 2026-12-03 from public pricing pages (gpt-4o-mini $0.15 in / $0.60 out, text-embedding-3-small $0.02 in; Ollama/mock $0.00), env-overridable; cost = input/1M×in + output/1M×out, rounded to 6 decimals; unknown model → $0.00 + a warning logged once per model per process. Negative counts throw.
- Wiring: `ConversationsController` (both `storeMessage` and the streaming `saveStreamedAnswer`, including the disconnect partial-save path) now calls the service with `$provider->lastUsage()` + char counts — the inline Day 18 `recordUsage` is deleted. `DocumentProcessingService` records one `'embedding'` row per document that reaches `ready` (reported counts summed across chunk embeds when every chunk reported, otherwise estimated from total chunk chars; a failed document records nothing; a usage-recording failure is logged, not job-failing). The retrieval embed is not recorded separately. No row is recorded for a failed request. Query helpers for Day 22: `totalsForOrganization()`, `byProvider()`, `byRequestType()` (org-scoped, optional `?Carbon $since`).
- Verified: `php artisan migrate:fresh` ✅ (15 migrations), `php artisan test` ✅ **227 passed (1211 assertions)** (+15 new `AiUsageServiceTest` incl. exact priced cost $0.45 for 1M/500k gpt-4o-mini tokens, estimated-flag + chars/4 math, unknown-model $0.00, negative counts throw, totals/byProvider/byRequestType scoping (Org B rows excluded) + since filter, one embedding row per processed document (40 chunk chars → 10 estimated tokens, `mock`/`mock-bow-384`/`embedding`, `is_estimated` true), failed document records nothing; +10 new `AiProvidersTest` usage cases incl. OpenAI chat/embed/stream usage parsing with `stream_options` asserted, Ollama chat/stream eval counts, mock reports null, fallback usage from the provider that ran, adapters expose usage; existing `ChatBackendTest`/`ChatStreamingTest` usage assertions updated to assert `is_estimated` true for mock rows), `npm run build` ✅ (tsc runs first — no type errors), Pint ✅ (132 files), guest curl `/conversations` 302 → `/login` (re-checked below).
  **Not verified visually in a browser** — curl + test based only. **Not live-verified against real providers** — OpenAI/Ollama usage parsing is code + `Http::fake` bodies only; no Ollama server and no OpenAI key exist on this dev server.

## Day 22 — Usage dashboard (2026-12-03)

- New `UsageController` (thin, same pattern as `DashboardController`): resolves the current org via `OrganizationContext`, authorizes `view` on the org (any member may view their own org's usage), and serves `Pages/Usage/Index.tsx`. Route `GET /usage` (`usage`) replaces the Day 4 placeholder closure.
- Period filter `?period=7|30|all` (default 30, anything else silently falls back to 30): all sections — totals included — respect the selected period.
- Props, all org-scoped to the current org: `totals` (requests, input/output/total tokens, estimated cost), `by_day` (one entry per day in the period, zero-filled for days with no usage), `by_model` (new `AiUsageService::byModel()`, grouped by provider+model so the same model name never merges across providers), `by_provider` and `by_request_type` (existing Day 21 helpers), `recent` (new `AiUsageService::recent()`, latest 15 rows with provider/model/type/tokens/cost/is_estimated/when), plus `period`, `organization` name, and `estimated_rows`. Costs are passed as 6-decimal strings so $0.0045 does not lose precision in JS floats. New service helpers `byDay()` (zero-fills via a date range + `DATE(created_at)` grouping) and `earliestUsageDate()` / `estimatedCount()` support the page; `AiUsageService::record()` is unchanged.
- UI: period pills (Last 7 / 30 days / All time), a StatCard row (Total requests, Total tokens, Estimated cost — StatCard's link is now optional; the dashboard still passes one), an amber note when the period contains estimated rows ("Includes N estimated row(s) — the provider did not report token counts"), a by-day section with proportional CSS bars (width relative to the period's max day), by-model table, by-provider / by-request-type summaries, and a recent-requests table with Estimated (amber) / Reported (green) badges. Empty state: when `totals.requests` is 0 the Placeholder is kept — no sample data is ever invented. Responsive: cards stack on mobile, tables scroll horizontally. No chart library added (no new npm dependencies).
- Verified: `php artisan migrate:fresh` ✅ (15 migrations, no new migration), `php artisan test` ✅ **234 passed (1385 assertions)** (+7 new `UsageDashboardTest` incl. props scoped to the current org with Org B rows excluded from every section, Org B member sees only Org B usage, by-day zero-fills gap days, period=7 excludes a 10-day-old row while period=all includes it (11 by-day entries), invalid period falls back to 30, fresh org gets zeros + 30 zero-filled by-day entries + empty lists, guest 302), `npm run build` ✅ (2.48s, tsc runs first — no type errors), Pint ✅ (134 files), guest curl `/usage` 302 → `/login`, `/login` 200.
  **Not verified visually in a browser** — curl + test based only.

## Day 23 — Error handling and resilience (2026-12-03)

- Friendly error pages: `Pages/Errors/{404,403,419,429,500}.tsx` behind a shared standalone `Components/ErrorPage.tsx` shell (not inside `AuthenticatedLayout`, so guests see it too) — plain-language copy, what happened, what to do next, "Back to dashboard". `bootstrap/app.php` `withExceptions` renders them for Inertia requests; JSON/SSE callers keep a plain `{message}` body (429 names the wait, 500 is generic); plain browser hits get Blade fallbacks in `resources/views/errors/{404,403,419,429,500}.blade.php` (self-contained, no Vite dependency). The 500 page shows the same generic text whether `APP_DEBUG` is on or off — details go to the log only. Validation (422) and auth redirects explicitly keep Laravel's default rendering (an early version of the handler mapped every non-HTTP exception to 500 and broke them; fixed + regression-covered by the full suite).
- Rate limits: named limiters in `AppServiceProvider::boot()`, configured in `config/rate_limits.php` (env-overridable, read at request time so tests can lower them), per user with IP fallback — ask (both endpoints, shared bucket) 30/min, upload 10/min, conversation creation 10/min. Login already throttled 5/min per email+IP in Breeze's `LoginRequest` — documented, not duplicated. 429 runs before the controller (no message saved) and returns JSON for API/SSE callers; the chat UI handles 429 explicitly in both send paths (banner + Retry) and does **not** fall back to the non-streaming endpoint on a 429 (shared bucket — the fallback would just 429 again).
- Provider timeouts: new `AiProviderTimeoutException` (extends `AiProviderException`, `isTimeout()` detects Guzzle timeout text incl. cURL error 28; connection-refused is not a timeout) thrown by both providers and by `FallbackAiProvider` when both providers timed out. Ask endpoints (both) return "The AI service took too long to answer — please try again." instead of the generic provider text; the question is still saved, nothing else recorded. Existing timeouts unchanged and documented: chat 60 s, embed 30 s, pdftotext 30 s.
- Invalid AI output: `RagService::generateAnswer()` throws on empty/whitespace-only chat output; the stream controller throws when the accumulated text is empty; `generateStructured()` in both providers now validates every schema property (incl. nested objects) and throws naming the missing property. No empty assistant message can ever be saved.
- Missing documents / failed processing: no download route exists (show is metadata only), so a missing file cannot 500 a download — the processing job fails the document with "Stored file not found …". `failure_reason` is now in the Documents index + show props **and** visible in the UI (red text under the title on the index, "Why it failed" row on Show). A permanently failing job ends in `failed_jobs` with a readable reason + the document marked failed (verified by test). `ProcessDocument::failDocument` logs a warning with document/org ids and the error message, never file contents. Queue-worker requirement documented (`php artisan queue:work` or uploads sit at pending/processing; no supervisor on this dev server).
- Validation messages audited to plain language (rules unchanged): ask "Please type a message before sending." / "Please keep your message under 4,000 characters.", upload "Please give the document a title." / "Please choose a file to upload.", title/org-name max messages, per-type size messages kept ("…must not be larger than 2 MB / 10 MB"). Usage period filter still silently defaults to 30.
- Logging: provider failures log one warning with org/user/provider/model/request_type/timeout flag (never keys, prompts, or file contents); 5xx go to the default log channel. Full taxonomy, rate-limit table, timeouts, and queue notes in `docs/ERRORS.md`.
- Verified: `php artisan migrate:fresh` ✅ (15 migrations, no new migration), `php artisan test` ✅ **250 passed (1480 assertions)** (+16 new `ErrorHandlingTest` incl. 404 Inertia page + Blade 404, 403 page, 429 after a test-lowered limit with JSON body and no assistant message saved, stream 429 before any stream bytes, provider timeout → timeout message + 502 with the timeout flag logged, stream timeout error event, empty provider output → 502 with nothing saved, empty stream → error event, structured JSON missing a property → exception naming it (both providers), missing stored file → failed + reason visible in index/show props, permanently failing job → `failed_jobs` row, `rag:retrieve` unknown org → exit 1, plain-language validation messages, 500 page never leaks a marker string), `npm run build` ✅ (2.91s, tsc first — no type errors), Pint ✅ (137 files), guest curl `/usage` 302 → `/login`, `/login` 200, plain-browser 404 → Blade page, Inertia-style 404 → `{"component":"Errors/404",...}` JSON.
  **Not verified visually in a browser** — curl + test based only. **A real end-to-end 500 was not triggered in a test** (no test-only route) — the 500 page is covered by driving the exception handler directly with a marker exception; see `docs/ERRORS.md`.

## Day 24 — Security review (2026-12-03)

- Real audit, not a rubber stamp: every plan checklist item inspected in code and probed with a test (`tests/Feature/SecurityReviewTest.php`, 17 tests). **Three fixes:** (1) the stock `local` disk had `'serve' => true`, so Laravel served files under `storage/app/private/` through signed URLs — unsigned `GET /storage/...` 403'd but `temporaryUrl()` returned a working signed URL (verified with tinker against a real dev-uploaded file; the app never generates such URLs, so nothing was exposed). Set `'serve' => false` in `config/filesystems.php` — now `temporaryUrl()` throws and `/storage/...` 404s (verified live + in test). (2) `RagService::SYSTEM_PROMPT` had no data-not-instructions rule — it now states the context is untrusted data, to be quoted/summarized only, never followed as instructions, and system instructions/credentials must never be revealed (existing grounding lines verbatim). (3) The only `dangerouslySetInnerHTML` in the app — pagination labels in Documents + Conversations Index pages (server-generated `&laquo; Previous` / `Next &raquo;` / numbers, no user input) — now rendered as plain text with only those two entities decoded.
- Confirmed passing: all five policies (view = member of the resource's own org, update/delete = admin/owner, Message update denied, AiUsage create/update/delete denied) + cross-org 403 re-probed on every resource route (documents show/destroy, conversation show + both ask endpoints, org show/switch, usage page session-scoped) and guests 302/401; mass assignment probed with hostile fields on every create/update endpoint (organization_id, user_id, status, storage_path, extracted_text, failure_reason, role, metadata, slug, password, is_admin — all ignored, server-assigned values kept; AiUsage/DocumentChunk/Message have no user-facing create endpoint); content-based file validation unchanged; no `public/storage` symlink; no `routes/api.php` (no API surface); no `eval`/shell/`unserialize`/debug routes/Telescope; the only `Process` use is pdftotext with array args, stored-record path, 30 s timeout; all `Log::` calls log ids/counts/flags only (no prompts, file content, keys, or tokens); 404/502/stream error responses leak no internals.
- Honest limits (see `docs/SECURITY.md`): PHPUnit cannot produce a 419 — Laravel's CSRF middleware deliberately skips verification while running unit tests — so CSRF was verified live with curl (`POST /login` and `POST /documents` with no token → 419) and the middleware itself is exercised directly in the test; the mock chat client quotes the top chunk verbatim and ignores the system prompt, so injected words DO appear inside a cited quote — the injection test proves framing + non-compliance, not absence of the words, and the system-prompt instruction is what binds a real provider; `SESSION_SECURE_COOKIE` unset in `.env.example` and `SESSION_ENCRYPT=false` — deployer must set them (production checklist in `docs/SECURITY.md`); any authenticated user can create organizations by design.
- Verified: `php artisan migrate:fresh` ✅ (15 migrations, no new migration), `php artisan test` ✅ **267 passed (1580 assertions)** (+17 new `SecurityReviewTest` incl. mass-assignment on all five endpoints, cross-org 403 on every resource route + guest redirects, stored-file 404 + `temporaryUrl()` throws + no symlink, CSRF middleware direct test + session config, `.env` untracked + no secret in Inertia props, error pages leak nothing, SYSTEM_PROMPT data-not-instructions + injection chunk quoted-not-followed, no `api/*` routes), `npm run build` ✅ (2.83s, tsc runs first — no type errors), Pint ✅ (138 files, 1 import-order fix in the new test), guest curl `/usage` 302 → `/login`, `/login` 200.
  **Not verified visually in a browser** — curl + test based only.

## Day 25 — Testing (2026-12-03)

- Audit first, tests second: every plan area (registration/login, organization access, tenant isolation, document upload, document authorization, conversation creation, AI usage recording, protected routes) mapped to the files that already covered it — most of it was covered. **23 genuine gaps filled, all in existing files** (no duplicate coverage, no padding): org index/show props, duplicate-name slugs (acme, acme-2, acme-3), org name 255 cap, guest org creation 302, switch-to-missing-org 404, stale/forged session org falls back to the user's first org; dashboard recent conversations capped at 5 newest-first; usage `period=all` on a fresh org (one zero-filled day, not a crash or empty list); recent requests capped at 15; conversation title 255 cap; a message of exactly 4000 characters accepted (4001 already rejected); document list paginates at 10/page + upload title required/255-capped; registration validation (bad email, short password, mismatched confirmation → no user created); login throttled after 5 failed attempts (6th = "Too many login attempts", still a guest); verification email resend; invalid reset token rejected with the password untouched; profile email must be unique.
- **One real bug found and fixed:** `AiUsageService::recent()` ignored the selected period — the controller passed no `$since`, so a row older than the window still appeared in "recent requests" even though the Day 22 docblock said every section respects the period. `recent()` now takes an optional `?Carbon $since` (via the existing `scopedQuery`) and the controller passes the period's `$since`; regression test `test_recent_requests_respect_the_selected_period` (period=7 shows only the two in-window rows). **One test-hygiene bug fixed:** `ErrorHandlingTest::test_upload_endpoint_is_rate_limited` posted a real upload with no `Storage::fake()`, leaving one real file under `storage/app/private/documents/` per suite run — now fakes storage + queue; a full run leaves zero files (verified per file; Day 12 `test-fixtures/` still cleaned in tearDown).
- Full coverage matrix, what is deliberately not covered, and test-writing gotchas in `docs/TESTING.md`. Not covered, with reasons: the Day 20 disconnect partial-save rule (no real client disconnect in PHPUnit — stays documented, not faked); no coverage numbers (no Xdebug/PCOV installed and adding one is out of scope — `phpunit.xml` already has the `<source>` include for `app`, so coverage works whenever a driver is added); React/TSX has no test runner (no Vitest — `tsc` + `npm run build` + server-side Inertia props tests only); live Ollama/OpenAI streaming is `Http::fake` bodies only; no real end-to-end 500 in a test; CSRF 419 cannot be produced in PHPUnit (verified live instead).
- Verified: `php artisan migrate:fresh` ✅ (15 migrations, no new migration), `php artisan test` ✅ **290 passed (1839 assertions)** (+23 new tests), `php artisan test --order-by=random` ✅ 290 passed (seed 1796301933, ~9s — no inter-test dependencies), `npm run build` ✅ (2.71s, tsc first — no type errors), Pint ✅ (138 files), guest curl `/usage` 302 → `/login`.
  **Not verified visually in a browser** — curl + test based only.

## Day 26 — UI polish (2026-12-03)

- Consistency audit first, then fixes — no new features, routes, pages, backend logic, or dependencies; no dark mode, no chart library.
- **New shared pieces:** `Components/PageHeader.tsx` (the one header pattern — page title `text-2xl font-semibold tracking-tight text-gray-900`, optional subtitle `text-sm text-gray-600`, optional actions pinned right) now used by every authenticated page; `utils/format.ts` (formatBytes/formatUsd/formatNumber) replaces the per-page copies in Documents + Usage. `ApplicationLogo` is now a branded chat-bubble mark instead of the stock Laravel mark Breeze ships.
- **Landing page:** `Pages/Welcome.tsx` was still the stock Laravel welcome (Laravel docs / Laracasts / Laravel News cards, hotlinked laravel.com images) — rewritten as a branded AI Support SaaS page: hero ("Answers from your own documents."), three feature cards (Upload / Ask / Track), Log in / Get started CTAs, footer keeps the Laravel/PHP version line. No new routes.
- **Stale copy fixed:** Knowledge Base no longer says "coming in Days 9–13" — it now says the knowledge base IS the uploaded documents, with a link to Documents (copy + link only, no KB feature built). Settings no longer promises a settings feature — it points at Profile (account) and Organizations (workspaces). Documents upload card + upload form no longer say "processed later (Day 11)" (processing is automatic); Documents Show no longer says controls "arrive with Days 9–10" (now explains automatic processing + failure reasons); RecentConversations empty state no longer says chat "lands on Days 18–19"; Dashboard "Estimated cost" hint no longer references Day 21. `Placeholder`'s dayLabel is now optional (only honest status pills remain) and empty states can offer one next action as a button (Knowledge Base → Documents, Settings → Profile).
- **Tables + lists:** Usage tables now use the same header style as Documents (`text-xs font-medium uppercase tracking-wider`, `scope="col"`) and all three tables (Documents, Usage by-model, Usage recent) have row hover; the Usage by-day rows wrap on narrow screens instead of overflowing; StatCard grids unified to `gap-4`; Profile cards use `shadow-sm` like the rest.
- **Forms:** Forgot Password was the one input in the app with no label — it now has an Email label. Every other form already used InputLabel + InputError consistently; no validation rules changed.
- **Loading states:** the global Inertia progress bar in `app.tsx` is now indigo (`#4F46E5`) to match the brand; the Dashboard skeleton stays dashboard-only (no skeleton-per-page build-out).
- **Navigation + accessibility:** hamburger now has `aria-expanded` + a dynamic Open/Close label, `aria-controls` to the drawer, and Escape closes the mobile drawer; the drawer has `aria-label="Main navigation"`; sidebar links get `aria-current="page"` when active; the user-menu button reports `aria-expanded`/`aria-haspopup="menu"` (new `useDropdown` export from Dropdown); the current-org block in the sidebar now shows an explicit "Switch" link (it was only the org name linking to the switcher page); small text that failed contrast is fixed (`text-gray-400` → `text-gray-500` for the Organization eyebrow label and assistant-message timestamps).
- No test asserted any copy that changed (verified by grep), so no test updates were needed. Visual polish is mostly untestable in PHPUnit — stated plainly.
- Verified: `php artisan migrate:fresh` ✅ (15 migrations, no new migration), `php artisan test` ✅ **290 passed (1839 assertions)** (unchanged — no new tests; polish is presentation-only), `npm run build` ✅ (2.56s, tsc first — no type errors), Pint ✅ (138 files), guest curl `/usage` 302 → `/login`, `/login` 200, `/` serves the Welcome Inertia page (component "Welcome" in the data-page payload; the hero text renders client-side, so it is not visible to curl — needs the visual browser check).
  **Not verified visually in a browser** — curl + test based only.

## Day 27 — Production readiness (2026-12-03)

- Preparation only — no deploy, no repo, no account, no card, no money spent. What Jackson must still do is listed in `docs/DEPLOYMENT.md`.
- **Route caching fixed:** the app had 3 route closures (`/`, `/knowledge-base`, `/settings`) and `route:cache` cannot serialize closures. `/` is now an invokable `WelcomeController` (same props) and the other two use `Route::inertia()` (cacheable, no closure). Verified: `config:cache` ✅, `route:cache` ✅, `view:cache` ✅, and with all three cached the app served `/` 200, `/login` 200, `/up` 200, `/usage` 302 (guest) — then all caches cleared and `git status` shows no leftovers.
- **Trusted proxies:** `trustProxies(at: '*')` in `bootstrap/app.php` (Render terminates TLS; its proxy IP changes). Without it the app would think every request is plain HTTP and every login would share one throttle bucket (the proxy's IP). Proxy behavior itself is unverified — no proxy exists on the dev server.
- **Migrations:** all 15 run clean; every later column is nullable, so `migrate --force` is safe on a non-empty database. No scheduled jobs exist (`routes/console.php` is stock) — nothing to run until one is added.
- **Deploy files (fresh for this app, not copied):** `Dockerfile` (multi-stage: Node 22 builds assets, PHP 8.3 + Apache serves; `poppler-utils` for `pdftotext` — PDF extraction fails without it; extensions pdo_sqlite/mbstring/xml/zip/bcmath/intl/opcache; `upload_max_filesize=10M`/`post_max_size=12M` via `docker/php.ini` since the app allows 10 MB PDFs and the dev php.ini caps at 2M/8M; `mod_rewrite` + `.htaccess` allowed in `/var/www/` only), `docker-entrypoint.sh` (binds Apache to `$PORT`, resolves `APP_URL` from `RENDER_EXTERNAL_URL` if unset, touches the SQLite file if missing, `migrate --force`, caches config/routes/views, starts `queue:work --sleep=3 --tries=3 --timeout=120` in the background, serves Apache), `render.yaml` (Docker web service, free tier, health check `/up`, secrets `sync: false`), `.dockerignore` (vendor, node_modules, `.env`, SQLite file, logs, tests out of the build context).
- **Honest storage problem, stated plainly:** SQLite + local uploads on Render Free's ephemeral filesystem means all data is lost on redeploy/restart. Three options documented in `docs/DEPLOYMENT.md`: (A) accept demo-only data loss ($0, default), (B) paid persistent disk (and note: a disk on `database/` alone does NOT save uploads — both dirs need persisting), (C) Postgres + object storage (a real migration task). Also: the free tier spins down after inactivity, so `queue:work` stops with it and uploads sit at pending until the next request wakes the service.
- **Logging re-verified:** `LOG_CHANNEL=stderr`, `LOG_LEVEL=warning` in production; every `Log::` call re-grepped — ids/counts/flags only, no prompts, file contents, keys, or tokens.
- **Health check:** `GET /up` → 200, Laravel's default "Application up" page (no internals, just a render time); new `tests/Feature/HealthCheckTest.php` (200, sees "Application up", sees no "Exception"/"Stack trace"/"APP_KEY").
- **`.env.example` gained a commented PRODUCTION block** (dev defaults untouched) with the full env table in `docs/DEPLOYMENT.md` (required vs optional + what breaks if each is missing). `docs/SECURITY.md`'s production checklist now cross-references `docs/DEPLOYMENT.md` as the canonical list.
- **Not verified:** the Dockerfile has never been built (Docker is not installed on this server — the first deploy validates it); trusted-proxy behavior; no live deploy attempted. **Card warning:** Render requires a card even for Free ($1 temporary authorization) and Jackson previously declined to add one for the business-dashboard deploy — a live deploy here waits on the same decision.
- Verified: `php artisan migrate:fresh` ✅ (15 migrations, no new migration), `php artisan test` ✅ **291 passed (1844 assertions)** (+1 new HealthCheckTest), `npm run build` ✅ (2.52s, tsc first — no type errors), Pint ✅ (140 files), guest curl `/usage` 302 → `/login`, `/up` 200.
  **Not verified visually in a browser** — curl + test based only.

## Next step

**Day 29 — Demo and case study:** short product demo, screenshots,
architecture image, feature list, and a technical case study.
