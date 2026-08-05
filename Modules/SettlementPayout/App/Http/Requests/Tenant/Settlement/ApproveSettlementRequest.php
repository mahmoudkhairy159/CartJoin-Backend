<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ApproveSettlementRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'vendor_payout_account_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
