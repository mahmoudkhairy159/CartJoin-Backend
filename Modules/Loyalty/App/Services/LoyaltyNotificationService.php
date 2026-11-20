<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Enums\LoyaltyNotificationDeliveryStatus;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyNotificationDelivery;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;
use Modules\Notification\App\Contracts\NotificationServiceInterface;

/**
 * Transactional notification selection + deduplication by tenant + source
 * event + template, and queued safe payloads. Dedup is durable.
 */
final class LoyaltyNotificationService
{
    public function __construct(
        private LoyaltyLedgerRepository $ledger,
        private NotificationServiceInterface $notifications,
    ) {}

    public function sendExpiryReminders(?int $tenantId): void
    {
        $offsets = array_map('intval', (array) config('loyalty.reminder_offset_days', [7, 30, 60]));
        sort($offsets);
        $baseQuery = LoyaltyPointLot::query()
            ->where('status', LoyaltyLotStatus::AVAILABLE->value)
            ->whereColumn('reserved_points', '<', 'remaining_points')
            ->whereNotNull('expires_at')
            // Points that already lapsed are the expiry job's business, not the
            // reminder's.
            ->where('expires_at', '>', now())
            ->when($tenantId, fn ($q, $t) => $q->where('tenant_id', $t));

        // Each offset owns a half-open window ending at its own cutoff and
        // starting at the previous (smaller) offset's cutoff. A cumulative
        // `expires_at <= cutoff` made every lot match every offset, so a single
        // batch of points triggered one reminder per configured offset.
        $previousCutoff = null;
        foreach ($offsets as $days) {
            $cutoff = now()->addDays($days);
            (clone $baseQuery)
                ->where('expires_at', '<=', $cutoff)
                ->when($previousCutoff, fn ($q, $floor) => $q->where('expires_at', '>', $floor))
                ->selectRaw('MIN(id) AS id, tenant_id, loyalty_account_id, MIN(expires_at) AS next_expiry_at')
                ->groupBy('tenant_id', 'loyalty_account_id')
                ->chunkById(200, function ($rows) use ($days): void {
                    foreach ($rows as $row) {
                        $this->queueReminder(
                            (int) $row->tenant_id,
                            (int) $row->loyalty_account_id,
                            $days,
                            (string) $row->next_expiry_at,
                        );
                    }
                });
            $previousCutoff = $cutoff;
        }
    }

    private function queueReminder(int $tenantId, int $accountId, int $days, string $nextExpiryAt): void
    {
        $sourceKey = 'expiry-reminder:'.$accountId.':'.$days.':'.substr($nextExpiryAt, 0, 10);
        $templateKey = 'expiring_points';
        $account = LoyaltyAccount::query()
            ->where('tenant_id', $tenantId)->whereKey($accountId)->with('user')->first();
        if ($account === null || $account->user === null) {
            return;
        }
        $delivery = LoyaltyNotificationDelivery::query()->firstOrCreate([
            'tenant_id' => $tenantId,
            'source_event_key' => $sourceKey,
            'template_key' => $templateKey,
        ], [
            'user_id' => $account->user_id,
            'status' => LoyaltyNotificationDeliveryStatus::PENDING->value,
        ]);
        if ($delivery->status === LoyaltyNotificationDeliveryStatus::SENT) {
            return;
        }
        try {
            $this->notifications->sendToUser(
                $account->user,
                trans('loyalty::app.notifications.expiry_title'),
                trans('loyalty::app.notifications.expiry_message', ['days' => $days]),
                ['database'],
                ['_notification_tenant_id' => $tenantId, 'tenant_id' => $tenantId, 'days' => $days, 'expires_at' => $nextExpiryAt],
            );
            $delivery->update(['status' => LoyaltyNotificationDeliveryStatus::SENT->value]);
        } catch (\Throwable $exception) {
            $delivery->update(['status' => LoyaltyNotificationDeliveryStatus::FAILED->value]);
            throw $exception;
        }
    }
}
