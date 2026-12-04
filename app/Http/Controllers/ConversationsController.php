<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AiProviderRateLimitException;
use App\Services\Ai\AiProviderTimeoutException;
use App\Services\AiUsageService;
use App\Services\OrganizationContext;
use App\Services\RagAnswer;
use App\Services\RagService;
use App\Services\RagSource;
use App\Services\RagStream;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Day 18 — conversation backend: list, create, ask (send message),
 * view with messages. Chat UI lands Day 19.
 *
 * Endpoints (all auth + verified + organization middleware):
 * - GET  /conversations                       list (Inertia, current org only)
 * - POST /conversations                       create (JSON, 201)
 * - POST /conversations/{id}/messages         ask (JSON, 201) — see storeMessage
 * - POST /conversations/{id}/messages/stream  ask, streamed (SSE) — see storeMessageStream
 * - POST /conversations/{id}/messages/{message}/retry  re-answer a saved
 *   question that has no answer yet (JSON, 201) — see retryMessage
 *   (Day 39: a safe retry — it never creates a second copy of the
 *   question, unlike re-posting the same text after a failure)
 * - GET  /conversations/{id}                  show (Inertia, with messages)
 *
 * The resource's own organization is resolved through
 * OrganizationContext::resolveForUser() — a forged organization id
 * from another tenant aborts 403 before the policy even runs — and
 * actions are then authorized through ConversationPolicy /
 * MessagePolicy. The list is always scoped to the session's
 * current organization, so it can never leak another tenant's
 * rows; a client-supplied organization_id is never read.
 *
 * Usage (Day 21): a successful ask records one AiUsage row
 * through AiUsageService — the provider's reported token
 * counts when it reports any (OpenAI, Ollama), otherwise an
 * estimate from character counts (~4 chars per token,
 * question + context as input, answer as output) flagged
 * is_estimated, priced from config ai.pricing. A failed RAG
 * call records nothing.
 */
class ConversationsController extends Controller
{
    /**
     * Day 40 — a thread can grow without bound; the show page
     * renders only the latest 100 messages and says so, instead
     * of loading the whole history on every visit.
     */
    private const MESSAGE_HISTORY_LIMIT = 100;

    public function __construct(
        protected AiUsageService $usage,
    ) {}

