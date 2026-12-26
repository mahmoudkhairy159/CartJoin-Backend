<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\ShippingWebhookReceipt;
use Modules\Shipping\App\Models\Shipment;

interface ShippingWebhookRepositoryInterface
{
    public function provider(string $code): ?ShippingProvider;

    public function lockTenant(int $tenantId): void;

    public function shipment(int $tenantId, int $id): ?Shipment;

    public function hasProviderLabel(int $tenantId, int $shipmentId, int $providerId): bool;

    public function receipt(int $tenantId, int $providerId, string $key): ?ShippingWebhookReceipt;

    public function record(Shipment $shipment, int $providerId, string $key, string $hash, array $event): ShippingWebhookReceipt;
}
