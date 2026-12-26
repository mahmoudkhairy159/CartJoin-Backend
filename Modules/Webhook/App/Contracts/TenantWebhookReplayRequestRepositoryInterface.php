<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Webhook\App\Models\TenantWebhookReplayRequest;

interface TenantWebhookReplayRequestRepositoryInterface
{
    public function transition(?TenantWebhookReplayRequest $request, array $attributes): void;

    public function completeForAttempt(int $tenantId, int $deliveryId, ?int $requestId, array $attributes): void;

    public function recordReplay(array $attributes): TenantWebhookReplayRequest;

    public function forDelivery(int $tenantId, int $deliveryId): Builder;

    public function due(int $tenantId): Builder;
}
