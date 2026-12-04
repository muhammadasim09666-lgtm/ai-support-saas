import DashboardSkeleton from '@/Components/DashboardSkeleton';
import GettingStarted, {
    type OnboardingState,
} from '@/Components/GettingStarted';
import PageHeader from '@/Components/PageHeader';
import RecentConversations, {
    type RecentConversation,
} from '@/Components/RecentConversations';
import StatCard from '@/Components/StatCard';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

interface DashboardStats {
    documents_count: number;
    conversations_count: number;
    ai_requests_count: number;
    estimated_cost: number;
}

export default function Dashboard({
    stats,
    recent_conversations,
    onboarding,
}: {
    stats: DashboardStats;
    recent_conversations: RecentConversation[];
    onboarding: OnboardingState;
}) {
    // Loading state: show the skeleton while Inertia is navigating
    // to another page (Inertia 2 router events).
    const [navigating, setNavigating] = useState(false);

    useEffect(() => {
        const stopStart = router.on('start', () => setNavigating(true));
        const stopFinish = router.on('finish', () => setNavigating(false));

        return () => {
            stopStart();
            stopFinish();
        };
    }, []);

    // Keep the layout mounted (sidebar/header stay visible) and swap
    // only the content area for the skeleton while navigating.
    const auth = usePage().props.auth;

    return (
        <AuthenticatedLayout header={<PageHeader title="Dashboard" />}>
            <Head title="Dashboard" />

            {navigating ? (
                <DashboardSkeleton />
            ) : (
                <div className="py-12">
                    <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                        <p className="mb-6 text-sm text-gray-600">
                            Welcome back, {auth.user.name}. Here is your support
                            overview.
                        </p>

                        {/* Day 38 — first-run onboarding. Renders
                        nothing once a document is ready. */}
                        <GettingStarted onboarding={onboarding} />

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <StatCard
                                label="Documents"
                                value={String(stats.documents_count)}
                                hint="Knowledge base documents uploaded so far."
                                href={route('documents')}
                                linkLabel="Manage documents"
                            />
                            <StatCard
                                label="Conversations"
                                value={String(stats.conversations_count)}
                                hint="AI chat conversations with your customers."
                                href={route('conversations')}
                                linkLabel="View conversations"
                            />
                            <StatCard
                                label="AI requests"
                                value={String(stats.ai_requests_count)}
                                hint="AI requests made against your knowledge base."
                                href={route('usage')}
                                linkLabel="View usage"
                            />
                            <StatCard
                                label="Estimated cost"
                                value={`$${stats.estimated_cost.toFixed(2)}`}
                                hint="Estimated AI spend for this organization."
                                href={route('usage')}
                                linkLabel="View usage"
                            />
                        </div>

                        <div className="mt-6">
                            <RecentConversations
                                conversations={recent_conversations}
                            />
                        </div>
                    </div>
                </div>
            )}
        </AuthenticatedLayout>
    );
}
