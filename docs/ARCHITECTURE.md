# Architecture — AI Support SaaS MVP

Day 3 notes. Single Laravel 13 repository with Inertia + React.
No restructuring of working Breeze code was done on Day 3.

## Stack (as installed, Day 2)

Laravel 13.45.0, PHP 8.3.6, React 18.3.1, Inertia 2.x, TypeScript 5.x,
Tailwind 3.x, Vite 8.4.1, Breeze 2.4 (React/Inertia auth). Dev database
is SQLite; queue / cache / session use the database driver.
Plan targets React 19 / Inertia 3 / Tailwind 4 / shadcn/ui — a future
upgrade, not forced into the foundation.

## Starter-kit layout (what exists today)

```text
app/
├── Http/
│   ├── Controllers/        # Breeze Auth/* + ProfileController
│   ├── Middleware/         # HandleInertiaRequests
│   └── Requests/           # LoginRequest, ProfileUpdateRequest
├── Models/                 # User only (Day 6 adds the SaaS models)
└── Providers/              # AppServiceProvider

routes/
├── web.php                 # /, /dashboard (auth+verified), /profile
├── auth.php                # Breeze auth routes
└── console.php

resources/js/               # Breeze PascalCase layout
├── Components/             # buttons, inputs, modal, nav links
├── Layouts/                # AuthenticatedLayout, GuestLayout
├── Pages/                  # Welcome, Dashboard, Auth/*, Profile/*
├── types/                  # index.d.ts, global.d.ts, vite-env.d.ts
├── app.tsx
└── bootstrap.js            # axios bootstrap (restored Day 2)

database/
├── migrations/             # users, cache, jobs (Breeze defaults)
├── factories/              # UserFactory
└── seeders/                # DatabaseSeeder

tests/
├── Feature/Auth/           # registration, login, password, verification
├── Feature/                # ProfileTest, ExampleTest
└── Unit/                   # ExampleTest
```

## Folders defined for the SaaS work ahead (Day 3 skeleton)

Empty for now (`.gitkeep` only) — no feature code, models, or
migrations were created on Day 3.

```text
app/Services/   # Day 12 text extraction, Day 13 chunking,
                # Day 16 RagService, Day 17 AiProvider abstraction,
                # Day 21 AiUsageService
app/Jobs/       # Day 11 ProcessDocument (async document processing)
app/Policies/   # Day 7-8 organization membership / resource ownership
```

Planned models (Day 6 — design first, then migrations):

```text
users, organizations, organization_user,
documents, document_chunks,
conversations, messages, ai_usage
```

Every tenant-owned entity gets an `organization_id` and is
authorization-checked. Rule from the plan: a user must never read
another organization's data.

## Request flow

```text
Browser (React/Inertia)
  → routes/web.php (auth middleware)
  → Controller (thin: validate via Form Request, authorize via Policy)
  → Service (business logic: RAG, extraction, chunking, usage)
  → Eloquent model (scoped to the user's organization)
  → Inertia page (Pages/*, data via props only — no API keys in JS)
```

Background work goes through Jobs on the database queue
(Redis later, if available). AI calls go through the provider
abstraction only (Day 17); until then, mocked responses.

## Queues (Day 11)

- Driver: `database` (`QUEUE_CONNECTION=database` in `.env` and
  `.env.example`; `config/queue.php` default). The `jobs`,
  `job_batches`, and `failed_jobs` tables all come from the stock
  migration `0001_01_01_000002_create_jobs_table.php` — no extra
  migration was needed. Redis is NOT used: the database queue is
  the $0 dev choice; Redis lands only if/when the plan calls for it.
- `Jobs/ProcessDocument` (ShouldQueue, `tries` 3, `backoff`
  [10, 30, 60] seconds, `timeout` 120s) runs
  `Services/DocumentProcessingService::process()`. It is dispatched
  from `DocumentsController@store` after the create transaction
  commits, so a job can never run before its row exists.
