<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\VendorPayoutAccount;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class VerifyVendorPayoutAccountRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'destination_revision' => ['required', 'integer', 'min:1'],
            'evidence_reference' => ['required', 'string', 'max:191', 'not_regex:/[\x00-\x1F\x7F]/'],
        ];
    }
}
