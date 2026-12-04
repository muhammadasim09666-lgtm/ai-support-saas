import { Link } from '@inertiajs/react';

export interface OnboardingState {
    stage: 'organization' | 'upload' | 'processing' | 'ask' | 'done';
    organization_name: string | null;
    documents_count: number;
    processing_count: number;
    ready_count: number;
    failed_count: number;
    conversations_count: number;
}

/**
 * Day 38 — first-run onboarding checklist for the dashboard.
 *
 * Driven entirely by the server-computed `onboarding` prop (see
 * DashboardController): the steps reflect real state, never a
 * client guess. Renders nothing once a document is ready (stages
 * ask/done) — the user is set up by then, and the guidance must
 * disappear instead of nagging a returning user. The next action
 * (ask a question) is previewed as step 3 while documents are
 * still processing, so a new user always sees what comes next.
 */
export default function GettingStarted({
    onboarding,
}: {
    onboarding: OnboardingState;
}) {
    if (onboarding.stage === 'ask' || onboarding.stage === 'done') {
        return null;
    }

    const organizationDone = onboarding.organization_name !== null;
    const uploadDone = onboarding.documents_count > 0;
    const uploadCurrent =
        onboarding.stage === 'upload' || onboarding.stage === 'processing';

    return (
        <div className="mb-6 overflow-hidden bg-white shadow-sm sm:rounded-lg">
            <div className="p-6">
                <h3 className="text-lg font-medium text-gray-900">
                    Get started
                </h3>
                <p className="mt-1 text-sm text-gray-600">
                    Three steps to your first grounded answer — nothing here
                    needs a developer.
                </p>

                <ol className="mt-6 space-y-5">
                    <li className="flex gap-3">
                        <span
                            aria-hidden="true"
                            className={
                                organizationDone
                                    ? 'flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-green-600 text-sm font-medium text-white'
                                    : 'flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-sm font-medium text-white'
                            }
                        >
                            {organizationDone ? '✓' : '1'}
                        </span>
                        <div>
                            <p className="text-sm font-medium text-gray-900">
                                Create your organization
                            </p>
                            {organizationDone ? (
                                <p className="mt-1 text-sm text-gray-600">
                                    Done — you are working in{' '}
                                    {onboarding.organization_name}. You can add
                                    more organizations or rename this one from{' '}
                                    <Link
                                        href={route('organizations.index')}
                                        className="font-medium text-indigo-600 hover:text-indigo-500"
                                    >
                                        Organizations
                                    </Link>
                                    .
                                </p>
                            ) : (
                                <p className="mt-1 text-sm text-gray-600">
                                    Give your support workspace a name first.{' '}
                                    <Link
                                        href={route('organizations.index')}
                                        className="font-medium text-indigo-600 hover:text-indigo-500"
                                    >
                                        Create an organization
                                    </Link>
                                </p>
                            )}
                        </div>
                    </li>

                    <li
                        className="flex gap-3"
                        aria-current={uploadCurrent ? 'step' : undefined}
                    >
                        <span
                            aria-hidden="true"
                            className={
                                uploadDone
                                    ? 'flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-green-600 text-sm font-medium text-white'
                                    : 'flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-sm font-medium text-white'
                            }
                        >
                            {uploadDone ? '✓' : '2'}
                        </span>
                        <div>
                            <p className="text-sm font-medium text-gray-900">
                                Upload your first document
                            </p>
                            <p className="mt-1 text-sm text-gray-600">
                                A help article, policy, or FAQ. Accepted
                                formats: .txt or .md up to 2 MB, .pdf up to 10
                                MB. Uploads are processed in the background and
                                then become searchable — you do not have to wait
                                on this page.
                            </p>
                            {uploadDone ? (
                                <p className="mt-1 text-sm text-gray-600">
                                    {onboarding.documents_count} document
                                    {onboarding.documents_count === 1
                                        ? ''
                                        : 's'}{' '}
                                    uploaded
                                    {onboarding.processing_count > 0 &&
                                        ` — ${onboarding.processing_count} still processing; the Documents list updates itself as they finish`}
                                    {onboarding.ready_count > 0 &&
                                        `, ${onboarding.ready_count} ready`}
                                    .{' '}
                                    <Link
                                        href={route('documents')}
                                        className="font-medium text-indigo-600 hover:text-indigo-500"
                                    >
                                        View documents
                                    </Link>
                                </p>
                            ) : (
                                <p className="mt-2">
                                    <Link
                                        href={route('documents')}
                                        className="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700"
                                    >
                                        Upload your first document
                                    </Link>
                                </p>
                            )}
                            {onboarding.failed_count > 0 &&
                                onboarding.ready_count === 0 && (
                                    <p className="mt-1 text-sm text-red-700">
                                        {onboarding.failed_count} document
                                        {onboarding.failed_count === 1
                                            ? ''
                                            : 's'}{' '}
                                        failed processing — you can retry{' '}
                                        {onboarding.failed_count === 1
                                            ? 'it'
                                            : 'them'}{' '}
                                        from{' '}
                                        <Link
                                            href={route('documents')}
                                            className="font-medium text-indigo-600 hover:text-indigo-500"
                                        >
                                            Documents
                                        </Link>
                                        .
                                    </p>
                                )}
                        </div>
                    </li>

                    <li className="flex gap-3">
                        <span
                            aria-hidden="true"
                            className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gray-300 text-sm font-medium text-gray-700"
                        >
                            3
                        </span>
                        <div>
                            <p className="text-sm font-medium text-gray-900">
                                Ask your first question
                            </p>
                            <p className="mt-1 text-sm text-gray-600">
                                Once a document is ready, ask anything from
                                Conversations. Answers come only from your
                                documents, with sources cited for every answer —
                                nothing is invented.
                            </p>
                        </div>
                    </li>
                </ol>
            </div>
        </div>
    );
}
