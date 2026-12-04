import { formatDateTime } from '@/utils/format';
import { Link } from '@inertiajs/react';

export interface RecentConversation {
    id: number;
    title: string;
    created_at: string;
}

export default function RecentConversations({
    conversations,
}: {
    conversations: RecentConversation[];
}) {
    return (
        <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
            <div className="p-6">
                <div className="flex items-center justify-between">
                    <h3 className="text-lg font-medium text-gray-900">
                        Recent conversations
                    </h3>
                    <Link
                        href={route('conversations')}
                        className="text-sm font-medium text-indigo-600 hover:text-indigo-500"
                    >
                        View all &rarr;
                    </Link>
                </div>

                {conversations.length === 0 ? (
                    <div className="mt-4 rounded-md bg-gray-50 px-4 py-6 text-center">
                        <p className="text-sm font-medium text-gray-900">
                            No conversations yet
                        </p>
                        <p className="mt-1 text-sm text-gray-600">
                            AI chat conversations with your customers will
                            appear here once you start one.
                        </p>
                        <Link
                            href={route('conversations')}
                            className="mt-4 inline-block rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-500"
                        >
                            Go to Conversations
                        </Link>
                    </div>
                ) : (
                    <ul className="mt-4 divide-y divide-gray-200">
                        {conversations.map((conversation) => (
                            <li
                                key={conversation.id}
                                className="flex items-center justify-between py-3"
                            >
                                <span className="text-sm font-medium text-gray-900">
                                    {conversation.title}
                                </span>
                                <span className="text-sm text-gray-500">
                                    {formatDateTime(conversation.created_at)}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </div>
    );
}
