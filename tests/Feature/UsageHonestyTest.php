<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\Organization;
use App\Models\User;
use App\Services\AiUsageService;
use App\Services\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Day 42 — the usage dashboard must be honest about estimates.
 * Aggregates carry `estimated_requests` so the UI can mark any
 * cost containing estimated rows as approximate ("~", 2
 * significant figures) instead of showing 4–6 digit precision
 * from a chars/4 estimate. The page must also tell "no usage
 * in this period" from "no usage ever".
 */
class UsageHonestyTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrg(User $user, string $name): Organization
    {
        return OrganizationContext::createFor($user, $name, 'owner');
    }

    private function seedUsage(
        Organization $org,
        ?User $user,
        string $provider,
        string $model,
        string $type,
        int $inputTokens,
        int $outputTokens,
        float $cost,
        bool $estimated,
        ?Carbon $at = null,
    ): AiUsage {
        return AiUsage::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user?->id,
            'provider' => $provider,
            'model' => $model,
            'request_type' => $type,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'total_tokens' => $inputTokens + $outputTokens,
            'estimated_cost' => $cost,
            'is_estimated' => $estimated,
            'created_at' => $at ?? now(),
            'updated_at' => $at ?? now(),
        ]);
    }

    public function test_totals_count_estimated_rows(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Org');
        $this->seedUsage($org, $user, 'openai', 'gpt-4o-mini', 'chat', 100, 50, 0.000045, false);
        $this->seedUsage($org, $user, 'openai', 'gpt-4o-mini', 'chat', 200, 100, 0.00009, true);
        $this->seedUsage($org, $user, 'mock', 'mock', 'chat', 10, 5, 0.0, true);

        $totals = app(AiUsageService::class)->totalsForOrganization($org);

        $this->assertSame(3, $totals['requests']);
        $this->assertSame(2, $totals['estimated_requests']);
    }

    public function test_grouped_breakdowns_carry_estimated_requests_per_group(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Org');
        // gpt-4o-mini: 1 reported + 1 estimated; mock: 1 estimated.
        $this->seedUsage($org, $user, 'openai', 'gpt-4o-mini', 'chat', 100, 50, 0.000045, false);
        $this->seedUsage($org, $user, 'openai', 'gpt-4o-mini', 'chat', 200, 100, 0.00009, true);
        $this->seedUsage($org, $user, 'mock', 'mock', 'embedding', 10, 0, 0.0, true);

        $service = app(AiUsageService::class);

        $byModel = collect($service->byModel($org))->keyBy('model');
        $this->assertSame(1, $byModel['gpt-4o-mini']['estimated_requests']);
        $this->assertSame(1, $byModel['mock']['estimated_requests']);

        $byProvider = collect($service->byProvider($org))->keyBy('provider');
        $this->assertSame(1, $byProvider['openai']['estimated_requests']);
        $this->assertSame(1, $byProvider['mock']['estimated_requests']);

        $byType = collect($service->byRequestType($org))->keyBy('request_type');
        $this->assertSame(1, $byType['chat']['estimated_requests']);
        $this->assertSame(1, $byType['embedding']['estimated_requests']);
    }

    public function test_by_day_counts_estimated_rows_and_zero_fills(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Org');
        $this->seedUsage($org, $user, 'openai', 'gpt-4o-mini', 'chat', 100, 50, 0.000045, true, now()->subDay());
        $this->seedUsage($org, $user, 'openai', 'gpt-4o-mini', 'chat', 100, 50, 0.000045, false, now());

        $days = app(AiUsageService::class)->byDay($org, now()->subDay()->startOfDay(), now()->endOfDay());

        $this->assertCount(2, $days);
        $this->assertSame(1, $days[0]['estimated_requests']);
        $this->assertSame(0, $days[1]['estimated_requests']);
    }

    public function test_usage_page_marks_groups_with_estimated_requests(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Org');
        $this->seedUsage($org, $user, 'openai', 'gpt-4o-mini', 'chat', 100, 50, 0.000045, false);
        $this->seedUsage($org, $user, 'openai', 'gpt-4o-mini', 'chat', 200, 100, 0.00009, true);

        $this->actingAs($user)
            ->get(route('usage'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('totals.estimated_requests', 1)
                ->where('estimated_rows', 1)
                ->where('has_any_usage', true)
                ->where('by_model.0.estimated_requests', 1)
                ->where('by_provider.0.estimated_requests', 1)
                ->where('by_request_type.0.estimated_requests', 1)
                ->where('by_day.0.estimated_requests', 0)
            );
    }

    public function test_period_with_no_rows_but_older_usage_is_not_no_usage_yet(): void
    {
        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Org');
        // Usage 40 days ago: outside every period window.
        $this->seedUsage($org, $user, 'openai', 'gpt-4o-mini', 'chat', 100, 50, 0.000045, false, now()->subDays(40));

        $this->actingAs($user)
            ->get(route('usage', ['period' => '7']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('totals.requests', 0)
                ->where('has_any_usage', true)
            );
    }

    public function test_fresh_org_has_no_usage_anywhere(): void
    {
        $user = User::factory()->create();
        $this->makeOrg($user, 'Org');

        $this->actingAs($user)
            ->get(route('usage'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('totals.requests', 0)
                ->where('has_any_usage', false)
            );
    }

    public function test_pricing_snapshot_matches_the_documented_2026_12_03_table(): void
    {
        // Day 42 — the snapshot is a dated fact, not a live price
        // lookup. If a provider changes its prices, update config
        // AND docs/USAGE.md together; this test fails loudly
        // instead of letting the two drift silently.
        $this->assertSame(0.15, config('ai.pricing.gpt-4o-mini.input'));
        $this->assertSame(0.60, config('ai.pricing.gpt-4o-mini.output'));
        $this->assertSame(0.02, config('ai.pricing.text-embedding-3-small.input'));
        $this->assertSame(0.0, config('ai.pricing.text-embedding-3-small.output'));
        $this->assertSame(0.0, config('ai.pricing.mock.input'));
    }
}
