<?php

declare(strict_types=1);

namespace Modules\PriceList\App\DTOs;

final readonly class ContractBuyer
{
    public function __construct(
        public ?int $companyId,
        public ?int $locationId,
        public ?int $channelId,
    ) {}

    public function matches(?int $companyId, ?int $locationId, ?int $channelId): bool
    {
        return ($companyId === null || $companyId === $this->companyId)
            && ($locationId === null || $locationId === $this->locationId)
            && ($channelId === null || $channelId === $this->channelId);
    }
}
