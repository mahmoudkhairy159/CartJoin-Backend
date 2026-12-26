<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\PayoutRepositoryInterface;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\PayoutTransferEvidence;
use Modules\Vendor\App\Models\TenantVendor;

class PayoutRepository extends CustomBaseRepository implements PayoutRepositoryInterface
{
    public function createPayout(array $attributes): Payout
    {
        return Payout::create($attributes);
    }

    public function latestNumber(int $tenantId): ?string
    {
        return Payout::where('tenant_id', $tenantId)->whereNotNull('payout_number')->orderByDesc('id')->value('payout_number');
    }

    public function persist(Payout $record): void
    {
        $record->save();
    }

    public function model(): string
    {
        return Payout::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Correlated subquery resolving the `tenant_vendors` row id for the
     * payout's vendor, within the tenant the surrounding query is already
     * scoped to. The dashboard's vendor link targets `/tenant-vendors/{id}`,
     * which takes the association id, not the `vendors.id` the rows carry.
     *
     * A subquery rather than a join: a join risks row multiplication and an
     * `id` collision with the paginator. Deliberately not a relation either —
     * a `hasOne(TenantVendor, 'vendor_id', 'vendor_id')` carries no tenant
     * scope and would resolve an arbitrary tenant's row when lazy-loaded.
     *
     * Note the mandatory `select('payouts.*')` at every call site:
     * `addSelect()` on a query whose `columns` is still null makes the
     * subquery the *only* selected column, silently emptying the payload.
     */
    private static function tenantVendorIdSubquery(int $tenantId): Builder
    {
        return TenantVendor::query()
            ->select('id')
            ->whereColumn('tenant_vendors.vendor_id', 'payouts.vendor_id')
            ->where('tenant_vendors.tenant_id', $tenantId)
            ->limit(1);
    }

    private function payoutWithReplacement(): Builder
    {
        return Payout::query()->select('payouts.*')->addSelect(['replacement_payout_id' => DB::table('payouts as replacement')
            ->select('replacement.id')->whereColumn('replacement.tenant_id', 'payouts.tenant_id')
            ->whereColumn('replacement.replaces_payout_id', 'payouts.id')->limit(1)]);
    }

    public function loadAdminReferences(Payout $payout): Payout
    {
        return $payout->loadMissing([
            'vendor.translations',
            'settlement' => fn ($query) => $query->where('settlements.tenant_id', $payout->tenant_id)
                ->select('id', 'tenant_id', 'settlement_number'),
            'currency:id,code',
        ]);
    }

    public function findScoped(int $tenantId, int $id, array $with = []): ?Payout
    {
        return $this->payoutWithReplacement()->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->addSelect(['tenant_vendor_id' => self::tenantVendorIdSubquery($tenantId)])
            ->with($with)
            ->first();
    }

    public function findScopedForVendor(int $tenantId, int $vendorId, int $id, array $with = []): ?Payout
    {
        return Payout::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('id', $id)
            ->with($with)
            ->first();
    }

    public function lockScoped(int $tenantId, int $id): ?Payout
    {
        return Payout::where('tenant_id', $tenantId)
            ->where('id', $id)
            ->lockForUpdate()
            ->first();
    }

    public function findAny(int $id, array $with = []): ?Payout
    {
        return Payout::where('id', $id)
            ->with($with)
            ->first();
    }

    public function lockAny(int $id): ?Payout
    {
        return Payout::where('id', $id)
            ->lockForUpdate()
            ->first();
    }

    public function findForSettlement(int $tenantId, int $settlementId): ?Payout
    {
        return Payout::where('tenant_id', $tenantId)
            ->where('settlement_id', $settlementId)
            ->orderByDesc('attempt_number')
            ->first();
    }

    public function lockAttempts(int $tenantId, int $settlementId): iterable
    {
        return Payout::where('tenant_id', $tenantId)->where('settlement_id', $settlementId)
            ->orderBy('id')->lockForUpdate()->get();
    }

    public function findReplacement(int $tenantId, int $payoutId): ?Payout
    {
        return Payout::query()->where('tenant_id', $tenantId)->where('replaces_payout_id', $payoutId)->first();
    }

    public function findByIdempotencyKey(int $tenantId, string $key): ?Payout
    {
        return Payout::where('tenant_id', $tenantId)
            ->where('idempotency_key', $key)
            ->first();
    }

    public function recordTransferEvidence(Payout $payout, array $evidence): void
    {
        PayoutTransferEvidence::create([
            'tenant_id' => $payout->tenant_id,
            'payout_id' => $payout->id,
            'transfer_cycle' => $payout->transfer_cycle,
        ] + $evidence);
    }

    public function transferEvidence(Payout $payout): ?PayoutTransferEvidence
    {
        return PayoutTransferEvidence::where('tenant_id', $payout->tenant_id)
            ->where('payout_id', $payout->id)
            ->where('transfer_cycle', $payout->transfer_cycle)
            ->first();
    }

    public function legacyPaidReferenceExists(string $reference): bool
    {
        // Historical receipts lack a canonical source account. Reject a possible
        // collision without disclosing the existence or identity of another tenant.
        return DB::table('payouts')->where('status', PayoutStatus::PAID->value)
            ->whereNull('evidence_outcome')
            ->whereRaw('UPPER(TRIM(transfer_reference)) = ?', [$reference])
            ->exists();
    }

    public function listScoped(int $tenantId, array $filters = [], int $perPage = 15, array $with = []): LengthAwarePaginator
    {
        return $this->payoutWithReplacement()->where('tenant_id', $tenantId)
            ->addSelect(['tenant_vendor_id' => self::tenantVendorIdSubquery($tenantId)])
            ->filter($filters)
            ->with($with)
            ->orderByDesc('created_at')
            ->paginate(ApiPagination::limit($perPage));
    }

    public function listScopedForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = []): LengthAwarePaginator
    {
        // The general payout search also matches private reconciliation notes.
        // Allow only vendor-visible fields, including the linked settlement number.
        $search = $filters['search'] ?? null;

        return Payout::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->filter(Arr::only($filters, [
                'status', 'tenantId', 'vendorId', 'settlementId', 'currencyId',
                'payoutNumber', 'transferReference', 'amountRange', 'dateRange',
                'payout_number', 'transfer_reference', 'amount_range', 'date_range',
            ]))
            ->when(is_scalar($search) && (string) $search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $match) use ($search): void {
                    $match->whereLike('provider', "%$search%")
                        ->orWhereLike('payout_number', "%$search%")
                        ->orWhereLike('transfer_reference', "%$search%")
                        ->orWhereHas('settlement', fn (Builder $settlement) => $settlement
                            ->whereColumn('settlements.tenant_id', 'payouts.tenant_id')
                            ->whereColumn('settlements.vendor_id', 'payouts.vendor_id')
                            ->whereLike('settlement_number', "%$search%"));
                });
            })
            ->with($with)
            ->orderByDesc('created_at')
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Cross-tenant list for the admin reconciliation surface.
     */
    public function listAll(array $filters = [], int $perPage = 15, array $with = []): LengthAwarePaginator
    {
        return Payout::filter($filters)
            ->with($with)
            ->orderByDesc('created_at')
            ->paginate(ApiPagination::limit($perPage));
    }
}
