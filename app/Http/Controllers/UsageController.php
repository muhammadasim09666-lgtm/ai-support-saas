<?php

namespace App\Http\Controllers;

use App\Services\AiUsageService;
use App\Services\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Day 22 — usage dashboard.
 *
 * Thin controller, same pattern as DashboardController: every
 * number comes from the current organization's real AiUsage rows
 * via AiUsageService — never global, never invented. Zero usage
 * renders as zero/empty.
 *
 * Period filter (?period=7|30|all, default 30): anything else
 * falls back to 30 silently. All sections respect the period,
 * including the totals.
 *
 * Costs are passed as 6-decimal strings so the UI prints them
 * exactly ($0.0045 must not lose precision in JS floats).
 */
class UsageController extends Controller
{
    /** Periods the dashboard accepts, in days ('all' = no cutoff). */
    public const PERIODS = ['7', '30', 'all'];

    public const DEFAULT_PERIOD = '30';

    public function index(Request $request, AiUsageService $usage): Response
    {
        $organization = OrganizationContext::currentOrganization(Auth::user());

        if (! $organization) {
            return $this->renderEmpty();
        }

        Gate::authorize('view', $organization);

        $period = $request->query('period', self::DEFAULT_PERIOD);

        if (! in_array($period, self::PERIODS, true)) {
            $period = self::DEFAULT_PERIOD;
        }

        $today = Carbon::today();

        if ($period === 'all') {
            $since = null;
            $rangeStart = $usage->earliestUsageDate($organization) ?? $today;
            $rangeEnd = $today;
        } else {
            $days = (int) $period;
            $since = $today->copy()->subDays($days - 1)->startOfDay();
            $rangeStart = $since->copy();
            $rangeEnd = $today;
        }

        $totals = $usage->totalsForOrganization($organization, $since);

        // Day 42 — all-time usage, so the page can tell "no usage
        // ever" from "no usage in this period": a 7-day view of an
        // org with older usage must not claim "No AI usage yet".
        // Day 48 — hasAnyUsage is an EXISTS check, not a second
        // full totals aggregate.
        $hasAnyUsage = $usage->hasAnyUsage($organization);

        return Inertia::render('Usage/Index', [
            // Day 29 fix: this used to be 'organization' (a plain name
            // string), which overrode the shared 'organization' object
            // prop from HandleInertiaRequests that AuthenticatedLayout
            // reads — so the sidebar showed no org name on /usage.
            // Renamed so the shared object survives; the page uses
            // organization_name only for its header subtitle.
            'organization_name' => $organization->name,
            'period' => $period,
            'totals' => $this->formatTotals($totals),
            'estimated_rows' => $usage->estimatedCount($organization, $since),
            'has_any_usage' => $hasAnyUsage,
            'by_day' => array_map(
                fn (array $day) => $this->formatTotals($day),
                $usage->byDay($organization, $rangeStart, $rangeEnd),
            ),
            'by_model' => array_map(
                fn (array $row) => $this->formatTotals($row),
                $usage->byModel($organization, $since),
            ),
            'by_provider' => array_map(
                fn (array $row) => $this->formatTotals($row),
                $usage->byProvider($organization, $since),
            ),
            'by_request_type' => array_map(
                fn (array $row) => $this->formatTotals($row),
                $usage->byRequestType($organization, $since),
            ),
            'recent' => $usage->recent($organization, $since),
        ]);
    }

    /** Empty dashboard for a user with no organization (defensive only — the middleware normally guarantees one). */
    protected function renderEmpty(): Response
    {
        return Inertia::render('Usage/Index', [
            'organization_name' => '',
            'period' => self::DEFAULT_PERIOD,
            'totals' => $this->formatTotals([
                'requests' => 0,
                'input_tokens' => 0,
                'output_tokens' => 0,
                'total_tokens' => 0,
                'estimated_cost' => 0.0,
                'estimated_requests' => 0,
            ]),
            'estimated_rows' => 0,
            'has_any_usage' => false,
            'by_day' => [],
            'by_model' => [],
            'by_provider' => [],
            'by_request_type' => [],
            'recent' => [],
        ]);
    }

    /** Convert a service totals row's float cost to an exact 6-decimal string; everything else passes through. */
    protected function formatTotals(array $row): array
    {
        if (array_key_exists('estimated_cost', $row)) {
            $row['estimated_cost'] = number_format((float) $row['estimated_cost'], 6, '.', '');
        }

        return $row;
    }
}
