<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Illuminate\Validation\Rule;
use Modules\PriceList\App\Enums\PriceListFundingOwner;

final class RequestVendorPriceListAgreement extends VersionRevisionRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'tenant_id' => ['prohibited'],
            'vendor_id' => ['prohibited'],
            'variant_id' => ['required', 'integer', 'min:1'],
            'unit_floor' => ['required', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D', 'numeric', 'min:0.01'],
            'allow_stacking' => ['required', 'boolean'],
            'funding_owner' => ['sometimes', Rule::enum(PriceListFundingOwner::class)],
            'tenant_funding_per_unit' => ['sometimes', 'regex:/^\d{1,5}(?:\.\d{1,2})?$/D'],
        ];
    }
}
