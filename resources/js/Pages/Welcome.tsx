import ApplicationLogo from '@/Components/ApplicationLogo';
import { PageProps } from '@/types';
import { Head, Link } from '@inertiajs/react';

// Day 26 — the landing page is the product's, not Laravel's: the
// stock Breeze Welcome (Laravel docs / Laracasts / Laravel News
// cards and hotlinked laravel.com images) is replaced with a branded
// hero, three feature cards, and login/register calls to action.
// No new routes — the links go to the existing auth pages.
export default function Welcome({
    auth,
    laravelVersion,
    phpVersion,
}: PageProps<{ laravelVersion: string; phpVersion: string }>) {
    return (
        <>
            <Head title="Welcome" />
            <div className="min-h-screen bg-gray-50 text-gray-900">
                <div className="mx-auto w-full max-w-7xl px-6">
                    <header className="flex items-center justify-between gap-4 py-6">
                        <Link
                            href="/"
                            className="flex items-center gap-2"
                        >
                            <ApplicationLogo className="h-9 w-9 fill-current text-indigo-600" />
                            <span className="text-lg font-semibold tracking-tight">
                                AI Support SaaS
                            </span>
                        </Link>
                        <nav className="flex items-center gap-2">
                            {auth.user ? (
                                <Link
                                    href={route('dashboard')}
                                    className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500"
                                >
                                    Dashboard
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={route('login')}
                                        className="rounded-md px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100"
                                    >
                                        Log in
                                    </Link>
                                    <Link
                                        href={route('register')}
                                        className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500"
                                    >
                                        Get started
                                    </Link>
                                </>
                            )}
                        </nav>
                    </header>

                    <main>
                        <section className="mx-auto max-w-3xl py-16 text-center sm:py-24">
                            <h1 className="text-4xl font-bold tracking-tight sm:text-5xl">
                                Answers from your own documents.
                            </h1>
                            <p className="mt-6 text-lg text-gray-600">
                                Upload your help articles, policies, and
                                FAQs. AI Support SaaS answers your
                                customers&apos; questions using only what
                                it finds in your documents — with sources
                                cited for every answer.
                            </p>
                            <div className="mt-8 flex flex-wrap items-center justify-center gap-3">
                                {auth.user ? (
                                    <Link
                                        href={route('dashboard')}
                                        className="rounded-md bg-indigo-600 px-5 py-3 text-sm font-medium text-white hover:bg-indigo-500"
                                    >
                                        Go to your dashboard
                                    </Link>
                                ) : (
                                    <>
                                        <Link
                                            href={route('register')}
                                            className="rounded-md bg-indigo-600 px-5 py-3 text-sm font-medium text-white hover:bg-indigo-500"
                                        >
                                            Get started — it&apos;s free
                                        </Link>
                                        <Link
                                            href={route('login')}
                                            className="rounded-md bg-white px-5 py-3 text-sm font-medium text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50"
                                        >
                                            Log in
                                        </Link>
                                    </>
                                )}
                            </div>
                        </section>

                        <section
                            aria-label="How it works"
                            className="grid gap-4 pb-16 sm:grid-cols-3"
                        >
                            <div className="rounded-lg bg-white p-6 shadow-sm">
                                <p className="text-sm font-semibold text-indigo-600">
                                    1 · Upload
                                </p>
                                <h2 className="mt-2 text-lg font-medium">
                                    Upload your documents
                                </h2>
                                <p className="mt-2 text-sm text-gray-600">
                                    Drop in .txt, .md, or .pdf files. They
                                    are processed automatically into the
                                    knowledge base your AI searches.
                                </p>
                            </div>
                            <div className="rounded-lg bg-white p-6 shadow-sm">
                                <p className="text-sm font-semibold text-indigo-600">
                                    2 · Ask
                                </p>
                                <h2 className="mt-2 text-lg font-medium">
                                    Ask questions
                                </h2>
                                <p className="mt-2 text-sm text-gray-600">
                                    Chat with the AI about your documents.
                                    Answers are grounded in what it finds —
                                    never invented, never guessed.
                                </p>
                            </div>
                            <div className="rounded-lg bg-white p-6 shadow-sm">
                                <p className="text-sm font-semibold text-indigo-600">
                                    3 · Track
                                </p>
                                <h2 className="mt-2 text-lg font-medium">
                                    Track usage
                                </h2>
                                <p className="mt-2 text-sm text-gray-600">
                                    See requests, tokens, and estimated
                                    cost per organization, broken down by
                                    day and by model.
                                </p>
                            </div>
                        </section>
                    </main>

                    <footer className="border-t border-gray-200 py-8 text-center text-sm text-gray-500">
                        AI Support SaaS · Built with Laravel v
                        {laravelVersion} (PHP v{phpVersion})
                    </footer>
                </div>
            </div>
        </>
    );
}
