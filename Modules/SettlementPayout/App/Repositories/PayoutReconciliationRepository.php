<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use App\Support\ApiPagination;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\PayoutReconciliationRepositoryInterface;
use Modules\SettlementPayout\App\Enums\PayoutEvidenceOutcome;
use Modules\SettlementPayout\App\Enums\PayoutReconciliationEntryType;
use Modules\SettlementPayout\App\Enums\PayoutReconciliationStatus;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\PayoutReconciliationEntry;
use Modules\SettlementPayout\App\Models\PayoutReconciliationImport;
use Modules\SettlementPayout\App\Models\PayoutReconciliationReview;
use Modules\SettlementPayout\App\Models\PayoutReturnPosting;
use Modules\SettlementPayout\App\Support\PayoutBankIdentity;

final class PayoutReconciliationRepository extends CustomBaseRepository implements PayoutReconciliationRepositoryInterface
{
    public function model(): string
    {
        return PayoutReconciliationEntry::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function findImportByReference(int $tenantId, string $accountKey, string $reference): ?PayoutReconciliationImport
    {
        return PayoutReconciliationImport::where('tenant_id', $tenantId)->where('account_key', $accountKey)
            ->where('statement_reference', $reference)->first();
    }

    public function findImport(int $tenantId, int $id, bool $lock = false): PayoutReconciliationImport
    {
        $query = PayoutReconciliationImport::where('tenant_id', $tenantId)->whereKey($id);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    public function listImports(int $tenantId, int $page, int $perPage): LengthAwarePaginator
    {
        return PayoutReconciliationImport::where('tenant_id', $tenantId)->orderByDesc('id')
            ->paginate(ApiPagination::limit($perPage), ['*'], 'page', $page);
    }

    public function createImport(int $tenantId, int $actorId, array $data): PayoutReconciliationImport
    {
        return PayoutReconciliationImport::create(['tenant_id' => $tenantId, 'requested_by_id' => $actorId] + $data);
    }

    public function addEntry(PayoutReconciliationImport $import, array $entry, string $contentHash): bool
    {
        $row = $this->entries((int) $import->tenant_id)->firstOrCreate([
            'tenant_id' => $import->tenant_id,
            'account_key' => $import->account_key,
            'line_reference' => $entry['line_reference'],
            'content_hash' => $contentHash,
        ], ['import_id' => $import->id, 'status' => PayoutReconciliationStatus::QUEUED] + $entry);

        return $row->wasRecentlyCreated;
    }

    public function workForImport(PayoutReconciliationImport $import): iterable
    {
        return $this->entries((int) $import->tenant_id)->where('import_id', $import->id)->orderBy('id')->get();
    }

    public function findEntry(int $tenantId, int $id): PayoutReconciliationEntry
    {
        return $this->entries($tenantId)->findOrFail($id);
    }

    public function listEntries(int $tenantId, ?int $importId, array $filters, bool $includeAcknowledged, int $page, int $perPage): LengthAwarePaginator
    {
        $query = $this->entries($tenantId)->filter($filters);
        if ($importId !== null) {
            $query->where('import_id', $importId);
        } else {
            $query->whereNotIn('status', [PayoutReconciliationStatus::QUEUED->value, PayoutReconciliationStatus::MATCHED->value]);
            if (! $includeAcknowledged) {
                $query->whereNotExists(function (QueryBuilder $reviews): void {
                    $reviews->selectRaw('1')->from('payout_reconciliation_reviews as r')
                        ->whereColumn('r.tenant_id', 'payout_reconciliation_entries.tenant_id')
                        ->whereColumn('r.entry_id', 'payout_reconciliation_entries.id')
                        ->whereColumn('r.classification_key', 'payout_reconciliation_entries.classification_key');
                });
            }
        }

        return $query->select('payout_reconciliation_entries.*')->addSelect([
            'acknowledged_at' => DB::table('payout_reconciliation_reviews as r')
                ->whereColumn('r.tenant_id', 'payout_reconciliation_entries.tenant_id')
                ->whereColumn('r.entry_id', 'payout_reconciliation_entries.id')
                ->whereColumn('r.classification_key', 'payout_reconciliation_entries.classification_key')
                ->select('reviewed_at')->limit(1),
        ])->orderByDesc('id')->paginate(ApiPagination::limit($perPage), ['*'], 'page', $page);
    }

    public function unreconciledPayouts(int $tenantId, string $from, string $to, int $page, int $perPage): LengthAwarePaginator
    {
        return Payout::query()->where('tenant_id', $tenantId)->where('status', PayoutStatus::PAID->value)
            ->whereRaw('COALESCE(transferred_at, paid_at) >= ? AND COALESCE(transferred_at, paid_at) < ?', [$from, $to])
            ->whereNotExists(function (QueryBuilder $entries): void {
                $entries->selectRaw('1')->from('payout_reconciliation_entries as r')
                    ->whereColumn('r.tenant_id', 'payouts.tenant_id')->whereColumn('r.candidate_payout_id', 'payouts.id')
                    ->where('r.status', PayoutReconciliationStatus::MATCHED->value);
            })->orderByDesc('id')->paginate(ApiPagination::limit($perPage),
                ['id', 'payout_number', 'settlement_id', 'vendor_id', 'currency_id', 'amount', 'transfer_reference', 'transferred_at', 'paid_at'], 'page', $page);
    }

    public function peerSummary(PayoutReconciliationEntry $entry, ?int $payoutId, ?string $payoutNumber): array
    {
        $summary = $this->peers($entry, $payoutId, $payoutNumber)->toBase()
            ->selectRaw('COUNT(*) AS peer_count, MAX(id) AS latest_peer')->first();

        return ['count' => (int) $summary->peer_count, 'latest_id' => (int) $summary->latest_peer];
    }

    public function classifiedPeers(PayoutReconciliationEntry $entry, ?int $payoutId, ?string $payoutNumber): iterable
    {
        return $this->peers($entry, $payoutId, $payoutNumber)->where('status', '<>', PayoutReconciliationStatus::QUEUED->value)->lazyById(100);
    }

    private function peers(PayoutReconciliationEntry $entry, ?int $payoutId, ?string $payoutNumber): Builder
    {
        return $this->entries((int) $entry->tenant_id)->where('id', '<>', $entry->id)
            ->where(function (Builder $peer) use ($entry, $payoutId, $payoutNumber): void {
                $peer->where(fn (Builder $line) => $line->where('account_key', $entry->account_key)->where('line_reference', $entry->line_reference))
                    ->orWhere(fn (Builder $transfer) => $transfer->where('entry_type', $entry->entry_type->value)
                        ->where('transfer_reference', $entry->transfer_reference));
                if ($entry->entry_type === PayoutReconciliationEntryType::TRANSFER && $payoutId !== null && $payoutNumber !== null) {
                    $peer->orWhere(fn (Builder $payout) => $payout->where('entry_type', PayoutReconciliationEntryType::TRANSFER->value)
                        ->where(fn (Builder $identity) => $identity->where('candidate_payout_id', $payoutId)->orWhere('payout_number', $payoutNumber)));
                }
            });
    }

    public function verifiedTransfer(int $tenantId, string $reference): ?object
    {
        return DB::table('payout_transfer_evidence as e')->where('e.tenant_id', $tenantId)
            ->where('e.outcome', PayoutEvidenceOutcome::PAID->value)->where('e.transfer_identity', PayoutBankIdentity::transfer($reference))
            ->join('payouts as p', function (JoinClause $join): void {
                $join->on('p.id', '=', 'e.payout_id')->on('p.tenant_id', '=', 'e.tenant_id');
            })->join('currencies as c', 'c.id', '=', 'p.currency_id')->first([
                'p.id', 'p.payout_number', 'p.vendor_id', 'p.status', 'p.transfer_cycle', 'p.transfer_reference', 'p.transferred_at',
                'p.vendor_payout_account_id', 'p.destination_verification_version', 'p.destination_fingerprint',
                'p.currency_id', 'p.amount', 'c.code as currency_code', 'e.bank_account_fingerprint',
                'e.destination_fingerprint as reviewed_destination', 'e.currency_id as reviewed_currency',
                'e.amount as reviewed_amount', 'e.transferred_at as reviewed_time', 'e.transfer_cycle as reviewed_cycle',
            ]);
    }

    public function payoutHint(int $tenantId, ?string $number, ?string $reference): ?object
    {
        $query = DB::table('payouts')->where('tenant_id', $tenantId);
        if ($reference !== null) {
            $matches = (clone $query)->where('transfer_reference', $reference)->limit(2)->get(['id', 'payout_number']);
            if ($matches->count() === 1) {
                return $matches->first();
            }
        }

        return $number === null ? null : $query->where('payout_number', $number)->first(['id', 'payout_number']);
    }

    public function reviews(PayoutReconciliationEntry $entry): Collection
    {
        return PayoutReconciliationReview::where('tenant_id', $entry->tenant_id)->where('entry_id', $entry->id)
            ->latest('id')->limit(50)->get();
    }

    public function acknowledgedAt(PayoutReconciliationEntry $entry): ?CarbonImmutable
    {
        return PayoutReconciliationReview::where('tenant_id', $entry->tenant_id)->where('entry_id', $entry->id)
            ->where('classification_key', $entry->classification_key)->value('reviewed_at');
    }

    public function acknowledge(PayoutReconciliationEntry $entry, int $actorId, string $reason): void
    {
        PayoutReconciliationReview::firstOrCreate([
            'tenant_id' => $entry->tenant_id, 'entry_id' => $entry->id, 'classification_key' => $entry->classification_key,
        ], ['actor_id' => $actorId, 'reason' => $reason, 'reviewed_at' => now()]);
    }

    public function returnPosting(PayoutReconciliationEntry $entry): ?PayoutReturnPosting
    {
        return PayoutReturnPosting::where('tenant_id', $entry->tenant_id)->where('entry_id', $entry->id)->first();
    }

    public function returnedAmounts(int $tenantId, int $payoutId): iterable
    {
        return PayoutReturnPosting::where('tenant_id', $tenantId)->where('payout_id', $payoutId)->cursor();
    }

    public function createReturnPosting(array $data): PayoutReturnPosting
    {
        return PayoutReturnPosting::create($data);
    }

    private function entries(int $tenantId): Builder
    {
        return PayoutReconciliationEntry::query()->where('tenant_id', $tenantId);
    }

    public function persistImport(PayoutReconciliationImport $import): void
    {
        $import->save();
    }

    public function persistClassification(PayoutReconciliationEntry $entry): void
    {
        $entry->save();
    }
}
