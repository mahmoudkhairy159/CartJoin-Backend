<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Checkout;

/**
 * Capture an order's attached hold, posting one full checkout debit and
 * persisting per-line allocations (T037).
 *
 * @param  array<int, array{order_item_id: int, vendor_id: ?int, line_amount: string, quantity?: int}>  $items
 */
final readonly class WalletCaptureData
{
    public function __construct(
        public int $tenantId,
        public int $orderId,
        public int $currencyId,
        public string $idempotencyKey,
        public array $items = [],
        public ?string $correlationId = null,
        public bool $fromPurchasedOrder = false,
        public bool $requireExistingCapture = false,
    ) {}
}
