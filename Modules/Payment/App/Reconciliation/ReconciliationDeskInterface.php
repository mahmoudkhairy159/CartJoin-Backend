<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

interface ReconciliationDeskInterface
{
    public function index(string $area, ?int $tenantId, array $filters, bool $review, bool $replace): array;

    public function show(string $area, ?int $tenantId, string $publicId, bool $review, bool $replace): array;

    public function command(string $area, int $tenantId, string $publicId, int $actorId, string $action,
        array $input, bool $review, bool $replace): array;
}
