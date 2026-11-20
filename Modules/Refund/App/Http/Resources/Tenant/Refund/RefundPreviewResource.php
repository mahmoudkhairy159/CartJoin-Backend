<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Resources\Tenant\Refund;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps the plain array returned by RefundServiceInterface::preview() — not
 * an Eloquent model, so fields are read from $this->resource directly
 * rather than via magic property access.
 */
class RefundPreviewResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'total_refundable' => (string) $this->resource['total_refundable'],
            'requested_amount' => (string) $this->resource['requested_amount'],
            'lines' => array_map(static fn (array $line): array => [
                'order_item_id' => $line['order_item_id'],
                'refundable_balance' => (string) $line['refundable_balance'],
                'refundable_quantity' => $line['refundable_quantity'],
                'tax_ratio' => (string) $line['tax_ratio'],
            ], $this->resource['lines']),
            'legs' => array_map(static fn (array $leg): array => [
                'payment_id' => $leg['payment_id'],
                'amount' => (string) $leg['amount'],
                'destination' => $leg['destination'],
                'funding_rail' => $leg['funding_rail'],
                'kind' => $leg['kind'],
                'settles_manually' => $leg['settles_manually'],
                'provider' => $leg['provider'],
            ], $this->resource['legs']),
        ];
    }
}
