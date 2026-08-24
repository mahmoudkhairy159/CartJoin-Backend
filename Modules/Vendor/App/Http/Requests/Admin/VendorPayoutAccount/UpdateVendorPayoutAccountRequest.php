<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\VendorPayoutAccount;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\VendorPayoutAccount;

/**
 * Platform-admin update of a vendor payout account. Fields are optional — only
 * the supplied ones are persisted. The composite unique rule ignores the
 * current record's id so its own (vendor_id, tenant_id) pair stays valid.
 */
class UpdateVendorPayoutAccountRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $id = (int) $this->route('id');

        $account = VendorPayoutAccount::query()->find($id);

        // Resolve the effective tenant_id/vendor_id: the new one if supplied,
        // else the existing record's value, so validation checks the final pair.
        $tenantId = $this->input('tenant_id');
        if ($tenantId === null) {
            $tenantId = $account?->tenant_id;
        }

        $vendorId = $this->input('vendor_id');
        if ($vendorId === null) {
            $vendorId = $account?->vendor_id;
        }

        return [
            'vendor_id' => [
                'sometimes',
                'exists:vendors,id',
                Rule::unique('vendor_payout_accounts', 'vendor_id')
                    ->where(fn ($q) => $q->where('tenant_id', $tenantId))
                    ->ignore($id),
            ],
            'tenant_id' => [
                'sometimes',
                'exists:tenants,id',
                Rule::exists('tenant_vendors', 'tenant_id')
                    ->where(fn ($q) => $q
                        ->where('vendor_id', $vendorId)
                        ->where('status', TenantVendorStatus::APPROVED->value)),
            ],
            'provider' => ['sometimes', 'string', 'max:100'],
            'external_account_reference' => ['sometimes', 'string', 'max:1000'],
            'is_verified' => ['sometimes', 'in:0,1'],
        ];
    }
}
