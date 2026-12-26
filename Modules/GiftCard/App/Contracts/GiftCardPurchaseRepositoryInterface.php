<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\GiftCard\App\Models\GiftCardOffer;
use Modules\GiftCard\App\Models\GiftCardPurchase;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Refund\App\Models\Refund;
use Modules\User\App\Models\UserAddress;

interface GiftCardPurchaseRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function offers(int $tenantId): Builder;

    public function createPurchase(int $tenantId, array $attributes): GiftCardPurchase;

    public function latestChargebackReview(int $tenantId, int $purchaseId): ?object;

    public function hasReversal(int $tenantId, string $sourceKey): bool;

    public function recordReversal(GiftCardPurchase $purchase, string $sourceKey, array $attributes): bool;

    public function saveOffer(GiftCardOffer $offer, array $values): void;

    public function updatePurchase(GiftCardPurchase $purchase, array $changes): void;

    public function createOrder(int $tenantId, array $attributes): Order;

    public function createItem(Order $order, array $attributes): OrderItem;

    public function recordBillingAddress(Order $order, UserAddress $address): void;

    public function purchaseOrder(GiftCardPurchase $purchase): Order;

    public function invoicePayments(GiftCardPurchase $purchase): Builder;

    public function hasRetainedIntent(GiftCardPurchase $purchase): bool;

    public function lockLatestRefund(GiftCardPurchase $purchase): ?Refund;
}
