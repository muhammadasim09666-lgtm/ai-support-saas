import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import { formatBytes } from '@/utils/format';
import { Head } from '@inertiajs/react';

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
    created_at: string;
}

export default function DocumentShow({ document }: { document: DocumentDetail }) {
    return (
        <AuthenticatedLayout
            header={<PageHeader title={document.title} />}
        >
            <Head title={document.title} />

            <div className="py-12">
                <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="p-6">
                            <dl className="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
                                <div>
                                    <dt className="font-medium text-gray-500">File</dt>
                                    <dd className="mt-1 text-gray-900">{document.original_filename}</dd>
                                </div>
                                <div>
                                    <dt className="font-medium text-gray-500">Status</dt>
                                    <dd className="mt-1 capitalize text-gray-900">{document.status}</dd>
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
                                    <dt className="font-medium text-gray-500">Organization</dt>
                                    <dd className="mt-1 text-gray-900">{document.organization}</dd>
                                </div>
                                <div>
                                    <dt className="font-medium text-gray-500">Type</dt>
                                    <dd className="mt-1 text-gray-900">{document.mime_type ?? '—'}</dd>
                                </div>
                                <div>
                                    <dt className="font-medium text-gray-500">Size</dt>
                                    <dd className="mt-1 text-gray-900">
                                        {formatBytes(document.size_bytes)}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="font-medium text-gray-500">Uploaded</dt>
                                    <dd className="mt-1 text-gray-900">{document.created_at}</dd>
                                </div>
                            </dl>
                            <p className="mt-8 text-sm text-gray-600">
                                Documents are processed automatically
                                after upload — the status above updates
                                as the document moves from pending to
                                ready. If processing fails, the reason is
                                shown here.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
