<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Vendor\VendorDocument;

use Illuminate\Validation\Rule;
use Modules\Vendor\App\Enums\VendorDocumentStatus;
use Modules\Vendor\App\Enums\VendorDocumentType;
use Modules\Vendor\App\Http\Requests\VendorListRequest;

final class ListVendorDocumentsRequest extends VendorListRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'type' => ['nullable', 'integer', Rule::enum(VendorDocumentType::class)],
            'status' => ['nullable', 'integer', Rule::enum(VendorDocumentStatus::class)],
            'expiry' => ['nullable', 'string', Rule::in(['expired', 'expiring', 'undated'])],
        ];
    }
}
