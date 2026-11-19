<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AdjustSettlementRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $signedMoney = '/^-?\d+(\.\d{1,2})?$/';

        return [
            'vendor_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'currency_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'amount' => ['required', 'string', 'regex:'.$signedMoney, 'not_in:0,0.00,-0.00'],
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }
}