    /**
     * List the current organization's conversations, newest first.
     * Membership-gated by the EnsureOrganization middleware and
     * scoped to the current org — never global.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Conversation::class);

        $organization = OrganizationContext::currentOrganization($request->user());

        $conversations = Conversation::forOrganization($organization)
            ->withCount('messages')
            ->latest()
            ->paginate(10)
            ->through(fn (Conversation $conversation) => $this->conversationArray($conversation));

        return Inertia::render('Conversations/Index', [
            'conversations' => $conversations,
        ]);
    }

    /**
     * Create a conversation in the CURRENT organization. The
     * title is optional — an untitled conversation gets its
     * title from its first message (see storeMessage).
     */
    public function store(Request $request): JsonResponse
    {
        $organization = OrganizationContext::currentOrganization($request->user());

        if (! $organization) {
            abort(403);
        }

        Gate::authorize('create', [Conversation::class, $organization]);

        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
        ], [
            'title.max' => 'Keep the title under 255 characters.',
        ]);

        $conversation = Conversation::create([
            'organization_id' => $organization->id,
            'user_id' => $request->user()->id,
            'title' => $validated['title'] ?? null,
        ]);

        return response()->json([
            'conversation' => $this->conversationArray($conversation),
        ], 201);
    }

    /**
     * The ask flow (plan Day 18: send message → save user message
     * → retrieve context → generate response → save assistant
     * response).
     *
     * Order matters:
     * 1. The user message is saved FIRST, outside the transaction
     *    below — a failed answer must not erase the question.
     * 2. RagService::answer() runs. On failure (e.g. the AI
     *    provider is down) the response is 502 with a plain
     *    message, the user message stays saved, and NO assistant
     *    message and NO usage row are recorded.
     * 3. On success, the assistant message, the auto-title (only
     *    when the conversation has none yet) and the AiUsage row
     *    are written together in one transaction, so a partial
     *    write cannot leave an answer without its usage record
     *    (or vice versa).
     */
    public function storeMessage(Request $request, Conversation $conversation, RagService $rag, AiProvider $provider): JsonResponse
    {
        OrganizationContext::resolveForUser($request->user(), $conversation->organization);

        Gate::authorize('create', [Message::class, $conversation]);

        $validated = $request->validate([
            'message' => 'required|string|max:4000',
        ], [
            'message.required' => 'Please type a message before sending.',
            'message.max' => 'Please keep your message under 4,000 characters.',
        ]);

        $content = trim($validated['message']);

        // 'required' accepts whitespace-only input — a message of
        // spaces is not a question.
        if ($content === '') {
            throw ValidationException::withMessages([
                'message' => 'Please type a message before sending.',
            ]);
        }

        $userMessage = $conversation->messages()->create([
            'role' => 'user',
            'content' => $content,
        ]);

        try {
            $answer = $rag->answer($conversation->organization, $content);
        } catch (\Throwable $exception) {
            // Day 23 — log with enough context to act on (who,
            // which org, which provider/model, what kind of
            // request, and whether it was a timeout), but never
            // the prompt or the answer: lengths, not content.
            Log::warning('RAG answer failed for conversation.', [
                'conversation_id' => $conversation->id,
                'organization_id' => $conversation->organization_id,
                'user_id' => $request->user()->id,
                'provider' => $provider->name(),
                'model' => $provider->chatModel(),
                'request_type' => 'chat',
                'timeout' => $exception instanceof AiProviderTimeoutException,
                'rate_limited' => $exception instanceof AiProviderRateLimitException,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => $this->providerErrorMessage($exception),
                'user_message' => $this->messageArray($userMessage),
            ], 502);
        }

        $assistantMessage = $this->persistAnswer($request, $conversation, $content, $answer, $provider);

        $conversation->refresh()->loadCount('messages');

        return response()->json([
            'conversation' => $this->conversationArray($conversation),
            'user_message' => $this->messageArray($userMessage),
            'assistant_message' => $this->messageArray($assistantMessage),
            'sources' => $this->sourcesArray($answer->sources),
        ], 201);
    }

    /**
     * Day 39 — save one answered question: the assistant message
     * (with its sources in metadata, Day 19), the auto-title
     * (only when the conversation has none yet) and the AiUsage
     * row, in one transaction. Shared by storeMessage and
     * retryMessage so a retried answer is indistinguishable in
     * the database from a first answer.
     */
    protected function persistAnswer(Request $request, Conversation $conversation, string $content, RagAnswer $answer, AiProvider $provider): Message
    {
        $assistantMessage = null;

        DB::transaction(function () use ($request, $conversation, $content, $answer, $provider, &$assistantMessage) {
            $assistantMessage = $conversation->messages()->create([
                'role' => 'assistant',
                'content' => $answer->answer,
                'metadata' => ['sources' => $this->sourcesArray($answer->sources)],
            ]);

            if ($conversation->title === null) {
                $conversation->update(['title' => $this->titleFrom($content)]);
            }

            // Day 21 — usage goes through AiUsageService: the
            // provider's reported counts when it has any,
            // otherwise a chars/4 estimate flagged is_estimated.
            // $provider->lastUsage() is read AFTER the RAG call,
            // so it holds this answer's counts — the retrieval
            // embed happened first and writes to the separate
            // embedding slot (lastEmbeddingUsage).
            $this->usage->record(
                $conversation->organization,
                $request->user(),
                $provider->name(),
                $provider->chatModel(),
                'chat',
                $provider->lastUsage(),
                $answer->contextChars + mb_strlen($content),
                mb_strlen($answer->answer),
            );
        });

        return $assistantMessage;
    }

    /**
     * Day 39 — safe retry: re-answer a question that was already
     * saved but never answered (provider failed after the user
     * message was stored). It creates exactly one assistant
     * message and NO new user message, so retrying can never
     * duplicate the question — the old retry path re-posted the
     * same text and left two copies in the thread.
     *
     * Rejected with 422 when the message is not a question in
     * this conversation, or when it already has an answer after
     * it. A provider failure returns 502 with the saved
     * user_message (same shape as storeMessage), so the client
     * can retry again.
     */
    public function retryMessage(Request $request, Conversation $conversation, Message $message, RagService $rag, AiProvider $provider): JsonResponse
    {
        OrganizationContext::resolveForUser($request->user(), $conversation->organization);

        Gate::authorize('create', [Message::class, $conversation]);

        if ($message->conversation_id !== $conversation->id || $message->role !== 'user') {
            return response()->json([
                'message' => 'Only a question in this conversation can be retried.',
            ], 422);
        }

        $alreadyAnswered = $conversation->messages()
            ->where('id', '>', $message->id)
            ->where('role', 'assistant')
            ->exists();

        if ($alreadyAnswered) {
            return response()->json([
                'message' => 'This question already has an answer.',
            ], 422);
        }

        $content = $message->content;

        try {
            $answer = $rag->answer($conversation->organization, $content);
        } catch (\Throwable $exception) {
            Log::warning('RAG answer retry failed for conversation.', [
                'conversation_id' => $conversation->id,
                'organization_id' => $conversation->organization_id,
                'user_id' => $request->user()->id,
                'provider' => $provider->name(),
                'model' => $provider->chatModel(),
                'request_type' => 'chat',
                'timeout' => $exception instanceof AiProviderTimeoutException,
                'rate_limited' => $exception instanceof AiProviderRateLimitException,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => $this->providerErrorMessage($exception),
                'user_message' => $this->messageArray($message),
            ], 502);
        }

        $assistantMessage = $this->persistAnswer($request, $conversation, $content, $answer, $provider);

        $conversation->refresh()->loadCount('messages');

        return response()->json([
            'conversation' => $this->conversationArray($conversation),
            'user_message' => $this->messageArray($message),
            'assistant_message' => $this->messageArray($assistantMessage),
            'sources' => $this->sourcesArray($answer->sources),
        ], 201);
    }

    /**
     * Day 20 — the ask flow, streamed (SSE).
     *
     * Same authorization, org scoping and validation as
     * storeMessage, all BEFORE any stream bytes are sent, so a
     * 422 / 403 / 302 looks exactly like the non-streaming
     * endpoint's. The user message is saved first, outside any
     * transaction, same as Day 18.
     *
     * Event format (one JSON object per `data:` line):
     * - {"type":"delta","content":"..."} — one piece of the
     *   answer, in order. Concatenating all deltas gives the
     *   full answer text.
     * - {"type":"done","user_message":{...},"assistant_message":{...},"sources":[...],"conversation":{...}}
     *   — sent once, after the assistant message, usage row
     *   and auto-title are saved in one transaction. The
     *   conversation carries its (possibly new) auto-title so
     *   the thread header updates without a reload (Day 40).
     * - {"type":"error","message":"<plain message>"} — the
     *   provider failed. No assistant message and no usage row
     *   are saved (the user message stays saved). No stack
     *   trace, no provider detail in the message.
     *
     * Disconnect rule: if the client leaves mid-answer
     * (connection_aborted() after a flush), the partial text
     * accumulated so far is saved as the assistant message
     * with its sources and usage row — best-effort, so the
     * visible partial answer is not lost. No done event is
     * sent (the client is gone). This cannot be exercised in
     * a PHPUnit test (no real client disconnects there), so it
     * is documented here rather than claimed as tested.
     */
    public function storeMessageStream(Request $request, Conversation $conversation, RagService $rag, AiProvider $provider): StreamedResponse
    {
        OrganizationContext::resolveForUser($request->user(), $conversation->organization);

        Gate::authorize('create', [Message::class, $conversation]);

        $validated = $request->validate([
            'message' => 'required|string|max:4000',
        ], [
            'message.required' => 'Please type a message before sending.',
            'message.max' => 'Please keep your message under 4,000 characters.',
        ]);

        $content = trim($validated['message']);

        if ($content === '') {
            throw ValidationException::withMessages([
                'message' => 'Please type a message before sending.',
            ]);
        }

        $userMessage = $conversation->messages()->create([
            'role' => 'user',
            'content' => $content,
        ]);

        return response()->stream(function () use ($request, $conversation, $content, $userMessage, $rag, $provider) {
            // Without this, PHP would kill the callback on a
            // client disconnect before the partial save below
            // could run.
            ignore_user_abort(true);

            $this->streamAnswer($request, $conversation, $content, $userMessage, $rag, $provider);
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Iterate the RAG stream, emitting one SSE delta event per
     * chunk and flushing after each so the browser renders it
     * immediately. On completion, save the answer and emit the
     * done event; on a provider throw, emit the error event
     * and save nothing.
     */
    protected function streamAnswer(Request $request, Conversation $conversation, string $content, Message $userMessage, RagService $rag, AiProvider $provider): void
    {
        $answer = '';
        $stream = null;

        try {
            $stream = $rag->streamAnswer($conversation->organization, $content);

            foreach ($stream->stream as $delta) {
                $answer .= $delta;

                $this->sendSseEvent(['type' => 'delta', 'content' => $delta]);

                if (connection_aborted()) {
                    // Client left mid-answer: keep the visible
                    // partial text instead of losing it.
                    $this->saveStreamedAnswer($request, $conversation, $content, $answer, $stream, $provider);

                    return;
                }
            }

            // Day 23 — a stream that yields nothing (or only
            // whitespace) is a provider failure, not an answer:
            // send the error event and save nothing, the same
            // as a throw. The providers already guard this, but
            // a ChatClient that does not must not slip an empty
            // answer through here.
            if (trim($answer) === '') {
                throw new \RuntimeException('The AI provider returned an empty answer.');
            }
        } catch (\Throwable $exception) {
            Log::warning('RAG streaming answer failed for conversation.', [
                'conversation_id' => $conversation->id,
                'organization_id' => $conversation->organization_id,
                'user_id' => $request->user()->id,
                'provider' => $provider->name(),
                'model' => $provider->chatModel(),
                'request_type' => 'chat',
                'timeout' => $exception instanceof AiProviderTimeoutException,
                'rate_limited' => $exception instanceof AiProviderRateLimitException,
                'error' => $exception->getMessage(),
            ]);

            // Day 39 — the error event carries the saved user
            // message, so the client can retry THIS question
            // through the retry endpoint instead of re-posting
            // the text and duplicating it.
            $this->sendSseEvent([
                'type' => 'error',
                'message' => $this->providerErrorMessage($exception),
                'user_message' => $this->messageArray($userMessage),
            ]);

            return;
        }

        $assistantMessage = $this->saveStreamedAnswer($request, $conversation, $content, $answer, $stream, $provider);

        $this->sendSseEvent([
            'type' => 'done',
            'user_message' => $this->messageArray($userMessage),
            'assistant_message' => $this->messageArray($assistantMessage, true),
            'sources' => $this->sourcesArray($stream->sources),
            // Day 40 — the conversation with its (possibly new)
            // auto-title, so the thread header updates without
            // a reload. saveStreamedAnswer already updated the
            // in-memory model, so this is the fresh title.
            'conversation' => $this->conversationArray($conversation),
        ]);
    }

    /**
     * Save one streamed answer: the assistant message (with
     * its sources in metadata, Day 19), the auto-title (only
     * when the conversation has none yet) and the AiUsage row,
     * in one transaction — the same write set as storeMessage,
     * so a streamed answer and a non-streamed answer are
     * indistinguishable in the database.
     */
    protected function saveStreamedAnswer(Request $request, Conversation $conversation, string $content, string $answer, RagStream $stream, AiProvider $provider): Message
    {
        $assistantMessage = null;

        DB::transaction(function () use ($request, $conversation, $content, $answer, $stream, $provider, &$assistantMessage) {
            $assistantMessage = $conversation->messages()->create([
                'role' => 'assistant',
                'content' => $answer,
                'metadata' => ['sources' => $this->sourcesArray($stream->sources)],
            ]);

            if ($conversation->title === null) {
                $conversation->update(['title' => $this->titleFrom($content)]);
            }

            // Day 21 — usage goes through AiUsageService (see
            // storeMessage for the reported-vs-estimated rule).
            // Read after the stream finished, so lastUsage()
            // holds this answer's counts — including the
            // disconnect partial-save path, where the stream
            // stopped early and the counts may be absent (the
            // row is then estimated and flagged as such).
            $this->usage->record(
                $conversation->organization,
                $request->user(),
                $provider->name(),
                $provider->chatModel(),
                'chat',
                $provider->lastUsage(),
                $stream->contextChars + mb_strlen($content),
                mb_strlen($answer),
            );
        });

        return $assistantMessage;
    }

    /**
     * Day 23 — what the user sees when the provider fails.
     * A timeout gets its own message ("took too long — try
     * again") so the user knows waiting and retrying is the
     * right move; a rate limit gets its own message too (Day
     * 47: "busy — try again in a moment", so the user knows
     * the service is throttling, not broken); every other
     * provider failure gets the generic one. No message ever
     * carries provider detail, a stack trace, or an exception
     * message.
     */
    protected function providerErrorMessage(\Throwable $exception): string
    {
        if ($exception instanceof AiProviderTimeoutException) {
            return 'The AI service took too long to answer — please try again.';
        }

        if ($exception instanceof AiProviderRateLimitException) {
            return 'The AI service is busy right now — please try again in a moment.';
        }

        return 'The AI assistant could not answer right now. Your message was saved — please try again.';
    }

    /** Emit one SSE event and flush so the client sees it now. */
    protected function sendSseEvent(array $event): void
    {
        echo 'data: '.json_encode($event)."\n\n";

        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }

    public function show(Request $request, Conversation $conversation): Response
    {
        OrganizationContext::resolveForUser($request->user(), $conversation->organization);

        Gate::authorize('view', $conversation);

        $totalMessages = $conversation->messages()->count();

        // Day 40 — render only the latest 100 messages (newest
        // first, then back into chronological order) and say so
        // when older ones are hidden.
        $messages = $conversation->messages()
            ->orderBy('id', 'desc')
            ->limit(self::MESSAGE_HISTORY_LIMIT)
            ->get()
            ->sortBy('id')
            ->values()
            // Day 19: include persisted sources so the thread can
            // render them on reload. User messages and pre-Day 19
            // messages get an empty sources array.
            ->map(fn (Message $message) => $this->messageArray($message, true));

        return Inertia::render('Conversations/Show', [
            'conversation' => [
                'id' => $conversation->id,
                'title' => $conversation->title ?? 'Untitled conversation',
                'messages_count' => $totalMessages,
                'messages_truncated' => $totalMessages > self::MESSAGE_HISTORY_LIMIT,
                'organization' => $conversation->organization->name,
                'created_at' => $conversation->created_at->toDateTimeString(),
                'messages' => $messages,
            ],
        ]);
    }

    /**
     * Auto-title from the first user message: collapse whitespace,
     * keep at most 50 characters, cut at the last word boundary
     * inside the limit so no word is split, and mark truncation
     * with an ellipsis.
     */
    protected function titleFrom(string $message): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $message));

        if (mb_strlen($text) <= 50) {
            return $text;
        }

        $truncated = mb_substr($text, 0, 50);
        $lastSpace = mb_strrpos($truncated, ' ');

        if ($lastSpace !== false && $lastSpace > 0) {
            $truncated = mb_substr($truncated, 0, $lastSpace);
        }

        return $truncated.'…';
    }

    protected function conversationArray(Conversation $conversation): array
    {
        return [
            'id' => $conversation->id,
            'title' => $conversation->title,
            'messages_count' => $conversation->messages_count ?? $conversation->messages()->count(),
            'created_at' => $conversation->created_at->toDateTimeString(),
            'updated_at' => $conversation->updated_at->toDateTimeString(),
        ];
    }

    /**
     * One source behind a RAG answer, as the ask endpoint returns
     * it and as it is persisted in an assistant message's
     * metadata (Day 19). Same shape in both places on purpose.
     *
     * @param  RagSource[]  $sources
     */
    protected function sourcesArray(array $sources): array
    {
        return array_map(fn (RagSource $source) => [
            'document_id' => $source->documentId,
            'document_title' => $source->documentTitle,
            'chunk_index' => $source->chunkIndex,
            'chunk_id' => $source->chunkId,
            'score' => $source->score,
            // Day 35 — page/section when the chunk has them,
            // null when it does not. The UI renders them only
            // when present.
            'page' => $source->page,
            'section' => $source->section,
        ], $sources);
    }

    protected function messageArray(Message $message, bool $withSources = false): array
    {
        $array = [
            'id' => $message->id,
            'role' => $message->role,
            'content' => $message->content,
            'created_at' => $message->created_at->toDateTimeString(),
        ];

        // Only the show page needs sources (Day 19). The ask
        // endpoint's response shape is unchanged: it already
        // carries `sources` at the top level.
        if ($withSources) {
            $array['sources'] = $message->metadata['sources'] ?? [];
        }

        return $array;
    }
}
