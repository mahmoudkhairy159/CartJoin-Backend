<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Http\Requests\Admin\Coupon;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Models\Coupon;
use Modules\Product\App\Enums\ProductStatus;

/**
 * REQ-042-001 / REQ-042-007 — Admin surface, all fields optional.
 */
class UpdateCouponRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [];
        $coupon = Coupon::withoutActiveScope()->find((int) $this->route('id'));

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['sometimes', 'required', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        return array_merge($rules, [
            'tenant_id' => ['prohibited'],
            'currency_id' => ['nullable', 'integer', Rule::exists('currencies', 'id')
                ->where(fn ($query) => $query->where('is_active', 1)->orWhere('id', $coupon?->currency_id))],
            'code' => ['sometimes', 'required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'type' => ['sometimes', 'required', Rule::in(CouponType::getValues())],
            'value' => ['sometimes', 'required', 'numeric', 'min:0'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'usage_limit_global' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_user' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'in:0,1'],
            'is_stackable' => ['sometimes', 'in:0,1'],
            'first_order_only' => ['sometimes', 'in:0,1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            // Scoped to the coupon's own tenant (see StoreCouponRequest).
            'product_ids' => ['sometimes', 'array'],
            'product_ids.*' => ['integer', $this->tenantScopedExists('products', 'status', ProductStatus::ACTIVE->value, 'coupon_products', 'product_id')],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', $this->tenantScopedExists('categories', 'is_active', 1, 'coupon_categories', 'category_id')],
        ]);
    }

    /**
     * An exists rule constrained to the coupon's immutable tenant.
     */
    protected function tenantScopedExists(string $table, string $eligibilityColumn, int $eligibleValue, string $pivotTable, string $pivotId): Exists
    {
        $coupon = Coupon::withoutActiveScope()->find((int) $this->route('id'));
        $existingIds = DB::table($pivotTable)->where('coupon_id', $coupon?->id)->pluck($pivotId)->all();

        return Rule::exists($table, 'id')->where(
            fn ($query) => $query->where('tenant_id', $coupon?->tenant_id)
                ->where(fn ($options) => $options->where($eligibilityColumn, $eligibleValue)->orWhereIn('id', $existingIds))
        );
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $code = $this->input('code');

            if ($code !== null && $code !== '') {
                $coupon = Coupon::withoutActiveScope()->find((int) $this->route('id'));
                $tenantId = $coupon?->tenant_id;

                if ($tenantId !== null) {
                    $exists = Coupon::withoutActiveScope()
                        ->where('tenant_id', (int) $tenantId)
                        ->where('code', strtoupper(trim((string) $code)))
                        ->where('id', '!=', (int) $this->route('id'))
                        ->exists();

                    if ($exists) {
                        $validator->errors()->add(
                            'code',
                            __('coupon::app.coupons.code-already-taken', ['code' => strtoupper(trim((string) $code))])
                        );
                    }
                }
            }

            if ($this->input('type') === CouponType::PERCENTAGE->value
                && $this->input('value') !== null
                && (float) $this->input('value') > 100) {
                $validator->errors()->add('value', __('coupon::app.coupons.percentage-out-of-range'));
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }
}
