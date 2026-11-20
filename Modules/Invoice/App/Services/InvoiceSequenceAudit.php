<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use App\Support\ApiPagination;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Invoice\App\Contracts\InvoiceSequenceAuditInterface;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Invoice\App\Enums\InvoiceSequenceExceptionKind as Finding;
use Modules\Invoice\App\Enums\InvoiceSeries;
use Modules\Invoice\App\Enums\SequenceDocumentType;
use Modules\Invoice\App\Repositories\InvoiceNumberingPolicyRepository;
use Modules\Invoice\App\Repositories\InvoiceSequenceAuditRepository;

final readonly class InvoiceSequenceAudit implements InvoiceSequenceAuditInterface
{
    private const MAX_ORDINAL = 4294967295;

    public function __construct(
        private InvoiceSequenceAuditRepository $repository,
        private InvoiceNumberingPolicyRepository $policy,
    ) {}

    public function refresh(int $tenantId): void
    {
        DB::transaction(function () use ($tenantId): void {
            // BE-2 item 8: the audit no longer holds the tenant row
            // FOR UPDATE while it scans (audit finding M7 — the lock
            // serialised every checkout, payment, cancel and credit note
            // behind a full ledger scan at 02:30 UTC). Number allocation and
            // policy changes still take the tenant lock themselves; this
            // read side runs on the transaction's consistent snapshot and
            // only writes findings, so a concurrently committed document at
            // worst shows up in the next nightly run.
            $now = CarbonImmutable::now('UTC');
            $baseline = InvoiceNumberingReset::tryFrom($this->repository->savedReset($tenantId) ?? 0) ?? InvoiceNumberingReset::MONTHLY;
            $active = $this->policy->active($tenantId, $now);
            $auditId = $this->repository->begin($tenantId, $now, ($active?->numbering_reset ?? $baseline)->value, $active?->version ?? 1);
            $scope = ['tenant_id' => $tenantId, 'audit_id' => $auditId];

            foreach ($this->repository->counters($tenantId)->lazyById(InvoiceSequenceAuditRepository::BATCH)->chunk(InvoiceSequenceAuditRepository::BATCH) as $batch) {
                $this->repository->stageCohorts($batch->map(static fn (object $counter): array => $scope + [
                    'series' => $counter->series,
                    'period' => $counter->period,
                    'last_number' => $counter->last_number,
                ])->values()->all());
            }
            foreach (SequenceDocumentType::cases() as $type) {
                $this->stageDocuments($scope, $type);
            }
            foreach ($this->repository->cohorts($tenantId, $auditId)->lazyById(InvoiceSequenceAuditRepository::BATCH) as $cohort) {
                $this->diagnoseCohort($cohort);
            }

            $this->repository->clearOrdinals($tenantId, $auditId);
        }, 3);
    }

    private function stageDocuments(array $scope, SequenceDocumentType $type): void
    {
        $this->repository->documents($scope['tenant_id'], $type)->chunkById(InvoiceSequenceAuditRepository::BATCH, function ($batch) use ($scope, $type): void {
            $cohorts = [];
            $documents = [];
            $exceptions = [];
            foreach ($batch as $source) {
                // BE-2 item 1: numberless DRAFT invoices are not part of any
                // sequence — skip them silently instead of reporting them as
                // UNCLASSIFIABLE_DOCUMENT findings.
                if ($source->number === null
                    && $source->sequence_series === null && $source->sequence_period === null
                    && $source->sequence_ordinal === null && $source->sequence_policy_version === null) {
                    continue;
                }
                $identity = [
                    'document_type' => $type->value,
                    'document_id' => $source->id,
                    'document_number' => $source->number,
                ];
                $position = $this->position($source, $type);
                if ($position === null) {
                    $exceptions[] = $this->finding($scope, Finding::UNCLASSIFIABLE_DOCUMENT, document: $identity);

                    continue;
                }

                [$series, $period, $ordinal] = $position;
                $cohort = $scope + ['series' => $series, 'period' => $period];
                $cohorts[$series.':'.$period] = $cohort + ['last_number' => null];
                $documents[] = $cohort + ['ordinal' => $ordinal] + $identity;
            }
            $this->repository->stageCohorts(array_values($cohorts));
            $this->repository->stageOrdinals($documents);
            $this->repository->writeExceptions($exceptions);
        });
    }

    /** @return array{string, string, int}|null */
    private function position(object $source, SequenceDocumentType $type): ?array
    {
        $series = $type === SequenceDocumentType::CREDIT_NOTE ? InvoiceSeries::CREDIT_NOTE : InvoiceSeries::tryFrom($source->series);
        if ($series === null || ($type === SequenceDocumentType::INVOICE && $series === InvoiceSeries::CREDIT_NOTE)) {
            return null;
        }

        if ($source->sequence_series === null && $source->sequence_period === null
            && $source->sequence_ordinal === null && $source->sequence_policy_version === null) {
            return $this->printedPosition($source->number, $series);
        }

        $period = $source->sequence_period;
        $ordinal = (int) $source->sequence_ordinal;
        if ((int) $source->sequence_series !== $series->sequenceCode() || ! is_string($period) || ! $this->validPeriod($period)
            || (int) $source->sequence_policy_version < 1 || $ordinal < 1 || $ordinal > self::MAX_ORDINAL) {
            return null;
        }

        return [$series->value, $period, $ordinal];
    }

    /** @return array{string, string, int}|null */
    private function printedPosition(string $number, InvoiceSeries $series): ?array
    {
        if (! preg_match('/^(INV|CN|PF)-([0-9]{6})-([0-9]{6,})$/D', $number, $parts)
            || $parts[1] !== $series->prefix() || ! $this->validPeriod($parts[2])) {
            return null;
        }

        $digits = ltrim($parts[3], '0');
        if ($digits === '' || strlen($digits) > 10 || (int) $digits > self::MAX_ORDINAL) {
            return null;
        }

        return [$series->value, $parts[2], (int) $digits];
    }

    private function validPeriod(string $period): bool
    {
        return $period === InvoiceNumberingReset::NEVER_RESET_PERIOD
            || (preg_match('/^[0-9]{4}(0[0-9]|1[0-2])$/D', $period) && substr($period, 0, 4) !== '0000');
    }

    private function diagnoseCohort(object $cohort): void
    {
        $scope = [
            'tenant_id' => $cohort->tenant_id,
            'audit_id' => $cohort->audit_id,
            'series' => $cohort->series,
            'period' => $cohort->period,
        ];
        $counter = $cohort->last_number === null ? null : (int) $cohort->last_number;
        $issued = 0;
        $count = 0;
        $nextInRange = 1;
        $afterOrdinal = 0;
        $afterId = 0;
        $firstDocument = null;
        $firstAtOrdinal = null;
        $series = InvoiceSeries::tryFrom($cohort->series);

        do {
            $size = 0;
            $exceptions = [];
            foreach ($this->repository->ordinalPage($cohort, $afterOrdinal, $afterId) as $row) {
                $size++;
                $issued++;
                $ordinal = (int) $row->ordinal;
                $identity = [
                    'document_type' => $row->document_type,
                    'document_id' => $row->document_id,
                    'document_number' => $row->document_number,
                ];
                $firstDocument ??= $identity;
                if ($ordinal === $afterOrdinal) {
                    if ($firstAtOrdinal !== null) {
                        $exceptions[] = $this->finding($scope, Finding::DUPLICATE_ORDINAL, $ordinal, $ordinal, $firstAtOrdinal);
                        $firstAtOrdinal = null;
                    }
                    $exceptions[] = $this->finding($scope, Finding::DUPLICATE_ORDINAL, $ordinal, $ordinal, $identity);
                } else {
                    $firstAtOrdinal = $identity;
                }

                if ($counter !== null && $ordinal > $counter) {
                    $exceptions[] = $this->finding($scope, Finding::OUT_OF_RANGE, $ordinal, $ordinal, $identity);
                } elseif ($counter !== null && $ordinal >= $nextInRange) {
                    if ($ordinal > $nextInRange) {
                        $exceptions[] = $this->finding($scope, Finding::MISSING_RANGE, $nextInRange, $ordinal - 1);
                    }
                    $nextInRange = $ordinal + 1;
                }

                if ($series !== null && $this->printedPosition($row->document_number, $series) !== [$cohort->series, $cohort->period, $ordinal]) {
                    $exceptions[] = $this->finding($scope, Finding::UNCLASSIFIABLE_DOCUMENT, document: $identity);
                }
                $afterOrdinal = $ordinal;
                $afterId = (int) $row->id;
            }
            $count += count($exceptions);
            $this->repository->writeExceptions($exceptions);
        } while ($size === InvoiceSequenceAuditRepository::BATCH);

        $tail = match (true) {
            $counter === null => [$this->finding($scope, Finding::MISSING_COUNTER, document: $firstDocument ?? [])],
            $issued === 0 => [$this->finding($scope, Finding::ORPHAN_COUNTER)],
            default => [],
        };
        if ($counter !== null && $nextInRange <= $counter) {
            $tail[] = $this->finding($scope, Finding::MISSING_RANGE, $nextInRange, $counter);
        }
        $this->repository->writeExceptions($tail);
        $this->repository->recordCohort($cohort, $issued, $count + count($tail));
    }

    private function finding(array $scope, Finding $kind, ?int $from = null, ?int $to = null, array $document = []): array
    {
        return $scope + $document + [
            'series' => null,
            'period' => null,
            'kind' => $kind->value,
            'ordinal_from' => $from,
            'ordinal_to' => $to,
            'document_type' => null,
            'document_id' => null,
            'document_number' => null,
        ];
    }

    public function integrity(?int $tenantId): array
    {
        return array_map(fn (object $row): array => [
            'tenant_id' => (int) $row->tenant_id,
            'series' => $row->series,
            'period' => $row->period,
            'last_number' => (int) $row->last_number,
            'expected_count' => (int) $row->issued_count,
            'issued_count' => (int) $row->issued_count,
            'counter_exists' => $row->last_number !== null,
            'gap' => (int) $row->exception_count > 0,
            'exception_count' => (int) $row->exception_count,
            'audited_at' => $this->utc($row->audited_at),
            'numbering_reset' => (int) $row->numbering_reset,
            'policy_version' => (int) $row->policy_version,
        ], $this->repository->integrity($tenantId));
    }

    public function exceptions(?int $tenantId, array $filters): array
    {
        return DB::transaction(function () use ($tenantId, $filters): array {
            $auditedAt = $this->repository->latestAudit($tenantId);
            $page = $this->repository->findExceptions($tenantId, $filters)->paginate(ApiPagination::limit($filters['per_page'] ?? 15), ['*'], 'page', $filters['page'] ?? 1);

            return [
                'findings' => [
                    'data' => array_map($this->serializeFinding(...), $page->items()),
                    'pagination' => [
                        'total' => $page->total(),
                        'per_page' => $page->perPage(),
                        'current_page' => $page->currentPage(),
                        'last_page' => $page->lastPage(),
                    ],
                ],
                'audit_pending' => $auditedAt === null,
                'audited_at' => $auditedAt === null ? null : $this->utc($auditedAt),
            ];
        });
    }

    public function document(?int $tenantId, SequenceDocumentType $type, int $id): array
    {
        $rows = array_map($this->serializeFinding(...), $this->repository->documentExceptions($tenantId, $type, $id));
        if ($rows === []) {
            throw new ModelNotFoundException;
        }

        return array_intersect_key($rows[0], array_flip([
            'tenant_id', 'document_id', 'document_type', 'document_number', 'series', 'period', 'audited_at',
        ])) + [
            'invoice_id' => $type === SequenceDocumentType::INVOICE ? $id : $this->repository->parentInvoice($rows[0]['tenant_id'], $id),
            'exceptions' => $rows,
        ];
    }

    private function serializeFinding(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'tenant_id' => (int) $row->tenant_id,
            'series' => $row->series,
            'period' => $row->period,
            'kind' => Finding::from((int) $row->kind)->wireName(),
            'ordinal_from' => $row->ordinal_from === null ? null : (int) $row->ordinal_from,
            'ordinal_to' => $row->ordinal_to === null ? null : (int) $row->ordinal_to,
            'document_type' => $row->document_type === null ? null : SequenceDocumentType::from((int) $row->document_type)->wireName(),
            'document_id' => $row->document_id === null ? null : (int) $row->document_id,
            'document_number' => $row->document_number,
            'audited_at' => $this->utc($row->audited_at),
        ];
    }

    private function utc(string $at): string
    {
        return CarbonImmutable::parse($at, 'UTC')->toISOString();
    }
}
