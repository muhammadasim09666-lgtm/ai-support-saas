import PageHeader from '@/Components/PageHeader';
import Placeholder from '@/Components/Placeholder';
import StatCard from '@/Components/StatCard';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    formatDateTime,
    formatNumber,
    formatUsd,
    formatUsdApprox,
} from '@/utils/format';
import { Head, Link } from '@inertiajs/react';

interface Totals {
    requests: number;
    input_tokens: number;
    output_tokens: number;
    total_tokens: number;
    estimated_cost: string;
    // Day 42 — how many rows in this aggregate the provider did
    // not report token counts for; any cost containing them is
    // approximate and renders with "~".
    estimated_requests: number;
}

interface DayUsage extends Totals {
    date: string;
}

interface ModelUsage extends Totals {
    provider: string;
    model: string;
}

interface ProviderUsage extends Totals {
    provider: string;
}

interface RequestTypeUsage extends Totals {
    request_type: string;
}

interface RecentRow {
    id: number;
    provider: string;
    model: string;
    request_type: string;
    input_tokens: number;
    output_tokens: number;
    total_tokens: number;
    estimated_cost: string;
    is_estimated: boolean;
    created_at: string;
}

const PERIODS: { value: string; label: string }[] = [
    { value: '7', label: 'Last 7 days' },
    { value: '30', label: 'Last 30 days' },
    { value: 'all', label: 'All time' },
];

