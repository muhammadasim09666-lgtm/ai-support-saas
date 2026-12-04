import PageHeader from '@/Components/PageHeader';
import Placeholder from '@/Components/Placeholder';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PaginatedConversations } from '@/types';
import { formatDateTime } from '@/utils/format';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

export default function ConversationsIndex({
    conversations,
}: {
    conversations: PaginatedConversations;
}) {
    const [creating, setCreating] = useState(false);
    const [createError, setCreateError] = useState<string | null>(null);

    const newConversation = async () => {
        if (creating) {
            return;
        }

        setCreating(true);
        setCreateError(null);

        try {
            // window.axios is configured in bootstrap.js; it sends
            // the XSRF-TOKEN cookie Laravel sets, so no token
            // handling is needed here.
            const response = await window.axios.post(
                route('conversations.store'),
                {},
            );
            router.visit(
                route('conversations.show', response.data.conversation.id),
            );
        } catch {
            setCreateError('Could not start a conversation. Please try again.');
            setCreating(false);
        }
    };

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title="Conversations"
                    actions={
                        <button
                            type="button"
                            onClick={() => void newConversation()}
                            disabled={creating}
                            className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700 disabled:opacity-50"
                        >
                            {creating ? 'Starting…' : 'New conversation'}
                        </button>
                    }
                />
            }
        >
            <Head title="Conversations" />

            <div className="py-12">
                <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                    <p className="mb-6 text-sm text-gray-600">
                        AI chat conversations in your current organization.
                    </p>

                    {createError !== null && (
                        <div
                            role="alert"
                            className="mb-6 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
                        >
                            {createError}
                        </div>
                    )}

                    {conversations.data.length === 0 ? (
                        <Placeholder
                            title="No conversations yet"
                            description="Start a conversation and ask the AI anything about your documents — grounded answers, with sources, will appear here."
                        />
                    ) : (
                        <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                            <ul className="divide-y divide-gray-200">
                                {conversations.data.map((conversation) => (
                                    <li key={conversation.id}>
                                        <Link
                                            href={route(
                                                'conversations.show',
                                                conversation.id,
                                            )}
                                            className="block px-6 py-4 hover:bg-gray-50"
                                        >
                                            <div className="flex items-center justify-between gap-4">
                                                <span className="truncate text-sm font-medium text-gray-900">
                                                    {conversation.title ??
                                                        'Untitled conversation'}
                                                </span>
                                                <span className="shrink-0 text-xs text-gray-500">
                                                    {
                                                        conversation.messages_count
                                                    }{' '}
                                                    {conversation.messages_count ===
                                                    1
                                                        ? 'message'
                                                        : 'messages'}
                                                </span>
                                            </div>
                                            <p className="mt-1 text-xs text-gray-500">
                                                Updated{' '}
                                                {formatDateTime(
                                                    conversation.updated_at,
                                                )}
                                            </p>
                                        </Link>
                                    </li>
                                ))}
                            </ul>

                            {conversations.links.length > 3 && (
                                <nav
                                    className="flex items-center justify-between border-t border-gray-200 px-6 py-3"
                                    aria-label="Pagination"
                                >
                                    <div className="flex flex-1 justify-between gap-2 sm:justify-end">
                                        {conversations.links.map(
                                            (link, index) => (
                                                <Link
                                                    key={index}
                                                    href={link.url ?? '#'}
                                                    preserveScroll
                                                    className={`rounded-md px-3 py-1 text-sm ${
                                                        link.active
                                                            ? 'bg-indigo-600 text-white'
                                                            : 'text-gray-700 hover:bg-gray-100'
                                                    } ${link.url === null ? 'pointer-events-none opacity-50' : ''}`}
                                                >
                                                    {/* Day 24 — the paginator label is
                                                        rendered as plain text, never raw
                                                        HTML: Laravel's labels are only
                                                        "&laquo; Previous", "Next &raquo;",
                                                        page numbers, or "...", so the
                                                        two entities are decoded here and
                                                        nothing else can reach the DOM. */}
                                                    {link.label
                                                        .replace(
                                                            /&laquo;/g,
                                                            '«',
                                                        )
                                                        .replace(
                                                            /&raquo;/g,
                                                            '»',
                                                        )}
                                                </Link>
                                            ),
                                        )}
                                    </div>
                                </nav>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
