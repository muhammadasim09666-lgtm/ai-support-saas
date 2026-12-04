import PageHeader from '@/Components/PageHeader';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ChatSource, ConversationMessage } from '@/types';
import { formatDateTime } from '@/utils/format';
import { Head, Link } from '@inertiajs/react';
import { isAxiosError } from 'axios';
import { useEffect, useRef, useState } from 'react';

const MAX_MESSAGE_LENGTH = 4000;

interface ConversationDetail {
    id: number;
    title: string;
    messages_count: number;
    // Day 40 — true when older messages exist beyond the 100
    // shown on this page.
    messages_truncated: boolean;
    organization: string;
    created_at: string;
    messages: ConversationMessage[];
}

interface AskResponse {
    conversation: { id: number; title: string | null };
    user_message: ConversationMessage;
    assistant_message: ConversationMessage;
    sources: ChatSource[];
}

interface AskErrorResponse {
    message?: string;
    user_message?: ConversationMessage;
    errors?: { message?: string[] };
}

// Day 20 — SSE events from the stream endpoint (see
// ConversationsController@storeMessageStream).
interface StreamDeltaEvent {
    type: 'delta';
    content: string;
}

interface StreamDoneEvent {
    type: 'done';
    user_message: ConversationMessage;
    assistant_message: ConversationMessage;
    sources: ChatSource[];
    // Day 40 — the conversation with its (possibly new)
    // auto-title, so the header updates without a reload.
    conversation: { id: number; title: string | null };
}

interface StreamErrorEvent {
    type: 'error';
    message: string;
    // Day 39 — the saved question, so the client can retry it
    // through the retry endpoint instead of re-posting the text
    // and duplicating it.
    user_message?: ConversationMessage;
}

type StreamEvent = StreamDeltaEvent | StreamDoneEvent | StreamErrorEvent;

// The XSRF-TOKEN cookie Laravel sets is the same one axios reads
// (axios sends it as X-XSRF-TOKEN automatically). fetch has no
// such built-in, so read the same cookie and send the same
// header. No token is invented here — it is Laravel's own.
function xsrfHeader(): Record<string, string> {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    if (!match) {
        return {};
    }

    return { 'X-XSRF-TOKEN': decodeURIComponent(match[1]) };
}

function SourcesList({ sources }: { sources: ChatSource[] }) {
    if (sources.length === 0) {
        return null;
    }

    return (
        <div className="mt-2 border-t border-gray-200 pt-2">
            <p className="text-xs font-medium text-gray-500">Sources</p>
            <ul className="mt-1 space-y-1">
                {sources.map((source) => (
                    <li key={source.chunk_id} className="text-xs text-gray-600">
                        {source.document_title} — chunk #{source.chunk_index} (
                        {source.score.toFixed(2)})
                        {/* Day 35 — page/section only when the
                            chunk has them; older sources have
                            neither and show the plain form. */}
                        {source.page != null && ` · p. ${source.page}`}
                        {source.section != null &&
                            source.section !== '' &&
                            ` · § ${source.section}`}
                    </li>
                ))}
            </ul>
        </div>
    );
}

