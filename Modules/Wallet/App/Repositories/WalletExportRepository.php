<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\WalletExportRepositoryInterface;
use Modules\Wallet\App\Enums\WalletExportStatus;
use Modules\Wallet\App\Models\WalletExport;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * WalletExport repository (T032).
 */
final class WalletExportRepository extends TenantScopedRepository implements WalletExportRepositoryInterface
{
    public function model(): string
    {
        return WalletExport::class;
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletExport
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var WalletExport|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function recordExport(int $tenantId, array $attributes): WalletExport
    {
        $record = new WalletExport(['tenant_id' => $tenantId] + $attributes);
        if (! $record->save()) {
            throw new \RuntimeException('Wallet export was not recorded.');
        }

        return $record;
    }

    public function latestRunId(int $tenantId, int $throughId, \DateTimeInterface $cutoff): ?string
    {
        return DB::table('wallet_reconciliation_runs')->where('tenant_id', $tenantId)
            ->where('status', 3)->where('id', '<=', $throughId)->where('completed_at', '<=', $cutoff)
            ->latest('completed_at')->orderByDesc('id')->value('public_id');
    }

    public function hasDailySnapshot(int $tenantId, string $date): bool
    {
        return $this->queryForTenant($tenantId)->where('export_type', 'liability-snapshot')
            ->whereDate('requested_at', $date)->exists();
    }

    public function claim(WalletExport $export, string $token, string $disk): void
    {
        $this->updateOwned($export, [
            'lease_token' => $token, 'started_at' => now(), 'storage_disk' => $disk,
            'status' => WalletExportStatus::PROCESSING, 'failure_code' => null,
        ]);
    }

    private function lease(int $tenantId, int $exportId, string $token): Builder
    {
        return $this->queryForTenant($tenantId)->whereKey($exportId)->where('lease_token', $token)
            ->where('status', WalletExportStatus::PROCESSING->value);
    }

    public function heartbeat(int $tenantId, int $exportId, string $token): bool
    {
        $claim = $this->lease($tenantId, $exportId, $token)->where('expires_at', '>', now());

        // Several batches can finish within a second on the same lease.
        return (clone $claim)->update(['updated_at' => now()]) > 0 || $claim->exists();
    }

    public function complete(int $tenantId, int $exportId, string $token, array $metadata): bool
    {
        return $this->lease($tenantId, $exportId, $token)->where('expires_at', '>', now())->update([
            'status' => WalletExportStatus::COMPLETED->value, 'completed_at' => now(), 'lease_token' => null,
        ] + array_intersect_key($metadata, array_flip(['storage_disk', 'file_path', 'checksum', 'row_count', 'truncated']))) === 1;
    }

    public function failAttempt(int $tenantId, int $exportId, string $token, bool $final): void
    {
        $this->lease($tenantId, $exportId, $token)->update([
            'status' => $final ? WalletExportStatus::FAILED->value : WalletExportStatus::QUEUED->value,
            'failure_code' => 'generation_error', 'lease_token' => null,
        ]);
    }

    public function staleExports(int $tenantId): iterable
    {
        return $this->queryForTenant($tenantId)->where('expires_at', '>', now())
            ->whereIn('status', [WalletExportStatus::QUEUED->value, WalletExportStatus::PROCESSING->value])
            ->where('updated_at', '<', now()->subMinutes(15))->lazyById(100);
    }

    public function expiredExports(int $tenantId): iterable
    {
        return $this->queryForTenant($tenantId)->where('expires_at', '<=', now())
            ->where('status', '<>', WalletExportStatus::EXPIRED->value)->lazyById(100);
    }

    public function expire(int $tenantId, int $exportId): void
    {
        $this->queryForTenant($tenantId)->whereKey($exportId)->where('expires_at', '<=', now())
            ->update(['status' => WalletExportStatus::EXPIRED->value, 'lease_token' => null, 'updated_at' => now()]);
    }

    public function ledgerRows(int $tenantId, array $filters, \DateTimeInterface $cutoff, array $columns): iterable
    {
        $query = DB::table('wallet_ledger_entries')->where('tenant_id', $tenantId)
            ->where('created_at', '<=', $cutoff)->select(['id', ...$columns])
            ->when($filters['currency_id'] ?? null, fn ($q, $v) => $q->where('currency_id', $v))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v));
        if (isset($filters['ledger_through_id'])) {
            $query->where('id', '<=', $filters['ledger_through_id']);
        }

        return $query->lazyById(500);
    }
}
