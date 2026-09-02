<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Http\Requests\Admin\Coupon;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Models\Coupon;

/**
 * REQ-042-001 / REQ-042-007 — Admin surface, all fields optional.
 */
class UpdateCouponRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['sometimes', 'required', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        return array_merge($rules, [
            'tenant_id' => ['sometimes', 'required', 'integer', 'exists:tenants,id'],
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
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
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            // Scoped to the coupon's own tenant (see StoreCouponRequest).
            'product_ids' => ['sometimes', 'array'],
            'product_ids.*' => ['integer', $this->tenantScopedExists('products')],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', $this->tenantScopedExists('categories')],
        ]);
    }

    /**
     * An exists rule constrained to the tenant this coupon belongs to —
     * the body value when the admin is reassigning it, otherwise the
     * coupon's current owner.
     */
    protected function tenantScopedExists(string $table): Exists
    {
        $tenantId = $this->input('tenant_id')
            ?? Coupon::withoutActiveScope()->find((int) $this->route('id'))?->tenant_id;

        return Rule::exists($table, 'id')->where(
            fn ($query) => $query->where('tenant_id', $tenantId)
        );
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $code = $this->input('code');

            if ($code !== null && $code !== '') {
                $coupon = Coupon::withoutActiveScope()->find((int) $this->route('id'));
                $tenantId = $this->input('tenant_id') ?? $coupon?->tenant_id;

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
