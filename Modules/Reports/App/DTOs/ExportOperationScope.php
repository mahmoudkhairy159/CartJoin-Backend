<?php

declare(strict_types=1);

namespace Modules\Reports\App\DTOs;

final readonly class ExportOperationScope
{
    public function __construct(
        public int $actorType,
        public int $actorId,
        public ?int $tenantId,
        public ?int $vendorId,
        public bool $canReadSearch,
        public bool $canReadAudit,
    ) {}
}
