<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\User\TenantBranch;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * BUG-001 — gates public (user-api) branch browsing behind the tenant
 * resolved by the canonical storefront mechanism.
 *
 * `InitializeCurrentTenant` (global `api` middleware) resolves the tenant
 * before this request is validated: from the authenticated customer's claim,
 * or — for guests — from `StorefrontTenantResolver` (X-Tenant-ID header or
 * subdomain). No body/query identifier is ever accepted.
 */
class ScopedByTenantRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [];
    }

    /**
     * Resolve the tenant_id to scope by, preferring an explicit id over code.
     * Returns null when neither is supplied (the controller rejects this).
     */
    public function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
