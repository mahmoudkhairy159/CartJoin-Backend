<?php

declare(strict_types=1);

namespace Modules\Invoice\App\DTOs;

use Carbon\CarbonImmutable;
use Modules\Invoice\App\Enums\InvoiceSeries;

final readonly class InvoiceNumberAllocation
{
    public function __construct(
        public string $number,
        public InvoiceSeries $series,
        public string $period,
        public int $ordinal,
        public int $policyVersion,
        public CarbonImmutable $issuedAt,
    ) {}

    /** @return array{sequence_series:int, sequence_period:string, sequence_ordinal:int, sequence_policy_version:int} */
    public function attributes(): array
    {
        return [
            'sequence_series' => $this->series->sequenceCode(),
            'sequence_period' => $this->period,
            'sequence_ordinal' => $this->ordinal,
            'sequence_policy_version' => $this->policyVersion,
        ];
    }
}
