import { Link } from '@inertiajs/react';

// Day 26 — dayLabel is now optional (stale "coming in Day X" pills
// are gone; only honest status pills remain) and an empty state can
// offer its one next action as a button link. Day 39 — a secondary
// text link for a second honest destination (Settings points at
// both Profile and Organizations).
export default function Placeholder({
    title,
    description,
    dayLabel,
    action,
    secondaryAction,
}: {
    title: string;
    description: string;
    dayLabel?: string;
    action?: { href: string; label: string };
    secondaryAction?: { href: string; label: string };
}) {
    return (
        <div className="py-12">
            <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <div className="p-6 text-gray-900">
                        <h3 className="text-lg font-medium text-gray-900">
                            {title}
                        </h3>
                        <p className="mt-2 text-sm text-gray-600">
                            {description}
                        </p>
                        {dayLabel ? (
                            <p className="mt-4 inline-flex items-center rounded-full bg-indigo-50 px-3 py-1 text-xs font-medium text-indigo-700">
                                {dayLabel}
                            </p>
                        ) : null}
                        {action ? (
                            <div className="mt-4 flex flex-wrap items-center gap-4">
                                <Link
                                    href={action.href}
                                    className="inline-block rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-500"
                                >
                                    {action.label}
                                </Link>
                                {secondaryAction ? (
                                    <Link
                                        href={secondaryAction.href}
                                        className="text-sm font-medium text-indigo-600 hover:text-indigo-500"
                                    >
                                        {secondaryAction.label}
                                    </Link>
                                ) : null}
                            </div>
                        ) : null}
                    </div>
                </div>
            </div>
        </div>
    );
}
