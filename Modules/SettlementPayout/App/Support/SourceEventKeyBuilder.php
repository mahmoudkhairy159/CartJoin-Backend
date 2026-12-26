<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Support;

/**
 * Builds the deterministic source-event key for a settlement line and the
 * canonical calculation hash (REQ-058-003..005).
 *
 * The source-event key uniquely identifies one financial effect within a
 * tenant. It is built from the source kind + the source row's identity, so
 * repeated generation of the same window produces the same key — enabling
 * exactly-once line creation.
 */
final class SourceEventKeyBuilder
{
    public static function forFinancialSource(int $tenantId, string $kind, int $sourceId): string
    {
        return match ($kind) {
            'commission' => self::forCommission($tenantId, $sourceId),
            'manual_adjustment' => self::forAdjustment($tenantId, $sourceId),
            'sale', 'refund', 'refund_shipping', 'commission_reversal', 'coupon_funding', 'coupon_funding_reversal', 'price_list_funding', 'price_list_funding_reversal',
            'payout_return', 'chargeback', 'chargeback_reversal', 'seller_cod_collected', 'seller_cod_refunded' => sprintf('tenant:%d:%s:%d', $tenantId, $kind, $sourceId),
            default => throw new \InvalidArgumentException('Unsupported financial source kind.'),
        };
    }

    /**
     * Build a key for a commission source row.
     */
    public static function forCommission(int $tenantId, int $sourceId): string
    {
        return sprintf('tenant:%d:commission:%d', $tenantId, $sourceId);
    }

    /**
     * Build a key for a commission-adjustment source row.
     */
    public static function forAdjustment(int $tenantId, int $sourceId): string
    {
        return sprintf('tenant:%d:adjustment:%d', $tenantId, $sourceId);
    }

    /**
     * Build a key for a carry-forward line originating from a settlement.
     */
    public static function forCarryForward(int $tenantId, int $originSettlementId): string
    {
        return sprintf('tenant:%d:carry-forward:settlement:%d', $tenantId, $originSettlementId);
    }

    /**
     * Compute the sha256 calculation hash over the canonical ordered line
     * payload. Each line contributes [source_event_key, line_type, amount].
     * The caller MUST sort lines by source_event_key for reproducibility.
     *
     * @param  array<int, array{source_event_key: string, line_type: string, amount: string}>  $lines
     */
    public static function calculationHash(array $lines): string
    {
        $payload = array_map(fn (array $l) => sprintf(
            '%s|%s|%s',
            $l['source_event_key'],
            $l['line_type'],
            SettlementMath::normalizeScale($l['amount']),
        ), $lines);

        sort($payload);

        return hash('sha256', implode("\n", $payload));
    }
}
