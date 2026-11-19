<?php

declare(strict_types=1);

namespace Modules\Storefront\App\DTOs;

use Modules\Storefront\App\Enums\ShoppingMeasurementActor;

/** Internal trusted request context. Never serialize into a public resource or log. */
final readonly class ShoppingJourneyContext
{
    public function __construct(public int $tenantId, public int $journeyId, public ShoppingMeasurementActor $actor, public ?int $principalId, public ?int $ownerUserId, public ?int $guestSessionId, public string $principalHash, public ShoppingMeasurementState $state = new ShoppingMeasurementState) {}
}
