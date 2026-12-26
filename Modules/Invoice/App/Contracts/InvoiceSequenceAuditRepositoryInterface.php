<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Invoice\App\Enums\SequenceDocumentType;

interface InvoiceSequenceAuditRepositoryInterface
{
    public const BATCH = 100;

    public function savedReset(int $tenantId): ?int;

    public function begin(int $tenantId, CarbonImmutable $asOf, int $reset, int $version): int;

    public function counterBatches(int $tenantId): iterable;

    public function chunkDocuments(int $tenantId, SequenceDocumentType $type, callable $consume): void;

    public function stageCohorts(array $cohorts): void;

    public function stageOrdinals(array $documents): void;

    public function writeExceptions(array $exceptions): void;

    public function cohorts(int $tenantId, int $auditId): iterable;

    public function ordinalPage(object $cohort, int $afterOrdinal, int $afterId): iterable;

    public function recordCohort(object $cohort, int $issuedCount, int $exceptionCount): void;

    public function clearOrdinals(int $tenantId, int $auditId): void;

    public function integrity(?int $tenantId): array;

    public function findExceptions(?int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function documentExceptions(?int $tenantId, SequenceDocumentType $type, int $id): array;

    public function parentInvoice(int $tenantId, int $creditNoteId): ?int;

    public function latestAudit(?int $tenantId): ?string;
}
