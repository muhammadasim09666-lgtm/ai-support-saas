<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Day 22 — Usage dashboard, tested at the props level: what the
 * server sends the React page (the DOM itself is not asserted
 * here). Every number comes from the org's real AiUsage rows;
 * nothing is invented, and Org B rows must never leak into
 * Org A's dashboard.
 */
class UsageDashboardTest extends TestCase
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

    /** Org A with two recent rows; Org B with one row that must never appear. */
    private function seedWorld(): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $orgA = $this->makeOrg($userA, 'Org A');
        $orgB = $this->makeOrg($userB, 'Org B');

        // Explicit times: the embedding row is newer, so it must sort
        // first in `recent` (two rows created in the same second
        // would tie on created_at and the order would be undefined).
        $chat = $this->seedUsage($orgA, $userA, 'openai', 'gpt-4o-mini', 'chat', 100, 50, 0.000045, false, now()->subMinute());
        $embedding = $this->seedUsage($orgA, $userA, 'openai', 'text-embedding-3-small', 'embedding', 200, 0, 0.000004, true, now());
        $this->seedUsage($orgB, $userB, 'openai', 'gpt-4o-mini', 'chat', 9999, 9999, 9.99, false, now());

        return compact('userA', 'userB', 'orgA', 'orgB', 'chat', 'embedding');
    }

    public function test_index_props_are_scoped_to_the_current_org(): void
    {
        ['userA' => $userA, 'orgA' => $orgA] = $this->seedWorld();

        $this->actingAs($userA)
            ->get(route('usage'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Usage/Index')
                ->where('organization_name', $orgA->name)
                // Day 29 regression: the page prop used to be named
                // 'organization' (a plain name string), which overrode
                // the shared organization object prop — so the sidebar
                // showed no org name on /usage. The shared object
                // must survive alongside the renamed page prop.
                ->where('organization.name', $orgA->name)
                ->where('organization.role', 'owner')
                ->where('period', '30')
                ->where('totals.requests', 2)
                ->where('totals.input_tokens', 300)
                ->where('totals.output_tokens', 50)
                ->where('totals.total_tokens', 350)
                ->where('totals.estimated_cost', '0.000049')
                ->where('estimated_rows', 1)
                ->has('by_model', 2)
                ->where('by_model.0.provider', 'openai')
                ->where('by_model.0.model', 'gpt-4o-mini')
                ->where('by_model.0.requests', 1)
                ->has('by_provider', 1)
                ->where('by_provider.0.provider', 'openai')
                ->where('by_provider.0.requests', 2)
                ->has('by_request_type', 2)
                ->has('recent', 2)
                ->where('recent.0.request_type', 'embedding')
                ->where('recent.0.is_estimated', true)
                ->where('recent.1.request_type', 'chat')
                ->where('recent.1.is_estimated', false)
            );
    }

    public function test_org_b_member_sees_only_org_b_usage(): void
    {
        ['userB' => $userB] = $this->seedWorld();

        $this->actingAs($userB)
            ->get(route('usage'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('totals.requests', 1)
                ->where('totals.total_tokens', 19998)
                ->where('totals.estimated_cost', '9.990000')
                ->has('recent', 1)
            );
    }

    public function test_by_day_zero_fills_days_with_no_usage(): void
    {
        ['userA' => $userA] = $this->seedWorld();

        // Rows land today (2 rows, 350 tokens); yesterday has none.
        $this->seedUsage(
            Organization::query()->where('name', 'Org A')->firstOrFail(),
            $userA,
            'mock',
            'mock',
            'chat',
            10,
            5,
            0,
            true,
            now()->subDays(2),
        );

        $this->actingAs($userA)
            ->get(route('usage'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('by_day', 30)
                // by_day is ascending: index 27 = 2 days ago, 28 = yesterday, 29 = today.
                ->where('by_day.27.requests', 1)
                ->where('by_day.27.total_tokens', 15)
                ->where('by_day.28.requests', 0)
                ->where('by_day.28.total_tokens', 0)
                ->where('by_day.28.estimated_cost', '0.000000')
                ->where('by_day.29.requests', 2)
                ->where('by_day.29.total_tokens', 350)
            );
    }

    public function test_period_filter_restricts_to_the_selected_window(): void
    {
        ['userA' => $userA, 'orgA' => $orgA] = $this->seedWorld();

        $old = $this->seedUsage($orgA, $userA, 'mock', 'mock', 'chat', 40, 0, 0, true, now()->subDays(10));

        // period=7: the 10-day-old row is out, the two recent rows stay.
        $this->actingAs($userA)
            ->get(route('usage', ['period' => '7']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('period', '7')
                ->where('totals.requests', 2)
                ->has('by_day', 7)
            );

        // period=all: the old row is in.
        $this->actingAs($userA)
            ->get(route('usage', ['period' => 'all']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('period', 'all')
                ->where('totals.requests', 3)
                ->where('totals.total_tokens', 390)
                ->has('by_day', 11)
            );

        $this->assertSame($old->id, AiUsage::find($old->id)->id);
    }

    public function test_invalid_period_falls_back_to_thirty_days(): void
    {
        ['userA' => $userA, 'orgA' => $orgA] = $this->seedWorld();

        $this->seedUsage($orgA, $userA, 'mock', 'mock', 'chat', 40, 0, 0, true, now()->subDays(40));

        $this->actingAs($userA)
            ->get(route('usage', ['period' => 'banana']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('period', '30')
                ->where('totals.requests', 2)
                ->has('by_day', 30)
            );
    }

    public function test_fresh_org_gets_zeros_and_empty_lists(): void
    {
        $user = User::factory()->create();
        $this->makeOrg($user, 'Fresh Org');

        $this->actingAs($user)
            ->get(route('usage'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Usage/Index')
                ->where('totals.requests', 0)
                ->where('totals.total_tokens', 0)
                ->where('totals.estimated_cost', '0.000000')
                ->where('estimated_rows', 0)
                ->has('by_day', 30)
                ->where('by_day.0.requests', 0)
                ->has('by_model', 0)
                ->has('by_provider', 0)
                ->has('by_request_type', 0)
                ->has('recent', 0)
            );
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('usage'))->assertRedirect(route('login'));
    }

    /**
     * Day 25 — period=all on an org with no usage at all: the
     * earliest-usage fallback is today, so the by-day series is a
     * single zero-filled day instead of an empty list or a crash.
     */
    public function test_period_all_on_a_fresh_org_has_one_zero_filled_day(): void
    {
        $user = User::factory()->create();
        $this->makeOrg($user, 'Fresh Org');

        $this->actingAs($user)
            ->get(route('usage', ['period' => 'all']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Usage/Index')
                ->where('period', 'all')
                ->where('totals.requests', 0)
                ->has('by_day', 1)
                ->where('by_day.0.date', now()->toDateString())
                ->where('by_day.0.requests', 0)
                ->has('recent', 0)
            );
    }

    /**
     * Day 25 — the recent list is capped at fifteen rows, newest
     * first. A sixteenth (older) row must not appear.
     */
    public function test_recent_requests_are_capped_at_fifteen_newest_first(): void
    {
        // Own world, not seedWorld: its two rows would muddy the
        // count and tie on created_at with the seeded rows.
        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Cap Org');

        foreach (range(1, 16) as $i) {
            $this->seedUsage($org, $user, 'mock', 'mock', 'chat', $i, 0, 0, false, now()->subMinutes(16 - $i));
        }

        $this->actingAs($user)
            ->get(route('usage'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('totals.requests', 16)
                ->has('recent', 15)
                // Newest first: the row seeded with 16 input tokens
                // (created last) is first; the oldest row (1 token)
                // fell off the list.
                ->where('recent.0.input_tokens', 16)
                ->where('recent.14.input_tokens', 2)
            );
    }

    /**
     * Day 25 — regression test for a real bug the Day 25 audit
     * found: the recent list used to ignore the selected period,
     * so a row older than the window still appeared under
     * period=7. Every section now respects the period.
     */
    public function test_recent_requests_respect_the_selected_period(): void
    {
        ['userA' => $userA, 'orgA' => $orgA, 'chat' => $chat, 'embedding' => $embedding] = $this->seedWorld();

        $this->seedUsage($orgA, $userA, 'mock', 'mock', 'chat', 40, 0, 0, true, now()->subDays(10));

        $this->actingAs($userA)
            ->get(route('usage', ['period' => '7']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('period', '7')
                ->where('totals.requests', 2)
                // Only the two in-window rows, newest first; the
                // 10-day-old row is out of the list entirely.
                ->has('recent', 2)
                ->where('recent.0.id', $embedding->id)
                ->where('recent.1.id', $chat->id)
            );
    }
}
