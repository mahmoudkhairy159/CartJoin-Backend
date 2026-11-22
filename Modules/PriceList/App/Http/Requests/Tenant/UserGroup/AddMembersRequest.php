<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\UserGroup;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AddMembersRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $tenantId = $this->resolvedTenantId();

        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:100'],
            'user_ids.*' => [
                'integer',
                'min:1',
                'distinct',
                // Membership targets must belong to the same tenant as the
                // group (cross-tenant user linkage rejected at validation).
                Rule::exists('tenant_customers', 'user_id')->where('tenant_id', $tenantId),
            ],
        ];
    }

    /**
     * Tenant identity resolved lazily from the authenticated guard (never the
     * body) — matches the FlashSale controller pattern. Resolved here so the
     * existence check is tenant-scoped (constitution Principle I).
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
