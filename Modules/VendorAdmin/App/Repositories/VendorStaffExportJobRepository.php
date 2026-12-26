<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Repositories;

use Illuminate\Support\LazyCollection;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Enums\VendorExportJobStatus as Status;
use Modules\VendorAdmin\App\Contracts\VendorStaffExportJobRepositoryInterface;
use Modules\VendorAdmin\App\Models\VendorStaffExportJob;

final class VendorStaffExportJobRepository extends CustomBaseRepository implements VendorStaffExportJobRepositoryInterface
{
    public function model(): string
    {
        return VendorStaffExportJob::class;
    }

    public function queue(array $attributes): VendorStaffExportJob
    {
        $job = new VendorStaffExportJob($attributes);
        $this->persist($job);

        return $job;
    }

    public function owned(string $publicId, int $requesterId, ?int $vendorId, ?int $tenantId): VendorStaffExportJob
    {
        return VendorStaffExportJob::query()->where('public_id', $publicId)->where('requester_id', $requesterId)
            ->where('vendor_id', $vendorId)->where('tenant_id', $tenantId)->firstOrFail();
    }

    public function lockRunnable(string $publicId): ?VendorStaffExportJob
    {
        return VendorStaffExportJob::query()->where('public_id', $publicId)
            ->whereIn('status', [Status::QUEUED->value, Status::PROCESSING->value])
            ->where('expires_at', '>', now())->lockForUpdate()->first();
    }

    public function persist(VendorStaffExportJob $job, array $attributes = []): void
    {
        if (! $job->fill($attributes)->save()) {
            throw new \RuntimeException('Vendor staff export job was not saved.');
        }
    }

    public function platformRequester(int $requesterId): ?Admin
    {
        return Admin::query()->with('role')->find($requesterId);
    }

    public function expiredJobs(): LazyCollection
    {
        return VendorStaffExportJob::query()->where('expires_at', '<=', now())->where('status', '!=', Status::EXPIRED->value)
            ->lazyById(100);
    }

    public function pruneExpiredBefore(\DateTimeInterface $cutoff): void
    {
        VendorStaffExportJob::query()->where('status', Status::EXPIRED->value)->where('expires_at', '<=', $cutoff)->delete();
    }
}
