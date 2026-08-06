<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Core\App\DTOs\PresignedUpload\PresignedUrlResult;
use Modules\MediaUpload\App\Models\Media;

interface MediaServiceInterface
{
    public function presign(int $tenantId, string $fileName, string $fileType, int $fileSize, string $uploadGroupUuid, string $model): PresignedUrlResult;
    public function register(int $tenantId, ?int $vendorId, string $s3Key, string $model): Media;
    public function list(int $tenantId, ?int $vendorId = null, int $perPage = 15): LengthAwarePaginator;
    public function find(int $tenantId, int $id, ?int $vendorId = null): Media;
    public function delete(int $tenantId, int $id, ?int $vendorId = null): bool;
    public function quota(int $tenantId): array;
    public function setQuota(int $tenantId, int $quotaBytes): void;
    public function quarantine(int $id): Media;
    public function findAny(int $id): Media;
}
