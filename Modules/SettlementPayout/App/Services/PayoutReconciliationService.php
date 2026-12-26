<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\SettlementPayout\App\Contracts\PayoutReconciliationRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\PayoutReconciliationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\Enums\PayoutReconciliationEntryType as EntryType;
use Modules\SettlementPayout\App\Enums\PayoutReconciliationStatus as Status;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Exceptions\PayoutReconciliationConflictException;
use Modules\SettlementPayout\App\Jobs\ClassifyPayoutReconciliationImport;
use Modules\SettlementPayout\App\Models\PayoutReconciliationEntry;
use Modules\SettlementPayout\App\Models\PayoutReconciliationImport;
use Modules\SettlementPayout\App\Models\PayoutReturnPosting;
use Modules\SettlementPayout\App\Support\PayoutBankIdentity;
use Modules\SettlementPayout\App\Support\SettlementMath;

final readonly class PayoutReconciliationService implements PayoutReconciliationServiceInterface
{
    public function __construct(
        private PayoutReconciliationRepositoryInterface $repository,
        private SettlementRepositoryInterface $settlements,
        private TenantContextInterface $context,
    ) {}

    public function import(int $tenantId, int $actorId, array $statement): PayoutReconciliationImport
    {
        $this->assertScope($tenantId);
        $account = strtoupper(trim($statement['bank_account_reference']));
        $accountKey = hash('sha256', $account);
        $reference = strtoupper($statement['statement_reference']);
        $entries = array_map($this->normalizeEntry(...), $statement['rows']);
        $keys = array_map($this->hash(...), $entries);
        $ordered = $keys;
        sort($ordered, SORT_STRING);
        $contentHash = $this->hash($ordered);

        return DB::transaction(function () use ($tenantId, $actorId, $account, $accountKey, $reference, $entries, $keys, $contentHash): PayoutReconciliationImport {
            $this->settlements->lockTenant($tenantId);
            $import = $this->repository->findImportByReference($tenantId, $accountKey, $reference);
            if ($import !== null) {
                if (! hash_equals($import->content_hash, $contentHash)) {
                    throw new PayoutReconciliationConflictException(__('settlementpayout::app.reconciliation.statement-conflict'));
                }

                return $import;
            }

            $import = $this->repository->createImport($tenantId, $actorId, [
                'account_key' => $accountKey, 'account_reference' => $account, 'statement_reference' => $reference,
                'content_hash' => $contentHash, 'row_count' => count($entries),
            ]);
            $replayed = 0;
            foreach ($entries as $index => $entry) {
                if (! $this->repository->addEntry($import, $entry, $keys[$index])) {
                    $replayed++;
                }
            }
            $import->replayed_rows = $replayed;
            if ($replayed === count($entries)) {
                $import->completed_at = now();
            } else {
                $this->dispatch($tenantId, $import->id, $import->dispatch_version);
            }
            $this->repository->persistImport($import);

            return $import;
        }, 3);
    }

    public function findImport(int $tenantId, int $id): PayoutReconciliationImport
    {
        $this->assertScope($tenantId);

        return $this->repository->findImport($tenantId, $id);
    }

    public function listImports(int $tenantId, array $filters): LengthAwarePaginator
    {
        $this->assertScope($tenantId);

        return $this->repository->listImports($tenantId, (int) ($filters['page'] ?? 1), (int) ($filters['per_page'] ?? 15));
    }

    public function retryImport(int $tenantId, int $id): PayoutReconciliationImport
    {
        $this->assertScope($tenantId);

        return DB::transaction(function () use ($tenantId, $id): PayoutReconciliationImport {
            $this->settlements->lockTenant($tenantId);
            $import = $this->repository->findImport($tenantId, $id, lock: true);
            if ($import->completed_at === null) {
                $import->failed_at = null;
                $import->dispatch_version++;
                $this->repository->persistImport($import);
                $this->dispatch($tenantId, $id, $import->dispatch_version);
            }

            return $import;
        }, 3);
    }

    public function listEntries(int $tenantId, ?int $importId, array $filters): LengthAwarePaginator
    {
        $this->assertScope($tenantId);
        if ($importId !== null) {
            $this->repository->findImport($tenantId, $importId);
        }
        $conditions = array_intersect_key($filters, array_flip(['status', 'entry_type']));

        return $this->repository->listEntries($tenantId, $importId, array_map('intval', $conditions),
            (bool) ($filters['include_acknowledged'] ?? false), (int) ($filters['page'] ?? 1), (int) ($filters['per_page'] ?? 15));
    }

    public function listUnreconciledPayouts(int $tenantId, array $filters): LengthAwarePaginator
    {
        $this->assertScope($tenantId);

        return $this->repository->unreconciledPayouts($tenantId, $filters['from'].' 00:00:00', $filters['to'].' 00:00:00',
            (int) ($filters['page'] ?? 1), (int) ($filters['per_page'] ?? 15));
    }

    public function detail(int $tenantId, int $id): array
    {
        $this->assertScope($tenantId);
        $entry = $this->repository->findEntry($tenantId, $id);

        $entry->setAttribute('acknowledged_at', $this->repository->acknowledgedAt($entry));

        return ['entry' => $entry, 'reviews' => $this->repository->reviews($entry), 'return_posting' => $this->repository->returnPosting($entry)];
    }

    public function recheck(int $tenantId, int $id): array
    {
        $this->assertScope($tenantId);

        return DB::transaction(function () use ($tenantId, $id): array {
            $this->settlements->lockTenant($tenantId);
            $entry = $this->repository->findEntry($tenantId, $id);
            if ($entry->status === Status::QUEUED) {
                throw new PayoutReconciliationConflictException(__('settlementpayout::app.reconciliation.entry-queued'));
            }
            $this->classifyWithPeers($entry);

            return $this->detail($tenantId, $id);
        }, 3);
    }

    public function acknowledge(int $tenantId, int $id, int $actorId, string $version, string $reason): array
    {
        $this->assertScope($tenantId);

        return DB::transaction(function () use ($tenantId, $id, $actorId, $version, $reason): array {
            $this->settlements->lockTenant($tenantId);
            $entry = $this->repository->findEntry($tenantId, $id);
            $reason = trim(strip_tags($reason));
            if (! $entry->status->needsReview() || $entry->classification_key === null || $reason === '') {
                throw new PayoutReconciliationConflictException(__('settlementpayout::app.reconciliation.cannot-acknowledge'));
            }
            if (! hash_equals($entry->classification_key, $version)) {
                throw new PayoutReconciliationConflictException(__('settlementpayout::app.reconciliation.stale-classification'));
            }
            $this->repository->acknowledge($entry, $actorId, $reason);

            return $this->detail($tenantId, $id);
        }, 3);
    }

    public function postReturn(int $tenantId, int $id, int $actorId, string $version, string $reason): PayoutReturnPosting
    {
        $this->assertScope($tenantId);

        return DB::transaction(function () use ($tenantId, $id, $actorId, $version, $reason): PayoutReturnPosting {
            $this->settlements->lockTenant($tenantId);
            $entry = $this->repository->findEntry($tenantId, $id);
            $existing = $this->repository->returnPosting($entry);
            if ($existing !== null) {
                return $existing;
            }
            $import = $this->repository->findImport($tenantId, (int) $entry->import_id);
            $reason = trim(strip_tags($reason));
            if ($entry->status !== Status::RETURNED || $entry->classification_key !== $version || $reason === ''
                || (int) $import->requested_by_id === $actorId || $entry->original_transfer_reference === null) {
                throw new PayoutReconciliationConflictException(__('settlementpayout::app.reconciliation.unverified-return'));
            }

            $proof = $this->repository->verifiedTransfer($tenantId, $entry->original_transfer_reference);
            $duplicates = $this->repository->peerSummary($entry, null, null);
            if ($proof === null || $duplicates['count'] !== 0 || $this->findings($entry, $proof, $import->account_reference) !== []) {
                throw new PayoutReconciliationConflictException(__('settlementpayout::app.reconciliation.unverified-return'));
            }
            $amount = $entry->amount;
            foreach ($this->repository->returnedAmounts($tenantId, (int) $proof->id) as $prior) {
                $amount = SettlementMath::add($amount, $prior->amount);
            }
            if (SettlementMath::cmp($amount, (string) $proof->amount) > 0) {
                throw new PayoutReconciliationConflictException(__('settlementpayout::app.reconciliation.return-exceeds-payout'));
            }

            return $this->repository->createReturnPosting([
                'tenant_id' => $tenantId, 'entry_id' => $entry->id, 'payout_id' => $proof->id, 'vendor_id' => $proof->vendor_id,
                'currency_id' => $proof->currency_id, 'transfer_reference' => $entry->transfer_reference,
                'amount' => $entry->amount, 'effective_at' => $entry->occurred_at, 'recorded_at' => now(),
                'reviewed_by_id' => $actorId, 'reason' => $reason,
            ]);
        }, 3);
    }

    public function process(int $tenantId, int $importId, int $dispatchVersion): void
    {
        $this->assertScope($tenantId);
        DB::transaction(function () use ($tenantId, $importId, $dispatchVersion): void {
            $this->settlements->lockTenant($tenantId);
            $import = $this->repository->findImport($tenantId, $importId, lock: true);
            if ($import->dispatch_version !== $dispatchVersion || $import->completed_at !== null || $import->failed_at !== null) {
                return;
            }
            foreach ($this->repository->workForImport($import) as $entry) {
                $this->classifyWithPeers($entry, $import->account_reference);
            }
            $import->completed_at = now();
            $this->repository->persistImport($import);
        }, 3);
    }

    public function markFailed(int $tenantId, int $importId, int $dispatchVersion): void
    {
        $this->assertScope($tenantId);
        DB::transaction(function () use ($tenantId, $importId, $dispatchVersion): void {
            $this->settlements->lockTenant($tenantId);
            $import = $this->repository->findImport($tenantId, $importId, lock: true);
            if ($import->dispatch_version === $dispatchVersion && $import->completed_at === null && $import->failed_at === null) {
                $import->failed_at = now();
                $this->repository->persistImport($import);
            }
        }, 3);
    }

    private function classifyWithPeers(PayoutReconciliationEntry $entry, ?string $account = null): void
    {
        $identity = $this->candidate($entry);
        $summary = $this->repository->peerSummary($entry, $identity['id'], $identity['number']);
        $this->classify($entry, $identity, $summary, $account);

        // Later uploads can reopen earlier matches or acknowledgments for the same movement.
        foreach ($this->repository->classifiedPeers($entry, $identity['id'], $identity['number']) as $peer) {
            $peerIdentity = $this->candidate($peer);
            $peerSummary = $this->repository->peerSummary($peer, $peerIdentity['id'], $peerIdentity['number']);
            $this->classify($peer, $peerIdentity, $peerSummary);
        }
    }

    private function candidate(PayoutReconciliationEntry $entry): array
    {
        $reference = $entry->entry_type === EntryType::TRANSFER ? $entry->transfer_reference : $entry->original_transfer_reference;
        $evidence = $reference === null ? null : $this->repository->verifiedTransfer((int) $entry->tenant_id, $reference);
        $payout = $evidence ?? $this->repository->payoutHint((int) $entry->tenant_id, $entry->payout_number, $reference);

        return ['id' => $payout === null ? null : (int) $payout->id, 'number' => $payout?->payout_number, 'evidence' => $evidence];
    }

    private function classify(PayoutReconciliationEntry $entry, array $identity, array $peerSummary, ?string $account = null): void
    {
        if ($peerSummary['count'] > 0) {
            $status = Status::DUPLICATE;
            $findings = ['repeated_bank_entry_or_payout'];
        } elseif ($entry->entry_type === EntryType::RETURNED) {
            $status = Status::RETURNED;
            $findings = $this->findings($entry, $identity['evidence'], $account);
        } elseif ($identity['evidence'] === null) {
            $status = Status::UNMATCHED;
            $findings = ['verified_payout_evidence_missing'];
        } else {
            $findings = $this->findings($entry, $identity['evidence'], $account);
            $status = match (true) {
                $findings === [] => Status::MATCHED,
                $findings === ['payout_not_recorded_paid'] => Status::UNMATCHED,
                default => Status::MISMATCH,
            };
        }

        $key = $this->hash([$status->value, $identity['id'], $findings, $peerSummary]);
        if ($entry->classification_key === $key) {
            return;
        }
        $entry->status = $status;
        $entry->findings = $findings;
        $entry->candidate_payout_id = $identity['id'];
        $entry->classification_key = $key;
        $entry->classified_at = now();
        $this->repository->persistClassification($entry);
    }

    private function findings(PayoutReconciliationEntry $entry, ?object $proof, ?string $account): array
    {
        $returned = $entry->entry_type === EntryType::RETURNED;
        if ($proof === null) {
            return [$returned && $entry->original_transfer_reference === null ? 'original_transfer_reference_missing' : 'verified_payout_evidence_missing'];
        }
        $account ??= $this->repository->findImport((int) $entry->tenant_id, (int) $entry->import_id)->account_reference;
        $findings = [];
        $reference = $returned ? $entry->original_transfer_reference : $entry->transfer_reference;
        if ((int) $proof->status !== PayoutStatus::PAID->value) {
            $findings[] = 'payout_not_recorded_paid';
        } elseif ((int) $proof->transfer_cycle !== (int) $proof->reviewed_cycle
            || strtoupper(trim((string) $proof->transfer_reference)) !== $reference
            || $proof->transferred_at !== $proof->reviewed_time) {
            $findings[] = 'payout_record_mismatch';
        }
        if (! PayoutBankIdentity::matches($proof->bank_account_fingerprint, [$account])) {
            $findings[] = 'funding_account_mismatch';
        }
        if (strtoupper($proof->currency_code) !== $entry->currency_code || (int) $proof->currency_id !== (int) $proof->reviewed_currency) {
            $findings[] = 'currency_mismatch';
        }
        $amountComparison = $proof->reviewed_amount === null ? null : SettlementMath::cmp($entry->amount, (string) $proof->reviewed_amount);
        if ($amountComparison === null || SettlementMath::cmp((string) $proof->amount, (string) $proof->reviewed_amount) !== 0
            || ($returned ? $amountComparison > 0 : $amountComparison !== 0)) {
            $findings[] = 'amount_mismatch';
        }
        if ((! $returned || $entry->destination_reference !== null) && ($entry->destination_reference === null
            || $proof->destination_fingerprint !== $proof->reviewed_destination
            || ! PayoutBankIdentity::matches($proof->destination_fingerprint,
                [(int) $proof->vendor_payout_account_id, $proof->destination_verification_version, $entry->destination_reference]))) {
            $findings[] = 'destination_mismatch';
        }
        if ($proof->reviewed_time === null || ($returned
            ? $entry->getRawOriginal('occurred_at') < $proof->reviewed_time
            : $entry->getRawOriginal('occurred_at') !== $proof->reviewed_time)) {
            $findings[] = 'transfer_time_mismatch';
        }
        if ($entry->payout_number !== null && strtoupper((string) $proof->payout_number) !== $entry->payout_number) {
            $findings[] = 'payout_number_mismatch';
        }

        return $findings;
    }

    private function normalizeEntry(array $entry): array
    {
        return [
            'line_reference' => strtoupper($entry['line_reference']),
            'transfer_reference' => strtoupper($entry['transfer_reference']),
            'original_transfer_reference' => isset($entry['original_transfer_reference']) ? strtoupper($entry['original_transfer_reference']) : null,
            'payout_number' => isset($entry['payout_number']) ? strtoupper($entry['payout_number']) : null,
            'destination_reference' => $entry['destination_reference'] ?? null,
            'currency_code' => strtoupper($entry['currency_code']),
            'amount' => SettlementMath::normalizeScale($entry['amount']),
            'occurred_at' => CarbonImmutable::parse($entry['occurred_at'], 'UTC')->utc()->format('Y-m-d H:i:s'),
            'entry_type' => ($entry['type'] === 'transfer' ? EntryType::TRANSFER : EntryType::RETURNED)->value,
        ];
    }

    private function dispatch(int $tenantId, int $id, int $dispatchVersion): void
    {
        DB::afterCommit(static function () use ($tenantId, $id, $dispatchVersion): void {
            try {
                ClassifyPayoutReconciliationImport::dispatch($tenantId, $id, $dispatchVersion);
            } catch (\Throwable $error) {
                Log::warning('Payout reconciliation import awaits dispatch retry.', [
                    'tenant_id' => $tenantId, 'import_id' => $id, 'dispatch_version' => $dispatchVersion, 'error_class' => $error::class,
                ]);
            }
        });
    }

    private function hash(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    private function assertScope(int $tenantId): void
    {
        abort_unless($tenantId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
    }
}
