<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Modules\TenantAdmin\App\Models\TenantAdmin;

interface BostaReturnPickupServiceInterface
{
    public function show(TenantAdmin $actor, int $returnId): array;

    public function queue(TenantAdmin $actor, int $returnId): array;

    public function recover(TenantAdmin $actor, int $returnId, string $tracking, int $revision): array;

    public function withdraw(TenantAdmin $actor, int $returnId): array;

    public function process(int $tenantId, int $pickupId): void;

    public function receive(array $payload, string $secret): void;

    public function reconcile(): void;
}
