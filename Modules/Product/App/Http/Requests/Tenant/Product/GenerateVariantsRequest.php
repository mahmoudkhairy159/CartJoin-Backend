<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Product;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class GenerateVariantsRequest extends BaseFormRequest
{
    /**
     * matrix is a map of attribute id => array of attribute value ids that
     * belong to that attribute within the current tenant.
     */
    public function rules(): array
    {
        $tenantId = $this->resolvedTenantId();

        return [
            'matrix' => ['required', 'array', 'min:1'],
            'matrix.*' => ['array', 'min:1'],
            'matrix.*.*' => [
                'integer',
                Rule::exists('attribute_values', 'id')->where(function ($q) use ($tenantId) {
                    $q->whereHas('attribute', fn ($a) => $a->where('tenant_id', $tenantId));
                }),
            ],
        ];
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
