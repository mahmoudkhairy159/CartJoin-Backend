<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\Tenant\Review;

use Modules\Review\App\Http\Resources\User\Review\ProductQuestionResource as BaseProductQuestionResource;

class ProductQuestionResource extends BaseProductQuestionResource
{
    public function toArray($request): array
    {
        return parent::toArray($request) + [
            'product_name' => $this->whenLoaded('product', fn () => $this->product?->name),
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
        ];
    }
}
