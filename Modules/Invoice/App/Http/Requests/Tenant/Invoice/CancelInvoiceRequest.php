<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests\Tenant\Invoice;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class CancelInvoiceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