export default function ConversationShow({
    conversation,
}: {
    conversation: ConversationDetail;
}) {
    const [messages, setMessages] = useState<ConversationMessage[]>(
        conversation.messages,
    );
    // Day 40 — the header title is state, not the static prop:
    // the first answer auto-titles the conversation server-side,
    // and the ask responses carry the new title back. Without
    // this, the header kept showing "Untitled conversation"
    // until a reload (the Day 29 screenshots' cosmetic bug).
    const [title, setTitle] = useState(conversation.title);
    const [input, setInput] = useState('');
    const [loading, setLoading] = useState(false);
    // Thread-level error (e.g. the provider failed with 502).
    const [error, setError] = useState<string | null>(null);
    // Inline validation error from a 422, shown under the composer.
    const [validationError, setValidationError] = useState<string | null>(null);
    // Text of the last message whose ask failed. Retry re-posts it.
    const [lastFailedText, setLastFailedText] = useState<string | null>(null);
    // Day 39 — id of the saved question whose answer failed, when
    // the question was saved (502 / stream error). Retry answers
    // THIS message through the retry endpoint; when null, the
    // question was never saved and retry re-posts the text.
    const [lastFailedUserMessageId, setLastFailedUserMessageId] = useState<
        number | null
    >(null);
    // Day 39 — temp id of the optimistic bubble for that question
    // (stream failures only; the 502 path already swapped it for
    // the saved copy). Retry swaps it for the server's copy.
    const [lastFailedTempId, setLastFailedTempId] = useState<number | null>(
        null,
    );
    const endRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        endRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages, loading]);

    const send = async (text: string) => {
        const trimmed = text.trim();

        if (trimmed === '' || trimmed.length > MAX_MESSAGE_LENGTH || loading) {
            return;
        }

        setValidationError(null);
        setError(null);
        setLastFailedText(null);
        setLastFailedUserMessageId(null);
        setLastFailedTempId(null);

        // Optimistic bubble: the question appears immediately.
        // It is replaced by the server's copy once the ask
        // returns, so it never duplicates on success.
        const tempId = -Date.now();
        setMessages((prev) => [
            ...prev,
            {
                id: tempId,
                role: 'user',
                content: trimmed,
                created_at: new Date().toISOString(),
                sources: [],
                pending: true,
            },
        ]);
        setInput('');
        setLoading(true);

        try {
            await sendStreamed(trimmed, tempId);
        } finally {
            setLoading(false);
        }
    };

    // Day 20 — streaming send: POST the stream endpoint and
    // render each SSE delta into a live assistant bubble as it
    // arrives.
    //
    // Fallback rule: if the stream fails (network error, a
    // non-200 other than 422/403, or an error event) BEFORE any
    // delta has arrived, fall back ONCE to the non-streaming
    // endpoint (sendNonStreaming). If deltas already arrived,
    // the answer is already partially shown, so there is no
    // fallback — the banner + Retry path applies instead.
    // 422/403 are deterministic (the non-streaming endpoint
    // would reject the same request), so they never fall back.
    const sendStreamed = async (
        text: string,
        tempId: number,
    ): Promise<void> => {
        let response: Response;

        try {
            response = await fetch(
                route('conversations.messages.stream', conversation.id),
                {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'text/event-stream',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...xsrfHeader(),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ message: text }),
                },
            );
        } catch {
            // Network failure before any delta — fall back once.
            await sendNonStreaming(text, tempId);
            return;
        }

        if (!response.ok) {
            if (response.status === 422) {
                // The message was never saved — drop the
                // optimistic bubble and show the error inline.
                const data = (await response
                    .json()
                    .catch(() => null)) as AskErrorResponse | null;
                setMessages((prev) =>
                    prev.filter((message) => message.id !== tempId),
                );
                setValidationError(
                    data?.errors?.message?.[0] ??
                        data?.message ??
                        'That message could not be sent.',
                );
                return;
            }

            if (response.status === 403) {
                setMessages((prev) =>
                    prev.filter((message) => message.id !== tempId),
                );
                setError('You do not have access to this conversation.');
                setLastFailedText(text);
                return;
            }

            if (response.status === 429) {
                // Day 23 — rate-limited. The message was never
                // saved (the throttle runs before the controller),
                // so drop the optimistic bubble. Do NOT fall back
                // to the non-streaming endpoint: it shares the
                // same 'ask' limiter, so the fallback would just
                // burn another attempt and 429 again.
                setMessages((prev) =>
                    prev.filter((message) => message.id !== tempId),
                );
                setError(
                    "You're sending messages too quickly — please wait a moment and try again.",
                );
                setLastFailedText(text);
                return;
            }

            await sendNonStreaming(text, tempId);
            return;
        }

        const reader = response.body?.getReader();

        if (!reader) {
            await sendNonStreaming(text, tempId);
            return;
        }

        let sawDelta = false;
        let streamingId: number | null = null;
        let streamedContent = '';
        let streamErrorMessage: string | null = null;
        // Day 39 — the saved question behind a stream error.
        // A mutable box (not a plain let): TypeScript's
        // control-flow narrowing would otherwise treat an
        // assignment inside handleEvent as never happening.
        const streamErrorUserMessage: {
            current: ConversationMessage | null;
        } = { current: null };
        let buffer = '';
        const decoder = new TextDecoder();

        const applyDelta = (delta: string) => {
            sawDelta = true;
            streamedContent += delta;

            if (streamingId === null) {
                streamingId = -Date.now() - 1;
                const id = streamingId;
                setMessages((prev) => [
                    ...prev,
                    {
                        id,
                        role: 'assistant',
                        content: streamedContent,
                        created_at: new Date().toISOString(),
                        sources: [],
                        streaming: true,
                    },
                ]);
            } else {
                const id = streamingId;
                setMessages((prev) =>
                    prev.map((message) =>
                        message.id === id
                            ? { ...message, content: streamedContent }
                            : message,
                    ),
                );
            }
        };

        const finishStreamingBubble = () => {
            if (streamingId === null) {
                return;
            }

            const id = streamingId;
            setMessages((prev) =>
                prev.map((message) =>
                    message.id === id
                        ? { ...message, streaming: false }
                        : message,
                ),
            );
        };

        // Returns 'done' | 'error' when the event ends the
        // stream, null for a delta (or an unparseable line,
        // which is skipped).
        const handleEvent = (eventText: string): 'done' | 'error' | null => {
            const dataText = eventText
                .split('\n')
                .filter((line) => line.startsWith('data:'))
                .map((line) => line.slice(5).trim())
                .join('\n');

            if (dataText === '') {
                return null;
            }

            let event: StreamEvent;

            try {
                event = JSON.parse(dataText) as StreamEvent;
            } catch {
                return null;
            }

            if (event.type === 'delta') {
                applyDelta(event.content);
                return null;
            }

            if (event.type === 'done') {
                setMessages((prev) => [
                    ...prev.filter(
                        (message) =>
                            message.id !== tempId && message.id !== streamingId,
                    ),
                    event.user_message,
                    { ...event.assistant_message, sources: event.sources },
                ]);
                // Day 40 — the first answer sets the auto-title;
                // show it now instead of on the next reload.
                if (event.conversation.title !== null) {
                    setTitle(event.conversation.title);
                }
                return 'done';
            }

            // 'error': the provider failed. No assistant message
            // was saved; the user message stays saved (Day 18/20).
            streamErrorMessage = event.message;
            streamErrorUserMessage.current = event.user_message ?? null;
            return 'error';
        };

        let outcome: 'done' | 'error' | 'ended' = 'ended';

        try {
            for (;;) {
                const { done, value } = await reader.read();

                if (done || value === undefined) {
                    break;
                }

                buffer += decoder.decode(value, { stream: true });

                let boundary = buffer.indexOf('\n\n');

                while (boundary !== -1) {
                    const eventText = buffer.slice(0, boundary);
                    buffer = buffer.slice(boundary + 2);
                    const result = handleEvent(eventText);

                    if (result !== null) {
                        outcome = result;
                        break;
                    }

                    boundary = buffer.indexOf('\n\n');
                }

                if (outcome !== 'ended') {
                    break;
                }
            }
        } catch {
            // Read error mid-stream.
            outcome = sawDelta ? 'error' : 'ended';
        }

        if (outcome === 'done') {
            return;
        }

        if (outcome === 'error') {
            if (sawDelta) {
                // Partial answer already shown — keep it, banner
                // + Retry. The server saved no assistant message
                // for the failed attempt.
                finishStreamingBubble();
                setError(
                    streamErrorMessage ??
                        "Couldn't get an answer — your question was saved.",
                );
                setLastFailedText(text);
                // Day 39 — the question was saved: retry answers
                // it, never re-posts it.
                setLastFailedUserMessageId(
                    streamErrorUserMessage.current?.id ?? null,
                );
                setLastFailedTempId(tempId);
            } else {
                // Error before any delta — fall back once.
                await sendNonStreaming(text, tempId);
            }

            return;
        }

        // Stream closed without a done event.
        if (sawDelta) {
            // The server saved the partial answer when the
            // stream ended early — keep the bubble and say so.
            finishStreamingBubble();
            setError(
                'The answer stopped early — the partial answer was saved.',
            );
            setLastFailedText(text);
        } else {
            await sendNonStreaming(text, tempId);
        }
    };

    // Day 19 — the non-streaming ask (axios). Still the fallback
    // when streaming fails before any delta, and the shape its
    // error handling follows. It expects the optimistic bubble
    // (tempId) to already be in the thread.
    const sendNonStreaming = async (text: string, tempId: number) => {
        try {
            const response = await window.axios.post<AskResponse>(
                route('conversations.messages.store', conversation.id),
                { message: text },
            );
            const {
                conversation: updated,
                user_message,
                assistant_message,
                sources,
            } = response.data;
            // Day 40 — the first answer sets the auto-title; show
            // it now instead of on the next reload.
            if (updated.title !== null) {
                setTitle(updated.title);
            }
            setMessages((prev) => [
                ...prev.filter((message) => message.id !== tempId),
                user_message,
                { ...assistant_message, sources },
            ]);
        } catch (caught) {
            if (!isAxiosError<AskErrorResponse>(caught)) {
                setError(
                    'Something went wrong while sending your message. Please try again.',
                );
                setLastFailedText(text);
                return;
            }

            const status = caught.response?.status;
            const data = caught.response?.data;

            if (status === 422) {
                // The message was never saved — drop the
                // optimistic bubble and show the error inline.
                setMessages((prev) =>
                    prev.filter((message) => message.id !== tempId),
                );
                setValidationError(
                    data?.errors?.message?.[0] ??
                        data?.message ??
                        'That message could not be sent.',
                );
            } else if (status === 502) {
                // The user message WAS saved server-side (the
                // response carries it), so swap the optimistic
                // bubble for the real one and offer a retry.
                const saved = data?.user_message;
                setMessages((prev) => [
                    ...prev.filter((message) => message.id !== tempId),
                    ...(saved ? [{ ...saved, sources: [] }] : []),
                ]);
                setError(
                    data?.message ??
                        "Couldn't get an answer — your question was saved.",
                );
                setLastFailedText(text);
                // Day 39 — the question was saved: retry answers
                // it, never re-posts it.
                setLastFailedUserMessageId(saved?.id ?? null);
            } else if (status === 429) {
                // Day 23 — rate-limited: the message was never
                // saved, so drop the optimistic bubble and offer
                // a retry after a pause.
                setMessages((prev) =>
                    prev.filter((message) => message.id !== tempId),
                );
                setError(
                    "You're sending messages too quickly — please wait a moment and try again.",
                );
                setLastFailedText(text);
            } else {
                // Network failure or anything else: we cannot tell
                // whether the message reached the server, so the
                // optimistic bubble stays and retry may create a
                // second copy — the honest trade-off, stated here
                // and in the retry comment below.
                setMessages((prev) =>
                    prev.map((message) =>
                        message.id === tempId
                            ? { ...message, pending: false }
                            : message,
                    ),
                );
                setError(
                    'Could not reach the server. Your message may not have been saved — retry to send it again.',
                );
                setLastFailedText(text);
            }
        }
    };

    // Day 39 — safe retry. When the failed question was saved,
    // answer THAT message through the retry endpoint: the server
    // creates exactly one assistant message and no new user
    // message, so retrying can never duplicate the question.
    // When the question was never saved (422/429), re-post the
    // text as before — nothing exists to duplicate.
    const retry = () => {
        if (lastFailedText === null) {
            return;
        }
        const text = lastFailedText;
        const savedId = lastFailedUserMessageId;
        const failedTempId = lastFailedTempId;
        setLastFailedText(null);
        setLastFailedUserMessageId(null);
        setLastFailedTempId(null);
        setError(null);

        if (savedId !== null) {
            void retrySaved(savedId, text, failedTempId);
            return;
        }

        void send(text);
    };

    // Day 39 — answer an already-saved question (see retry).
    // On success the optimistic bubble (if still showing) is
    // swapped for the saved copy and the answer is appended; a
    // partial answer bubble from a failed stream is left alone.
    // On a retryable failure (502/429/network) the retry state
    // is restored so the button stays available; on 422 the
    // question already has an answer and there is nothing left
    // to retry. While waiting, the Thinking… bubble shows.
    const retrySaved = async (
        messageId: number,
        text: string,
        failedTempId: number | null,
    ) => {
        setError(null);
        setLoading(true);

        try {
            const response = await window.axios.post<AskResponse>(
                route('conversations.messages.retry', {
                    conversation: conversation.id,
                    message: messageId,
                }),
                {},
            );
            const {
                conversation: updated,
                user_message,
                assistant_message,
                sources,
            } = response.data;
            // Day 40 — a retried answer can also be the one that
            // sets the auto-title; show it now.
            if (updated.title !== null) {
                setTitle(updated.title);
            }
            setMessages((prev) => [
                ...prev.filter(
                    (message) =>
                        message.id !== failedTempId &&
                        message.id !== user_message.id,
                ),
                user_message,
                { ...assistant_message, sources },
            ]);
        } catch (caught) {
            if (!isAxiosError<AskErrorResponse>(caught)) {
                setError(
                    'Something went wrong while sending your message. Please try again.',
                );
                setLastFailedText(text);
                setLastFailedUserMessageId(messageId);
                return;
            }

            const status = caught.response?.status;
            const data = caught.response?.data;

            if (status === 422) {
                // Already answered (or not a question): nothing
                // left to retry — say so plainly, no button.
                setError(
                    data?.message ?? 'This question already has an answer.',
                );
            } else if (status === 429) {
                setError(
                    "You're sending messages too quickly — please wait a moment and try again.",
                );
                setLastFailedText(text);
                setLastFailedUserMessageId(messageId);
            } else if (status === 502) {
                setError(
                    data?.message ??
                        "Couldn't get an answer — your question was saved.",
                );
                setLastFailedText(text);
                setLastFailedUserMessageId(messageId);
            } else if (status === 403) {
                setError('You do not have access to this conversation.');
            } else {
                setError(
                    'Could not reach the server. Your question is saved — retry to try again.',
                );
                setLastFailedText(text);
                setLastFailedUserMessageId(messageId);
            }
        } finally {
            setLoading(false);
        }
    };

    const canSend =
        !loading && input.trim() !== '' && input.length <= MAX_MESSAGE_LENGTH;

    // A streaming bubble replaces the 'Thinking…' bubble — the
    // answer is already arriving, so there is nothing to wait
    // for anymore.
    const isStreaming = messages.some((message) => message.streaming);

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title={title}
                    actions={
                        <Link
                            href={route('conversations')}
                            className="shrink-0 text-sm text-indigo-600 hover:text-indigo-800"
                        >
                            All conversations
                        </Link>
                    }
                />
            }
        >
            <Head title={title} />

            <div className="py-6">
                <div className="mx-auto max-w-3xl sm:px-6 lg:px-8">
                    {messages.length === 0 && !loading ? (
                        <div className="rounded-lg bg-white p-6 text-center shadow-sm">
                            <p className="text-sm text-gray-600">
                                No messages yet. Ask the AI anything about{' '}
                                {conversation.organization}
                                &rsquo;s documents — answers are grounded in
                                what it finds, with sources.
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-4">
                            {/* Day 40 — only the latest 100
                                messages are rendered; say so
                                when older ones exist. */}
                            {conversation.messages_truncated && (
                                <p className="rounded-md border border-gray-200 bg-white px-4 py-3 text-sm text-gray-600 shadow-sm">
                                    Showing the latest 100 messages — older
                                    messages are hidden.
                                </p>
                            )}
                            {messages.map((message) => (
                                <div
                                    key={message.id}
                                    className={`flex ${message.role === 'user' ? 'justify-end' : 'justify-start'}`}
                                >
                                    <div
                                        className={`max-w-[85%] rounded-lg px-4 py-3 shadow-sm sm:max-w-[75%] ${
                                            message.role === 'user'
                                                ? 'bg-indigo-600 text-white'
                                                : 'bg-white text-gray-900'
                                        } ${message.pending ? 'opacity-70' : ''}`}
                                    >
                                        <p className="whitespace-pre-wrap break-words text-sm">
                                            {message.content}
                                            {message.streaming && (
                                                <span className="ml-1 inline-block h-4 w-2 animate-pulse bg-gray-400 align-text-bottom" />
                                            )}
                                        </p>
                                        {message.role === 'assistant' && (
                                            <SourcesList
                                                sources={message.sources ?? []}
                                            />
                                        )}
                                        <p
                                            className={`mt-2 text-xs ${message.role === 'user' ? 'text-indigo-100' : 'text-gray-500'}`}
                                        >
                                            {message.streaming
                                                ? 'Responding…'
                                                : message.pending
                                                  ? 'Sending…'
                                                  : formatDateTime(
                                                        message.created_at,
                                                    )}
                                        </p>
                                    </div>
                                </div>
                            ))}

                            {loading && !isStreaming && (
                                <div
                                    role="status"
                                    className="flex justify-start"
                                >
                                    <div className="rounded-lg bg-white px-4 py-3 text-sm text-gray-600 shadow-sm">
                                        Thinking
                                        <span className="ml-1 inline-flex gap-1">
                                            <span className="inline-block h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400" />
                                            <span
                                                className="inline-block h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400"
                                                style={{
                                                    animationDelay: '150ms',
                                                }}
                                            />
                                            <span
                                                className="inline-block h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400"
                                                style={{
                                                    animationDelay: '300ms',
                                                }}
                                            />
                                        </span>
                                    </div>
                                </div>
                            )}
                            <div ref={endRef} />
                        </div>
                    )}

                    {error !== null && (
                        <div
                            role="alert"
                            className="mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
                        >
                            <p>{error}</p>
                            {lastFailedText !== null && (
                                <button
                                    type="button"
                                    onClick={retry}
                                    disabled={loading}
                                    className="mt-2 rounded-md bg-red-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-red-700 disabled:opacity-50"
                                >
                                    Retry
                                </button>
                            )}
                        </div>
                    )}

                    <div className="sticky bottom-0 mt-6 bg-gray-100 pb-2 pt-2">
                        <div className="rounded-lg bg-white p-3 shadow-sm">
                            <label htmlFor="chat-message" className="sr-only">
                                Message
                            </label>
                            <textarea
                                id="chat-message"
                                rows={3}
                                value={input}
                                onChange={(event) =>
                                    setInput(event.target.value)
                                }
                                onKeyDown={(event) => {
                                    if (
                                        event.key === 'Enter' &&
                                        !event.shiftKey
                                    ) {
                                        event.preventDefault();
                                        void send(input);
                                    }
                                }}
                                disabled={loading}
                                maxLength={MAX_MESSAGE_LENGTH + 500}
                                placeholder="Ask about your documents… (Enter to send, Shift+Enter for a new line)"
                                className="w-full resize-none rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:opacity-50"
                            />
                            <div className="mt-2 flex items-center justify-between gap-3">
                                <span
                                    className={`text-xs ${input.length > MAX_MESSAGE_LENGTH ? 'font-medium text-red-600' : 'text-gray-500'}`}
                                >
                                    {input.length}/{MAX_MESSAGE_LENGTH}
                                </span>
                                <button
                                    type="button"
                                    onClick={() => void send(input)}
                                    disabled={!canSend}
                                    className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700 disabled:opacity-50"
                                >
                                    {loading ? 'Sending…' : 'Send'}
                                </button>
                            </div>
                            {validationError !== null && (
                                <p
                                    role="alert"
                                    className="mt-2 text-sm text-red-600"
                                >
                                    {validationError}
                                </p>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
