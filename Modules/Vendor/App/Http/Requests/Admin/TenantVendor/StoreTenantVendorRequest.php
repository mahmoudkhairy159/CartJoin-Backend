<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\TenantVendor;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * Platform-admin onboarding of a vendor onto a tenant's marketplace.
 *
 * The (tenant_id, vendor_id) pair is unique at the DB level — enforced here
 * with a composite Rule::unique so a double-onboard yields a clean 422. The
 * association's status defaults to `pending` in the service.
 */
class StoreTenantVendorRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => [
                'required',
                Rule::exists('tenants', 'id')->where('is_active', 1),
                Rule::unique('tenant_vendors', 'tenant_id')
                    ->where(fn ($q) => $q->where('vendor_id', $this->input('vendor_id'))),
            ],
            'vendor_id' => ['required', Rule::exists('vendors', 'id')->where('is_active', 1)],
            'commission_percentage' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
