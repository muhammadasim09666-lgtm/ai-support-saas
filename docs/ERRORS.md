# Errors — taxonomy, rate limits, timeouts, queue failures (Day 23)

How the app fails, what the user sees, what is logged, and what to
retry. The rule throughout: **a failure is always explained in plain
language, never a rule code, a stack trace, or an internal detail** —
and a failed request never leaves a half-saved state behind.

## Error taxonomy

| Status | When it happens | What the user sees | What is logged | Retry? |
|---|---|---|---|---|
| 302 | Guest hits an auth page | Redirect to `/login` | Nothing | — |
| 403 | Not a member of the resource's org (policies, `resolveForUser`) | "You don't have access to this." + Back to dashboard | Nothing (not an error — an access decision) | No — ask an org admin |
| 404 | Unknown route, or a route-model-bound record that doesn't exist | "Page not found." + Back to dashboard | Nothing | No — check the link |
| 419 | CSRF token expired/mismatched (session expired, stale tab) | "Your session expired." + "Please sign in again." | Nothing | Sign in again |
| 422 | Validation failed (upload, ask message, title, org name) | Plain-language message naming the field and the fix (see below) | Nothing | Yes — fix the input |
| 429 | Rate limit exceeded (see table) | "Too many requests — please wait a moment and try again." (JSON for API/SSE callers, friendly page for page requests); chat shows a banner + Retry | Nothing | Yes — after a pause |
| 500 | Anything else — an unhandled exception | "Something went wrong on our side." + "Please try again later." — the same text whether `APP_DEBUG` is on or off; never the exception message, never a trace | The exception, with request context (see Logging) | Yes — once; if it repeats, report it |
| 502 | The AI provider failed to answer (both ask endpoints, JSON + SSE error event) | "The AI assistant could not answer right now. Your message was saved — please try again." — or the timeout text below, or the rate-limit text below | Warning with org/user/provider/model/request_type/timeout flag (see Logging) | Yes — the question is already saved |

How each status is rendered (`bootstrap/app.php`, `withExceptions`):

- **Inertia page requests** (`X-Inertia` header) get `Pages/Errors/<status>.tsx`
  through a shared `Components/ErrorPage.tsx` shell — plain copy, what
  happened, what to do next, a "Back to dashboard" link. The shell is
  standalone (not inside `AuthenticatedLayout`) so it also renders for
  guests.
- **JSON / API callers** (`api/*`, `expectsJson()`, or the SSE stream's
  `text/event-stream` Accept) keep a plain `{message}` body. 429 names
  the wait; 500 is the generic text.
- **Plain browser hits** fall through to Laravel's Blade error views
  (`resources/views/errors/<status>.blade.php`) — self-contained HTML
  with no Vite/layout dependency, so they render even if the frontend
  build is broken. A 500 is intercepted in the handler too, so the
  generic text shows even with `APP_DEBUG` on.
- **Validation (422) and authentication (302 to login) keep Laravel's
  default rendering untouched** — the handler explicitly passes those
  exceptions through. That was a real bug during Day 23: an early
  version of the handler mapped every non-HTTP exception to 500, which
  turned validation errors and login redirects into 500 pages. The
  handler now only maps genuine server errors to 500.

## Rate limits

Defined in `AppServiceProvider::boot()` via `RateLimiter`, configured
in `config/rate_limits.php` (env-overridable, read at request time so
tests can lower them). All are **per authenticated user**, falling back
to IP for guests (guests never reach these endpoints anyway — `auth`
runs first).

| Endpoint | Limiter | Limit | Key |
|---|---|---|---|
| `POST /conversations/{id}/messages` | `ask` | 30/min | user id (IP fallback) |
| `POST /conversations/{id}/messages/stream` | `ask` | 30/min | user id (IP fallback) — same bucket as the non-streaming ask |
| `POST /conversations/{id}/messages/{message}/retry` | `ask` | 30/min | user id (IP fallback) — same bucket as the asks (Day 39), so a retry cannot buy a second quota |
| `POST /documents` | `upload` | 10/min | user id (IP fallback) |
| `POST /documents/{document}/retry` | `upload` | 10/min | user id (IP fallback) — same bucket as uploads (Day 34) |
| `POST /conversations` | `conversations` | 10/min | user id (IP fallback) |
| `POST /login` | (Breeze `LoginRequest`) | 5 attempts per email | email only — Day 46 (M-1): the old email+IP key was bypassable because the app trusts every proxy, so `X-Forwarded-For` is client-spoofable. An attacker can burn a victim's 5 attempts in a minute, but cannot guess without limit. |
| `POST /register` | `register` | 5/min per email + 10/min per IP | two buckets (Day 46) — registration is unauthenticated and creates a user + organization + verification email |
| `POST /forgot-password`, `POST /reset-password` | `password-reset` | 5/min per email + 10/min per IP | two buckets (Day 46) — both send email; forgot-password is a classic email-bombing vector |

