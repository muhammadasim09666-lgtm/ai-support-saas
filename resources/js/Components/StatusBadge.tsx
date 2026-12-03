const STATUS_STYLES: Record<string, string> = {
    pending: 'bg-amber-100 text-amber-800',
    processing: 'bg-blue-100 text-blue-800',
    ready: 'bg-green-100 text-green-800',
    failed: 'bg-red-100 text-red-800',
};

/** Colored pill for a document processing status (Day 9). */
export default function StatusBadge({ status }: { status: string }) {
    const style = STATUS_STYLES[status] ?? 'bg-gray-100 text-gray-800';

    return (
        <span
            className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium capitalize ${style}`}
        >
            {status}
        </span>
    );
}
