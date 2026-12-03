# Database — AI Support SaaS MVP

Day 6 design notes. Dev database is SQLite (PostgreSQL on deploy);
migrations are in `database/migrations/`, models in `app/Models/`.

## Tables

```text
users                  id, name, email (unique), email_verified_at,
                       password, remember_token, timestamps
                       (Breeze default — no role/status columns added)

organizations          id, name, slug (unique), user_id nullable → users
                       (creator/owner), timestamps

organization_user      id, organization_id → organizations (cascade),
                       user_id → users (cascade),
                       role (owner|admin|member, default member),
                       unique(organization_id, user_id), timestamps

documents              id, organization_id → organizations (cascade),
                       user_id → users (cascade, uploader),
                       title, original_filename, storage_path,
                       mime_type nullable, size_bytes nullable,
                       status (pending|processing|ready|failed,
                       default pending), failure_reason nullable
                       (Day 10: why processing failed),
                       extracted_text (longText, nullable — Day 12:
                       text extracted from the file, never user
                       input), timestamps

document_chunks        id, document_id → documents (cascade),
                       chunk_index, content (text),
                       metadata (json, nullable — Day 13:
                       char_start, char_end, length in
                       characters, word_count; Day 14:
                       embedding_model, embedding_dimensions),
                       embedding (json, nullable — Day 14:
                       vector of floats, 384 dims for the
                       mock provider; see docs/EMBEDDINGS.md),
                       unique(document_id, chunk_index), timestamps

conversations          id, organization_id → organizations (cascade),
                       user_id → users (cascade),
                       title nullable, timestamps

messages               id, conversation_id → conversations (cascade),
                       role (user|assistant|system), content (text),
                       timestamps

ai_usage               id, organization_id → organizations (cascade),
                       user_id nullable → users (null on delete),
                       provider, model, request_type,
                       input_tokens, output_tokens, total_tokens
                       (unsigned int, default 0),
                       estimated_cost decimal(10,6) default 0,
                       timestamps
```

## Relationship map

```text
User ──< organizations >── Organization        (belongsToMany via
      │    organization_user, pivot role)        organization_user)
      ├──< documents ──< document_chunks
      ├──< conversations ──< messages
      └──< ai_usage

Organization ──< documents, conversations, ai_usage
Organization ── owner ──> User (organizations.user_id, creator)
Document ──> Organization, User (uploader)
Conversation ──> Organization, User
AiUsage ──> Organization, User (nullable)
```

## Tenant scoping

Every tenant-owned entity carries `organization_id`: documents,
document_chunks (via its document), conversations, messages (via
their conversation), ai_usage. `users` is the shared identity table;
a user's access to an organization is the `organization_user`
membership row, and the membership role (`owner`/`admin`/`member`)
lives on that pivot — there is no role/status column on `users`.

Enforcement (scopes, policies, tenant-isolation tests) landed on
Day 7: `BelongsToOrganization::scopeForOrganization()` on Document,
Conversation and AiUsage (explicit scope, no global scope),
`OrganizationPolicy` (view = member, update = admin/owner, delete =
owner only), `EnsureOrganization` middleware guaranteeing an org,
and `TenantIsolationTest` proving User A can never read Org B's data.
Day 8 extends this to per-resource policies. The Day 5 dashboard
zeros are now real scoped counts (Day 7) instead of constants. The
full policy rules table lives in `docs/ARCHITECTURE.md` under
"Authorization (Day 8)": view = member of the resource's own org,
update/delete = admin/owner, messages immutable (update denied for
everyone), AiUsage read-only for everyone.

## Decisions

- **Organization creator:** `organizations.user_id` (nullable FK to
  users, null on delete). The org survives its creator leaving;
  day-to-day authority comes from the pivot role, not this column.
- **ai_usage.user_id nullable, null on delete:** usage is an audit
  record for the organization — deleting a user must not erase it.
- **Document status is a plain string**, not a DB enum: SQLite has
  no native enum, and the four values are enforced in code instead
  (Day 10): `Document::TRANSITIONS` allows only
  pending → processing → ready, or pending/processing → failed;
  `transitionTo()` / `markProcessing()` / `markReady()` /
  `markFailed($reason)` throw `InvalidArgumentException` on any
  other move (ready/failed are terminal, processing never returns
  to pending). The `failure_reason` column (nullable string, Day 10)
  records why a document failed so the UI can explain it. Day 11's
  `ProcessDocument` job is the only caller of these transitions.
- **ai_usage table is singular** (`ai_usage`, not `ai_usages`);
  `AiUsage` sets `protected $table = 'ai_usage'`.

## Deferred

- **Embeddings (Day 14 — DONE):** `document_chunks.embedding`
  (json, nullable) stores the chunk's vector; model + dimensions
  are recorded in the chunk's `metadata` (`embedding_model`,
  `embedding_dimensions`). Approach decided in
  docs/EMBEDDINGS.md: SQLite + JSON column with cosine
  similarity in PHP, mock hashed bag-of-words provider
  (384 dims) while building; pgvector is the migration path
  when scale demands it. No second vector database.
- **Dashboard wiring:** the Day 5 dashboard stats stayed at zero
  until org scoping existed (Day 7); global counts would be wrong
  for multi-tenant data. Day 7 wired them to the current org's real
  counts via `OrganizationContext`.
```

