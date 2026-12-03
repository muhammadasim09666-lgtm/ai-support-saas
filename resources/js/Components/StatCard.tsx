import { Link } from '@inertiajs/react';

export default function StatCard({
    label,
    value,
    hint,
    href,
    linkLabel,
}: {
    label: string;
    value: string;
    hint: string;
    href?: string;
    linkLabel?: string;
}) {
    return (
        <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
            <div className="p-6">
                <p className="text-sm font-medium text-gray-500">{label}</p>
                <p className="mt-2 text-3xl font-semibold tracking-tight text-gray-900">
                    {value}
                </p>
                <p className="mt-2 text-sm text-gray-600">{hint}</p>
                {href && linkLabel && (
                    <Link
                        href={href}
                        className="mt-4 inline-block text-sm font-medium text-indigo-600 hover:text-indigo-500"
                    >
                        {linkLabel} &rarr;
                    </Link>
                )}
            </div>
        </div>
    );
}