export default function UsageIndex({
    organization_name,
    period,
    totals,
    estimated_rows,
    has_any_usage,
    by_day,
    by_model,
    by_provider,
    by_request_type,
    recent,
}: {
    organization_name: string;
    period: string;
    totals: Totals;
    estimated_rows: number;
    has_any_usage: boolean;
    by_day: DayUsage[];
    by_model: ModelUsage[];
    by_provider: ProviderUsage[];
    by_request_type: RequestTypeUsage[];
    recent: RecentRow[];
}) {
    const maxDayTokens = Math.max(0, ...by_day.map((day) => day.total_tokens));
    // Day 42 — one place that decides how a cost renders: exact
    // when every row in the aggregate was provider-reported,
    // approximate ("~", 2 significant figures) when any row was
    // estimated from character counts.
    const costFor = (row: Totals): string =>
        row.estimated_requests > 0
            ? formatUsdApprox(row.estimated_cost)
            : formatUsd(row.estimated_cost);

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title="Usage"
                    subtitle={organization_name || undefined}
                />
            }
        >
            <Head title="Usage" />

            <div className="py-12">
                <div className="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                    <div
                        className="flex flex-wrap gap-2"
                        role="group"
                        aria-label="Usage period"
                    >
                        {PERIODS.map((option) => (
                            <Link
                                key={option.value}
                                href={route('usage', { period: option.value })}
                                preserveScroll
                                className={`rounded-full px-4 py-2 text-sm font-medium ${
                                    period === option.value
                                        ? 'bg-indigo-600 text-white'
                                        : 'bg-white text-gray-700 shadow-sm hover:bg-gray-50'
                                }`}
                            >
                                {option.label}
                            </Link>
                        ))}
                    </div>

                    {totals.requests === 0 && !has_any_usage ? (
                        <Placeholder
                            title="No AI usage yet"
                            description="Total requests, tokens, and estimated AI cost will be tracked here, broken down by day and by model, once this organization makes its first AI request."
                            dayLabel="No usage recorded in this period"
                        />
                    ) : totals.requests === 0 ? (
                        <Placeholder
                            title="No usage in this period"
                            description="This organization has AI usage outside the selected period — try Last 30 days or All time."
                            dayLabel="No usage recorded in this period"
                        />
                    ) : (
                        <>
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                                <StatCard
                                    label="Total requests"
                                    value={formatNumber(totals.requests)}
                                    hint="AI requests in the selected period"
                                />
                                <StatCard
                                    label="Total tokens"
                                    value={formatNumber(totals.total_tokens)}
                                    hint={`${formatNumber(totals.input_tokens)} in · ${formatNumber(totals.output_tokens)} out`}
                                />
                                <StatCard
                                    label="Estimated cost"
                                    value={costFor(totals)}
                                    hint={
                                        estimated_rows > 0
                                            ? `Includes ${formatNumber(estimated_rows)} estimated ${estimated_rows === 1 ? 'row' : 'rows'} — cost is approximate`
                                            : 'Priced from per-model rates (snapshot Dec 3, 2026)'
                                    }
                                />
                            </div>

                            {estimated_rows > 0 && (
                                <p className="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
                                    Includes {formatNumber(estimated_rows)}{' '}
                                    estimated{' '}
                                    {estimated_rows === 1 ? 'row' : 'rows'} —
                                    the provider did not report token counts for{' '}
                                    {estimated_rows === 1 ? 'it' : 'them'}, so
                                    tokens were estimated from character counts
                                    and the cost is approximate.
                                </p>
                            )}

                            <div
                                id="by-day"
                                className="overflow-hidden bg-white shadow-sm sm:rounded-lg"
                            >
                                <div className="border-b border-gray-200 px-6 py-4">
                                    <h3 className="text-lg font-medium text-gray-900">
                                        Usage by day
                                    </h3>
                                </div>
                                <ul className="divide-y divide-gray-100 px-6 py-2">
                                    {by_day.map((day) => (
                                        <li
                                            key={day.date}
                                            className="flex flex-wrap items-center gap-x-4 gap-y-2 py-2 text-sm"
                                        >
                                            <span className="w-24 shrink-0 font-medium text-gray-700">
                                                {day.date}
                                            </span>
                                            <div className="h-3 min-w-24 flex-1 overflow-hidden rounded-full bg-gray-100">
                                                <div
                                                    className="h-full rounded-full bg-indigo-500"
                                                    style={{
                                                        width:
                                                            maxDayTokens > 0
                                                                ? `${(day.total_tokens / maxDayTokens) * 100}%`
                                                                : '0%',
                                                    }}
                                                />
                                            </div>
                                            <span className="w-20 shrink-0 text-right text-gray-600">
                                                {formatNumber(day.requests)} req
                                            </span>
                                            <span className="w-24 shrink-0 text-right text-gray-600">
                                                {formatNumber(day.total_tokens)}{' '}
                                                tok
                                            </span>
                                            <span className="w-20 shrink-0 text-right text-gray-900">
                                                {costFor(day)}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </div>

                            <div
                                id="by-model"
                                className="overflow-hidden bg-white shadow-sm sm:rounded-lg"
                            >
                                <div className="border-b border-gray-200 px-6 py-4">
                                    <h3 className="text-lg font-medium text-gray-900">
                                        Usage by model
                                    </h3>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="min-w-full divide-y divide-gray-200 text-sm">
                                        <thead className="bg-gray-50">
                                            <tr>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Provider
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Model
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Requests
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Tokens
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Est. cost
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-200">
                                            {by_model.map((row) => (
                                                <tr
                                                    key={`${row.provider}/${row.model}`}
                                                    className="hover:bg-gray-50"
                                                >
                                                    <td className="px-6 py-3 text-gray-900">
                                                        {row.provider}
                                                    </td>
                                                    <td className="px-6 py-3 text-gray-900">
                                                        {row.model}
                                                    </td>
                                                    <td className="px-6 py-3 text-right text-gray-600">
                                                        {formatNumber(
                                                            row.requests,
                                                        )}
                                                    </td>
                                                    <td className="px-6 py-3 text-right text-gray-600">
                                                        {formatNumber(
                                                            row.total_tokens,
                                                        )}
                                                    </td>
                                                    <td className="px-6 py-3 text-right text-gray-900">
                                                        {costFor(row)}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                                    <div className="border-b border-gray-200 px-6 py-4">
                                        <h3 className="text-lg font-medium text-gray-900">
                                            By provider
                                        </h3>
                                    </div>
                                    <ul className="divide-y divide-gray-100 px-6 py-2 text-sm">
                                        {by_provider.map((row) => (
                                            <li
                                                key={row.provider}
                                                className="flex items-center justify-between gap-4 py-2"
                                            >
                                                <span className="font-medium text-gray-700">
                                                    {row.provider}
                                                </span>
                                                <span className="text-gray-600">
                                                    {formatNumber(row.requests)}{' '}
                                                    req ·{' '}
                                                    {formatNumber(
                                                        row.total_tokens,
                                                    )}{' '}
                                                    tok · {costFor(row)}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                                <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                                    <div className="border-b border-gray-200 px-6 py-4">
                                        <h3 className="text-lg font-medium text-gray-900">
                                            By request type
                                        </h3>
                                    </div>
                                    <ul className="divide-y divide-gray-100 px-6 py-2 text-sm">
                                        {by_request_type.map((row) => (
                                            <li
                                                key={row.request_type}
                                                className="flex items-center justify-between gap-4 py-2"
                                            >
                                                <span className="font-medium text-gray-700">
                                                    {row.request_type}
                                                </span>
                                                <span className="text-gray-600">
                                                    {formatNumber(row.requests)}{' '}
                                                    req ·{' '}
                                                    {formatNumber(
                                                        row.total_tokens,
                                                    )}{' '}
                                                    tok · {costFor(row)}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </div>

                            <div
                                id="recent"
                                className="overflow-hidden bg-white shadow-sm sm:rounded-lg"
                            >
                                <div className="border-b border-gray-200 px-6 py-4">
                                    <h3 className="text-lg font-medium text-gray-900">
                                        Recent requests
                                    </h3>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="min-w-full divide-y divide-gray-200 text-sm">
                                        <thead className="bg-gray-50">
                                            <tr>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Provider
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Model
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Type
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    In
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Out
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Total
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Cost
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    Tokens
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    When
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-200">
                                            {recent.map((row) => (
                                                <tr
                                                    key={row.id}
                                                    className="hover:bg-gray-50"
                                                >
                                                    <td className="px-6 py-3 text-gray-900">
                                                        {row.provider}
                                                    </td>
                                                    <td className="px-6 py-3 text-gray-900">
                                                        {row.model}
                                                    </td>
                                                    <td className="px-6 py-3 text-gray-600">
                                                        {row.request_type}
                                                    </td>
                                                    <td className="px-6 py-3 text-right text-gray-600">
                                                        {formatNumber(
                                                            row.input_tokens,
                                                        )}
                                                    </td>
                                                    <td className="px-6 py-3 text-right text-gray-600">
                                                        {formatNumber(
                                                            row.output_tokens,
                                                        )}
                                                    </td>
                                                    <td className="px-6 py-3 text-right text-gray-600">
                                                        {formatNumber(
                                                            row.total_tokens,
                                                        )}
                                                    </td>
                                                    <td className="px-6 py-3 text-right text-gray-900">
                                                        {row.is_estimated
                                                            ? formatUsdApprox(
                                                                  row.estimated_cost,
                                                              )
                                                            : formatUsd(
                                                                  row.estimated_cost,
                                                              )}
                                                    </td>
                                                    <td className="px-6 py-3">
                                                        <span
                                                            className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ${
                                                                row.is_estimated
                                                                    ? 'bg-amber-100 text-amber-800'
                                                                    : 'bg-green-100 text-green-800'
                                                            }`}
                                                        >
                                                            {row.is_estimated
                                                                ? 'Estimated'
                                                                : 'Reported'}
                                                        </span>
                                                    </td>
                                                    <td className="whitespace-nowrap px-6 py-3 text-gray-600">
                                                        {formatDateTime(
                                                            row.created_at,
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <p className="text-xs text-gray-500">
                                Costs are priced from per-model rates (snapshot
                                Dec 3, 2026). Amounts marked ~ are approximate:
                                they include requests where the provider did not
                                report token counts.
                            </p>
                        </>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
