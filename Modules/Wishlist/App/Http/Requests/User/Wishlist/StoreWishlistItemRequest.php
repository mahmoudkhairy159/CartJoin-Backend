<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Http\Requests\User\Wishlist;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreWishlistItemRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
        ];
    }
}
