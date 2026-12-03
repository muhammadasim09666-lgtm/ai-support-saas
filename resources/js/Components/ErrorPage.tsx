import { Head, Link } from '@inertiajs/react';

// Day 23 — shared shell for the friendly error pages
// (Pages/Errors/404, 403, 419, 429, 500). Deliberately NOT
// inside AuthenticatedLayout: an error page must render for
// guests too (a 404 on a bad link, a 419 after a session
// expiry), and it must never depend on the sidebar, the
// organization props, or anything else that could itself
// fail. The copy is fixed text — no exception message, no
// stack trace, no internal detail, whatever APP_DEBUG is.
interface ErrorPageProps {
    status: number;
    title: string;
    heading: string;
    message: string;
    hint?: string;
    primaryHref?: string;
    primaryLabel?: string;
}

export default function ErrorPage({
    status,
    title,
    heading,
    message,
    hint,
    primaryHref,
    primaryLabel,
}: ErrorPageProps) {
    return (
        <>
            <Head title={title} />

            <div className="flex min-h-screen flex-col items-center justify-center bg-gray-100 px-4 py-12">
                <div className="w-full max-w-lg rounded-lg bg-white p-8 text-center shadow-sm">
                    <p className="text-6xl font-bold text-indigo-600">
                        {status}
                    </p>
                    <h1 className="mt-4 text-2xl font-semibold text-gray-900">
                        {heading}
                    </h1>
                    <p className="mt-2 text-sm text-gray-600">{message}</p>
                    {hint ? (
                        <p className="mt-2 text-sm text-gray-500">{hint}</p>
                    ) : null}
                    <div className="mt-6 flex justify-center gap-3">
                        <Link
                            href={primaryHref ?? route('dashboard')}
                            className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500"
                        >
                            {primaryLabel ?? 'Back to dashboard'}
                        </Link>
                        <Link
                            href="/"
                            className="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                        >
                            Home
                        </Link>
                    </div>
                </div>
            </div>
        </>
    );
}
