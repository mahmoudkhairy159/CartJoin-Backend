<?php

declare(strict_types=1);

namespace Modules\Cms\App\Traits;

use Exception;
use Illuminate\Support\Facades\Auth;

/**
 * Shared tenant-stamping behaviour for the Cms services.
 *
 * CMS content is tenant-owned with no platform-global layer (per
 * `specs/043-cms` Clarifications), and the Admin surface is read + moderate
 * only — so unlike Banner there is no cross-tenant write carve-out here.
 * Every write stamps `tenant_id` from the authenticated guard and discards
 * whatever the request body claimed (Principle I).
 */
trait StampsTenantContext
{
    /**
     * Replace any client-supplied tenant_id with the authenticated one.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws Exception When no tenant-scoped guard is authenticated.
     */
    protected function stampTenantId(array $data): array
    {
        unset($data['tenant_id']);

        $tenantId = $this->resolvedTenantId();

        if ($tenantId === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $data['tenant_id'] = $tenantId;

        return $data;
    }

    /**
     * The tenant_id of the authenticated tenant-admin guard, if any.
     *
     * Only `tenant-api` is consulted. A customer (`user-api`) carries a
     * tenant_id too, but authoring CMS content is not a capability that guard
     * ever has — accepting it here would mean any future write path reachable
     * with a customer token silently stamped itself as tenant-owned content.
     */
    protected function resolvedTenantId(): ?int
    {
        if (! Auth::guard('tenant-api')->check()) {
            return null;
        }

        $tenantId = Auth::guard('tenant-api')->user()?->tenant_id;

        return $tenantId === null ? null : (int) $tenantId;
    }
}
