<?php

declare(strict_types=1);

namespace Modules\Reports\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Reports\App\Models\CohortReportExport;
use Modules\Reports\App\Models\CohortReportGeneration;
use Modules\Tenant\App\Models\Tenant;

final class CohortReportRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return CohortReportGeneration::class;
    }

    public function scopeKey(?int $tenantId, ?int $vendorId): string
    {
        return $tenantId === null ? 'platform' : ('tenant:'.$tenantId.($vendorId !== null ? ':vendor:'.$vendorId : ''));
    }

    public function query(?int $tenantId, ?int $vendorId): Builder
    {
        return $this->model->newQuery()->where('scope_key', $this->scopeKey($tenantId, $vendorId));
    }

    public function generation(int $id, bool $lock = false): ?CohortReportGeneration
    {
        return $this->model->newQuery()->when($lock, fn ($q) => $q->lockForUpdate())->find($id);
    }

    public function createGeneration(array $identity, array $attributes): CohortReportGeneration
    {
        return $this->model->newQuery()->firstOrCreate($identity, $attributes);
    }

    public function latestGeneration(?int $tenant, ?int $vendor, string $from, string $to): ?CohortReportGeneration
    {
        return $this->query($tenant, $vendor)->where('period_start', $from)->where('period_end', $to)->latest('id')->first();
    }

    public function exportByPublicId(string $id): ?CohortReportExport
    {
        return CohortReportExport::where('public_id', $id)->first();
    }

    public function exportById(int $id, bool $lock = false): ?CohortReportExport
    {
        return CohortReportExport::query()->when($lock, fn ($q) => $q->lockForUpdate())->find($id);
    }

    public function createExport(array $attributes): CohortReportExport
    {
        return CohortReportExport::create($attributes);
    }

    public function tenant(int $id): Tenant
    {
        return Tenant::findOrFail($id);
    }

    public function tenantExists(int $id): bool
    {
        return DB::table('tenants')->where('id', $id)->exists();
    }

    public function vendorApproved(?int $tenant, ?int $vendor): bool
    {
        return $tenant !== null && $vendor !== null && DB::table('tenant_vendors')->where(['tenant_id' => $tenant, 'vendor_id' => $vendor, 'status' => 2])->exists();
    }

    public function recoverWork(): array
    {
        $ids = [];
        foreach (['generation' => CohortReportGeneration::class, 'export' => CohortReportExport::class] as $kind => $model) {
            $model::where('status', 2)->where('updated_at', '<', now()->subMinutes(30))->where('attempts', '>=', 3)->update(['status' => 4, 'updated_at' => now()]);
            $model::where('status', 2)->where('updated_at', '<', now()->subMinutes(30))->where('attempts', '<', 3)->update(['status' => 1, 'available_at' => now(), 'updated_at' => now()]);
            $q = $model::where('status', 1)->where('available_at', '<=', now());
            if ($kind === 'export') {
                $q->where('expires_at', '>', now());
            }
            $ids[$kind] = $q->orderBy('id')->limit(100)->pluck('id')->all();
        }

        return $ids;
    }

    public function failGeneration(CohortReportGeneration $row, string $error): void
    {
        $this->model->newQuery()->where('id', $row->id)->where('status', 2)->where('attempts', $row->attempts)->update(['status' => $row->attempts < 3 ? 1 : 4, 'available_at' => now()->addMinutes(5), 'error_class' => $error, 'updated_at' => now()]);
    }

    public function failExport(CohortReportExport $row, string $error): void
    {
        CohortReportExport::where('id', $row->id)->where('status', 2)->where('attempts', $row->attempts)->update(['status' => $row->attempts < 3 ? 1 : 4, 'available_at' => now()->addMinutes(5), 'error_class' => $error, 'updated_at' => now()]);
    }

    public function lockPeriod(CohortReportGeneration $row): void
    {
        $this->model->newQuery()->where('scope_key', $row->scope_key)->where('period_start', $row->period_start)->where('period_end', $row->period_end)->orderBy('id')->lockForUpdate()->first();
    }

    public function newerReady(CohortReportGeneration $row): bool
    {
        return $this->model->newQuery()->where('scope_key', $row->scope_key)->where('period_start', $row->period_start)->where('period_end', $row->period_end)->where('status', 3)->where('as_of', '>', $row->as_of)->exists();
    }

    public function expiredFiles(): array
    {
        return CohortReportExport::where('expires_at', '<=', now())->whereNotNull('path')->orderBy('id')->limit(100)->get(['id', 'public_id', 'path', 'attempts'])->all();
    }

    public function clearExpiredFile(int $id, string $path): void
    {
        CohortReportExport::where('id', $id)->where('path', $path)->where('expires_at', '<=', now())->update(['path' => null]);
    }

    public function acceptedFile(int $id, string $path): bool
    {
        return CohortReportExport::where('id', $id)->where('status', 3)->where('path', $path)->exists();
    }
}
