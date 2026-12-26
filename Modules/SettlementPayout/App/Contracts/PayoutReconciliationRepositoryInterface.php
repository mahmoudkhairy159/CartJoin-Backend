<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\SettlementPayout\App\Models\PayoutReconciliationEntry;
use Modules\SettlementPayout\App\Models\PayoutReconciliationImport;
use Modules\SettlementPayout\App\Models\PayoutReturnPosting;

interface PayoutReconciliationRepositoryInterface
{
    public function findImportByReference(int $tenantId, string $accountKey, string $reference): ?PayoutReconciliationImport;

    public function findImport(int $tenantId, int $id, bool $lock = false): PayoutReconciliationImport;

    public function listImports(int $tenantId, int $page, int $perPage): LengthAwarePaginator;

    public function createImport(int $tenantId, int $actorId, array $data): PayoutReconciliationImport;

    public function addEntry(PayoutReconciliationImport $import, array $entry, string $contentHash): bool;

    public function workForImport(PayoutReconciliationImport $import): iterable;

    public function findEntry(int $tenantId, int $id): PayoutReconciliationEntry;

    public function listEntries(int $tenantId, ?int $importId, array $filters, bool $includeAcknowledged, int $page, int $perPage): LengthAwarePaginator;

    public function unreconciledPayouts(int $tenantId, string $from, string $to, int $page, int $perPage): LengthAwarePaginator;

    /** @return array{count: int, latest_id: int} */
    public function peerSummary(PayoutReconciliationEntry $entry, ?int $payoutId, ?string $payoutNumber): array;

    public function classifiedPeers(PayoutReconciliationEntry $entry, ?int $payoutId, ?string $payoutNumber): iterable;

    public function verifiedTransfer(int $tenantId, string $reference): ?object;

    public function payoutHint(int $tenantId, ?string $number, ?string $reference): ?object;

    public function reviews(PayoutReconciliationEntry $entry): Collection;

    public function acknowledgedAt(PayoutReconciliationEntry $entry): ?CarbonImmutable;

    public function acknowledge(PayoutReconciliationEntry $entry, int $actorId, string $reason): void;

    public function returnPosting(PayoutReconciliationEntry $entry): ?PayoutReturnPosting;

    public function returnedAmounts(int $tenantId, int $payoutId): iterable;

    public function createReturnPosting(array $data): PayoutReturnPosting;

    public function persistImport(PayoutReconciliationImport $import): void;

    public function persistClassification(PayoutReconciliationEntry $entry): void;
}
