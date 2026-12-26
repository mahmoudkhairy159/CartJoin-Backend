<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Http\Requests\User\Wishlist;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Wishlist\App\Contracts\WishlistServiceInterface;

class WishlistPageRequest extends ListQueryRequest
{
    use ApiResponseTrait;

    public function rules(): array
    {
        return Arr::only(parent::rules(), ['page', 'per_page']);
    }

    protected function failedValidation(Validator $validator): void
    {
        // A bad page must not create a list, add or remove an item, or expose a missing item.
        $tenantId = app(TenantContextInterface::class)->id();
        if ($tenantId !== null && ! $validator->errors()->has('variant_id')) {
            $service = app(WishlistServiceInterface::class);
            $visible = match (true) {
                $this->routeIs('user-api.wishlist.items.destroy') => $service->hasSavedVariant(
                    (int) $this->user('user-api')->id, $tenantId, (int) $this->route('variantId')
                ),
                $this->routeIs('user-api.wishlist.items.store') => $service->canAddVariant(
                    (int) $this->user('user-api')->id, $tenantId, (int) $validator->getData()['variant_id']
                ),
                default => true,
            };
            if (! $visible) {
                throw new HttpResponseException($this->errorResponse([], __('wishlist::app.wishlist.items.not-found'), 404));
            }
        }

        parent::failedValidation($validator);
    }
}
