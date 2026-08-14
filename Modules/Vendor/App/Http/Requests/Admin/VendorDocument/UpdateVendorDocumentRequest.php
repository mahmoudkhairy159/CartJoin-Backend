<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\VendorDocument;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Vendor\App\Enums\VendorDocumentStatus;
use Modules\Vendor\App\Enums\VendorDocumentType;

/**
 * Platform-admin update of a vendor document. All fields are optional — only
 * the supplied ones are persisted (file replaced when a new one is uploaded).
 */
class UpdateVendorDocumentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'vendor_id' => ['sometimes', 'exists:vendors,id'],
            'type' => ['sometimes', 'integer', Rule::in(VendorDocumentType::getValues())],
            'path' => ['sometimes', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15000'],
            'status' => ['sometimes', 'integer', Rule::in(VendorDocumentStatus::getValues())],
        ];
    }
}
