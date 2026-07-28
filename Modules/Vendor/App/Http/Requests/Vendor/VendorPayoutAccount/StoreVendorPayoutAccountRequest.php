<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Vendor\VendorPayoutAccount;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * Vendor portal (vendor-api guard) payout-account creation.
 *
 * Neither `vendor_id` nor `tenant_id` is accepted from the body — both come
 * from auth/resolved context (Principle I/IV): `vendor_id` from the JWT and
 * `tenant_id` from the `X-Tenant-ID` workspace resolved + validated as
 * `approved` by `ResolveVendorTenantMiddleware`. `is_verified` is admin-only.
 * The composite unique (vendor_id, tenant_id) violation is caught in the
 * service and surfaced as a clean 422.
 */
class StoreVendorPayoutAccountRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', 'max:100'],
            'external_account_reference' => ['required', 'string', 'max:1000'],
        ];
    }
}
