<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\FlashSale\App\Contracts\FlashSaleReminderInterface;
use Modules\FlashSale\App\Contracts\FlashSaleStorefrontInterface;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Repositories\FlashSaleMarketplaceRepository;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

final class FlashSaleReminderService implements FlashSaleReminderInterface
{
    public function __construct(
        private FlashSaleMarketplaceRepository $repository,
        private FlashSaleStorefrontInterface $storefront,
        private NotificationServiceInterface $notifications,
    ) {}

    public function subscription(int $tenantId, int $campaignId, int $userId, ?bool $subscribe = null): bool
    {
        abort_unless($this->buyer($tenantId, $userId), 404);
        $keys = ['tenant_id' => $tenantId, 'flash_sale_id' => $campaignId, 'user_id' => $userId];
        $reminders = DB::table('flash_sale_reminders');
        $sale = FlashSale::query()->where('tenant_id', $tenantId)->whereNotNull('published_at')->findOrFail($campaignId);
        if ($subscribe === false) {
            $reminders->where($keys)->whereNull('sent_at')->delete();

            return false;
        }

        if ($subscribe === true) {
            DB::transaction(function () use ($sale, $tenantId, $keys, $reminders): void {
                $this->repository->lockTenant($tenantId);
                abort_unless(app(FeatureReleaseServiceInterface::class)->allows($tenantId), 404);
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
                    if ($this->isAllocationExhausted($sale)) {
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
        $this->subscribers($tenantId, $campaignId)->select('id')->chunkById(100, function ($rows) use ($tenantId, $campaignId): bool {
            foreach ($rows as $row) {
                $id = (int) $row->id;
                $continueSending = DB::transaction(function () use ($tenantId, $campaignId, $id): bool {
                    $this->repository->lockTenant($tenantId);
                    $reminder = $this->subscribers($tenantId, $campaignId)->where('id', $id)->lockForUpdate()->first();
                    if (! $reminder) {
                        return true;
                    }
                    $sale = $this->repository->campaigns($tenantId)->find($campaignId);
                    if (! $sale || $sale->phase() !== 'active'
                        || ! $this->storefront->hasSellableProducts($tenantId, $campaignId)) {
                        return false;
                    }
                    $buyer = $this->buyer($tenantId, (int) $reminder->user_id);
                    if (! $buyer) {
                        DB::table('flash_sale_reminders')->where('tenant_id', $tenantId)->where('id', $id)->delete();

                        return true;
                    }
                    $slug = $sale->translate($buyer->preferable_language ?? 'en', true)?->slug ?: (string) $campaignId;
                    $this->notifications->storeFlashSaleInbox($tenantId, $buyer, $campaignId, $this->copy('live', $sale), '/flash/'.rawurlencode($slug));
                    DB::table('flash_sale_reminders')->where('tenant_id', $tenantId)->where('id', $id)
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

    private function subscribers(int $tenantId, int $campaignId): Builder
    {
        return DB::table('flash_sale_reminders')->where('tenant_id', $tenantId)->where('flash_sale_id', $campaignId)->whereNull('sent_at');
    }

    private function buyer(int $tenantId, int $userId): ?User
    {
        return User::query()->whereKey($userId)->where('is_guest', 0)->where('is_active', 1)->where('blocked', 0)
            ->whereNull('deleted_by_user_at')->whereHas('tenantCustomers', fn ($link) => $link->where('tenant_id', $tenantId)
            ->where('is_active', 1)->where('blocked', 0))->first();
    }

    private function staff(FlashSale $sale, int $kind, string $translation): void
    {
        $tenantId = (int) $sale->tenant_id;
        $campaignId = (int) $sale->id;
        TenantAdmin::query()->where('tenant_id', $tenantId)->eligible()->where('branch_access_restricted', 0)->with('role')
            ->whereNotExists(fn ($notice) => $notice->selectRaw('1')->from('flash_sale_staff_notices as n')
                ->where('n.tenant_id', $tenantId)->where('n.flash_sale_id', $campaignId)->where('n.kind', $kind)
                ->whereColumn('n.tenant_admin_id', 'tenant_admins.id'))
            ->chunkById(50, function ($staff) use ($tenantId, $campaignId, $kind, $translation, $sale): void {
                foreach ($staff as $admin) {
                    if (! $admin->hasPermission('flash-sales.show')) {
                        continue;
                    }
                    DB::transaction(function () use ($admin, $tenantId, $campaignId, $kind, $translation, $sale): void {
                        $created = DB::table('flash_sale_staff_notices')->insertOrIgnore([
                            'tenant_id' => $tenantId, 'flash_sale_id' => $campaignId, 'tenant_admin_id' => $admin->id,
                            'kind' => $kind, 'sent_at' => now(),
                        ]);
                        if ($created === 1) {
                            $this->notifications->storeFlashSaleInbox($tenantId, $admin, $campaignId, $this->copy($translation, $sale), '/flash-sales/'.$campaignId);
                        }
                    }, 3);
                }
            });
    }

    private function isAllocationExhausted(FlashSale $sale): bool
    {
        $options = DB::table('flash_sale_products as p')->where('p.tenant_id', $sale->tenant_id)
            ->where('p.flash_sale_id', $sale->id)->where('p.is_active', 1)->whereNull('p.archived_at');

        return (clone $options)->exists() && ! $options->where(function (Builder $option): void {
            $option->whereNull('p.stock_limit')->orWhereRaw('p.stock_limit > p.sold_count + COALESCE((SELECT SUM(a.quantity) FROM flash_sale_allocations a WHERE a.tenant_id = p.tenant_id AND a.flash_sale_product_id = p.id AND a.status IN (1, 2)), 0)');
        })->exists();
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
