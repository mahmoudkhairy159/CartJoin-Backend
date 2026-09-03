<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests\Tenant\InvoiceSetting;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;

class UpdateInvoiceSettingRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'is_enabled' => ['sometimes', 'boolean'],
            'numbering_reset' => ['sometimes', 'integer', 'in:'.implode(',', InvoiceNumberingReset::getValues())],
            'due_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:65535'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tax_registration_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'billing_address' => ['sometimes', 'nullable', 'array'],
            'footer_terms' => ['sometimes', 'nullable', 'string'],
            'logo_path' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
