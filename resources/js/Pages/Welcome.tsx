import ApplicationLogo from '@/Components/ApplicationLogo';
import { PageProps } from '@/types';
import { Head, Link } from '@inertiajs/react';

// Day 53 — landing page draft for the target customer in
// docs/positioning.md: small private training institutes and
// coaching academies. Headline, problem, and benefits speak to
// the institute owner in their words; every claim is tied to a
// built feature, and the honest limitations are stated on the
// page. No testimonials, logos, metrics, customers, or
// integrations are invented — there are none yet.
//
// Day 53 decisions (also recorded in docs/positioning.md):
// - Demo mismatch: the live demo is the Day 50 Northwind
//   Outfitters demo (a fictional outdoor-gear shop), NOT an
//   institute. The page says so plainly and presents it as a
//   generic proof, rather than quietly showing a shop demo to
//   an institute as if it were their use case. Re-skinning the
//   seeder and re-seeding the live demo is a later job.
// - Contact method: none is stated anywhere in the repo, so
//   the page carries an explicit placeholder instead of an
//   invented email or profile link.
//
// Day 53 (L-1 fix from Day 45): the footer no longer discloses
// the Laravel/PHP version on this public page.
export default function Welcome({ auth }: PageProps) {
    return (
        <>
            <Head title="AI Support SaaS — answers from your institute's own documents" />
            <div className="min-h-screen bg-gray-50 text-gray-900">
                <div className="mx-auto w-full max-w-7xl px-6">
                    <header className="flex items-center justify-between gap-4 py-6">
                        <Link href="/" className="flex items-center gap-2">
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
                            <p className="text-sm font-semibold uppercase tracking-wide text-indigo-600">
                                For small training institutes and coaching
                                academies
                            </p>
                            <h1 className="mt-4 text-4xl font-bold tracking-tight sm:text-5xl">
                                Stop retyping the same answers. Ask your
                                institute&apos;s documents instead.
                            </h1>
                            <p className="mt-6 text-lg text-gray-600">
                                Upload your fee structure, batch timetable, and
                                admission policy. Your staff ask a question, and
                                the app quotes the answer from your own
                                documents — with the source named — or says
                                honestly that it doesn&apos;t know.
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
                                        <a
                                            href="https://ai-support.srv2057507.hstgr.cloud"
                                            className="rounded-md bg-indigo-600 px-5 py-3 text-sm font-medium text-white hover:bg-indigo-500"
                                        >
                                            Try the live demo
                                        </a>
                                        <Link
                                            href={route('register')}
                                            className="rounded-md bg-white px-5 py-3 text-sm font-medium text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50"
                                        >
                                            Create your own account
                                        </Link>
                                    </>
                                )}
                            </div>
                            <p className="mt-4 text-sm text-gray-500">
                                Demo sign-in: demo@example.com / demo-password —
                                a public demo account that owns nothing but
                                fictional demo data.
                            </p>
                        </section>

                        <section
                            aria-label="The problem"
                            className="mx-auto max-w-3xl pb-16"
                        >
                            <h2 className="text-2xl font-bold tracking-tight">
                                The problem, in your words
                            </h2>
                            <p className="mt-4 text-gray-600">
                                Every admission cycle the same questions arrive
                                on WhatsApp: &ldquo;What are the fees?&rdquo;,
                                &ldquo;When does the next batch start?&rdquo;,
                                &ldquo;What documents do I need for
                                admission?&rdquo;, &ldquo;What is the refund
                                policy?&rdquo; You — or the one person who
                                handles enquiries — retype the same answers all
                                day. While you are answering WhatsApp, nobody is
                                teaching, enrolling, or running the institute.
                                When a second staff member helps, answers drift:
                                a different fee figure, an outdated batch date,
                                a refund rule quoted from memory instead of the
                                policy. The knowledge lives in your head and in
                                scattered PDFs, not in one place the whole team
                                can ask.
                            </p>
                        </section>

                        <section
                            aria-label="Three benefits"
                            className="grid gap-4 pb-16 sm:grid-cols-3"
                        >
                            <div className="rounded-lg bg-white p-6 shadow-sm">
                                <p className="text-sm font-semibold text-indigo-600">
                                    1 · Grounded answers
                                </p>
                                <h2 className="mt-2 text-lg font-medium">
                                    Answers quoted from your own documents, with
                                    sources
                                </h2>
                                <p className="mt-2 text-sm text-gray-600">
                                    Upload .txt, .md, or .pdf files — your fee
                                    sheet, timetable, and admission policy.
                                    Every answer carries citations naming the
                                    document, chunk, and page or section it came
                                    from, so staff can check the source before
                                    they copy the answer into WhatsApp.
                                </p>
                            </div>
                            <div className="rounded-lg bg-white p-6 shadow-sm">
                                <p className="text-sm font-semibold text-indigo-600">
                                    2 · Honest when it doesn&apos;t know
                                </p>
                                <h2 className="mt-2 text-lg font-medium">
                                    An honest &ldquo;I don&apos;t know&rdquo;
                                    instead of an invented fee or date
                                </h2>
                                <p className="mt-2 text-sm text-gray-600">
                                    When your documents don&apos;t contain the
                                    answer, the app says so — with no sources
                                    attached — instead of guessing a fee or a
                                    start date. A bot that invents a fee is
                                    worse than a slow human reply.
                                </p>
                            </div>
                            <div className="rounded-lg bg-white p-6 shadow-sm">
                                <p className="text-sm font-semibold text-indigo-600">
                                    3 · Visible cost
                                </p>
                                <h2 className="mt-2 text-lg font-medium">
                                    See what each question costs
                                </h2>
                                <p className="mt-2 text-sm text-gray-600">
                                    The usage page shows requests, tokens, and
                                    estimated cost per organization, broken down
                                    by day, model, and provider. Estimated
                                    figures are badged as estimates, never
                                    presented as exact.
                                </p>
                            </div>
                        </section>

                        <section aria-label="Screenshots" className="pb-16">
                            <h2 className="text-2xl font-bold tracking-tight">
                                What it looks like
                            </h2>
                            <p className="mt-4 max-w-3xl text-gray-600">
                                Real screenshots of the running app. They come
                                from the live demo, which uses a fictional
                                outdoor-gear shop (&ldquo;Northwind
                                Outfitters&rdquo;) so you can see how the app
                                answers — your institute&apos;s own fee,
                                timetable, and admission documents would appear
                                here instead.
                            </p>
                            <div className="mt-6 grid gap-6 md:grid-cols-3">
                                <figure className="overflow-hidden rounded-lg bg-white shadow-sm">
                                    <img
                                        src="/images/landing/documents.png"
                                        alt="Documents page: upload form and a list of uploaded documents with Ready status"
                                        className="w-full"
                                    />
                                    <figcaption className="p-4 text-sm text-gray-600">
                                        Upload your documents. They are
                                        processed in the background and show a
                                        visible status: pending, processing,
                                        ready, or failed.
                                    </figcaption>
                                </figure>
                                <figure className="overflow-hidden rounded-lg bg-white shadow-sm">
                                    <img
                                        src="/images/landing/conversation.png"
                                        alt="Chat: a question answered with a quoted policy and a list of named sources"
                                        className="w-full"
                                    />
                                    <figcaption className="p-4 text-sm text-gray-600">
                                        Ask a question, get a quoted answer with
                                        its sources named — here, the demo
                                        shop&apos;s backpack guide.
                                    </figcaption>
                                </figure>
                                <figure className="overflow-hidden rounded-lg bg-white shadow-sm">
                                    <img
                                        src="/images/landing/usage.png"
                                        alt="Usage page: total requests, tokens, and estimated cost, with a by-day breakdown"
                                        className="w-full"
                                    />
                                    <figcaption className="p-4 text-sm text-gray-600">
                                        See requests, tokens, and estimated cost
                                        for your organization — estimates
                                        labelled as estimates.
                                    </figcaption>
                                </figure>
                            </div>
                        </section>

                        <section
                            aria-label="Honest limitations"
                            className="mx-auto max-w-3xl pb-16"
                        >
                            <h2 className="text-2xl font-bold tracking-tight">
                                What this does not do — yet
                            </h2>
                            <ul className="mt-4 list-disc space-y-2 pl-6 text-gray-600">
                                <li>
                                    No website chat widget. Your students never
                                    touch this app; your staff do, and copy
                                    answers into WhatsApp themselves.
                                </li>
                                <li>
                                    No WhatsApp or email auto-reply. There is no
                                    integration that answers enquiries for you.
                                </li>
                                <li>
                                    Answers come only from the documents you
                                    upload. Anything needing live data — a seat
                                    count, a payment status — is out of scope.
                                </li>
                                <li>
                                    The demo answers come from a simple
                                    word-matching demonstration, not a live
                                    language model. No real AI provider has been
                                    verified against this app yet, so nothing
                                    here is proof of model quality.
                                </li>
                                <li>
                                    This is a self-initiated portfolio project.
                                    There are no customers, no testimonials, and
                                    no integrations to show — the demo is the
                                    evidence.
                                </li>
                            </ul>
                        </section>

                        <section
                            aria-label="Contact"
                            className="mx-auto max-w-3xl pb-16 text-center"
                        >
                            <h2 className="text-2xl font-bold tracking-tight">
                                Want this built for your institute?
                            </h2>
                            <p className="mt-4 text-gray-600">
                                Contact method to be set by the owner — this
                                page is a draft, and no contact address or
                                profile link has been chosen yet. Until then,
                                the live demo above is the way to see the
                                product work.
                            </p>
                        </section>
                    </main>

                    <footer className="border-t border-gray-200 py-8 text-center text-sm text-gray-500">
                        AI Support SaaS · A self-initiated portfolio project —
                        no customers, no testimonials, no invented claims.
                    </footer>
                </div>
            </div>
        </>
    );
}
