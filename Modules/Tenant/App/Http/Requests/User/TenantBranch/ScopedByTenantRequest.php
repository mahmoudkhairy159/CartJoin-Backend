<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\User\TenantBranch;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Tenant\App\Models\Tenant;

/**
 * REQ-027-003 — gates public (user-api) branch browsing behind a validated
 * tenant identifier.
 *
 * The public surface has no authenticated tenant context (no guard carries a
 * tenant_id), so the caller MUST supply one. We accept either an explicit
 * `tenant_id` or the tenant's `code`, and resolve both against real, active
 * `Tenant` rows before any branch query runs — closing the cross-tenant leak
 * where every tenant's branches were previously returned in bulk.
 */
class ScopedByTenantRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            // Exactly one identifier may be supplied; both must point at a real,
            // active tenant or the request is rejected with 422 (not an empty
            // or unscoped list).
            'tenant_id' => ['nullable', 'integer', Rule::exists('tenants', 'id')->where(fn ($q) => $q->where('is_active', 1))],
            'code' => ['nullable', 'string', Rule::exists('tenants', 'code')->where(fn ($q) => $q->where('is_active', 1))],
        ];
    }

    /**
     * Resolve the tenant_id to scope by, preferring an explicit id over code.
     * Returns null when neither is supplied (the controller rejects this).
     */
    public function resolvedTenantId(): ?int
    {
        if ($this->filled('tenant_id')) {
            return (int) $this->input('tenant_id');
        }

        if ($this->filled('code')) {
            $tenant = Tenant::where('code', $this->input('code'))->first();

            return $tenant?->id;
        }

        return null;
    }
}
