<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant;

use Illuminate\Validation\Rule;
use Modules\SettlementPayout\App\Enums\SettlementCadence;
use Modules\SettlementPayout\App\Http\Requests\FinanceIndexRequest;

final class ListSettlementSettingsRequest extends FinanceIndexRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant-api') !== null;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->referenceRules(),
            'cadence' => ['nullable', 'integer', Rule::enum(SettlementCadence::class)],
            'isEnabled' => ['nullable', 'boolean'],
        ];
    }
}
