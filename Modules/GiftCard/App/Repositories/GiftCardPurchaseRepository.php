<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
use Modules\GiftCard\App\Contracts\GiftCardPurchaseRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCardOffer;
use Modules\GiftCard\App\Models\GiftCardPurchase;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Refund\App\Models\Refund;
use Modules\User\App\Models\User;
use Modules\User\App\Models\UserAddress;

final class GiftCardPurchaseRepository extends TenantScopedRepository implements GiftCardPurchaseRepositoryInterface
{
    public function model(): string
    {
        return GiftCardPurchase::class;
    }

    public function offers(int $tenantId): Builder
    {
        return GiftCardOffer::query()->where('tenant_id', $tenantId);
    }

    public function createPurchase(int $tenantId, array $attributes): GiftCardPurchase
    {
        $record = new GiftCardPurchase(['tenant_id' => $tenantId] + $attributes);
        $this->persist($record);

        return $record;
    }

    public function latestChargebackReview(int $tenantId, int $purchaseId): ?object
    {
        return DB::table('gift_card_purchase_reversals')->where('tenant_id', $tenantId)
            ->where('gift_card_purchase_id', $purchaseId)->where('kind', 'chargeback-review')->latest('id')->first();
    }

    public function hasReversal(int $tenantId, string $sourceKey): bool
    {
        return DB::table('gift_card_purchase_reversals')->where('tenant_id', $tenantId)
            ->where('source_key', $sourceKey)->exists();
    }

    public function recordReversal(GiftCardPurchase $purchase, string $sourceKey, array $attributes): bool
    {
        return DB::table('gift_card_purchase_reversals')->insertOrIgnore([
            'tenant_id' => $purchase->tenant_id, 'gift_card_purchase_id' => $purchase->id, 'source_key' => $sourceKey,
            'created_at' => now(), 'updated_at' => now(),
        ] + $attributes) === 1;
    }

    public function saveOffer(GiftCardOffer $offer, array $values): void
    {
        $this->persist($offer->fill($values));
        $offer->load('currency');
    }

    public function updatePurchase(GiftCardPurchase $purchase, array $changes): void
    {
        $this->persist($purchase->fill($changes));
    }

    public function createOrder(int $tenantId, array $attributes): Order
    {
        $order = new Order(['tenant_id' => $tenantId] + $attributes);
        $this->persist($order);

        return $order;
    }

    public function createItem(Order $order, array $attributes): OrderItem
    {
        $item = $order->items()->make(['tenant_id' => $order->tenant_id] + $attributes);
        $this->persist($item);

        return $item;
    }

    public function recordBillingAddress(Order $order, UserAddress $address): void
    {
        $buyer = User::query()->findOrFail($order->user_id);
        $names = preg_split('/\s+/u', trim((string) $buyer->name), 2) ?: [];
        $this->persist($order->addresses()->make([
            'tenant_id' => $order->tenant_id, 'type' => 'billing', 'first_name' => $names[0] ?? '',
            'last_name' => $names[1] ?? '', 'phone' => $address->phone ?? $buyer->phone ?? '',
            'address_line_1' => $address->address, 'city' => City::query()->find($address->city_id)?->name ?? '',
            'state' => State::query()->find($address->state_id)?->name ?? '',
            'country' => Country::query()->find($address->country_id)?->code ?? 'EG',
            'postal_code' => $address->postal_code ?? '',
        ]));
    }

    public function purchaseOrder(GiftCardPurchase $purchase): Order
    {
        return Order::query()->where('tenant_id', $purchase->tenant_id)->whereKey($purchase->order_id)->firstOrFail();
    }

    public function invoicePayments(GiftCardPurchase $purchase): Builder
    {
        return Payment::query()->where('tenant_id', $purchase->tenant_id)->where('invoice_id', $purchase->invoice_id);
    }

    public function hasRetainedIntent(GiftCardPurchase $purchase): bool
    {
        return PaymentIntent::query()->where('tenant_id', $purchase->tenant_id)->where('invoice_id', $purchase->invoice_id)
            ->whereNotNull('provider_intent_id')->exists();
    }

    public function lockLatestRefund(GiftCardPurchase $purchase): ?Refund
    {
        return Refund::query()->where('tenant_id', $purchase->tenant_id)->where('order_id', $purchase->order_id)
            ->latest('id')->lockForUpdate()->first();
    }
}
