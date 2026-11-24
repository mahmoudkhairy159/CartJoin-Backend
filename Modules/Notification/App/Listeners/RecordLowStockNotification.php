<?php

declare(strict_types=1);

namespace Modules\Notification\App\Listeners;

use Modules\Inventory\App\Events\LowStockThresholdReached;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Support\NotificationCopy;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;

final readonly class RecordLowStockNotification
{
    public function __construct(
        private NotificationServiceInterface $notifications,
        private TenantAdminServiceInterface $tenantAdmins,
    ) {}

    public function handle(LowStockThresholdReached $event): void
    {
        $balance = $event->balance;
        $tenantId = (int) $balance->tenant_id;
        $operation = $event->operation ?? $event->occurredAt?->format('U.u') ?? $balance->updated_at?->format('U.u');
        $source = "inventory:{$balance->id}:low-stock:".hash('sha256', (string) $operation);
        $translations = NotificationCopy::commerce('low_stock', [
            'variant' => (int) $balance->variant_id,
            'available' => $balance->available,
        ]);

        foreach ($this->tenantAdmins->notificationRecipients($tenantId, 'inventory.balances.show') as $admin) {
            $this->notifications->sendToUser($admin, '', '', ['database', 'fcm'], [
                '_notification_tenant_id' => $tenantId,
                '_notification_source_key' => $source,
                'type' => 'low_stock',
                'variant_id' => (int) $balance->variant_id,
                'location_id' => (int) $balance->location_id,
                'url' => '/inventory/balances',
                'translations' => $translations,
            ]);
        }
    }
}
