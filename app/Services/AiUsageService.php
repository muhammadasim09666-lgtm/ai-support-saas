<?php

namespace App\Services;

use App\Models\AiUsage;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\TokenUsage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Day 21 — the single place that writes AiUsage rows.
 *
 * Before this day, ConversationsController estimated token
 * counts inline (chars/4, cost 0.00) — the estimation math now
 * lives here, and every caller passes the provider's reported
 * usage when it has one.
 *
 * Reported vs estimated (the core rule):
 * - When $reported is a TokenUsage, its exact counts are stored
 *   and the row is priced from config ai.pricing
 *   (is_estimated false). Nothing is invented: a provider that
 *   reports nothing yields $reported null.
 * - When $reported is null, tokens are estimated at ~4 chars
 *   per token from the $inputChars / $outputChars passed in,
 *   and the row is flagged is_estimated true. Cost is still
 *   priced from the same table — the mock's $0.00 prices keep
 *   estimated mock rows at $0.00, while an estimated row for a
 *   priced model is priced on its estimated tokens (the flag
 *   says the counts are approximate).
 *
 * Request types: 'chat' (an ask, streaming or not),
 * 'embedding' (one processed document's chunks),
 * 'structured' (a generateStructured call). Other strings are
 * accepted and stored as-is, but Day 22's dashboard only
 * breaks out the known three.
 *
 * No request is recorded for a failed AI call — callers only
 * call record() after a successful answer / a document that
 * reached `ready`.
 */
class AiUsageService
{
    /** Request types the dashboard knows how to break out. */
    public const REQUEST_TYPES = ['chat', 'embedding', 'structured'];

    /** Characters per estimated token (the Day 18 rule). */
    public const CHARS_PER_TOKEN = 4;

    /** Models already warned about once, so the log is not spammed. */
    protected static array $warnedModels = [];

    /**
     * Record one usage row.
     *
     * @param  int  $inputChars  Characters that went into the request (question + context for chat, chunk text for embeddings). Only used when $reported is null.
     * @param  int  $outputChars  Characters the answer produced. Only used when $reported is null.
     */
    public function record(
        Organization $organization,
        ?User $user,
        string $provider,
        string $model,
        string $requestType,
        ?TokenUsage $reported,
        int $inputChars = 0,
        int $outputChars = 0,
    ): AiUsage {
        if ($inputChars < 0 || $outputChars < 0) {
            throw new InvalidArgumentException('Character counts cannot be negative.');
        }

        if ($reported !== null) {
            $inputTokens = $reported->inputTokens;
            $outputTokens = $reported->outputTokens;
            $isEstimated = false;
        } else {
            $inputTokens = $this->estimateTokens($inputChars);
            $outputTokens = $this->estimateTokens($outputChars);
            $isEstimated = true;
        }

        return AiUsage::create([
            'organization_id' => $organization->id,
            'user_id' => $user?->id,
            'provider' => $provider,
            'model' => $model,
            'request_type' => $requestType,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'total_tokens' => $inputTokens + $outputTokens,
            'estimated_cost' => $this->costFor($model, $inputTokens, $outputTokens),
            'is_estimated' => $isEstimated,
        ]);
    }

    /** Estimate tokens from character counts: ceil(chars / 4). */
    public function estimateTokens(int $chars): int
    {
        if ($chars < 0) {
            throw new InvalidArgumentException('Character counts cannot be negative.');
        }

        return (int) ceil($chars / self::CHARS_PER_TOKEN);
    }

    /**
     * Price token counts in USD from config ai.pricing (per
     * 1,000,000 tokens), rounded to 6 decimals to fit the
     * decimal(10,6) column. A model with no price entry costs
     * $0.00 and logs a warning once per model per process, so a
     * misconfigured price is visible instead of silently free.
     */
    public function costFor(string $model, int $inputTokens, int $outputTokens): float
    {
        if ($inputTokens < 0 || $outputTokens < 0) {
            throw new InvalidArgumentException('Token counts cannot be negative.');
        }

        $price = config("ai.pricing.{$model}");

        if (! is_array($price)) {
            $this->warnUnknownModel($model);

            return 0.0;
        }

        $inputPrice = (float) ($price['input'] ?? 0);
        $outputPrice = (float) ($price['output'] ?? 0);

        return round(
            $inputTokens / 1_000_000 * $inputPrice
                + $outputTokens / 1_000_000 * $outputPrice,
            6,
        );
    }

    /**
     * Totals for one organization, optionally since $since.
     * estimated_cost is a float (sums of decimal(10,6)).
     * estimated_requests counts the rows the provider did not
     * report token counts for (is_estimated) — the UI marks
     * any aggregate containing them as approximate (Day 42:
     * no false precision for estimated cost).
     *
     * @return array{requests: int, input_tokens: int, output_tokens: int, total_tokens: int, estimated_cost: float, estimated_requests: int}
     */
    public function totalsForOrganization(Organization $organization, ?Carbon $since = null): array
    {
        $row = $this->scopedQuery($organization, $since)
            ->selectRaw('COUNT(*) as requests')
            ->selectRaw('COALESCE(SUM(input_tokens), 0) as input_tokens')
            ->selectRaw('COALESCE(SUM(output_tokens), 0) as output_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost), 0) as estimated_cost')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_estimated THEN 1 ELSE 0 END), 0) as estimated_requests')
            ->first();

        return [
            'requests' => (int) $row->requests,
            'input_tokens' => (int) $row->input_tokens,
            'output_tokens' => (int) $row->output_tokens,
            'total_tokens' => (int) $row->total_tokens,
            'estimated_cost' => (float) $row->estimated_cost,
            'estimated_requests' => (int) $row->estimated_requests,
        ];
    }

    /**
     * Per-provider breakdown for one organization, most requests
     * first. Each entry carries the provider name plus the same
     * aggregates as totalsForOrganization().
     *
     * @return list<array{provider: string, requests: int, input_tokens: int, output_tokens: int, total_tokens: int, estimated_cost: float, estimated_requests: int}>
     */
    public function byProvider(Organization $organization, ?Carbon $since = null): array
    {
        return $this->groupedTotals($organization, $since, 'provider');
    }

    /**
     * Per-request-type breakdown for one organization, most
     * requests first. Each entry carries the request type plus
     * the same aggregates as totalsForOrganization().
     *
     * @return list<array{request_type: string, requests: int, input_tokens: int, output_tokens: int, total_tokens: int, estimated_cost: float, estimated_requests: int}>
     */
    public function byRequestType(Organization $organization, ?Carbon $since = null): array
    {
        return $this->groupedTotals($organization, $since, 'request_type');
    }

    /**
     * Per-provider-and-model breakdown for one organization, most
     * requests first. Grouping by model alone would merge the same
     * model name across providers, so the group is (provider, model).
     *
     * @return list<array{provider: string, model: string, requests: int, input_tokens: int, output_tokens: int, total_tokens: int, estimated_cost: float, estimated_requests: int}>
     */
    public function byModel(Organization $organization, ?Carbon $since = null): array
    {
        return $this->scopedQuery($organization, $since)
            ->selectRaw('provider')
            ->selectRaw('model')
            ->selectRaw('COUNT(*) as requests')
            ->selectRaw('COALESCE(SUM(input_tokens), 0) as input_tokens')
            ->selectRaw('COALESCE(SUM(output_tokens), 0) as output_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost), 0) as estimated_cost')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_estimated THEN 1 ELSE 0 END), 0) as estimated_requests')
            ->groupBy('provider', 'model')
            ->orderByDesc('requests')
            ->orderBy('provider')
            ->orderBy('model')
            ->get()
            ->map(fn ($row) => [
                'provider' => $row->provider,
                'model' => $row->model,
                'requests' => (int) $row->requests,
                'input_tokens' => (int) $row->input_tokens,
                'output_tokens' => (int) $row->output_tokens,
                'total_tokens' => (int) $row->total_tokens,
                'estimated_cost' => (float) $row->estimated_cost,
                'estimated_requests' => (int) $row->estimated_requests,
            ])
            ->all();
    }

    /**
     * Per-day usage between $start and $end (inclusive, calendar
     * days), zero-filled: every day in the range appears, even
     * days with no usage rows. Days are ascending, oldest first.
     *
     * @return list<array{date: string, requests: int, input_tokens: int, output_tokens: int, total_tokens: int, estimated_cost: float, estimated_requests: int}>
     */
    public function byDay(Organization $organization, Carbon $start, Carbon $end): array
    {
        $rows = $this->scopedQuery($organization, null)
            ->where('created_at', '>=', $start->copy()->startOfDay())
            ->where('created_at', '<=', $end->copy()->endOfDay())
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('COUNT(*) as requests')
            ->selectRaw('COALESCE(SUM(input_tokens), 0) as input_tokens')
            ->selectRaw('COALESCE(SUM(output_tokens), 0) as output_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost), 0) as estimated_cost')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_estimated THEN 1 ELSE 0 END), 0) as estimated_requests')
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $days = [];

        foreach (Carbon::parse($start->toDateString())->daysUntil($end->toDateString()) as $date) {
            $key = $date->toDateString();
            $row = $rows->get($key);

            $days[] = [
                'date' => $key,
                'requests' => $row ? (int) $row->requests : 0,
                'input_tokens' => $row ? (int) $row->input_tokens : 0,
                'output_tokens' => $row ? (int) $row->output_tokens : 0,
                'total_tokens' => $row ? (int) $row->total_tokens : 0,
                'estimated_cost' => $row ? (float) $row->estimated_cost : 0.0,
                'estimated_requests' => $row ? (int) $row->estimated_requests : 0,
            ];
        }

        return $days;
    }

    /**
     * The latest usage rows for one organization, newest first.
     * estimated_cost is a 6-decimal string so the UI prints it
     * exactly (no JS float rounding on small amounts).
     *
     * Day 25 — $since scopes the list to the selected period, like
     * every other section of the usage dashboard. Before this fix
     * recent() ignored the period entirely, so a row older than the
     * selected window still appeared in the "recent requests" list.
     *
     * @return list<array{id: int, provider: string, model: string, request_type: string, input_tokens: int, output_tokens: int, total_tokens: int, estimated_cost: string, is_estimated: bool, created_at: string}>
     */
    public function recent(Organization $organization, ?Carbon $since = null, int $limit = 15): array
    {
        return $this->scopedQuery($organization, $since)
            ->latest()
            ->take($limit)
            ->get()
            ->map(fn (AiUsage $row) => [
                'id' => $row->id,
                'provider' => $row->provider,
                'model' => $row->model,
                'request_type' => $row->request_type,
                'input_tokens' => (int) $row->input_tokens,
                'output_tokens' => (int) $row->output_tokens,
                'total_tokens' => (int) $row->total_tokens,
                'estimated_cost' => (string) $row->estimated_cost,
                'is_estimated' => (bool) $row->is_estimated,
                'created_at' => $row->created_at->toDateTimeString(),
            ])
            ->all();
    }

    /** How many rows in the period were estimated (provider reported nothing). */
    public function estimatedCount(Organization $organization, ?Carbon $since = null): int
    {
        return (int) $this->scopedQuery($organization, $since)
            ->where('is_estimated', true)
            ->count();
    }

    /**
     * Day 48 — whether the organization has any usage rows at
     * all. The usage page used to answer this with a second full
     * totals aggregate (same scan as the period totals, just
     * without the cutoff); an EXISTS check on the indexed
     * organization_id is the same answer for one index lookup.
     */
    public function hasAnyUsage(Organization $organization): bool
    {
        return AiUsage::query()
            ->where('organization_id', $organization->id)
            ->exists();
    }

    /** Earliest usage row date for one organization, or null when there is none. */
    public function earliestUsageDate(Organization $organization): ?Carbon
    {
        $date = AiUsage::query()
            ->where('organization_id', $organization->id)
            ->min('created_at');

        return $date ? Carbon::parse($date)->startOfDay() : null;
    }

    /** Shared grouped-totals query for byProvider/byRequestType. */
    protected function groupedTotals(Organization $organization, ?Carbon $since, string $groupColumn): array
    {
        return $this->scopedQuery($organization, $since)
            ->selectRaw("{$groupColumn}")
            ->selectRaw('COUNT(*) as requests')
            ->selectRaw('COALESCE(SUM(input_tokens), 0) as input_tokens')
            ->selectRaw('COALESCE(SUM(output_tokens), 0) as output_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost), 0) as estimated_cost')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_estimated THEN 1 ELSE 0 END), 0) as estimated_requests')
            ->groupBy($groupColumn)
            ->orderByDesc('requests')
            ->orderBy($groupColumn)
            ->get()
            ->map(fn ($row) => [
                $groupColumn => $row->{$groupColumn},
                'requests' => (int) $row->requests,
                'input_tokens' => (int) $row->input_tokens,
                'output_tokens' => (int) $row->output_tokens,
                'total_tokens' => (int) $row->total_tokens,
                'estimated_cost' => (float) $row->estimated_cost,
                'estimated_requests' => (int) $row->estimated_requests,
            ])
            ->all();
    }

    protected function scopedQuery(Organization $organization, ?Carbon $since)
    {
        $query = AiUsage::query()->where('organization_id', $organization->id);

        if ($since !== null) {
            $query->where('created_at', '>=', $since);
        }

        return $query;
    }

    protected function warnUnknownModel(string $model): void
    {
        if (in_array($model, self::$warnedModels, true)) {
            return;
        }

        self::$warnedModels[] = $model;

        Log::warning("No price configured for AI model '{$model}' (config ai.pricing) — usage is recorded at \$0.00.");
    }
}
