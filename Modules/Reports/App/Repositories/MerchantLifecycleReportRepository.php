<?php

declare(strict_types=1);

namespace Modules\Reports\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Reports\App\Contracts\MerchantLifecycleReportRepositoryInterface;
use Modules\Reports\App\Enums\CohortWorkStatus;
use Modules\Reports\App\Models\MerchantLifecycleExport;
use Modules\Reports\App\Models\MerchantLifecycleGeneration;
use Modules\Reports\App\Repositories\Concerns\PersistsReportWork;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;

final class MerchantLifecycleReportRepository extends CustomBaseRepository implements MerchantLifecycleReportRepositoryInterface
{
    use PersistsReportWork;

    public function model(): string
    {
        return MerchantLifecycleGeneration::class;
    }

    public function scopeKey(?int $tenantId, ?int $vendorId): string
    {
        return $tenantId === null ? 'platform' : 'tenant:'.$tenantId.($vendorId === null ? '' : ':vendor:'.$vendorId);
    }

    private function scoped(Builder $query, ?int $tenantId, ?int $vendorId): Builder
    {
        return $query->where('scope_key', $this->scopeKey($tenantId, $vendorId))->where('tenant_id', $tenantId)->where('vendor_id', $vendorId);
    }

    public function tenant(int $id): Tenant
    {
        return Tenant::findOrFail($id);
    }

    public function tenantExists(int $id): bool
    {
        return DB::table('tenants')->where('id', $id)->exists();
    }

