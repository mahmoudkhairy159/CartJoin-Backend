<?php

declare(strict_types=1);

namespace Modules\Reports\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Reports\App\Contracts\ProfitSnapshotRefreshRepositoryInterface;
use Modules\Reports\App\DTOs\ProfitSnapshotIdentity;
use Modules\Reports\App\Models\CommerceReportSnapshot;
use Modules\Reports\App\Services\Generators\ProfitReport;

final class ProfitSnapshotRefreshRepository extends CustomBaseRepository implements ProfitSnapshotRefreshRepositoryInterface
{
    public function model(): string
    {
        return CommerceReportSnapshot::class;
    }

    public function page(int $afterId): array
    {
        return CommerceReportSnapshot::query()->where('id', '>', $afterId)
            ->where(fn ($q) => $q->where('report_type', 'profit')->orWhere('report_type', 'like', 'vendor_%_profit'))
            ->orderBy('id')->limit(200)->get()->map(fn ($row) => $this->row($row))->all();
    }

    public function matching(ProfitSnapshotIdentity $identity): ?ProfitSnapshotIdentity
    {
        $row = CommerceReportSnapshot::query()->whereKey($identity->id)->first();
        if ($row === null) {
            return null;
        }
        $actual = $this->row($row);
        if ($identity->key() !== $actual->key()) {
            return null;
        }

        return $actual;
    }

    public function validScope(?int $tenantId, ?int $vendorId): bool
    {
        if ($tenantId !== null && ! DB::table('tenants')->where('id', $tenantId)->exists()) {
            return false;
        }
        if ($vendorId === null) {
            return true;
        }
        if (! DB::table('vendors')->where('id', $vendorId)->exists()) {
            return false;
        }

        return $tenantId === null || DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('status', 2)->exists();
    }

    public function artifactProfitVersion(string $jobId): int|false|null
    {
        if (preg_match('/^[A-Za-z0-9-]{1,100}$/D', $jobId) !== 1) {
            return false;
        }
        $disk = Storage::disk('local');
        $path = 'reports/'.$jobId.'.json';
        if (! $disk->exists($path) || $disk->size($path) > 16777216) {
            return false;
        }
        $document = json_decode($disk->get($path), true);
        if (! is_array($document) || ($document['report_type'] ?? null) !== 'profit') {
            return false;
        }

        return is_int($document['definition_version'] ?? null) ? $document['definition_version'] : null;
    }

    public function replaceOriginalData(ProfitSnapshotIdentity $identity, array $data): void
    {
        DB::transaction(function () use ($identity, $data): void {
            $row = CommerceReportSnapshot::query()->whereKey($identity->id)->lockForUpdate()->first();
            if ($row === null) {
                return;
            }
            $actual = $this->row($row);
            if ($identity->key() !== $actual->key() || $actual->definitionVersion === ProfitReport::DEFINITION_VERSION) {
                return;
            }
            $row->update(['data' => $data, 'generated_at' => CarbonImmutable::parse($data['generated_at'], 'UTC')]);
        });
    }

    private function row(CommerceReportSnapshot $row): ProfitSnapshotIdentity
    {
        return new ProfitSnapshotIdentity((int) $row->id, $row->tenant_id === null ? null : (int) $row->tenant_id, $row->report_type,
            $row->period_granularity, $row->period_start->format('Y-m-d'), $row->period_end->format('Y-m-d'),
            is_int($row->data['definition_version'] ?? null) ? $row->data['definition_version'] : null);
    }
}
