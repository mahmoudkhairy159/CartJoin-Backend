<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Webhook\App\Models\TenantWebhook;

interface TenantWebhookRepositoryInterface
{
    public function registerEndpoint(array $attributes): TenantWebhook;

    public function queryForTenant(int $tenantId, array $filters = []): Builder;

    public function findForTenant(int $tenantId, int|string $id): ?TenantWebhook;

    public function queryForAdmin(array $filters = []): Builder;

    public function findForAdmin(int|string $id, bool $lock = false): ?TenantWebhook;

    public function activeForEvent(int $tenantId, string $eventType): Builder;

    public function lockTenant(int $tenantId): void;

    public function updateEndpoint(TenantWebhook $record, array $changes): void;
}
