<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Tenant\Program;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Loyalty\App\Enums\LoyaltyQualificationMetric;
use Modules\Loyalty\App\Http\Requests\Tenant\Concerns\FormatsValidationErrors;

final class StoreProgramVersionRequest extends FormRequest
{
    use FormatsValidationErrors;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $boolean = ['sometimes', 'integer', Rule::in([0, 1])];

        return [
            'earn_numerator' => ['required', 'integer', 'min:1'],
            'earn_denominator' => ['required', 'integer', 'min:1'],
            'value_numerator' => ['required', 'integer', 'min:1'],
            'value_denominator' => ['required', 'integer', 'min:1'],
            'minimum_redemption_points' => ['sometimes', 'integer', 'min:1'],
            'redemption_increment' => ['sometimes', 'integer', 'min:1'],
            'percentage_cap' => ['sometimes', 'decimal:0,2', 'between:0,100'],
            'amount_cap_minor' => ['nullable', 'integer', 'min:0'],
            'reservation_ttl_minutes' => ['sometimes', 'integer', 'between:1,1440'],
            'expiry_days' => ['nullable', 'integer', 'min:1'],
            'minimum_grace_days' => ['sometimes', 'integer', 'min:0'],
            'qualification_metric' => ['sometimes', 'integer', Rule::in(LoyaltyQualificationMetric::getValues())],
            'negative_floor' => ['sometimes', 'integer', 'max:0'],
            'adjustment_threshold_points' => ['sometimes', 'integer', 'min:0'],
            'tenant_timezone' => ['sometimes', 'timezone'],
            'fund_discount' => $boolean,
            'fund_tax' => $boolean,
            'fund_shipping' => $boolean,
            'fund_fees' => $boolean,
            'fund_gift_card' => $boolean,
            'fund_loyalty' => $boolean,
            'redeem_discount' => $boolean,
            'redeem_tax' => $boolean,
            'redeem_shipping' => $boolean,
            'redeem_fees' => $boolean,
            'stacking_allowed' => $boolean,
            'first_order_bonus_enabled' => $boolean,
            'first_order_bonus_points' => ['required_if:first_order_bonus_enabled,1', 'integer', 'between:0,2147483647'],
            'qualification_window_days' => ['sometimes', 'integer', 'between:1,3650'],
            'excluded_product_ids' => ['sometimes', 'array'],
            'excluded_category_ids' => ['sometimes', 'array'],
            'excluded_brand_ids' => ['sometimes', 'array'],
            'excluded_vendor_ids' => ['sometimes', 'array'],
            'excluded_product_ids.*' => ['integer', 'min:1', 'distinct'],
            'excluded_category_ids.*' => ['integer', 'min:1', 'distinct'],
            'excluded_brand_ids.*' => ['integer', 'min:1', 'distinct'],
            'excluded_vendor_ids.*' => ['integer', 'min:1', 'distinct'],
            'maker_checker_required' => $boolean,
            'tenant_funded' => $boolean,
        ];
    }
}
