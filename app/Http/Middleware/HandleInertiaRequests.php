<?php

namespace App\Http\Middleware;

use App\Services\OrganizationContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            // Day 7: the user's current organization (id, name, slug,
            // membership role), or null for guests / org-less users.
            // Read-only resolution — never creates an organization.
            'organization' => OrganizationContext::sharedProps($request->user()),
            // Day 9: one-time flash message (e.g. after upload/delete).
            // Lazy so it is only read when a page actually uses it.
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
            ],
        ];
    }
}
