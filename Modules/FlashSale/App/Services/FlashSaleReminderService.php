<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\FlashSale\App\Contracts\FlashSaleMarketplaceRepositoryInterface;
use Modules\FlashSale\App\Contracts\FlashSaleReminderInterface;
use Modules\FlashSale\App\Contracts\FlashSaleReminderRepositoryInterface;
use Modules\FlashSale\App\Contracts\FlashSaleRepositoryInterface;
use Modules\FlashSale\App\Contracts\FlashSaleStorefrontInterface;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;

final class FlashSaleReminderService implements FlashSaleReminderInterface
{
    public function __construct(
        private readonly FeatureReleaseServiceInterface $features,

        private readonly FlashSaleRepositoryInterface $sales,

        private readonly FlashSaleReminderRepositoryInterface $remindersRepo,

        private FlashSaleMarketplaceRepositoryInterface $repository,
        private FlashSaleStorefrontInterface $storefront,
        private NotificationServiceInterface $notifications,
    ) {}

    public function subscription(int $tenantId, int $campaignId, int $userId, ?bool $subscribe = null): bool
    {
        abort_unless($this->remindersRepo->buyer($tenantId, $userId), 404);
        $keys = ['tenant_id' => $tenantId, 'flash_sale_id' => $campaignId, 'user_id' => $userId];
        $reminders = $this->remindersRepo->reminders($tenantId);
        $sale = $this->sales->inTenant($tenantId)->whereNotNull('published_at')->findOrFail($campaignId);
        if ($subscribe === false) {
            $reminders->where($keys)->whereNull('sent_at')->delete();

            return false;
        }

        if ($subscribe === true) {
            DB::transaction(function () use ($sale, $tenantId, $keys, $reminders): void {
                $this->repository->lockTenant($tenantId);
                abort_unless($this->features->allows($tenantId), 404);
                $current = $this->repository->campaigns($tenantId)->findOrFail($sale->id);
                abort_unless($current->phase() === 'scheduled', 422, __('flashsale::marketplace.reminder_closed'));
                $reminders->insertOrIgnore($keys + ['created_at' => now(), 'updated_at' => now()]);
            }, 3);
        }

        return $reminders->where($keys)->whereNull('sent_at')->exists();
    }

    public function deliver(int $tenantId): void
    {
        $clock = now('UTC');
        $this->repository->noticeCampaigns($clock, $tenantId)->chunkById(50, function ($sales): void {
            foreach ($sales as $sale) {
                $phase = $sale->phase();
                if ($phase === 'active') {
                    $this->staff($sale, 1, 'started');
                    if ($this->storefront->hasSellableProducts((int) $sale->tenant_id, (int) $sale->id)) {
                        $this->deliverSubscribers($sale);
                    }
                    if ($this->remindersRepo->isAllocationExhausted($sale)) {
                        $this->staff($sale, 3, 'exhausted');
                    }
                } elseif (in_array($phase, ['ended', 'cancelled'], true)) {
                    $this->staff($sale, 2, 'ended');
                }
            }
        });
    }

    private function deliverSubscribers(FlashSale $sale): void
    {
        $tenantId = (int) $sale->tenant_id;
        $campaignId = (int) $sale->id;
        $this->remindersRepo->subscribers($tenantId, $campaignId)->select('id')->chunkById(100, function ($rows) use ($tenantId, $campaignId): bool {
            foreach ($rows as $row) {
                $id = (int) $row->id;
                $continueSending = DB::transaction(function () use ($tenantId, $campaignId, $id): bool {
                    $this->repository->lockTenant($tenantId);
                    $reminder = $this->remindersRepo->subscribers($tenantId, $campaignId)->where('id', $id)->lockForUpdate()->first();
                    if (! $reminder) {
                        return true;
                    }
                    $sale = $this->repository->campaigns($tenantId)->find($campaignId);
                    if (! $sale || $sale->phase() !== 'active'
                        || ! $this->storefront->hasSellableProducts($tenantId, $campaignId)) {
                        return false;
                    }
                    $buyer = $this->remindersRepo->buyer($tenantId, (int) $reminder->user_id);
                    if (! $buyer) {
                        $this->remindersRepo->reminders($tenantId)->where('id', $id)->delete();

                        return true;
                    }
                    $slug = $sale->translate($buyer->preferable_language ?? 'en', true)?->slug ?: (string) $campaignId;
                    $this->notifications->storeFlashSaleInbox($tenantId, $buyer, $campaignId, $this->copy('live', $sale), '/flash/'.rawurlencode($slug));
                    $this->remindersRepo->reminders($tenantId)->where('id', $id)
                        ->update(['sent_at' => now(), 'updated_at' => now()]);

                    return true;
                }, 3);
                if (! $continueSending) {
                    return false;
                }
            }

            return true;
        });
    }

    private function staff(FlashSale $sale, int $kind, string $translation): void
    {
        $tenantId = (int) $sale->tenant_id;
        $campaignId = (int) $sale->id;
        $this->remindersRepo->eligibleStaff($tenantId, $campaignId, $kind)
            ->chunkById(50, function ($staff) use ($tenantId, $campaignId, $kind, $translation, $sale): void {
                foreach ($staff as $admin) {
                    if (! $admin->hasPermission('flash-sales.show')) {
                        continue;
                    }
                    DB::transaction(function () use ($admin, $tenantId, $campaignId, $kind, $translation, $sale): void {
                        $created = $this->remindersRepo->reserveNotice([
                            'tenant_id' => $tenantId, 'flash_sale_id' => $campaignId, 'tenant_admin_id' => $admin->id,
                            'kind' => $kind, 'sent_at' => now(),
                        ]);
                        if ($created) {
                            $this->notifications->storeFlashSaleInbox($tenantId, $admin, $campaignId, $this->copy($translation, $sale), '/flash-sales/'.$campaignId);
                        }
                    }, 3);
                }
            });
    }

    private function copy(string $key, FlashSale $sale): array
    {
        $copy = [];
        foreach (['en', 'ar'] as $locale) {
            $copy[$locale] = [
                'title' => __('flashsale::marketplace.notices.'.$key.'.title', [], $locale),
                'message' => __('flashsale::marketplace.notices.'.$key.'.message', ['campaign' => $sale->translate($locale, true)?->name ?? $sale->name], $locale),
            ];
        }

        return $copy;
    }
}
