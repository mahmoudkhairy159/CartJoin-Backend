<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Models\LoyaltyNotificationDelivery;
use Modules\Loyalty\App\Enums\LoyaltyNotificationDeliveryStatus;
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
        $baseQuery = \Modules\Loyalty\App\Models\LoyaltyPointLot::query()
            ->where('status', LoyaltyLotStatus::AVAILABLE->value)
            ->whereColumn('reserved_points', '<', 'remaining_points')
            ->whereNotNull('expires_at')
            ->when($tenantId, fn ($q, $t) => $q->where('tenant_id', $t));

        foreach ($offsets as $days) {
            $cutoff = now()->addDays($days);
            (clone $baseQuery)
                ->where('expires_at', '<=', $cutoff)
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
        }
    }

    private function queueReminder(int $tenantId, int $accountId, int $days, string $nextExpiryAt): void
    {
        $sourceKey = 'expiry-reminder:'.$accountId.':'.$days.':'.substr($nextExpiryAt, 0, 10);
        $templateKey = 'expiring_points';
        $account = \Modules\Loyalty\App\Models\LoyaltyAccount::query()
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
        if (! $delivery->wasRecentlyCreated) {
            return;
        }
        try {
            $this->notifications->sendToUser(
                $account->user,
                trans('loyalty::app.notifications.expiry_title'),
                trans('loyalty::app.notifications.expiry_message', ['days' => $days]),
                ['database'],
                ['tenant_id' => $tenantId, 'days' => $days, 'expires_at' => $nextExpiryAt],
            );
            $delivery->update(['status' => LoyaltyNotificationDeliveryStatus::SENT->value]);
        } catch (\Throwable $exception) {
            $delivery->update(['status' => LoyaltyNotificationDeliveryStatus::FAILED->value]);
            throw $exception;
        }
    }
}
