<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrderData;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrdersData;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureData;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureResult;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderReleaseData;
use Modules\Wallet\App\DTOs\Checkout\WalletPreviewData;
use Modules\Wallet\App\DTOs\Checkout\WalletPreviewResult;
use Modules\Wallet\App\DTOs\Checkout\WalletReleaseData;
use Modules\Wallet\App\DTOs\Checkout\WalletReservationData;
use Modules\Wallet\App\DTOs\Checkout\WalletReservationResult;

/**
 * Producer-owned Wallet checkout contract (T039). Owned/bound by Wallet;
 * consumed by Cart/Order. Contract never accepts tenant from an HTTP body or
 * a client-calculated balance.
 */
interface WalletCheckoutInterface
{
    /** Side-effect-free preview. */
    public function preview(WalletPreviewData $data): WalletPreviewResult;

    /** Create or idempotently replace one active hold for a checkout attempt. */
    public function reserve(WalletReservationData $data): WalletReservationResult;

    /** Release the customer's active cart hold (idempotent). */
    public function release(WalletReleaseData $data): void;

    /** Link the active hold to the immutable order snapshot. */
    public function attachOrder(WalletAttachOrderData $data): void;

    /**
     * Split the active cart hold across N immutable order snapshots (one
     * checkout → N vendor orders). Each leg with a positive wallet amount
     * receives its own child hold + order tender row, so capture / release /
     * refund keep working per order unchanged. The legs' wallet amounts must
     * sum exactly to the hold amount; otherwise the hold is stale relative
     * to the orders' payable remainders and a tender-mismatch conflict is
     * raised (the customer re-applies Wallet). Idempotent on replay.
     */
    public function attachOrders(WalletAttachOrdersData $data): void;

    /** Capture an order's hold (full, exact-once). */
    public function capture(WalletCaptureData $data): WalletCaptureResult;

    /** Release an order's hold on pre-confirmation failure/cancellation. */
    public function releaseOrder(WalletOrderReleaseData $data): void;

    /** Verify the generation the customer saw while retaining the account and hold locks. */
    public function assertExpectedCartHold(int $tenantId, int $userId, int $currencyId, int $cartId, ?string $holdPublicId): void;

    /** Verify a positive purchased tender before presenting or creating a payment attempt. */
    public function canFundOrder(int $tenantId, int $userId, int $orderId, int $currencyId, string $amount, bool $lock = false): bool;

    /** Active authorized cart amount in major units. */
    public function activeAdjustmentForCart(int $tenantId, int $cartId, ?int $userId = null, ?int $currencyId = null): string;

    /**
     * User-facing cart preview adapter. Resolves the active cart's payable
     * remainder (after Loyalty/GiftCard) and delegates to preview().
     */
    public function previewForUser(int $tenantId, int $userId, array $input): WalletPreviewResult;

    /**
     * User-facing cart apply (reserve/replace) adapter. Resolves the active
     * cart's payable remainder and delegates to reserve().
     */
    public function applyForUser(int $tenantId, int $userId, string $idempotencyKey, array $input): WalletReservationResult;

    /**
     * User-facing cart remove (release) adapter.
     */
    public function removeForUser(int $tenantId, int $userId, string $idempotencyKey, ?string $holdPublicId = null): array;

    /** @return array{amount: string, public_id: string}|null */
    public function cartHoldSummary(int $tenantId, int $cartId): ?array;
}
