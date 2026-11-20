<?php

declare(strict_types=1);

namespace Modules\Shipping\App\DTOs;

use Carbon\CarbonImmutable;
use Modules\Shipping\App\Enums\ShipmentStatus;

/** Internal port input, constructed only after producer signature/binding/replay checks. */
final readonly class VerifiedCarrierObservation
{
    public function __construct(
        public int $tenantId,
        public int $shipmentId,
        public int $providerId,
        public int $receiptId,
        public string $eventKey,
        public string $payloadHash,
        public ShipmentStatus $status,
        public CarbonImmutable $occurredAt,
        public bool $isTest,
        public ?string $description = null,
        public ?string $location = null,
    ) {
        if (min($tenantId, $shipmentId, $providerId, $receiptId) < 1
            || ! preg_match('/^[a-f0-9]{64}$/D', $eventKey) || ! preg_match('/^[a-f0-9]{64}$/D', $payloadHash)) {
            throw new \InvalidArgumentException('A verified carrier observation requires durable scoped producer references.');
        }
    }
}
