<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\DTOs;

final readonly class BostaReturnPickupEvidence
{
    /**
     * `manualReleaseConfirmed` requires authoritative evidence that the identified pickup cannot collect the parcel.
     * A generic cancellation status, missing response, or lookup error is insufficient.
     */
    public function __construct(public array $delivery, public bool $manualReleaseConfirmed = false) {}
}