    public function vendorApproved(?int $tenantId, ?int $vendorId): bool
    {
        return $tenantId !== null && $vendorId !== null && DB::table('tenant_vendors')->where(['tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'status' => TenantVendorStatus::APPROVED->value])->exists();
    }

    public function createGeneration(array $identity, array $attributes): MerchantLifecycleGeneration
    {
        return $this->persistedWork(MerchantLifecycleGeneration::firstOrCreate($identity, $attributes));
    }

    public function latestGeneration(?int $tenantId, ?int $vendorId, string $from, string $to): ?MerchantLifecycleGeneration
    {
        return $this->scoped(MerchantLifecycleGeneration::query(), $tenantId, $vendorId)->where('period_start', $from)->where('period_end', $to)->orderByDesc('as_of')->orderByDesc('id')->first();
    }

    public function generationForScope(?int $tenantId, ?int $vendorId, string $id): MerchantLifecycleGeneration
    {
        return $this->scoped(MerchantLifecycleGeneration::query(), $tenantId, $vendorId)->where('public_id', $id)->firstOrFail();
    }

    public function createExport(array $attributes): MerchantLifecycleExport
    {
        $identity = array_intersect_key($attributes, array_flip(['scope_key', 'actor_type', 'actor_id', 'period_start', 'period_end', 'as_of', 'definition_version', 'request_day']));

        return $this->persistedWork(MerchantLifecycleExport::firstOrCreate($identity, $attributes));
    }

    public function exportForScope(?int $tenantId, ?int $vendorId, string $id): MerchantLifecycleExport
    {
        return $this->scoped(MerchantLifecycleExport::query(), $tenantId, $vendorId)->where('public_id', $id)->firstOrFail();
    }

    private function work(bool $export): Builder
    {
        return $export ? MerchantLifecycleExport::query() : MerchantLifecycleGeneration::query();
    }

    public function claim(bool $export, int $id): ?Model
    {
        return DB::transaction(function () use ($export, $id): ?Model {
            $row = $this->work($export)->lockForUpdate()->find($id);
            if (! $row || $row->status !== CohortWorkStatus::QUEUED->value || $row->attempts >= 3 || $row->available_at->isFuture()
                || ($export && ! $row->expires_at->isFuture())) {
                return null;
            }
            $this->startAttempt($row);

            return $row;
        });
    }

    public function lease(bool $export, Model $work): ?Model
    {
        return $this->work($export)->whereKey($work->id)->where('status', CohortWorkStatus::PROCESSING->value)->where('attempts', $work->attempts)->lockForUpdate()->first();
    }

    public function publicationLease(MerchantLifecycleGeneration $work): ?MerchantLifecycleGeneration
    {
        // Every cutoff for one period locks the same oldest registry row before its own lease.
        $this->scoped(MerchantLifecycleGeneration::query(), $work->tenant_id, $work->vendor_id)
            ->where('period_start', $work->period_start)->where('period_end', $work->period_end)->orderBy('id')->lockForUpdate()->first();

        return $this->lease(false, $work);
    }

    public function complete(bool $export, Model $work, array $attributes): bool
    {
        return $this->work($export)->whereKey($work->id)->where('status', CohortWorkStatus::PROCESSING->value)
            ->where('attempts', $work->attempts)->update($attributes + ['status' => CohortWorkStatus::READY->value, 'error_class' => null, 'updated_at' => now()]) === 1;
    }

    public function fail(bool $export, Model $work, string $error): void
    {
        $this->work($export)->whereKey($work->id)->where('status', CohortWorkStatus::PROCESSING->value)->where('attempts', $work->attempts)->update([
            'status' => $work->attempts < 3 ? CohortWorkStatus::QUEUED->value : CohortWorkStatus::FAILED->value,
            'available_at' => now()->addMinutes(5), 'error_class' => $error, 'updated_at' => now(),
        ]);
    }

    private function storageType(?int $vendor): string
    {
        return $vendor === null ? 'merchant-lifecycle' : 'vendor_'.$vendor.'_merchant-lifecycle';
    }

    public function snapshot(?int $tenantId, ?int $vendorId, string $from, string $to): ?array
    {
        return app(CommerceReportSnapshotRepository::class)->exact($tenantId, $this->storageType($vendorId), 'monthly', $from, $to)?->data;
    }

    public function storeSnapshot(MerchantLifecycleGeneration $work, array $data): void
    {
        app(CommerceReportSnapshotRepository::class)->replace(['tenant_id' => $work->tenant_id, 'report_type' => $this->storageType($work->vendor_id),
            'period_granularity' => 'monthly', 'period_start' => $work->period_start, 'period_end' => $work->period_end,
            'data' => $data, 'generated_at' => now()]);
    }

    public function recoverWork(): array
    {
        $result = [];
        foreach ([false, true] as $export) {
            $this->work($export)->where('status', CohortWorkStatus::PROCESSING->value)->where('updated_at', '<', now()->subMinutes(30))
                ->where('attempts', '>=', 3)->update(['status' => CohortWorkStatus::FAILED->value, 'updated_at' => now()]);
            $this->work($export)->where('status', CohortWorkStatus::PROCESSING->value)->where('updated_at', '<', now()->subMinutes(30))
                ->where('attempts', '<', 3)->update(['status' => CohortWorkStatus::QUEUED->value, 'available_at' => now(), 'updated_at' => now()]);
            $result[$export ? 'export' : 'generation'] = $this->work($export)->where('status', CohortWorkStatus::QUEUED->value)->where('attempts', '<', 3)
                ->where('available_at', '<=', now())->when($export, fn ($q) => $q->where('expires_at', '>', now()))->orderBy('id')->limit(100)->pluck('id')->all();
        }

        return $result;
    }

    public function expiredFiles(): array
    {
        return MerchantLifecycleExport::where('expires_at', '<=', now())->whereNull('files_cleaned_at')->orderBy('id')->limit(100)->get(['id', 'public_id', 'path', 'attempts'])->all();
    }

    public function clearExpiredFile(int $id, string $publicId): void
    {
        MerchantLifecycleExport::whereKey($id)->where('public_id', $publicId)->where('expires_at', '<=', now())->update(['path' => null, 'files_cleaned_at' => now()]);
    }

    public function acceptedFile(int $id, string $path): bool
    {
        return MerchantLifecycleExport::whereKey($id)->where('status', CohortWorkStatus::READY->value)->where('path', $path)->exists();
    }
}
