<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Http\Requests\User\Coupon;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * REQ-042-004 — the storefront's "does this code work on my cart?" check.
 *
 * tenant_id and user_id are never accepted from the body; both come from the
 * authenticated user-api guard (constitution Principle I).
 */
class ApplyCouponRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:64'],
            'subtotal' => ['required', 'numeric', 'min:0'],
            'shipping_total' => ['sometimes', 'numeric', 'min:0'],
            'product_ids' => ['sometimes', 'array'],
            'product_ids.*' => ['integer'],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer'],
            'has_existing_discount' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }
}
