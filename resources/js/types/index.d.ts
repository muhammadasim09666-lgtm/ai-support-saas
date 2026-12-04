export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at?: string;
}

// Day 7: the user's current organization, shared on every Inertia page.
export interface Organization {
    id: number;
    name: string;
    slug: string;
    role: string | null;
    // Day 50 — true when the current organization is the
    // synthetic demo org; the layout shows a "Demo data" banner.
    is_demo: boolean;
}

// Day 19: chat types shared by the Conversations pages.
export interface ChatSource {
    document_id: number;
    document_title: string;
    chunk_index: number;
    chunk_id: number;
    score: number;
    // Day 35 — page (PDF) / section (Markdown heading) when the
    // chunk has them. Optional: sources persisted before Day 35
    // carry neither key, so the UI must treat them as absent.
    page?: number | null;
    section?: string | null;
}

export interface ConversationMessage {
    id: number;
    role: 'user' | 'assistant' | 'system';
    content: string;
    created_at: string;
    // Present on show props (persisted in message metadata);
    // absent from the ask endpoint's message objects, where the
    // sources ride at the top level instead.
    sources?: ChatSource[];
    // Client-only: an optimistic bubble not yet confirmed by the
    // server. Never sent by the backend.
    pending?: boolean;
    // Client-only: a bubble whose content is still arriving from
    // the stream endpoint (Day 20). Never sent by the backend.
    streaming?: boolean;
}

export interface ConversationListItem {
    id: number;
    title: string | null;
    messages_count: number;
    created_at: string;
    updated_at: string;
}

export interface PaginatedConversations {
    data: ConversationListItem[];
    links: { url: string | null; label: string; active: boolean }[];
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
    };
    organization?: Organization | null;
    // Day 9: one-time flash message shared by HandleInertiaRequests.
    flash?: {
        success?: string | null;
    };
};
