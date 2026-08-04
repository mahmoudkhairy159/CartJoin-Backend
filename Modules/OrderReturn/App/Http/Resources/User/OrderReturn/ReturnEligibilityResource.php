<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\User\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps the plain array from ReturnServiceInterface::checkEligibility() — not
 * an Eloquent model, so fields are read off $this->resource directly.
 *
 * The per-line `reason` is a stable machine code (`window_expired`,
 * `product_not_returnable`, …), not a sentence: the storefront decides how to
 * phrase it, and the code stays translatable and assertable.
 */
class ReturnEligibilityResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'eligible' => $this->resource['eligible'],
            'delivered_at' => $this->resource['delivered_at'],
            'window_days' => $this->resource['window_days'],
            'expires_at' => $this->resource['expires_at'],
            'reasons' => $this->resource['reasons'],
            'lines' => array_map(static fn (array $line): array => [
                'order_item_id' => $line['order_item_id'],
                'eligible' => $line['eligible'],
                'reason' => $line['reason'],
                'returnable_quantity' => $line['returnable_quantity'],
            ], $this->resource['lines']),
        ];
    }
}
