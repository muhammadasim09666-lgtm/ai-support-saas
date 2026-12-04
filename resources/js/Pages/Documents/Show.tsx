import PageHeader from '@/Components/PageHeader';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageProps } from '@/types';
import { formatBytes, formatDateTime } from '@/utils/format';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

interface DocumentDetail {
    id: number;
    title: string;
    original_filename: string;
    status: string;
    // Day 23 — why processing failed; null unless failed.
    failure_reason: string | null;
    mime_type: string | null;
    size_bytes: number | null;
    organization: string;
    // Day 41 — chunk count, same metadata as the list.
    chunks_count: number;
    created_at: string;
}

export default function DocumentShow({
    document,
}: {
    document: DocumentDetail;
}) {
    const { organization } = usePage<PageProps>().props;
    // Delete/retry are admin/owner only (DocumentPolicy); the
    // buttons are hidden for plain members, the server still
    // enforces it. Same actions as the Documents list (Day 39):
    // a failed document's detail page used to show the reason
    // with no way back.
    const canManage =
        organization?.role === 'owner' || organization?.role === 'admin';

    // Day 44 — same live refresh as the list: while this document
    // is still processing, re-fetch its props every 5 seconds so
    // the status above actually moves from pending to ready
    // (the copy below promises exactly that). Stops once settled.
    const isProcessing =
        document.status === 'pending' || document.status === 'processing';

    useEffect(() => {
        if (!isProcessing) {
            return;
        }

        const timer = window.setInterval(() => {
            // reload() keeps the scroll position by default.
            router.reload({ only: ['document'] });
        }, 5000);

        return () => window.clearInterval(timer);
    }, [isProcessing]);

    const retryDocument = () => {
        router.post(route('documents.retry', document.id));
    };

    const deleteDocument = () => {
        router.delete(route('documents.destroy', document.id), {
            onBefore: () =>
                window.confirm(
                    `Delete "${document.title}"? The file and its record are removed permanently.`,
                ),
        });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={document.title} />}>
            <Head title={document.title} />

            <div className="py-12">
                <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="p-6">
                            <dl className="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
                                <div>
                                    <dt className="font-medium text-gray-500">
                                        File
                                    </dt>
                                    <dd className="mt-1 text-gray-900">
                                        {document.original_filename}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="font-medium text-gray-500">
                                        Status
                                    </dt>
                                    <dd className="mt-1 capitalize text-gray-900">
                                        {document.status}
                                    </dd>
                                </div>
                                {document.status === 'failed' &&
                                document.failure_reason ? (
                                    <div>
                                        <dt className="font-medium text-gray-500">
                                            Why it failed
                                        </dt>
                                        <dd className="mt-1 text-red-600">
                                            {document.failure_reason}
                                        </dd>
                                    </div>
                                ) : null}
                                <div>
                                    <dt className="font-medium text-gray-500">
                                        Organization
                                    </dt>
                                    <dd className="mt-1 text-gray-900">
                                        {document.organization}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="font-medium text-gray-500">
                                        Type
                                    </dt>
                                    <dd className="mt-1 text-gray-900">
                                        {document.mime_type ?? '—'}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="font-medium text-gray-500">
                                        Size
                                    </dt>
                                    <dd className="mt-1 text-gray-900">
                                        {formatBytes(document.size_bytes)}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="font-medium text-gray-500">
                                        Chunks
                                    </dt>
                                    <dd className="mt-1 text-gray-900">
                                        {document.chunks_count}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="font-medium text-gray-500">
                                        Uploaded
                                    </dt>
                                    <dd className="mt-1 text-gray-900">
                                        {formatDateTime(document.created_at)}
                                    </dd>
                                </div>
                            </dl>
                            <p className="mt-8 text-sm text-gray-600">
                                Documents are processed automatically after
                                upload — the status above updates as the
                                document moves from pending to ready. If
                                processing fails, the reason is shown here.
                            </p>

                            {canManage && (
                                <div className="mt-6 flex gap-3">
                                    {document.status === 'failed' && (
                                        <button
                                            type="button"
                                            onClick={retryDocument}
                                            className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700"
                                        >
                                            Retry processing
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        onClick={deleteDocument}
                                        className="rounded-md bg-white px-4 py-2 text-sm font-medium text-red-600 shadow-sm ring-1 ring-inset ring-red-300 hover:bg-red-50"
                                    >
                                        Delete document
                                    </button>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
