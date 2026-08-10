<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\User\TenantBranch;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * REQ-027-003 — gates public (user-api) branch browsing behind a validated
 * tenant identifier.
 *
 * The public surface receives canonical storefront tenant context before this
 * request is validated. No body/query identifier is accepted.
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
