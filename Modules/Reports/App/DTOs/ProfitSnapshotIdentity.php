<?php

declare(strict_types=1);

namespace Modules\Reports\App\DTOs;

/** Retained cache identity only: no financial values, actors or personal data. */
final readonly class ProfitSnapshotIdentity
{
    public function __construct(public int $id, public ?int $tenantId, public string $reportType,
        public string $granularity, public string $start, public string $end, public ?int $definitionVersion)
    {
        if ($id < 1 || ($tenantId !== null && $tenantId < 1)) {
            throw new \InvalidArgumentException('Invalid retained profit snapshot identity.');
        }
    }

    public function key(): array
    {
        return [$this->id, $this->tenantId, $this->reportType, $this->granularity, $this->start, $this->end];
    }
}
