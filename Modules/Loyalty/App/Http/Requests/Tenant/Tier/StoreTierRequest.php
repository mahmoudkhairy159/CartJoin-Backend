<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Tenant\Tier;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Loyalty\App\Enums\LoyaltyQualificationMetric;
use Modules\Loyalty\App\Http\Requests\Tenant\Concerns\FormatsValidationErrors;

class StoreTierRequest extends FormRequest
{
    use FormatsValidationErrors;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9_-]+$/i'],
            'qualification_metric' => ['required', 'integer', Rule::in(LoyaltyQualificationMetric::getValues())],
            'threshold_value' => ['required', 'integer', 'min:0'],
            'earn_multiplier_numerator' => ['required', 'integer', 'min:1'],
            'earn_multiplier_denominator' => ['required', 'integer', 'min:1'],
            'evaluation_window_days' => ['sometimes', 'integer', 'min:1'],
            'grace_period_days' => ['sometimes', 'integer', 'min:0'],
            'benefit_codes' => ['sometimes', 'array'],
            'benefit_codes.*' => ['string', 'max:64', 'distinct'],
            'sort_order' => ['sometimes', 'integer', 'min:1'],
            'effective_from' => ['sometimes', 'nullable', 'date'],
            'effective_to' => ['sometimes', 'nullable', 'date', 'after:effective_from'],
            'translations' => ['required', 'array', 'min:1'],
            'translations.*.locale' => ['required', 'string', Rule::in(['en', 'ar']), 'distinct'],
            'translations.*.name' => ['required', 'string', 'max:255'],
            'translations.*.description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
