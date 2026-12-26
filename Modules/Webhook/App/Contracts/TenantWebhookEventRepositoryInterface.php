<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Webhook\App\Models\TenantWebhookEvent;

interface TenantWebhookEventRepositoryInterface
{
    public function forTenant(int $tenantId): Builder;

    public function markPublished(TenantWebhookEvent $record, array $changes): void;

    public function reserveEvent(int $tenantId, string $key, \Closure $snapshot): TenantWebhookEvent;
}
