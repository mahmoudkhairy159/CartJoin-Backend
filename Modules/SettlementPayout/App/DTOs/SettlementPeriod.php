<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\DTOs;

/**
 * Half-open UTC period [start, end) resolved from a relationship schedule.
 * The source timezone is retained for snapshot/audit purposes (DST handling).
 */
final readonly class SettlementPeriod
{
    public function __construct(
        public string $start,      // UTC ISO-8601
        public string $end,        // UTC ISO-8601, exclusive
        public string $timezone,   // source IANA timezone
    ) {}

    public function isManual(): bool
    {
        return $this->start === $this->end;
    }
}
