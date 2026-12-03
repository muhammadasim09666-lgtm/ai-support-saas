# AI providers (Day 17)

## The abstraction

One interface for everything AI in the application. Before Day 17
there were two separate contracts — `EmbeddingProvider`
(embeddings) and `ChatClient` (chat) — each bound independently,
which meant the chat provider and the embedding provider could
silently diverge and every new provider had to be wired up
twice. Now a provider is ONE class implementing `AiProvider`:

```text
AiProvider
├── chat(systemPrompt, userPrompt): string
├── generateStructured(systemPrompt, userPrompt, schema): array
├── embed(text): array
├── embedMany(texts): array
├── embeddingModel(): string
├── embeddingDimensions(): int
├── chatModel(): string
└── name(): string
```

```text
                    AppServiceProvider
                           │
              config('ai.provider') → AiProvider (singleton)
                           │
        ┌──────────────────┼──────────────────┐
        ▼                  ▼                  ▼
 AiProviderEmbedding   AiProviderChat     (callers may also
 Adapter →             Adapter →          type-hint AiProvider
 EmbeddingProvider     ChatClient         directly)
        │                  │
        ▼                  ▼
 DocumentProcessing   RagService
 Service, Retrieval
 Service
```

The two old interfaces still exist as thin adapters over the
unified provider, so `RagService`, `RetrievalService` and
`DocumentProcessingService` did not change at all on Day 17.
Provider-specific code lives only in the provider classes —
no Ollama/OpenAI conditionals in any caller.

## Providers

| Provider | Chat model | Embedding model | Embedding dims | Cost |
| --- | --- | --- | --- | --- |
| `mock` | `mock` (extractive quoting) | `mock-bow-384` | 384 | $0 |
| `ollama` | `llama3.1` | `nomic-embed-text` | 768 | $0, local |
| `openai` | `gpt-4o-mini` | `text-embedding-3-small` | 1536 | Paid, per token |

- **mock** (default): deterministic stand-ins. Embeddings are
  hashed bag-of-words — NOT semantic search. Chat quotes the
  retrieved context verbatim and invents nothing. Structured
  generation fills the requested schema from the mock's
  extractive answer ('answer'-like properties get the quote,
  everything else gets explicit empty defaults).
- **ollama**: local server over HTTP. Chat `POST /api/chat`
  (stream off), embeddings `POST /api/embed`, structured
  generation via `/api/chat` with `format: 'json'` plus a prompt
  carrying the schema. A vector of the wrong length is a
  provider failure, never silently stored.
- **openai**: `POST /v1/chat/completions` and `POST /v1/embeddings`
  on api.openai.com, Bearer token from `OPENAI_API_KEY`.
  Structured generation uses `response_format: json_object`.

## Selecting a provider

One name selects the whole provider — chat, structured
generation and embeddings together:

```bash
AI_PROVIDER=mock        # default: no keys, no external calls
AI_PROVIDER=ollama      # local Ollama server
AI_PROVIDER=openai      # needs OPENAI_API_KEY
AI_FALLBACK_PROVIDER=mock   # optional: tried once if the primary fails
```

Other env vars (see `config/ai.php` for all of them):

```bash
OLLAMA_HOST=http://127.0.0.1:11434
OLLAMA_CHAT_MODEL=llama3.1
OLLAMA_EMBEDDING_MODEL=nomic-embed-text
OPENAI_API_KEY=            # never commit a real key
OPENAI_CHAT_MODEL=gpt-4o-mini
OPENAI_EMBEDDING_MODEL=text-embedding-3-small
EMBEDDING_MODEL=mock-bow-384      # mock only
EMBEDDING_DIMENSIONS=384          # mock only
```

Timeouts (seconds per request): chat 60, embed 30, for both
Ollama and OpenAI (`OLLAMA_CHAT_TIMEOUT`, `OLLAMA_EMBED_TIMEOUT`,
`OPENAI_CHAT_TIMEOUT`, `OPENAI_EMBED_TIMEOUT`).

## Fallback rules

