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
        $cadence = SettlementCadence::tryFrom($this->integer('cadence'));
        $maxClosingDay = match ($cadence) {
            SettlementCadence::WEEKLY, SettlementCadence::BIWEEKLY => 7,
            SettlementCadence::MONTHLY => 28,
            default => 31,
        };

        return [
            'vendor_id' => ['required', 'integer', 'min:1'],
            'currency_id' => ['required', 'integer', 'min:1', Rule::exists('currencies', 'id')],
            'cadence' => ['required', Rule::in(SettlementCadence::getValues())],
            'timezone' => ['required', 'string', 'max:64', 'timezone:ALL_WITH_BC'],
            'closing_day' => [Rule::requiredIf($cadence !== null && $cadence !== SettlementCadence::MANUAL),
                'nullable', 'integer', 'min:1', 'max:'.$maxClosingDay],
            'payout_delay_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'minimum_payout_amount' => ['nullable', 'string', 'regex:'.$moneyRegex],
            'is_enabled' => ['nullable', 'integer', Rule::in([0, 1])],
        ];
    }
}
