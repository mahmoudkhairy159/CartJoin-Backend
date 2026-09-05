<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Support;

/**
 * Deterministic source-event and idempotency-key builder (T034).
 *
 * Source-event keys identify the *kind of effect* (so a replayed producer
 * event dedupes), while idempotency keys identify the *command attempt*.
 * Both are tenant-scoped via unique constraints; both must be deterministic
 * and stable across replays.
 */
final class SourceEventKeyBuilder
{
    /** A checkout hold reservation keyed by cart + attempt. */
    public static function holdReserve(int $tenantId, int $cartId, string $attemptKey): string
    {
        return "wallet:hold:reserve:{$tenantId}:{$cartId}:{$attemptKey}";
    }

    /**
     * A per-order child hold carved out of a cart-level hold at checkout
     * (multi-vendor split), keyed by the parent hold and the child's order.
     * Deterministic, so a replayed split resolves to the same children.
     */
    public static function holdSplit(int $tenantId, int $parentHoldId, int $orderId): string
    {
        return "wallet:hold:split:{$tenantId}:{$parentHoldId}:{$orderId}";
    }

    /** A checkout hold capture keyed by order id. */
    public static function holdCapture(int $tenantId, int $orderId): string
    {
        return "wallet:hold:capture:{$tenantId}:{$orderId}";
    }

    /** A checkout hold release keyed by order/cart + reason. */
    public static function holdRelease(int $tenantId, int $orderId, string $reason): string
    {
        return "wallet:hold:release:{$tenantId}:{$orderId}:{$reason}";
    }

    /** A checkout hold expiry keyed by hold id. */
    public static function holdExpire(int $tenantId, int $holdId): string
    {
        return "wallet:hold:expire:{$tenantId}:{$holdId}";
    }

    /** A manual adjustment posting keyed by adjustment id. */
    public static function adjustmentPost(int $tenantId, int $adjustmentId): string
    {
        return "wallet:adjust:post:{$tenantId}:{$adjustmentId}";
    }

    /** Refund wallet-tender restoration keyed per original allocation line. */
    public static function refundWalletRestoration(int $tenantId, int $refundId, int $orderItemId): string
    {
        return "refund:{$refundId}:wallet-restoration:{$tenantId}:{$orderItemId}";
    }

    /** Refund gateway-to-wallet destination credit keyed per refund leg. */
    public static function refundDestinationCredit(int $tenantId, int $refundId): string
    {
        return "refund:{$refundId}:wallet-destination-credit:{$tenantId}";
    }

    /** Reconciliation recovery offset keyed by case + entry. */
    public static function recoveryOffset(int $tenantId, int $caseId): string
    {
        return "wallet:recovery-offset:{$tenantId}:{$caseId}";
    }

    /**
     * Build a canonical SHA-256 payload hash from a deterministic string.
     * Components MUST be joined in a fixed order by the caller.
     */
    public static function payloadHash(string $canonical): string
    {
        return hash('sha256', $canonical);
    }
}
