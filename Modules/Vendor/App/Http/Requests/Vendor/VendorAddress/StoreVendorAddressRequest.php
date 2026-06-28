<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Vendor\VendorAddress;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Vendor\App\Enums\VendorAddressType;

/**
 * Vendor portal (vendor-api guard) address creation.
 *
 * vendor_id is intentionally NOT accepted from the body — the controller
 * derives it from the authenticated vendor admin (Principle I analogue).
 * tenant_id is also not accepted: vendor-portal addresses are not tenant-scoped.
 */
class StoreVendorAddressRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['nullable', 'integer', Rule::in(VendorAddressType::getValues())],
            'country_id' => ['nullable', 'integer'],
            'state_id' => ['nullable', 'integer'],
            'city_id' => ['nullable', 'integer'],
            'line1' => ['nullable', 'string', 'max:500'],
            'line2' => ['nullable', 'string', 'max:500'],
            'postal_code' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:50'],
        ];
    }
}
