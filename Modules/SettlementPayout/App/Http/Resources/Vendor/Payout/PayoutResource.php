<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Vendor\Payout;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Read-only vendor view of a payout. Destination is always masked; internal
 * failure/hold audit context is omitted.
 *
 * `transfer_reference` IS exposed (as it is on the Admin and Tenant views):
 * it is the provider's reference for the transfer, which is what a vendor
 * needs in order to reconcile the payout against the deposit on their bank
 * statement. It identifies the transfer, not the destination account, so it
 * does not weaken the destination masking above.
 */
class PayoutResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'settlement_id' => $this->settlement_id,
            'payout_number' => $this->payout_number,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'name' => $this->currency->name,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            'destination_snapshot' => $this->destination_snapshot,
            'amount' => (string) $this->amount,
            'provider' => $this->provider,
            'transfer_reference' => $this->transfer_reference,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'transferred_at' => $this->transferred_at,
            'paid_at' => $this->paid_at,
        ];
    }
}
