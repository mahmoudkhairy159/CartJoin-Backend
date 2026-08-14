<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\VendorDocument;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Vendor\App\Enums\VendorDocumentStatus;

/**
 * Status body for the admin approve/reject actions. Mirrors the
 * UpdateTenantVendorStatusRequest shape.
 */
class UpdateVendorDocumentStatusRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'integer', Rule::in([
                VendorDocumentStatus::APPROVED->value,
                VendorDocumentStatus::REJECTED->value,
            ])],
        ];
    }
}
