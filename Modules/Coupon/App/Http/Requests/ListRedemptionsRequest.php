<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Http\Requests;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ListDateRange;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Coupon\App\Contracts\CouponServiceInterface;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;

final class ListRedemptionsRequest extends ListQueryRequest
{
    use ApiResponseTrait;

    public function authorize(): bool
    {
        try {
            $coupon = app(CouponServiceInterface::class)->findOneById((int) $this->route('id'));
            if ($this->routeIs('admin-api.*') || (int) $coupon->tenant_id === app(TenantContextInterface::class)->id()) {
                return true;
            }
        } catch (ModelNotFoundException) {
            // Unknown and out-of-scope coupons share the same localized response.
        }

        throw new HttpResponseException($this->errorResponse([], __('coupon::app.coupons.not-found'), 404));
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['nullable', 'string'],
            ...$this->idRules('userId', 'orderId', 'invoiceId'),
            'status' => ['nullable', 'string', Rule::enum(CouponRedemptionStatus::class)],
            'amountRange' => ['sometimes', 'array', 'list', 'size:2'],
            'amountRange.0' => ['required_with:amountRange', 'numeric'],
            'amountRange.1' => ['bail', 'required_with:amountRange', 'numeric', 'gte:amountRange.0'],
            ...ListDateRange::rules(),
        ];
    }
}
