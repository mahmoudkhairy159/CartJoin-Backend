<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\VendorDocument;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Vendor\App\Enums\VendorDocumentStatus;
use Modules\Vendor\App\Enums\VendorDocumentType;

/**
 * Platform-admin creation of a vendor document.
 *
 * Admins may set the target vendor, document type, the file, and optionally
 * an initial status (defaults to `pending` at the DB level when omitted).
 */
class StoreVendorDocumentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'exists:vendors,id'],
            'type' => ['required', 'integer', Rule::in(VendorDocumentType::getValues())],
            'path' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15000'],
            'status' => ['nullable', 'integer', Rule::in(VendorDocumentStatus::getValues())],
        ];
    }
}
