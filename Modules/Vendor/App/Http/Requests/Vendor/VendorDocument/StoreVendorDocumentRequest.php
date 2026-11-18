<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Vendor\VendorDocument;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Vendor\App\Enums\VendorDocumentType;

/**
 * Vendor portal (vendor-api guard) document upload.
 *
 * `vendor_id` and `status` are intentionally NOT accepted from the body —
 * the controller derives vendor_id from the authenticated vendor admin
 * (Principle I analogue) and the document always defaults to `pending`.
 */
class StoreVendorDocumentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'type' => ['required', 'integer', Rule::in(VendorDocumentType::getValues())],
            'path' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15000'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