- Retry/failure contract: a transient failure rethrows and the
  document stays `processing`; only on the final attempt is it
  marked `failed` with the reason, and `failed()` does the same
  once retries are exhausted (guarded, never throws). A document
  already `ready`/`failed` is skipped (duplicate dispatch).
- Day 11's pipeline did ONLY step 1 — verify the stored file
  exists, is non-empty, and is readable. Day 12 added step 2 —
  `Services/DocumentTextExtractor::extract()` stores the text on
  `documents.extracted_text` (txt: read + normalize; md: strip
  markdown; pdf: `pdftotext -layout` via Symfony Process, 30s
  timeout; empty/unsupported/corrupt input throws so the job marks
  the document failed with a reason). Day 13 added step 3 —
  `Services/DocumentChunker::chunk()` splits the extracted text
  into overlapping chunks (defaults: 1000 chars, 200 overlap,
  from `config/documents.php`, overridable via
  `DOCUMENT_CHUNK_SIZE` / `DOCUMENT_CHUNK_OVERLAP`), stored as
  `document_chunks` rows. Day 14 added step 4 —
  `Services/Embeddings\EmbeddingProvider::embed()` embeds every
  chunk (mock provider today: deterministic hashed bag-of-words,
  384 dims, L2-normalized; see `docs/EMBEDDINGS.md` for the
  decision, what the mock can and cannot do, and the pgvector
  migration path) and stores the vector on
  `document_chunks.embedding`, with model + dimensions recorded
  in the chunk's metadata; the document is then marked `ready`.
  `ready` now means processed, chunked, and embedded — still not
  searchable by AI until retrieval lands (Day 15), and mock
  embeddings carry word-overlap signal only, not meaning. Chunk
  storage, embedding storage, and the ready move happen in one
  transaction and are idempotent under job retries (existing
  chunks for the document are deleted first, then re-inserted).
  Day 15 added retrieval — `Services/RetrievalService::retrieve()`
  embeds the question and cosine-ranks the org's ready chunks
  (top-k, deterministic, brute-force scan; see
  `docs/EMBEDDINGS.md`). Day 16 added the RAG service —
  `Services/RagService` (`retrieve` / `buildContext` /
  `generateAnswer` / `answer`) assembles retrieved chunks into a
  numbered, capped context and asks the `Services/Ai/ChatClient`
  (mock today: quotes the top chunk verbatim, invents nothing)
  for a grounded answer with sources; no relevant chunks → fixed
  don't-know text. See `docs/RAG.md`.
- Running the worker in dev (no supervisor on this server — run it
  manually in a terminal, and stop it when done):
  `php artisan queue:work --queue=default` (the job's own $tries
  governs retries; `--tries=N` on the command line overrides it).
  In production this needs a supervisor/systemd process; that is
  not set up here.

## Tenancy (Day 7)

