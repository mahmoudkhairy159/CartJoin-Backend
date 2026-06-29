<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Vendor\VendorPayoutAccount;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * Vendor portal (vendor-api guard) payout-account creation.
 *
 * `vendor_id` is derived from the authenticated vendor admin (Principle I
 * analogue) and `is_verified` is admin-only — neither is accepted from the
 * body. The composite unique check is scoped against the auth vendor_id so a
 * duplicate (vendor, tenant) pair yields a clean 422.
 */
class StoreVendorPayoutAccountRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $vendorId = auth()->guard('vendor-api')->user()?->vendor_id;

        return [
            'tenant_id' => [
                'required',
                'exists:tenants,id',
                Rule::unique('vendor_payout_accounts', 'tenant_id')
                    ->where(fn ($q) => $q->where('vendor_id', $vendorId)),
            ],
            'provider' => ['required', 'string', 'max:100'],
            'external_account_reference' => ['required', 'string', 'max:1000'],
        ];
    }
}
