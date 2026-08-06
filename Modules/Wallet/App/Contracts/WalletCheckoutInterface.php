<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrderData;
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

    /** Capture an order's hold (full, exact-once). */
    public function capture(WalletCaptureData $data): WalletCaptureResult;

    /** Release an order's hold on pre-confirmation failure/cancellation. */
    public function releaseOrder(WalletOrderReleaseData $data): void;

    /** Active authorized cart amount (major units) — read for totals. */
    public function activeAdjustmentForCart(int $tenantId, int $cartId): string;

    /**
     * User-facing cart preview adapter. Resolves the active cart's payable
     * remainder (after Loyalty/GiftCard) and delegates to preview().
     *
     * @return WalletPreviewResult
     */
    public function previewForUser(int $tenantId, int $userId, array $input): WalletPreviewResult;

    /**
     * User-facing cart apply (reserve/replace) adapter. Resolves the active
     * cart's payable remainder and delegates to reserve().
     *
     * @return WalletReservationResult
     */
    public function applyForUser(int $tenantId, int $userId, string $idempotencyKey, array $input): WalletReservationResult;

    /**
     * User-facing cart remove (release) adapter.
     */
    public function removeForUser(int $tenantId, int $userId, string $idempotencyKey): array;
}
