<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\VendorPayoutAccount;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Vendor\App\Enums\TenantVendorStatus;

/**
 * Platform-admin creation of a vendor payout account.
 *
 * The (vendor_id, tenant_id) pair is unique at the DB level — enforced here
 * with a composite Rule::unique so a duplicate yields a clean 422.
 */
class StoreVendorPayoutAccountRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'vendor_id' => [
                'required',
                'exists:vendors,id',
                // Composite unique on (vendor_id, tenant_id) — duplicate pair → 422.
                Rule::unique('vendor_payout_accounts', 'vendor_id')
                    ->where(fn ($q) => $q->where('tenant_id', $this->input('tenant_id'))),
            ],
            'tenant_id' => [
                'required',
                'exists:tenants,id',
                Rule::exists('tenant_vendors', 'tenant_id')
                    ->where(fn ($q) => $q
                        ->where('vendor_id', $this->input('vendor_id'))
                        ->where('status', TenantVendorStatus::APPROVED->value)),
            ],
            'provider' => ['required', 'string', 'max:100'],
            'external_account_reference' => ['required', 'string', 'max:1000'],
            'is_verified' => ['nullable', 'in:0,1'],
        ];
    }
}
