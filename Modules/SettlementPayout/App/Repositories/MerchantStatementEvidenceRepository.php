<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\MerchantStatementEvidenceRepositoryInterface;
use Modules\SettlementPayout\App\Models\MerchantStatementReconciliation;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\SettlementLine;

final class MerchantStatementEvidenceRepository extends CustomBaseRepository implements MerchantStatementEvidenceRepositoryInterface
{
    public function model(): string
    {
        return MerchantStatementReconciliation::class;
    }

    public function available(): bool
    {
        return Schema::hasTable('merchant_statement_rollout') && Schema::hasTable('merchant_statement_origins')
            && Schema::hasTable('merchant_statement_reconciliations');
    }

    public function rolloutAt(): ?string
    {
        return $this->available() ? DB::table('merchant_statement_rollout')->where('id', 1)->value('recorded_at') : null;
    }

    public function retainOrigin(array $row): void
    {
        DB::table('merchant_statement_origins')->insertOrIgnore($row);
    }

    public function retainReceipt(array $row): void
    {
        DB::table('merchant_statement_reconciliations')->insertOrIgnore($row);
    }

    public function origin(int $tenantId, int $statementId): ?object
    {
        return DB::table('merchant_statement_origins')->where('tenant_id', $tenantId)->where('statement_id', $statementId)->first();
    }

    public function receipt(int $tenantId, int $statementId): ?object
    {
        return DB::table('merchant_statement_reconciliations')->where('tenant_id', $tenantId)->where('statement_id', $statementId)->first();
    }

    public function statement(int $tenantId, int $statementId): ?Settlement
    {
        return Settlement::query()->where('tenant_id', $tenantId)->whereKey($statementId)->lockForUpdate()->first();
    }

    public function lines(int $tenantId, int $statementId): Collection
    {
        return SettlementLine::query()->where('tenant_id', $tenantId)->where('settlement_id', $statementId)->orderBy('id')->get();
    }

    public function firstReceipt(int $tenantId, int $vendorId, CarbonImmutable $from, CarbonImmutable $asOf): ?object
    {
        return $this->receiptWindow($tenantId, $vendorId, $from, $asOf)->where('is_test', 0)->where('provenance_known', 1)
            ->orderBy('occurred_at')->orderBy('id')->first();
    }

    public function diagnostics(int $tenantId, int $vendorId, CarbonImmutable $from, CarbonImmutable $asOf): array
    {
        $query = $this->receiptWindow($tenantId, $vendorId, $from, $asOf);
        $unknown = (clone $query)->where('provenance_known', 0)->count();
        $test = (clone $query)->where('is_test', 1)->count();
        // Pending verification is missing evidence, not a verified zero. An
        // origin cannot be reconstructed for historical statements.
        $pending = DB::table('merchant_statement_origins as origin')->where('origin.tenant_id', $tenantId)
            ->where('origin.vendor_id', $vendorId)->where('origin.recorded_at', '<', $asOf->utc()->format('Y-m-d H:i:s.u'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('merchant_statement_reconciliations as receipt')
                ->whereColumn('receipt.tenant_id', 'origin.tenant_id')->whereColumn('receipt.statement_id', 'origin.statement_id')
                ->where('receipt.recorded_at', '<', $asOf->utc()->format('Y-m-d H:i:s.u')))->count();

        return ['unknown_provenance' => $unknown, 'test_excluded' => $test, 'pending_verification' => $pending];
    }

    public function pending(int $afterId): array
    {
        return DB::table('merchant_statement_origins as origin')->where('origin.id', '>', $afterId)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('merchant_statement_reconciliations as receipt')
                ->whereColumn('receipt.tenant_id', 'origin.tenant_id')->whereColumn('receipt.statement_id', 'origin.statement_id'))
            ->orderBy('origin.id')->limit(200)->get(['origin.id', 'origin.tenant_id', 'origin.statement_id'])->all();
    }

    private function receiptWindow(int $tenantId, int $vendorId, CarbonImmutable $from, CarbonImmutable $asOf): Builder
    {
        return DB::table('merchant_statement_reconciliations')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('occurred_at', '>=', $from->utc()->format('Y-m-d H:i:s.u'))
            ->where('occurred_at', '<', $asOf->utc()->format('Y-m-d H:i:s.u'))
            ->where('recorded_at', '<', $asOf->utc()->format('Y-m-d H:i:s.u'));
    }
}
