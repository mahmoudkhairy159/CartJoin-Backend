<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\Subscription\App\Contracts\BillingNoticeRepositoryInterface;
use Modules\Subscription\App\Enums\BillingNoticeChannel;
use Modules\Subscription\App\Enums\BillingNoticeDeliveryStatus as DeliveryStatus;
use Modules\Subscription\App\Enums\BillingNoticeMode;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Models\SubscriptionNotice;
use Modules\Subscription\App\Models\SubscriptionNoticeDelivery;
use Modules\Subscription\App\Models\TenantSubscription;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Prettus\Repository\Eloquent\BaseRepository;

final class BillingNoticeRepository extends BaseRepository implements BillingNoticeRepositoryInterface
{
    private const RECOVERY_BATCH_SIZE = 100;

    public function model(): string
    {
        return SubscriptionNotice::class;
    }

    public function enqueue(int $tenantId, string $key, string $action, array $data, bool $email): SubscriptionNotice
    {
        $notice = $this->model->newQuery()->lockForUpdate()->firstOrCreate(
            ['tenant_id' => $tenantId, 'source_key' => $key],
            ['action' => $action, 'data' => $data, 'email_requested' => $email],
        );
        if (! $notice->exists) {
            throw new \RuntimeException('SubscriptionNotice write was rejected.');
        }

        return $notice;
    }

    public function pending(Carbon $retryBefore, Carbon $recentSince): Collection
    {
        $forTenant = fn ($delivery) => $delivery->whereColumn('subscription_notice_deliveries.tenant_id', 'subscription_notices.tenant_id');

        return $this->model->newQuery()->whereNull('sent_at')->where('updated_at', '<=', $retryBefore)
            ->where(fn ($query) => $query
                ->where(fn ($recent) => $recent->where('created_at', '>=', $recentSince)->whereDoesntHave('deliveries', $forTenant))
                ->orWhereHas('deliveries', fn ($delivery) => $forTenant($delivery)->where('status', DeliveryStatus::PENDING))
                ->orWhere(fn ($processed) => $processed->whereHas('deliveries', $forTenant)
                    ->whereDoesntHave('deliveries', fn ($delivery) => $forTenant($delivery)->whereIn('status', [DeliveryStatus::PENDING, DeliveryStatus::SENDING]))))
            ->orderBy('updated_at')->orderBy('id')->limit(self::RECOVERY_BATCH_SIZE)->get(['id', 'tenant_id']);
    }

    public function trialsEnding(int $days): LazyCollection
    {
        $now = now();

        return TenantSubscription::query()->with('plan')->where('status', SubscriptionStatus::TRIALING)
            ->where('trial_ends_at', '>', $days === 7 ? $now->copy()->addDay() : $now)
            ->where('trial_ends_at', '<=', $now->copy()->addDays($days))->lazyById(100);
    }

    public function renewalsEnding(int $days): LazyCollection
    {
        return TenantSubscription::query()->where('status', SubscriptionStatus::ACTIVE)
            ->where('cancel_at_period_end', 0)->whereNull('prepaid_invoice_id')
            ->where('period_ends_at', '>', now())->where('period_ends_at', '<=', now()->addDays($days))
            ->lazyById(100);
    }

    public function paidGraceCandidates(): LazyCollection
    {
        $now = now();

        return TenantSubscription::query()->whereIn('status', [SubscriptionStatus::ACTIVE, SubscriptionStatus::PAST_DUE])
            ->where('cancel_at_period_end', 0)->where('period_ends_at', '<=', $now)
            ->where('paid_grace_ends_at', '>', $now)->where('paid_grace_ends_at', '<=', $now->copy()->addDay())->lazyById(100);
    }

    public function subscriptionSnapshot(int $tenantId): ?TenantSubscription
    {
        return TenantSubscription::query()->with('plan')->where('tenant_id', $tenantId)->first();
    }

    public function lockTenant(int $tenantId): void
    {
        if (DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']) === null) {
            throw new ModelNotFoundException;
        }
    }

    public function mode(int $tenantId): BillingNoticeMode
    {
        $mode = DB::table('subscription_notice_settings')->where('tenant_id', $tenantId)->value('mode');

        return $mode === null ? BillingNoticeMode::IN_APP : BillingNoticeMode::from((int) $mode);
    }

    public function delegateIds(int $tenantId): array
    {
        return DB::table('subscription_notice_delegates')->where('tenant_id', $tenantId)
            ->pluck('admin_id')->map(fn ($id): int => (int) $id)->all();
    }

