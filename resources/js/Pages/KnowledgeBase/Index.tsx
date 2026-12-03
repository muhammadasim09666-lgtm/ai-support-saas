import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import Placeholder from '@/Components/Placeholder';
import { Head } from '@inertiajs/react';

// Day 26 — the knowledge base IS the uploaded documents: there are
// no separate collections. The old "coming in Days 9–13" copy was
// stale (those days are done), so this now says so and points at
// Documents instead of promising a feature.
export default function KnowledgeBaseIndex() {
    return (
        <AuthenticatedLayout header={<PageHeader title="Knowledge Base" />}>
            <Head title="Knowledge Base" />

            <Placeholder
                title="Your knowledge base is your documents"
                description="The AI answers from the documents you upload — help articles, policies, FAQs. There are no separate collections to build: every ready document is part of the knowledge base the AI searches."
                action={{ href: route('documents'), label: 'Go to Documents' }}
            />
        </AuthenticatedLayout>
    );
}
