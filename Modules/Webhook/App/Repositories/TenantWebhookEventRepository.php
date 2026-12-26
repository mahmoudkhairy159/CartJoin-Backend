<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Webhook\App\Contracts\TenantWebhookEventRepositoryInterface;
use Modules\Webhook\App\Models\TenantWebhookEvent;

final class TenantWebhookEventRepository extends CustomBaseRepository implements TenantWebhookEventRepositoryInterface
{
    public function model(): string
    {
        return TenantWebhookEvent::class;
    }

    public function forTenant(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId);
    }
}
