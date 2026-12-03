<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tenant scoping for models that belong to an organization (Day 7).
 *
 * Explicit scope only — deliberately NOT a global scope, so seeders
 * and tests can still query across tenants when they need to. Every
 * tenant-facing query must call forOrganization() with the current
 * organization; never trust an organization_id from the client.
 */
trait BelongsToOrganization
{
    public function scopeForOrganization(Builder $query, Organization|int $organization): Builder
    {
        $id = $organization instanceof Organization ? $organization->id : $organization;

        return $query->where($query->getModel()->getTable().'.organization_id', $id);
    }
}
