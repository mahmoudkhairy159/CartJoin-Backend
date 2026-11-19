<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

interface BostaBookingServiceInterface
{
    public function request(int $tenantId, int $shipmentId, int $actorId, array $input): array;

    public function show(int $tenantId, int $shipmentId): array;

    public function recover(int $tenantId, int $shipmentId, string $trackingNumber): array;

    public function withdraw(int $tenantId, int $shipmentId): array;

    public function waybill(int $tenantId, int $shipmentId): string;

    public function receive(array $payload, string $secret): void;

    public function process(int $id): void;

    public function reconcile(): void;
}
