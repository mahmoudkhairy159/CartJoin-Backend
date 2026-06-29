<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Vendor\VendorPayoutAccount;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * Vendor portal (vendor-api guard) payout-account update.
 *
 * `tenant_id` is immutable from the portal (moving an account between tenants
 * would break the unique (vendor_id, tenant_id) pairing) and `is_verified` is
 * admin-only — neither is accepted from the body.
 */
class UpdateVendorPayoutAccountRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'provider' => ['sometimes', 'string', 'max:100'],
            'external_account_reference' => ['sometimes', 'string', 'max:1000'],
        ];
    }
}
