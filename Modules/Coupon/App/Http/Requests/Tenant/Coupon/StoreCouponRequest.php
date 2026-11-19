<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Http\Requests\Tenant\Coupon;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Models\Coupon;

/**
 * REQ-042-001 / REQ-042-007.
 *
 * Note: tenant_id is never accepted from the body on the tenant surface;
 * it is stamped from the authenticated tenant in CouponService.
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
            // Restriction ids MUST be scoped to the authenticated tenant. An
            // unscoped exists: rule would let a tenant admin pin their coupon
            // to another tenant's product or category — the same cross-tenant
            // linkage hole Faqs closed in 039-faqs-audit (REQ-039-001).
            // resolvedTenantId() returning null fails the rule closed.
            'product_ids' => ['sometimes', 'array'],
            'product_ids.*' => ['integer', $this->tenantScopedExists('products')],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', $this->tenantScopedExists('categories')],
        ]);
    }

    /**
     * An exists rule constrained to the authenticated tenant's rows.
     */
    protected function tenantScopedExists(string $table): Exists
    {
        $tenantId = $this->resolvedTenantId();

        return Rule::exists($table, 'id')->where(
            fn ($query) => $query->where('tenant_id', $tenantId)
        );
    }

    /**
     * Resolve the tenant_id from the tenant-api guard only. Returns null when
     * the guard is not set, which makes the exists rules reject rather than
     * silently pass.
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    /**
     * Per-tenant code uniqueness (REQ-042-001): the same code on another
     * tenant is a different coupon and must be allowed. The tenant is
     * resolved from the authenticated guard, never from the body.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $tenantId = app(TenantContextInterface::class)->id();
            $code = $this->input('code');

            if ($tenantId === null || ! is_string($code) || $code === '' || $validator->errors()->has('code')) {
                return;
            }

            $exists = Coupon::withoutActiveScope()
                ->where('tenant_id', $tenantId)
                ->where('code', strtoupper(trim((string) $code)))
                ->exists();

            if ($exists) {
                $validator->errors()->add(
                    'code',
                    __('coupon::app.coupons.code-already-taken', ['code' => strtoupper(trim((string) $code))])
                );
            }
        });

        $validator->after(function ($validator): void {
            // A percentage coupon's value is a percent, so >100 would hand
            // the customer more money back than they spent.
            if ($this->input('type') === CouponType::PERCENTAGE->value
                && (float) $this->input('value') > 100) {
                $validator->errors()->add('value', __('coupon::app.coupons.percentage-out-of-range'));
            }
        });
    }

    /**
     * Codes are stored in one canonical (upper) case so `save10` and
     * `SAVE10` cannot coexist within a tenant.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }
}
