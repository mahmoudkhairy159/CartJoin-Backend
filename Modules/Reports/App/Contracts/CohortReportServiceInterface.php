<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

interface CohortReportServiceInterface
{
    public function read(?int $tenantId, ?int $vendorId, array $period): array;

    public function generate(?int $tenantId, ?int $vendorId, string $actorType, int $actorId, array $period): array;

    public function status(?int $tenantId, ?int $vendorId, string $id): array;

    public function process(int $id): void;

    public function export(?int $tenantId, ?int $vendorId, string $actorType, int $actorId, array $input): array;

    public function exportStatus(string $id, string $actorType, int $actorId): ?array;

    public function download(string $id, string $actorType, int $actorId): string;

    /** Same contract as download(), but null when the id is not a cohort export (generic exports share the route). */
    public function downloadOrNull(string $id, string $actorType, int $actorId): ?string;

    public function processExport(int $id): void;

    public function repair(): void;
}
