/**
 * Skeleton shown while Inertia is navigating between pages.
 * Pure Tailwind, no data — mirrors the dashboard's KPI grid and
 * recent-conversations panel so the layout does not jump.
 */
export default function DashboardSkeleton() {
    // Decorative loading placeholder — hide it from assistive
    // technology; the page content is announced when it arrives.
    return (
        <div className="py-12" aria-hidden="true">
            <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {[0, 1, 2, 3].map((i) => (
                        <div
                            key={i}
                            className="overflow-hidden bg-white shadow-sm sm:rounded-lg"
                        >
                            <div className="space-y-3 p-6">
                                <div className="h-4 w-24 animate-pulse rounded bg-gray-200" />
                                <div className="h-8 w-16 animate-pulse rounded bg-gray-200" />
                                <div className="h-4 w-full animate-pulse rounded bg-gray-200" />
                            </div>
                        </div>
                    ))}
                </div>

                <div className="mt-6 overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <div className="space-y-3 p-6">
                        <div className="h-5 w-48 animate-pulse rounded bg-gray-200" />
                        <div className="h-4 w-full animate-pulse rounded bg-gray-200" />
                        <div className="h-4 w-3/4 animate-pulse rounded bg-gray-200" />
                    </div>
                </div>
            </div>
        </div>
    );
}
