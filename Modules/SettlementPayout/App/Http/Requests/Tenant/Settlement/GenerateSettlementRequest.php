<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class GenerateSettlementRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'integer', 'min:1'],
            'currency_id' => ['required', 'integer', 'min:1', Rule::exists('currencies', 'id')],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after:from', 'before_or_equal:now'],
        ];
    }
}