Env overrides: `RATE_LIMIT_ASK_PER_MINUTE`, `RATE_LIMIT_UPLOAD_PER_MINUTE`,
`RATE_LIMIT_CONVERSATIONS_PER_MINUTE`, `RATE_LIMIT_REGISTER_PER_MINUTE`,
`RATE_LIMIT_REGISTER_PER_MINUTE_PER_IP`, `RATE_LIMIT_PASSWORD_RESET_PER_MINUTE`,
`RATE_LIMIT_PASSWORD_RESET_PER_MINUTE_PER_IP`.

A 429 is returned **before any work happens** — the throttle middleware
runs before the controller, so a rate-limited ask saves no message at
all (the chat UI drops its optimistic bubble, same as for a 422), and a
rate-limited stream request returns plain JSON, never a half-started
SSE stream. The chat UI (`Pages/Conversations/Show.tsx`) handles 429
explicitly in both send paths: banner + Retry, and — importantly — the
stream path does **not** fall back to the non-streaming endpoint on a
429, because both share the same `ask` bucket and the fallback would
just burn another attempt and 429 again.

## Provider timeouts

Existing values (unchanged on Day 23, documented here):

| Call | Timeout |
|---|---|
| Ollama / OpenAI chat (`chat`, `generateStructured`, `chatStream`) | 60 s |
| Ollama / OpenAI embed (`embed`, `embedMany`) | 30 s |
| PDF text extraction (`pdftotext`) | 30 s |

A timeout is now **distinguishable** from any other provider failure.
`AiProviderTimeoutException` (extends `AiProviderException`) is thrown
by both providers when the transport reports a timeout — Guzzle
`ConnectionException` whose message (or previous-exception chain)
contains "timed out", "Operation timed out", or "cURL error 28". A
refused connection (cURL error 7) is **not** a timeout and stays a
generic provider failure. `FallbackAiProvider` rethrows a timeout when
both providers timed out, so the distinction survives a fallback.

What the user sees on a timeout (both ask endpoints, and the stream
error event):

> "The AI service took too long to answer — please try again."

instead of the generic provider-failure text. The question is still
saved; no assistant message, no usage row.

## Provider rate limits (Day 47)

Not the app's own throttle above — this is the **provider** saying
no (HTTP 429 from Ollama or OpenAI). `AiProviderRateLimitException`
(extends `AiProviderException`) is thrown by both providers when a
response comes back 429, in `post()` and `postStream()` alike, so
chat, streaming, structured generation, and embeddings all
distinguish it. `FallbackAiProvider` rethrows a rate limit when
both providers were rate limited, so the distinction survives a
fallback — and the fallback still runs when only the primary is
rate limited, so a busy primary can recover through the fallback.

What the user sees on a provider rate limit (both ask endpoints,
and the stream error event):

> "The AI service is busy right now — please try again in a moment."

instead of the generic provider-failure text. The question is still
saved; no assistant message, no usage row; the Day 39 retry endpoint
answers the same saved question once the provider recovers. The log
line carries a `rate_limited` flag alongside the `timeout` flag.

## Invalid AI output

Guards, all added or verified on Day 23 — an empty answer can never
be saved as an assistant message:

- **Empty / whitespace-only chat output** from any provider:
  `RagService::generateAnswer()` throws `AiProviderException` (the
  provider returned an empty answer) → 502 / stream error event, user
  message saved, nothing else recorded.
- **Empty streamed output**: `ConversationsController` throws when the
  accumulated stream text is empty/whitespace-only → error event, no
  save. (A whitespace-only chunk may still be yielded as a delta
  before the guard fires — it is invisible in the UI.)
