<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

interface ReportGeneratorInterface
{
    public function key(): string;

    public function generate(?int $tenantId, ?int $vendorId, string $periodStart, string $periodEnd): array;
}