- Current organization: session key `current_organization_id`,
  resolved by `Services/OrganizationContext` (session value
  validated as a real membership, else the user's first org).
  `Middleware/EnsureOrganization` (`organization` alias, on the auth
  route groups) creates a personal organization (owner) when a user
  has none; registration does the same, idempotently.
- `Policies/OrganizationPolicy` (explicit `Gate::policy`): view =
  member, update = admin/owner, delete = owner only.
- Tenant scoping: `Models/Concerns/BelongsToOrganization` gives
  `Document`, `Conversation`, `AiUsage` an explicit
  `scopeForOrganization()` — no global scope. `User` has
  `belongsToOrganization()` / `roleIn()` helpers. The dashboard
  counts the current org's records only.
- Org surface: `OrganizationsController` (list / create / view /
  switch) + `Pages/Organizations/*`; the sidebar shows the current
  org, shared on every page as the `organization` Inertia prop.
  `TenantIsolationTest` proves User A can never read Org B's data.

## Authorization (Day 8)

One rule set, keyed on each resource's OWN organization — never the
session's current org, never a client-supplied `organization_id`
(`OrganizationContext::resolveForUser()` 404s a missing org and
aborts 403 for a non-member). Chunk access is governed by its
document's policy; there is no separate DocumentChunkPolicy.

| Resource | view | create | update | delete |
|---|---|---|---|---|
| Document | member of doc's org | member of target org | admin/owner of doc's org | admin/owner of doc's org |
| Conversation | member of conv's org | member of target org | admin/owner of conv's org | admin/owner of conv's org |
| Message | member of parent conv's org | member of parent conv's org | denied for everyone (immutable) | admin/owner of parent conv's org |
| AiUsage | member of usage org | denied for everyone | denied for everyone | denied for everyone |
| Organization | member (Day 7) | — (via OrganizationsController) | admin/owner (Day 7) | owner only (Day 7) |

HTTP enforcement: `DocumentsController@show` and
`ConversationsController@show` (`auth` + `verified` +
`organization`, `Gate::authorize('view', ...)`). Update/delete are
proven at Gate/policy level in `AuthorizationTest`; no edit/delete
UI exists yet. Minimal factories for Organization, Document,
DocumentChunk, Conversation, Message, AiUsage live in
`database/factories/`.

## Document upload backend (Day 10)

Uploads are validated by `StoreDocumentRequest`, not inline in the
controller. Authorization is the `DocumentPolicy` `create` rule on
the CURRENT organization from the session (enforced by the
FormRequest's `authorize()`); a client-supplied `organization_id`
is never read. Validation is content-based (`Rules/DocumentFile`):
the file's content-guessed MIME (finfo) must match its extension —
`.txt` → `text/plain`, `.md` → `text/plain`/`text/markdown`,
`.pdf` → `application/pdf` — so a renamed script or executable
fails even with an allowed extension; per-type size limits are
txt/md 2 MB, pdf 10 MB; empty (0-byte) files are rejected; a failed
upload (`UPLOAD_ERR_*`) is a validation error via the `file` rule,
never a 500. PHP's own `upload_max_filesize` / `post_max_size`
still bound the request first — see `docs/PHP-REINSTALL.md`.

Storage: the file is written to the `local` disk
(`storage/app/private`, non-public — no `public/storage` symlink,
no route serves files directly) under
`documents/{organization_id}/` with a server-generated name
(UUID + validated extension). The client-supplied original filename
is stored only as metadata (`original_filename`), never in the
stored path, so a hostile name such as `../../evil.php` cannot
escape the org directory. Store-file + create-record are wrapped so
a DB failure deletes the just-stored file (no orphan files);
`destroy()` deletes file and record together. New records start
`pending`.

Status lifecycle (the contract Day 11's `ProcessDocument` job
uses): `Document::TRANSITIONS` — pending → processing → ready, or
pending/processing → failed. `transitionTo()` /
`markProcessing()` / `markReady()` / `markFailed($reason)` throw
`InvalidArgumentException` on any other move; ready/failed are
terminal. `failure_reason` (nullable, Day 10) records why a
document failed. No processing, extraction, or chunking happens on
Day 10 — that is Days 11–13.

## Frontend conventions

- TypeScript, reusable components in `Components/`, pages in `Pages/`.
- Every page handles loading / error / empty states; forms stay
  accessible and responsive.
- No business logic in React components; no secrets in frontend code.
- The plan's lowercase `components/hooks/layouts/lib/pages/types`
  layout is not matched yet — Breeze's PascalCase layout is in use
  and `hooks/` / `lib/` do not exist yet. Revisit only if a
  refactor is genuinely needed; do not rename working code for
  cosmetic reasons.

## Security / cost rules

- `.env` is never committed (see `.gitignore`); `.env.example` holds
  placeholders only, no real keys.
- Tenant isolation is enforced server-side, never by trusting an
  `organization_id` from the client.
- LLM output is untrusted data; retrieved document text is data,
  not instructions. No LLM-driven shell commands.
- $0 budget: local / mocked AI while building; no external AI calls
  without a key, and every AI request is usage-tracked (Day 21).
```

See `README.md` for setup, tests, and verification.
