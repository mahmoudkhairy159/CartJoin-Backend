<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use Modules\Subscription\App\Enums\BillingNoticeChannel;
use Modules\Subscription\App\Enums\BillingNoticeDeliveryStatus as DeliveryStatus;
use Modules\Subscription\App\Enums\BillingNoticeMode;
use Modules\Subscription\App\Models\SubscriptionNotice;
use Modules\Subscription\App\Models\SubscriptionNoticeDelivery;
use Modules\Subscription\App\Models\TenantSubscription;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface BillingNoticeRepositoryInterface
{
    public function enqueue(int $tenantId, string $key, string $action, array $data, bool $email): SubscriptionNotice;

    public function pending(Carbon $retryBefore, Carbon $recentSince): Collection;

    public function trialsEnding(int $days): LazyCollection;

    public function renewalsEnding(int $days): LazyCollection;

    public function paidGraceCandidates(): LazyCollection;

    public function subscriptionSnapshot(int $tenantId): ?TenantSubscription;

    public function lockTenant(int $tenantId): void;

    public function mode(int $tenantId): BillingNoticeMode;

    public function delegateIds(int $tenantId): array;

    public function updateSettings(int $tenantId, BillingNoticeMode $mode, array $delegateIds): void;

    public function eligibleAccounts(int $tenantId): Collection;

    public function eligibleAccount(int $tenantId, int $adminId): ?TenantAdmin;

    public function addressProof(int $tenantId, int $adminId): ?object;

    public function saveAddressProof(int $tenantId, int $adminId, array $data): void;

    public function history(int $tenantId): LengthAwarePaginator;

    public function lock(int $tenantId, int $id): SubscriptionNotice;

    public function deliveries(SubscriptionNotice $notice): Collection;

    public function addDelivery(SubscriptionNotice $notice, int $adminId, BillingNoticeChannel $channel, ?string $addressHash = null): void;

    public function lockDelivery(int $tenantId, int $noticeId, int $deliveryId): SubscriptionNoticeDelivery;

    public function reconcileInterrupted(): void;

    public function recoverableFailures(Carbon $retryBefore, Carbon $recentSince): Collection;

    public function markProcessed(SubscriptionNotice $notice): void;

    public function reopen(SubscriptionNotice $notice): void;

    public function setDeliveryStatus(SubscriptionNoticeDelivery $delivery, DeliveryStatus $status, bool $countAttempt = false): void;
}
