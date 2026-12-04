<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Organization;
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
                'onboarding' => $this->onboardingState(null, 0, 0, 0, 0, 0),
            ]);
        }

        $documentsCount = Document::forOrganization($organization)->count();
        $processingCount = Document::forOrganization($organization)
            ->whereIn('status', ['pending', 'processing'])->count();
        $readyCount = Document::forOrganization($organization)
            ->where('status', 'ready')->count();
        $failedCount = Document::forOrganization($organization)
            ->where('status', 'failed')->count();
        $conversationsCount = $organization->conversations()->count();

        return Inertia::render('Dashboard', [
            'stats' => [
                'documents_count' => $documentsCount,
                'conversations_count' => $conversationsCount,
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
            'onboarding' => $this->onboardingState(
                $organization, $documentsCount, $processingCount,
                $readyCount, $failedCount, $conversationsCount,
            ),
        ]);
    }

    /**
     * Day 38 — first-run onboarding state, derived from real data.
     * The checklist renders for the organization/upload/processing
     * stages only. Once a document is ready (stage ask) the user is
     * set up, so the guidance disappears instead of nagging a
     * returning user; the next action (ask a question) is previewed
     * as step 3 of the checklist while documents are processing.
     * The organization stage is defensive only — the
     * EnsureOrganization middleware auto-creates a personal
     * organization, so a live user always has one.
     */
    private function onboardingState(
        ?Organization $organization,
        int $documentsCount,
        int $processingCount,
        int $readyCount,
        int $failedCount,
        int $conversationsCount,
    ): array {
        $stage = match (true) {
            $organization === null => 'organization',
            $readyCount === 0 && $processingCount > 0 => 'processing',
            $readyCount === 0 => 'upload',
            $conversationsCount === 0 => 'ask',
            default => 'done',
        };

        return [
            'stage' => $stage,
            'organization_name' => $organization?->name,
            'documents_count' => $documentsCount,
            'processing_count' => $processingCount,
            'ready_count' => $readyCount,
            'failed_count' => $failedCount,
            'conversations_count' => $conversationsCount,
        ];
    }
}
