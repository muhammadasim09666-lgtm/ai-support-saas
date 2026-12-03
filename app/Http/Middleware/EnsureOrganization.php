<?php

namespace App\Http\Middleware;

use App\Services\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guarantee every authenticated user has an organization (Day 7).
 * Users with none get a personal organization (owner) created for
 * them; users with a stale session value fall back to their first
 * organization. Guests pass through untouched.
 */
class EnsureOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            OrganizationContext::ensureFor($user);
        }

        return $next($request);
    }
}
