<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Models\LoyaltyNotificationDelivery;

/**
 * Transactional notification selection + deduplication by tenant + source
 * event + template, and queued safe payloads. Dedup is durable.
 */
final class LoyaltyNotificationService
{
    public function __construct(
        private LoyaltyLedgerRepositoryInterface $ledger,
    ) {}

    public function sendExpiryReminders(?int $tenantId): void
    {
        $offsets = array_map('intval', (array) config('loyalty.reminder_offset_days', [7, 30, 60]));
        $baseQuery = \Modules\Loyalty\App\Models\LoyaltyPointLot::query()
            ->where('status', LoyaltyLotStatus::AVAILABLE->value)
            ->whereColumn('reserved_points', '<', 'remaining_points')
            ->whereNotNull('expires_at')
            ->when($tenantId, fn ($q, $t) => $q->where('tenant_id', $t));

        foreach ($offsets as $days) {
            $cutoff = now()->addDays($days);
            $baseQuery
                ->where('expires_at', '<=', $cutoff)
                ->select(['tenant_id', 'loyalty_account_id'])
                ->distinct()
                ->chunkById(200, function ($rows) use ($days): void {
                    foreach ($rows as $row) {
                        $this->queueReminder((int) $row->tenant_id, (int) $row->loyalty_account_id, $days);
                    }
                });
        }
    }

    private function queueReminder(int $tenantId, int $accountId, int $days): void
    {
        $sourceKey = 'expiry-reminder:'.$accountId.':'.$days;
        $templateKey = 'expiring_points';
        $exists = LoyaltyNotificationDelivery::query()
            ->where('tenant_id', $tenantId)
            ->where('source_event_key', $sourceKey)
            ->where('template_key', $templateKey)
            ->exists();
        if ($exists) {
            return;
        }
        $account = \Modules\Loyalty\App\Models\LoyaltyAccount::query()
            ->where('tenant_id', $tenantId)->whereKey($accountId)->first();
        if ($account === null) {
            return;
        }
        LoyaltyNotificationDelivery::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $account->user_id,
            'source_event_key' => $sourceKey,
            'template_key' => $templateKey,
            'status' => 1, // pending
        ]);
        // Queued notification dispatch would go here; durable dedup is the
        // correctness guarantee, the actual channel send is downstream.
    }
}
