<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\resources\User\Wishlist;

use Illuminate\Http\Resources\Json\JsonResource;

class WishlistResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'user_id' => $this->user_id,
            'items_count' => $this->whenCounted('items'),
            'items' => WishlistItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
