<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementSetting;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\SettlementPayout\App\Enums\SettlementCadence;

class UpsertSettlementSettingRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $moneyRegex = '/^\d+(\.\d{1,2})?$/';

        return [
            'vendor_id' => ['required', 'integer', 'min:1'],
            'currency_id' => ['required', 'integer', 'min:1'],
            'cadence' => ['required', Rule::in(SettlementCadence::getValues())],
            'timezone' => ['required', 'string', 'max:64'],
            'closing_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'payout_delay_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'minimum_payout_amount' => ['nullable', 'string', 'regex:'.$moneyRegex],
            'is_enabled' => ['nullable', 'integer', Rule::in([0, 1])],
        ];
    }
}
