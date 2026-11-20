<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\Payout;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class MarkPayoutOutcomeUnknownRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }
}
