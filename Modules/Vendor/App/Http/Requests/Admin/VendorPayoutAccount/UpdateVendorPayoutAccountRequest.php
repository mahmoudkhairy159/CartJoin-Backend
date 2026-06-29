<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\VendorPayoutAccount;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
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

        // Resolve the effective tenant_id: the new one if supplied, else the
        // existing record's value, so the composite unique check is accurate.
        $tenantId = $this->input('tenant_id');
        if ($tenantId === null) {
            $tenantId = VendorPayoutAccount::query()->where('id', $id)->value('tenant_id');
        }

        return [
            'vendor_id' => [
                'sometimes',
                'exists:vendors,id',
                Rule::unique('vendor_payout_accounts', 'vendor_id')
                    ->where(fn ($q) => $q->where('tenant_id', $tenantId))
                    ->ignore($id),
            ],
            'tenant_id' => ['sometimes', 'exists:tenants,id'],
            'provider' => ['sometimes', 'string', 'max:100'],
            'external_account_reference' => ['sometimes', 'string', 'max:1000'],
            'is_verified' => ['sometimes', 'in:0,1'],
        ];
    }
}
