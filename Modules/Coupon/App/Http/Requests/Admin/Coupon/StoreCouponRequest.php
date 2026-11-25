<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Http\Requests\Admin\Coupon;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Models\Coupon;
use Modules\Product\App\Enums\ProductStatus;

/**
 * REQ-042-001 / REQ-042-007 — Admin surface.
 *
 * Unlike the tenant surface, `tenant_id` IS body-sourced here: the platform
 * admin guard is unscoped and manages coupons across tenants (the sanctioned
 * Admin exception in contracts/api-contracts.md).
 */
class StoreCouponRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        return array_merge($rules, [
            'tenant_id' => ['required', 'integer', Rule::exists('tenants', 'id')->where('is_active', 1)],
            // Denomination for fixed discounts and any monetary eligibility
            // limits. Empty uses the store checkout currency.
            'currency_id' => ['nullable', 'integer', Rule::exists('currencies', 'id')->where('is_active', 1)],
            'code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'type' => ['required', Rule::in(CouponType::getValues())],
            'value' => ['required', 'numeric', 'min:0'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'usage_limit_global' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_user' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['required', 'in:0,1'],
            'is_stackable' => ['sometimes', 'in:0,1'],
            'first_order_only' => ['sometimes', 'in:0,1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            // Even on the unscoped admin guard, a coupon may only be
            // restricted to products/categories belonging to the tenant the
            // coupon itself is being created for — otherwise the restriction
            // silently never matches, and the coupon looks broken.
            'product_ids' => ['sometimes', 'array'],
            'product_ids.*' => ['integer', $this->tenantScopedExists('products', 'status', ProductStatus::ACTIVE->value)],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', $this->tenantScopedExists('categories', 'is_active', 1)],
        ]);
    }

    /**
     * An exists rule constrained to the tenant this coupon belongs to.
     */
    protected function tenantScopedExists(string $table, string $eligibilityColumn, int $eligibleValue): Exists
    {
        $tenantId = $this->input('tenant_id');

        return Rule::exists($table, 'id')->where(
            fn ($query) => $query->where('tenant_id', $tenantId)->where($eligibilityColumn, $eligibleValue)
        );
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $tenantId = $this->input('tenant_id');
            $code = $this->input('code');

            if ($tenantId !== null && $code !== null && $code !== '') {
                $exists = Coupon::withoutActiveScope()
                    ->where('tenant_id', (int) $tenantId)
                    ->where('code', strtoupper(trim((string) $code)))
                    ->exists();

                if ($exists) {
                    $validator->errors()->add(
                        'code',
                        __('coupon::app.coupons.code-already-taken', ['code' => strtoupper(trim((string) $code))])
                    );
                }
            }

            if ($this->input('type') === CouponType::PERCENTAGE->value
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