- Fallback is **opt-in**: `AI_FALLBACK_PROVIDER` unset (the
  default) means no fallback. A provider failure surfaces as
  `AiProviderException` — the application fails loudly and never
  silently downgrades to the mock, which would change answer
  quality without anyone knowing.
- When configured, each call tries the primary once; on
  `AiProviderException` it logs the failure and tries the
  fallback once. If the fallback also fails, the exception
  surfaces naming both providers.
- The fallback must differ from the primary — configuring the
  same name twice throws `InvalidArgumentException`.
- Caveat: if the fallback embeds with different dimensions
  than the primary, chunks embedded through the fallback will
  not match queries embedded by the primary (retrieval already
  skips wrong-dimension chunks, so they simply stop matching
  until re-embedded). A fallback should use the same embedding
  model as the primary. A dimension mismatch is logged as a
  warning when the fallback wrapper is constructed.

## How a provider failure surfaces

Every provider failure — HTTP error, timeout, connection
failure, malformed response, missing key, empty/invalid model
output — becomes `AiProviderException` (in
`app/Services/Ai/AiProviderException.php`) with a message that
names the provider and the cause. Examples:

- Ollama down: `Ollama request to '/api/chat' failed: ... Is
  Ollama running at http://127.0.0.1:11434?`
- OpenAI without a key: `OpenAI API key is not configured. Set
  OPENAI_API_KEY in .env — no request was attempted.` (thrown
  from the constructor, before any HTTP call)
- Unknown provider: `Unknown AI provider 'bogus'. Supported
  providers: mock, ollama, openai.` (an
  `InvalidArgumentException` at resolution time)

No API key is ever included in an exception message or a log
line.

## Streaming (Day 20)

`AiProvider::chatStream()` (and `ChatClient::completeStream()`)
stream a chat turn: same prompts and same full answer as
`chat()` / `complete()`, yielded as string chunks in order.
Concatenating the chunks gives exactly the non-streaming
answer — with the mock this is exact by construction; with a
real LLM the text differs run to run, as it does between two
non-streaming calls. The iterable is lazy: no HTTP call
happens until the caller starts iterating. A failure mid-way
throws `AiProviderException` from the generator — the caller
has already received the chunks yielded before the throw.

Per-provider mechanics:

- **Mock:** yields the extractive answer in deterministic
  word-sized chunks (word + following whitespace), via
  `MockChatClient::completeStream()`. The chat UI works
  end-to-end against the mock with no external calls.
- **Ollama:** `POST /api/chat` with `stream: true` returns
  NDJSON — one JSON object per line, each carrying
  `message.content`, ending with a `done: true` line. Lines
  are read incrementally through
  `app/Services/Ai/StreamLineReader.php` (buffers partial
  reads until a newline, never assembles the whole body).
  A malformed JSON line, a non-2xx status, or a stream with
  no content at all → `AiProviderException` naming Ollama.
- **OpenAI:** `POST /v1/chat/completions` with `stream: true`
  returns server-sent events — `data: {...}` lines whose
  `choices[0].delta.content` is the next piece, ending with
  `data: [DONE]`. Empty deltas (e.g. the role-only first
  chunk) are skipped. Same failure rules as Ollama, naming
  OpenAI; the key is never in an exception message.

Streaming is covered by `Http::fake` tests only (faked NDJSON
/ SSE bodies, read through the same line reader) — there is
no Ollama server and no OpenAI key on this dev server, so
live-provider streaming is code + fakes, not live-verified.

Fallback streaming rule: the fallback only triggers if the
primary fails BEFORE its first chunk. Once a chunk has been
yielded, the caller has already shown it — retrying the
fallback would re-stream from the start and duplicate the
visible text — so a mid-stream primary failure propagates
as-is instead.

The SSE ask endpoint (`POST
/conversations/{id}/messages/stream`,
`ConversationsController@storeMessageStream`) emits one JSON
object per `data:` line:

- `{"type":"delta","content":"..."}` — one piece, in order.
- `{"type":"done","user_message":{...},"assistant_message":{...},"sources":[...]}`
  — once, after the assistant message, usage row and
  auto-title are saved in one transaction (same write set as
  the non-streaming ask).
