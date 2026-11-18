<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\DTOs;

use Modules\MarketplaceOps\App\Enums\OperationsActorType;

final readonly class OperationsContext
{
    public function __construct(
        public OperationsActorType $actorType,
        public int $actorId,
        public ?int $tenantId,
        public ?int $vendorId = null,
    ) {
        if ($actorId < 1 || ($tenantId !== null && $tenantId < 1) || ! in_array($actorType, [OperationsActorType::PLATFORM, OperationsActorType::TENANT, OperationsActorType::VENDOR], true)
            || ($actorType !== OperationsActorType::PLATFORM && (! $tenantId || $tenantId < 1))
            || ($actorType === OperationsActorType::VENDOR && (! $vendorId || $vendorId < 1))
            || ($actorType !== OperationsActorType::VENDOR && $vendorId !== null)) {
            throw new \InvalidArgumentException('Invalid authenticated operations scope.');
        }
    }

    public function requiredTenantId(): int
    {
        return $this->tenantId ?? throw new \LogicException('Select a tenant workspace.');
    }
}
