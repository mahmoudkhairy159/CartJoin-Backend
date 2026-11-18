<?php

declare(strict_types=1);

namespace Modules\Shipping\App\DTOs;

use Carbon\CarbonImmutable;

/** Physical evidence only: this assessment never proves payment or authorizes a transition. */
final readonly class FulfillmentAssessment
{
    public function __construct(
        public bool $packingComplete,
        public bool $allDispatched,
        public bool $allDelivered,
        public bool $isTest,
        public ?CarbonImmutable $dispatchedAt,
        public ?CarbonImmutable $deliveredAt,
        public array $parcels,
        public array $blockers,
        public string $proofHash,
    ) {}
}
