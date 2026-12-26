<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface TenantWebhookEventRepositoryInterface
{
    public function forTenant(int $tenantId): Builder;
}
