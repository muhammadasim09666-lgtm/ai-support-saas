<?php

namespace App\Http\Controllers;

use App\Services\OrganizationContext;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the SaaS dashboard.
     *
     * Day 7: the stats are now real counts — but scoped to the user's
     * CURRENT organization via OrganizationContext, never global.
     * They are still 0 for a fresh organization; the tables are wired
     * on their feature days (Documents Day 9, Conversations Day 18,
     * AI usage Day 21). No fake/sample data is invented.
     * The EnsureOrganization middleware guarantees an organization
     * exists by the time this runs; the null fallback is defensive only.
     */
    public function index(): Response
    {
        $organization = OrganizationContext::currentOrganization(Auth::user());

        if (! $organization) {
            return Inertia::render('Dashboard', [
                'stats' => [
                    'documents_count' => 0,
                    'conversations_count' => 0,
                    'ai_requests_count' => 0,
                    'estimated_cost' => 0.00,
                ],
                'recent_conversations' => [],
            ]);
        }

        return Inertia::render('Dashboard', [
            'stats' => [
                'documents_count' => $organization->documents()->count(),
                'conversations_count' => $organization->conversations()->count(),
                'ai_requests_count' => $organization->aiUsage()->count(),
                'estimated_cost' => (float) $organization->aiUsage()->sum('estimated_cost'),
            ],
            'recent_conversations' => $organization->conversations()
                ->latest()
                ->take(5)
                ->get(['id', 'title', 'created_at'])
                ->map(fn ($conversation) => [
                    'id' => $conversation->id,
                    'title' => $conversation->title ?? 'Untitled conversation',
                    'created_at' => $conversation->created_at->toDateTimeString(),
                ]),
        ]);
    }
}
