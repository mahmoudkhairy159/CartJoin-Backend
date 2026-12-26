<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Storefront\App\Contracts\StockWatchRepositoryInterface;
use Modules\Storefront\App\Contracts\StockWatchServiceInterface;

final class StockWatchService implements StockWatchServiceInterface
{
    public function __construct(
        private StockWatchRepositoryInterface $repo,
        private NotificationServiceInterface $notifications,
        private FeaturePolicyServiceInterface $featurePolicies,
    ) {}

    public function watching(int $tenantId, int $userId, int $variantId): bool
    {
        return $this->repo->watching($tenantId, $userId, $variantId);
    }

    public function update(int $tenantId, int $userId, int $variantId, bool $watch): void
    {
        if (! $watch) {
            $this->repo->unsubscribe($tenantId, $userId, $variantId);

            return;
        }
        abort_unless($this->repo->variant($tenantId, $variantId), 404);
        DB::transaction(function () use ($tenantId, $userId, $variantId): void {
            $this->featurePolicies->assertAvailable($tenantId, 'customer.stock-watch.subscribe', $userId);
            $quantity = $this->repo->availableQuantity($tenantId, $variantId);
            abort_unless($quantity !== null && $quantity <= 0, 409);
            $this->repo->subscribe($tenantId, $userId, $variantId);
        }, 3);
    }

    public function notifyAvailable(int $tenantId): void
    {
        foreach ($this->repo->readyWatchIds($tenantId) as $watchId) {
            DB::transaction(function () use ($tenantId, $watchId): void {
                $row = $this->repo->lockWatch($tenantId, (int) $watchId);
                if (! $row || ($this->repo->availableQuantity($tenantId, (int) $row->variant_id) ?? 0) <= 0) {
                    return;
                }
                $variant = $this->repo->variant($tenantId, (int) $row->variant_id);
                $buyer = $this->repo->activeBuyer($tenantId, (int) $row->user_id);
                if ($variant && $buyer) {
                    $name = $variant->product->name ?: $variant->sku;
                    $translations = ['en' => ['title' => 'Back in stock', 'message' => $name.' is available again.'],
                        'ar' => ['title' => 'متوفر مجدداً', 'message' => $name.' متوفر مجدداً.']];
                    $copy = $translations[$buyer->preferable_language] ?? $translations['en'];
                    $this->notifications->sendToUser($buyer, $copy['title'], $copy['message'], ['database'], [
                        'variant_id' => $row->variant_id, 'translations' => $translations,
                        '_notification_tenant_id' => $tenantId,
                    ]);
                }
                $this->repo->consume($row);
            }, 3);
        }
    }
}
