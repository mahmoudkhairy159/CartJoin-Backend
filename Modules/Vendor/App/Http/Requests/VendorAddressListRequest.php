<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\Vendor\App\Enums\VendorAddressType;

abstract class VendorAddressListRequest extends VendorListRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('countryId'),
            'type' => ['nullable', 'integer', Rule::enum(VendorAddressType::class)],
        ];
    }
}
