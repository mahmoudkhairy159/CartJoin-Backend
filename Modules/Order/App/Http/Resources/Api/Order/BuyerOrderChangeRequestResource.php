<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Api\Order;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BuyerOrderChangeRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'invoice_id' => (int) $this->invoice_id,
            'order_id' => (int) $this->order_id,
            'order_number' => $this->order?->order_number,
            'order_item_id' => (int) $this->order_item_id,
            'quantity' => $this->quantity,
            'reason' => $this->reason,
            'decision' => $this->decision->wireName(),
            'revision' => $this->revision,
            'review_reason' => $this->review_reason,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'amendment' => $this->amendment_outcome,
        ];
    }

    public static function page(LengthAwarePaginator $page): array
    {
        return ['items' => self::collection($page->items()), 'pagination' => [
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(), 'total' => $page->total(),
        ]];
    }
}
