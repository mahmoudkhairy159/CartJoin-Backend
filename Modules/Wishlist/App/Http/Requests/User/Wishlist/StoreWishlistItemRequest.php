<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Http\Requests\User\Wishlist;

class StoreWishlistItemRequest extends WishlistPageRequest
{
    public function validationData(): array
    {
        return ['variant_id' => $this->input('variant_id')] + parent::validationData();
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'variant_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
