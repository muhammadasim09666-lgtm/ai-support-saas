import DocumentUploadForm from '@/Components/DocumentUploadForm';
import PageHeader from '@/Components/PageHeader';
import Placeholder from '@/Components/Placeholder';
import StatusBadge from '@/Components/StatusBadge';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageProps } from '@/types';
import { formatBytes, formatDateTime } from '@/utils/format';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

interface DocumentRow {
    id: number;
    title: string;
    original_filename: string;
    status: string;
    // Day 23 — why processing failed; null unless failed.
    failure_reason: string | null;
    mime_type: string | null;
    size_bytes: number | null;
    // Day 41 — chunk count, part of the knowledge-base metadata.
    chunks_count: number;
    uploaded_by: string | null;
    created_at: string;
}

interface PaginatedDocuments {
    data: DocumentRow[];
    links: { url: string | null; label: string; active: boolean }[];
}

export default function DocumentsIndex({
    documents,
}: {
    documents: PaginatedDocuments;
}) {
    const { organization, flash } = usePage<PageProps>().props;
    // Day 39 — which document is mid-retry, so its Retry button
    // disables while the request is in flight (a double-click
    // would otherwise double-post; the server would reject the
    // second one, but the user would see nothing happen).
    const [retryingId, setRetryingId] = useState<number | null>(null);

    // Day 44 — the list refreshes itself while anything is still
    // processing, so a first-time user watches pending turn into
    // ready instead of staring at a stale row (or being told to
    // refresh the page by hand). Only the documents prop is
    // re-fetched, scroll and form state are kept, and the timer
    // stops as soon as nothing is left processing.
    const hasProcessing = documents.data.some(
        (document) =>
            document.status === 'pending' || document.status === 'processing',
    );

    useEffect(() => {
        if (!hasProcessing) {
            return;
        }

        const timer = window.setInterval(() => {
            // reload() keeps the scroll position by default.
            router.reload({ only: ['documents'] });
        }, 5000);

        return () => window.clearInterval(timer);
    }, [hasProcessing]);
    // Delete is admin/owner only (DocumentPolicy); the button is
    // hidden for plain members, the server still enforces it.
    const canManage =
        organization?.role === 'owner' || organization?.role === 'admin';

    const deleteDocument = (document: DocumentRow) => {
        router.delete(route('documents.destroy', document.id), {
            onBefore: () =>
                window.confirm(
                    `Delete "${document.title}"? The file and its record are removed permanently.`,
                ),
        });
    };

    // Day 34 — retry a failed document. Only renders for failed
    // rows (the server still enforces failed-only + owner/admin).
    const retryDocument = (document: DocumentRow) => {
        if (retryingId !== null) {
            return;
        }

        setRetryingId(document.id);
        router.post(route('documents.retry', document.id), undefined, {
            onFinish: () => setRetryingId(null),
        });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title="Documents" />}>
            <Head title="Documents" />

            <div className="py-12">
                <div className="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                    {flash?.success && (
                        <div
                            className="rounded-md bg-green-50 p-4 text-sm font-medium text-green-800"
                            role="status"
                        >
                            {flash.success}
                        </div>
                    )}

                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="p-6">
                            <h3 className="text-lg font-medium text-gray-900">
                                Upload a document
                            </h3>
                            <p className="mt-1 text-sm text-gray-600">
                                Add knowledge documents to this organization.
                                They start as pending and are processed into the
                                knowledge base automatically.
                            </p>

                            <DocumentUploadForm />
                        </div>
                    </div>

                    {documents.data.length === 0 ? (
                        <Placeholder
                            title="No documents yet"
                            description="Upload your first knowledge document above — a help article, policy, or FAQ — and it will appear here with its processing status."
                        />
                    ) : (
                        <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                            >
                                                Document
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                            >
                                                Status
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                            >
                                                Size
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                            >
                                                Chunks
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                            >
                                                Uploaded by
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                            >
                                                Uploaded
                                            </th>
                                            <th
                                                scope="col"
                                                className="relative px-6 py-3"
                                            >
                                                <span className="sr-only">
                                                    Actions
                                                </span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-200 bg-white">
                                        {documents.data.map((document) => (
                                            <tr
                                                key={document.id}
                                                className="hover:bg-gray-50"
                                            >
                                                <td className="px-6 py-4">
                                                    <Link
                                                        href={route(
                                                            'documents.show',
                                                            document.id,
                                                        )}
                                                        className="text-sm font-medium text-indigo-600 hover:text-indigo-500"
                                                    >
                                                        {document.title}
                                                    </Link>
                                                    <div className="text-sm text-gray-500">
                                                        {
                                                            document.original_filename
                                                        }
                                                    </div>
                                                    {document.status ===
                                                        'failed' &&
                                                    document.failure_reason ? (
                                                        <div
                                                            className="mt-1 text-sm text-red-600"
                                                            title={
                                                                document.failure_reason
                                                            }
                                                        >
                                                            {
                                                                document.failure_reason
                                                            }
                                                        </div>
                                                    ) : null}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <StatusBadge
                                                        status={document.status}
                                                    />
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-sm text-gray-500">
                                                    {formatBytes(
                                                        document.size_bytes,
                                                    )}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-sm text-gray-500">
                                                    {document.chunks_count}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-sm text-gray-500">
                                                    {document.uploaded_by ??
                                                        '—'}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-sm text-gray-500">
                                                    {formatDateTime(
                                                        document.created_at,
                                                    )}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-right text-sm">
                                                    {document.status ===
                                                        'failed' &&
                                                        canManage && (
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    retryDocument(
                                                                        document,
                                                                    )
                                                                }
                                                                disabled={
                                                                    retryingId ===
                                                                    document.id
                                                                }
                                                                className="mr-3 font-medium text-indigo-600 hover:text-indigo-500 disabled:opacity-50"
                                                            >
                                                                {retryingId ===
                                                                document.id
                                                                    ? 'Retrying…'
                                                                    : 'Retry'}
                                                            </button>
                                                        )}
                                                    {canManage && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                deleteDocument(
                                                                    document,
                                                                )
                                                            }
                                                            className="font-medium text-red-600 hover:text-red-500"
                                                        >
                                                            Delete
                                                        </button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {documents.links.length > 3 && (
                                <nav
                                    className="flex items-center justify-between border-t border-gray-200 px-6 py-3"
                                    aria-label="Pagination"
                                >
                                    <div className="flex flex-1 justify-between gap-2 sm:justify-end">
                                        {documents.links.map((link, index) => (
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
                                                    .replace(/&laquo;/g, '«')
                                                    .replace(/&raquo;/g, '»')}
                                            </Link>
                                        ))}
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
