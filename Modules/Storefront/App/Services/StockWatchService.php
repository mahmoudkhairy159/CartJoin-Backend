<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Storefront\App\Contracts\StockWatchServiceInterface;
use Modules\Storefront\App\Repositories\StockWatchRepository;
use Modules\User\App\Models\User;

final class StockWatchService implements StockWatchServiceInterface
{
    public function __construct(
        private StockWatchRepository $repo,
        private NotificationServiceInterface $notifications,
        private FeaturePolicyServiceInterface $featurePolicies,
    ) {}

    public function watching(int $tenantId, int $userId, int $variantId): bool
    {
        return $this->repo->forTenant($tenantId)->where('user_id', $userId)->where('variant_id', $variantId)->exists();
    }

    public function update(int $tenantId, int $userId, int $variantId, bool $watch): void
    {
        $keys = ['tenant_id' => $tenantId, 'user_id' => $userId, 'variant_id' => $variantId];
        if (! $watch) {
            $this->repo->forTenant($tenantId)->where($keys)->delete();

            return;
        }
        abort_unless($this->repo->variant($tenantId, $variantId), 404);
        DB::transaction(function () use ($tenantId, $userId, $variantId, $keys): void {
            $this->featurePolicies->assertAvailable($tenantId, 'customer.stock-watch.subscribe', $userId);
            $balance = $this->repo->balances($tenantId)->where('variant_id', $variantId)->first();
            abort_unless($balance && $balance->available <= 0, 409);
            $this->repo->forTenant($tenantId)->firstOrCreate($keys);
        }, 3);
    }

    public function notifyAvailable(int $tenantId): void
    {
        $ready = $this->repo->balances($tenantId)->whereColumn('on_hand', '>', 'reserved')->select('variant_id');
        $this->repo->forTenant($tenantId)->whereIn('variant_id', $ready)->chunkById(100, function ($watches) use ($tenantId): void {
            foreach ($watches as $watch) {
                DB::transaction(function () use ($tenantId, $watch): void {
                    $row = $this->repo->forTenant($tenantId)->lockForUpdate()->find($watch->id);
                    if (! $row) {
                        return;
                    }
                    $balance = $this->repo->balances($tenantId)->where('variant_id', $row->variant_id)->first();
                    if (! $balance || $balance->available <= 0) {
                        return;
                    }
                    $variant = $this->repo->variant($tenantId, (int) $row->variant_id);
                    $buyer = User::query()->where('blocked', 0)->where('is_active', 1)->find($row->user_id);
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
                    $row->delete();
                }, 3);
            }
        });
    }
}
