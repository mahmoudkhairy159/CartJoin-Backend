<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Vendor\Settlement;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ExportSettlementRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'currency_id' => ['required', 'integer', 'min:1'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after:from'],
        ];
    }
}
