<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\User\Invoice;

use Illuminate\Http\Resources\Json\ResourceCollection;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Models\Order;

class InvoiceCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        $orders = $this->collection->flatMap(fn ($invoice) => $invoice->relationLoaded('orders') ? $invoice->orders : []);
        $canCancel = app(OrderServiceInterface::class)->cancellationFlags($orders, $request->user('user-api'));
        $orders->each(static fn (Order $order) => $order->setAttribute('can_cancel', $canCancel[$order->id]));

        return [
            'data' => BaseInvoiceResource::collection($this->collection),
            'pagination' => [
                'total' => $this->total(),
                'per_page' => $this->perPage(),
                'current_page' => $this->currentPage(),
                'last_page' => $this->lastPage(),
                'from' => $this->firstItem(),
                'to' => $this->lastItem(),
            ],
        ];
    }
}
