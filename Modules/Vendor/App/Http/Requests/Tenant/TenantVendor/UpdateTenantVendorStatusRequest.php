<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Tenant\TenantVendor;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * Tenant-side request for approving/suspending/rejecting a vendor on the
 * tenant's own marketplace. Mirrors the admin status request; the controller
 * force-scopes the lookup to the authenticated tenant (Principle I analogue).
 */
class UpdateTenantVendorStatusRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            // The target status is implied by the dedicated route/action
            // (approve/suspend/reject/pending), never accepted from the body.
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
