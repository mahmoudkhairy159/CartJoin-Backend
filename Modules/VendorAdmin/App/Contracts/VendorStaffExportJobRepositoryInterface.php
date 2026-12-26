<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

use Illuminate\Support\LazyCollection;
use Modules\Admin\App\Models\Admin;
use Modules\VendorAdmin\App\Models\VendorStaffExportJob;

interface VendorStaffExportJobRepositoryInterface
{
    public function queue(array $attributes): VendorStaffExportJob;

    public function owned(string $publicId, int $requesterId, ?int $vendorId, ?int $tenantId): VendorStaffExportJob;

    public function lockRunnable(string $publicId): ?VendorStaffExportJob;

    public function persist(VendorStaffExportJob $job, array $attributes = []): void;

    public function platformRequester(int $requesterId): ?Admin;

    public function expiredJobs(): LazyCollection;

    public function pruneExpiredBefore(\DateTimeInterface $cutoff): void;
}