    public function updateSettings(int $tenantId, BillingNoticeMode $mode, array $delegateIds): void
    {
        $now = now();
        DB::table('subscription_notice_settings')->upsert(
            ['tenant_id' => $tenantId, 'mode' => $mode->value, 'created_at' => $now, 'updated_at' => $now],
            ['tenant_id'], ['mode', 'updated_at'],
        );
        $delegates = DB::table('subscription_notice_delegates')->where('tenant_id', $tenantId);
        $delegates->whereNotIn('admin_id', $delegateIds)->delete();
        foreach ($delegateIds as $adminId) {
            DB::table('subscription_notice_delegates')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'admin_id' => $adminId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function eligibleAccounts(int $tenantId): Collection
    {
        return TenantAdmin::query()->with(['role', 'profile'])->where('tenant_id', $tenantId)
            ->where('is_active', 1)->where('blocked', 0)->whereNull('deleted_by_user_at')
            ->orderBy('name')->get();
    }

    public function eligibleAccount(int $tenantId, int $adminId): ?TenantAdmin
    {
        return TenantAdmin::query()->with(['role', 'profile'])->where('tenant_id', $tenantId)->whereKey($adminId)
            ->where('is_active', 1)->where('blocked', 0)->whereNull('deleted_by_user_at')->first();
    }

    public function addressProof(int $tenantId, int $adminId): ?object
    {
        return DB::table('subscription_notice_addresses')->where('tenant_id', $tenantId)->where('admin_id', $adminId)->first();
    }

    public function saveAddressProof(int $tenantId, int $adminId, array $data): void
    {
        DB::table('subscription_notice_addresses')->upsert(
            ['tenant_id' => $tenantId, 'admin_id' => $adminId, 'created_at' => now(), 'updated_at' => now(), ...$data],
            ['tenant_id', 'admin_id'], ['updated_at', ...array_keys($data)],
        );
    }

    public function clearAddressProof(int $tenantId, int $adminId): void
    {
        DB::table('subscription_notice_addresses')->where('tenant_id', $tenantId)->where('admin_id', $adminId)->delete();
    }

    public function removeDelegate(int $tenantId, int $adminId): void
    {
        DB::table('subscription_notice_delegates')->where('tenant_id', $tenantId)->where('admin_id', $adminId)->delete();
    }

    public function history(int $tenantId): LengthAwarePaginator
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->with(['deliveries' => fn ($query) => $query->where('tenant_id', $tenantId)->orderBy('id')])
            ->latest('id')->paginate(20);
    }

    public function lock(int $tenantId, int $id): SubscriptionNotice
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function deliveries(SubscriptionNotice $notice): Collection
    {
        return $notice->deliveries()->where('tenant_id', $notice->tenant_id)->orderBy('id')->get();
    }

    public function addDelivery(SubscriptionNotice $notice, int $adminId, BillingNoticeChannel $channel, ?string $addressHash = null): void
    {
        $delivery = $notice->deliveries()->firstOrCreate([
            'tenant_id' => $notice->tenant_id,
            'admin_id' => $adminId,
            'channel' => $channel,
        ], ['status' => DeliveryStatus::PENDING, 'address_hash' => $addressHash]);
        if (! $delivery->exists) {
            throw new \RuntimeException('SubscriptionNoticeDelivery write was rejected.');
        }
    }

    public function lockDelivery(int $tenantId, int $noticeId, int $deliveryId): SubscriptionNoticeDelivery
    {
        return SubscriptionNoticeDelivery::query()->where('tenant_id', $tenantId)->where('notice_id', $noticeId)
            ->whereKey($deliveryId)->lockForUpdate()->firstOrFail();
    }

    public function reconcileInterrupted(): void
    {
        SubscriptionNoticeDelivery::query()->where('status', DeliveryStatus::SENDING)
            ->where('updated_at', '<=', now()->subMinutes(15))->update(['status' => DeliveryStatus::UNCERTAIN]);
    }

    public function recoverableFailures(Carbon $retryBefore, Carbon $recentSince): Collection
    {
        return SubscriptionNoticeDelivery::query()->where('status', DeliveryStatus::FAILED)
            ->where('attempts', '<', 3)->where('created_at', '>=', $recentSince)->where('updated_at', '<=', $retryBefore)
            ->groupBy('tenant_id', 'notice_id')->orderByRaw('MIN(updated_at)')->orderBy('notice_id')
            ->limit(self::RECOVERY_BATCH_SIZE)->get(['notice_id as id', 'tenant_id']);
    }

    public function markProcessed(SubscriptionNotice $notice): void
    {
        if (! $notice->update(['sent_at' => now()])) {
            throw new \RuntimeException('SubscriptionNotice write was rejected.');
        }
    }

    public function reopen(SubscriptionNotice $notice): void
    {
        $notice->sent_at = null;
        if (! $notice->touch()) {
            throw new \RuntimeException('SubscriptionNotice write was rejected.');
        }
    }

    public function setDeliveryStatus(SubscriptionNoticeDelivery $delivery, DeliveryStatus $status, bool $countAttempt = false): void
    {
        if (! $delivery->update(['status' => $status, 'attempts' => $delivery->attempts + (int) $countAttempt])) {
            throw new \RuntimeException('SubscriptionNoticeDelivery write was rejected.');
        }
    }
}
