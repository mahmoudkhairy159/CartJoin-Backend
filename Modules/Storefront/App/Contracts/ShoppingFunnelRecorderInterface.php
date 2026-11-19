<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Modules\Storefront\App\DTOs\ShoppingJourneyContext;

interface ShoppingFunnelRecorderInterface
{
    public function productViewed(ShoppingJourneyContext $context, int $productId, string $eventId): array;

    public function cartQuantityAdded(ShoppingJourneyContext $context, int $cartId, int $variantId, int $beforeQty, int $afterQty, ?int $frozenVendorId, string $operationKey): void;

    public function checkoutSubmitted(ShoppingJourneyContext $context, int $cartId, string $submissionKey, array $frozenVendorIds): ?int;

    public function invoicePlaced(ShoppingJourneyContext $context, ?int $submissionReceiptId, int $invoiceId, array $childOrders): void;

    public function verifiedGuestTransition(ShoppingJourneyContext $context, int $guestSessionId, int $guestUserId, int $buyerUserId, string $operation): void;
}
