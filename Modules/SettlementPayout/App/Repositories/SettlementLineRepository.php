<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\SettlementLineRepositoryInterface;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Models\SettlementLine;

class SettlementLineRepository extends CustomBaseRepository implements SettlementLineRepositoryInterface
{
    public function carryConsumed(int $tenantId, int $settlementId): bool
    {
        return SettlementLine::query()->where('tenant_id', $tenantId)->where('source_type', 'carry_forward')
            ->where('source_id', $settlementId)->where('settlement_id', '!=', $settlementId)->exists();
    }

    public function listForSettlement(int $tenantId, int $vendorId, int $currencyId, int $settlementId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return SettlementLine::query()
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->where('settlement_id', $settlementId)
            ->filter(array_intersect_key($filters, array_flip(['lineType', 'search'])))
            ->with('currency')
            ->orderBy('effective_at')
            ->orderBy('id')
            ->paginate(max(1, min(100, $perPage)));
    }

    public function amountsForSettlement(int $tenantId, int $settlementId): LazyCollection
    {
        return SettlementLine::query()
            ->where('tenant_id', $tenantId)
            ->where('settlement_id', $settlementId)
            ->select(['id', 'line_type', 'amount'])
            ->lazyById(1000);
    }

    public function model(): string
    {
        return SettlementLine::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Does a line with this deterministic source-event key already exist for
     * the tenant? (generation idempotency control — REQ-058-003).
     */
    public function existsForSourceKey(int $tenantId, string $sourceEventKey): bool
    {
        return SettlementLine::where('tenant_id', $tenantId)
            ->where('source_event_key', $sourceEventKey)
            ->exists();
    }

    /** @return array<string, SettlementLine> */
    public function acceptedSources(int $tenantId, array $sourceKeys): array
    {
        $accepted = [];
        foreach (array_chunk(array_unique($sourceKeys), 500) as $keys) {
            foreach (SettlementLine::query()->where('tenant_id', $tenantId)->whereIn('source_event_key', $keys)
                ->get(['source_event_key', 'source_type', 'source_id', 'vendor_id', 'currency_id', 'amount']) as $line) {
                $accepted[$line->source_event_key] = $line;
            }
        }

        return $accepted;
    }

    public function findCarryForwardForConsumption(int $tenantId, int $vendorId, int $currencyId, ?int $beforePeriodEnd = null): ?SettlementLine
    {
        $query = SettlementLine::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->where('line_type', SettlementLineType::CARRY_FORWARD->value)
            ->whereNull('original_settlement_line_id');

        if ($beforePeriodEnd !== null) {
            $query->where('effective_at', '<', $beforePeriodEnd);
        }

        return $query->orderBy('effective_at')->lockForUpdate()->first();
    }

    public function forSettlement(int $tenantId, int $settlementId): array
    {
        return SettlementLine::where('tenant_id', $tenantId)
            ->where('settlement_id', $settlementId)
            ->orderBy('id')
            ->get()
            ->all();
    }
}
