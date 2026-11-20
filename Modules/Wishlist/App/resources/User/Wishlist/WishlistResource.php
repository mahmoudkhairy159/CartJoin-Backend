<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\resources\User\Wishlist;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Wishlist\App\Models\Wishlist;

class WishlistResource extends JsonResource
{
    /** @param list<int> $variantIds */
    public function __construct(
        Wishlist $wishlist,
        private readonly LengthAwarePaginator $items,
        private readonly array $variantIds,
    ) {
        parent::__construct($wishlist);
    }

    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'user_id' => $this->user_id,
            'items_count' => $this->items->total(),
            'items' => WishlistItemResource::collection($this->items->items()),
            'pagination' => ApiPagination::metadata($this->items),
            'variant_ids' => $this->variantIds,
        ];
    }
}
