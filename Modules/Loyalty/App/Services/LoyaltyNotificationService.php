<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyNotificationDeliveryStatus;
use Modules\Loyalty\App\Queries\LoyaltyRelations;
use Modules\Notification\App\Contracts\NotificationServiceInterface;

/**
 * Transactional notification selection + deduplication by tenant + source
 * event + template, and queued safe payloads. Dedup is durable.
 */
final class LoyaltyNotificationService
{
    public function __construct(
        private readonly LoyaltyOperationsRepositoryInterface $operations,

        private readonly LoyaltyAccountRepositoryInterface $accounts,

        private LoyaltyLedgerRepositoryInterface $ledger,
        private NotificationServiceInterface $notifications,
    ) {}

    public function sendExpiryReminders(?int $tenantId): void
    {
        $offsets = array_map('intval', (array) config('loyalty.reminder_offset_days', [7, 30, 60]));
        sort($offsets);
        $baseQuery = $this->ledger->reminderLots($tenantId);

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
        $account = $this->accounts->queryForTenant($tenantId)->whereKey($accountId)->with(['user' => LoyaltyRelations::customer($tenantId, forDelivery: true)])->first();
        if ($account === null || $account->user === null) {
            return;
        }
        $delivery = $this->operations->firstOrCreateDelivery([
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
            $this->operations->updateNotificationDelivery($delivery, ['status' => LoyaltyNotificationDeliveryStatus::SENT->value]);
        } catch (\Throwable $exception) {
            $this->operations->updateNotificationDelivery($delivery, ['status' => LoyaltyNotificationDeliveryStatus::FAILED->value]);
            throw $exception;
        }
    }
}