- **Malformed structured JSON**: `OllamaAiProvider` and
  `OpenAiAiProvider::generateStructured()` now validate the decoded
  JSON against the schema's properties — every top-level property
  must be present, including nested objects (`assertSchemaProperties`,
  recursive) — and throw `AiProviderException` naming the missing
  property instead of returning a partial array.

## Missing documents

There is no download / file-serving route — `DocumentsController@show`
renders metadata only — so a missing stored file cannot 500 a
download. The failure surfaces where it belongs, in processing:

- `DocumentProcessingService::verifyStoredFile()` throws
  "Stored file not found for document …" when the file is gone (or
  "Stored file is empty …" when it is 0 bytes).
- The job marks the document `failed` with that reason (see below),
  and the reason is visible in the UI.

The `rag:retrieve` artisan command still errors cleanly for an unknown
org: `Organization not found: <identifier>`, exit code 1.

## Failed processing + queue failures

- A document's `failure_reason` is now shown in the UI: under the
  title on the Documents index (red text, full reason in the `title`
  attribute) and as a "Why it failed" row on the document Show page.
  The props (`failure_reason` on index + show) were added alongside
  the UI.
- A permanently failing `ProcessDocument` job ends in `failed_jobs`
  with a readable reason, and the document is marked `failed` with
  the same reason. The job retries 3 times first (backoff 10/30/60 s,
  120 s timeout); `failed()` marks the document failed and logs a
  warning with `document_id`, `organization_id`, and the error
  message — never file contents. Verified by test: a document whose
  file is missing ends with 1 `failed_jobs` row and
  `failure_reason` "Stored file not found for document …".
- **A queue worker must be running** (`php artisan queue:work
  --queue=default`) or uploads sit at `pending`/`processing`
  forever. There is no supervisor or scheduler on this dev server —
  the worker is run manually (see `docs/ARCHITECTURE.md`). Do not
  mistake a stuck `processing` document for a failure: check the
  worker first.

## Invalid user input — validation message audit (Day 23)

Rules are unchanged; only the wording was made plain-language. Every
message names the field and the fix, never a rule code.

| Field | Message |
|---|---|
| Document title (`title.required` / `title.max`) | "Please give the document a title." / "Keep the title under 255 characters." |
| Document file (`file.required` / `file.file`) | "Please choose a file to upload." / "The upload must be a file." |
| Document file too large (per-type rule in `DocumentFile`) | "The file must not be larger than 2 MB." (txt/md) / "The file must not be larger than 10 MB." (pdf) — the existing messages already said this; kept |
| Ask message (`message.required` / whitespace-only) | "Please type a message before sending." |
| Ask message too long (`message.max`) | "Please keep your message under 4,000 characters." |
| Conversation title (`title.max`) | "Keep the title under 255 characters." |
| Organization name (`name.required` / `name.max`) | "Please give the organization a name." / "Keep the name under 255 characters." |
| Usage period filter (`?period=`) | Unchanged: anything other than `7`/`30`/`all` silently falls back to 30 days |

## Logging

What is logged, and what is never logged:

- **Provider failures** (both ask endpoints): one `Log::warning`
  ("RAG answer failed for conversation.") with `conversation_id`,
  `organization_id`, `user_id`, `provider`, `model`,
  `request_type`, `timeout` (bool), `rate_limited` (bool, Day 47),
  and the exception message. The message is the provider's short
  error text — never a key, never a prompt, never a response.
- **Failed documents**: `Log::warning` from `ProcessDocument::failDocument`
  with `document_id`, `organization_id`, and the error message.
- **5xx**: Laravel's default exception reporting (the log channel),
  with the full exception — details belong in the log only, never in
  a response.
- **Never logged**: API keys, tokens, file contents, full
  prompts/responses. Only lengths (character counts) for prompts,
  never content.

## What Day 23 did not verify

- The friendly pages were **not** checked visually in a browser —
  curl + test based only (same as every day so far). Verified by curl:
  guest `/usage` → 302, `/login` → 200, plain-browser 404 → Blade
  page ("Page not found — AI Support SaaS"), Inertia-style 404 →
  `{"component":"Errors/404",...}` JSON.
- A real end-to-end 500 (an exception thrown inside a live request)
  cannot be triggered in a test without a test-only route, so the 500
  page is covered by driving the exception handler directly with a
  deliberately thrown exception carrying a distinctive marker string
  and asserting the marker never appears in the Inertia, JSON, or
  Blade response. The handler path is the same one a real 500 takes.
