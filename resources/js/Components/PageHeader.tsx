import { ReactNode } from 'react';

/**
 * The one page-header pattern for the app: a large title, an optional
 * subtitle, and optional actions pinned to the right. Rendered in the
 * AuthenticatedLayout header slot (the white band above the content).
 *
 * Scale: page title text-2xl semibold, section/card titles text-lg
 * medium, body text-sm. Pages should not invent their own header.
 */
export default function PageHeader({
    title,
    subtitle,
    actions,
}: {
    title: string;
    subtitle?: string;
    actions?: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="min-w-0">
                <h2 className="truncate text-2xl font-semibold tracking-tight text-gray-900">
                    {title}
                </h2>
                {subtitle ? (
                    <p className="mt-1 text-sm text-gray-600">{subtitle}</p>
                ) : null}
            </div>
            {actions ? (
                <div className="flex shrink-0 items-center gap-3">
                    {actions}
                </div>
            ) : null}
        </div>
    );
}
