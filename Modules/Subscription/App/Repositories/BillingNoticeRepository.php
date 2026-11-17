<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Modules\Subscription\App\Models\SubscriptionNotice;
use Modules\Subscription\App\Models\TenantSubscription;
use Prettus\Repository\Eloquent\BaseRepository;

final class BillingNoticeRepository extends BaseRepository
{
    public function model(): string
    {
        return SubscriptionNotice::class;
    }

    public function enqueue(int $tenantId, string $key, string $action, array $data): SubscriptionNotice
    {
        return $this->model->newQuery()->firstOrCreate(['tenant_id' => $tenantId, 'source_key' => $key], ['action' => $action, 'data' => $data]);
    }

    public function pending(): array
    {
        return $this->model->newQuery()->whereNull('sent_at')->where('created_at', '>=', now()->subDay())->get(['id', 'tenant_id'])->all();
    }

    public function trialsEnding(int $days): array
    {
        return TenantSubscription::query()->where('status', 1)->whereDate('trial_ends_at', now()->addDays($days)->toDateString())->get(['tenant_id', 'trial_ends_at'])->all();
    }

    public function lock(int $tenantId, int $id): SubscriptionNotice
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($id)->lockForUpdate()->firstOrFail();
    }
}