- `{"type":"error","message":"<plain message>"}` — the
  provider failed; the user message stays saved, but no
  assistant message and no usage row are recorded.

Validation, auth and org scoping happen before any stream
bytes are sent, so a 422 / 403 / 302 looks exactly like the
non-streaming endpoint's. Disconnect rule: if the client
leaves mid-answer, the partial text accumulated so far is
saved as the assistant message with its sources and usage
row (best-effort — the visible partial answer is not lost);
no done event is sent. This cannot be exercised in PHPUnit
(no real client disconnects there), so it is documented
rather than claimed as tested.

The chat UI (`Pages/Conversations/Show.tsx`) reads the SSE
with `fetch` + a `ReadableStream` reader and appends each
delta to a live assistant bubble. Fallback rule: if the
stream fails (network error, a non-200 other than 422/403,
or an error event) BEFORE any delta has arrived, it falls
back ONCE to the non-streaming endpoint. If deltas already
arrived, there is no fallback — the banner + Retry path
applies. Retry always uses the stream endpoint again.

## Usage reporting (Day 21)

Every provider reports the token counts its API returned —
or nothing, never invented numbers. See `docs/USAGE.md` for
the full picture; per-provider summary:

- **OpenAI:** chat completions return `usage`
  (`prompt_tokens` / `completion_tokens`); embeddings return
  `usage.total_tokens`. Streaming sends
  `stream_options: {include_usage: true}` and captures the
  usage chunk. A response without a `usage` object reports
  `null`.
- **Ollama:** `/api/chat` returns `prompt_eval_count` /
  `eval_count` (and the final `done: true` streaming line
  carries them); `/api/embed` reports `prompt_eval_count`
  on newer versions, nothing on older ones.
- **Mock:** always `null` — no API, no real tokens.

`AiProvider::lastUsage()` holds the most recent chat-family
call's counts; `lastEmbeddingUsage()` the most recent
embed call's. The two slots are separate so retrieval
embeds can never be mistaken for chat tokens (a don't-know
answer never calls chat, so a shared slot would mislabel
them). Each call resets its slot first, so a failure never
leaves stale counts. `FallbackAiProvider` reports the
usage of whichever provider actually ran. The
`ChatClient` / `EmbeddingProvider` adapters expose the
same through `lastUsage()`.

`AiUsageService` is the single writer of `AiUsage` rows:
reported counts are stored exactly and priced from
`config/ai.php` `pricing` (snapshot 2026-12-03); when the
provider reported nothing, tokens are estimated at ~4
chars/token and the row is flagged `is_estimated`.

## Running Ollama locally

```bash
# Install Ollama (https://ollama.com/download), then:
ollama pull llama3.1
ollama pull nomic-embed-text

# Verify the server answers:
curl http://127.0.0.1:11434/api/tags
curl http://127.0.0.1:11434/api/chat -d '{
  "model": "llama3.1",
  "messages": [{"role": "user", "content": "Say hi."}],
  "stream": false
}'
```

Then set `AI_PROVIDER=ollama` and restart the app. Ollama is
not installed on the dev server used for this project, so the
Ollama provider is tested with faked HTTP responses only —
it has never been run against a real Ollama server here.

## OpenAI

Set `OPENAI_API_KEY` in `.env` (never commit it) and
`AI_PROVIDER=openai`. The key is sent only as an `Authorization:
Bearer` header. Usage is billed per token by OpenAI; the app
records usage in the `ai_usage` table (Day 21) so costs stay
visible.

## Switching embedding models — re-embedding

Switching the embedding model changes the vector dimensions
(mock 384 → Ollama 768 → OpenAI 1536). Existing chunks keep
their old vectors, recorded per chunk in metadata
(`embedding_model`, `embedding_dimensions`). Retrieval already
skips chunks whose dimensions do not match the current
provider, so old chunks simply stop matching until they are
re-embedded — they are never silently mixed with new vectors.
There is no re-embed command yet: switching providers on a
live knowledge base requires re-processing its documents
(delete + re-upload, or a re-embed command — not built on
Day 17).
