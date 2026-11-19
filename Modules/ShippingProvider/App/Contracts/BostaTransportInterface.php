<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Modules\ShippingProvider\App\DTOs\BostaReturnPickupEvidence;

interface BostaTransportInterface
{
    public function createDelivery(int $tenantId, bool $isTest, string $key, array $payload, string $cod): array;

    public function delivery(int $tenantId, bool $isTest, string $key, string $trackingNumber): array;

    public function waybill(int $tenantId, bool $isTest, string $key, string $trackingNumber): string;

    public function returnPickupEvidence(int $tenantId, string $key, string $trackingNumber): BostaReturnPickupEvidence;
}
