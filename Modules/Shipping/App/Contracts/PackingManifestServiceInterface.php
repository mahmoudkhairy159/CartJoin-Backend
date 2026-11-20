<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Enums\FulfillmentActorType;

interface PackingManifestServiceInterface
{
    public function state(int $orderId): array;

    public function events(int $orderId, ?int $beforeId = null): array;

    public function retryProjection(int $orderId, array $command): array;

    public function confirmPhysical(int $orderId, array $command): array;

    public function save(int $orderId, array $command): array;

    public function seal(int $orderId, array $command): array;

    public function reopen(int $orderId, array $command): array;

    public function voidParcel(int $orderId, array $command): array;

    /** Internal creation gate; caller must retain its database transaction. */
    public function prepareParcelCreation(int $orderId, FulfillmentActorType $surface, bool $forReplay = false): Order;
}
