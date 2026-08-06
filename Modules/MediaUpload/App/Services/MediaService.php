<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Contracts\PresignedUploadServiceInterface;
use Modules\Core\App\DTOs\PresignedUpload\PresignedUrlResult;
use Modules\MediaUpload\App\Contracts\MediaServiceInterface;
use Modules\MediaUpload\App\Enums\MediaStatus;
use Modules\MediaUpload\App\Jobs\GenerateMediaVariantsJob;
use Modules\MediaUpload\App\Models\Media;
use Modules\MediaUpload\App\Repositories\MediaRepository;

class MediaService implements MediaServiceInterface
{
    public function __construct(
        private readonly MediaRepository $repository,
        private readonly PresignedUploadServiceInterface $presignedUploadService,
    ) {}

    public function presign(int $tenantId, string $fileName, string $fileType, int $fileSize, string $uploadGroupUuid, string $model): PresignedUrlResult
    {
        $this->checkQuota($tenantId, $fileSize);
        return $this->presignedUploadService->generateSingle($fileName, $fileType, $uploadGroupUuid, $model);
    }

    public function register(int $tenantId, ?int $vendorId, string $s3Key, string $model): Media
    {
        if (! $this->presignedUploadService->isModelSupported($model)
            || ! str_starts_with($s3Key, 'temp/')) {
            throw new \InvalidArgumentException('Upload key or model is not supported.');
        }
        $diskName = (string) config('mediaupload.disk', 's3');
        $disk = Storage::disk($diskName);
        if (! $disk->exists($s3Key)) {
            throw new ModelNotFoundException('Uploaded object not found.');
        }

        $contents = $disk->get($s3Key);
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        $this->assertAllowedMime($mimeType, $s3Key);
        $size = $disk->size($s3Key);
        $media = $this->repository->createOne([
            'tenant_id' => $tenantId, 'vendor_id' => $vendorId,
            'disk' => $diskName, 'path' => $s3Key, 'mime_type' => $mimeType,
            'size' => $size, 'status' => MediaStatus::PENDING,
        ]);

        if (! $media instanceof Media) {
            throw new \RuntimeException('Media could not be registered.');
        }
        if (str_starts_with($mimeType, 'image/')) {
            GenerateMediaVariantsJob::dispatch($media->id);
        } else {
            $media->update(['status' => MediaStatus::READY]);
        }

        return $media->fresh();
    }

    public function list(int $tenantId, ?int $vendorId = null, int $perPage = 15): LengthAwarePaginator
    {
        return $this->repository->listScoped($tenantId, $vendorId)->paginate($perPage);
    }

    public function find(int $tenantId, int $id, ?int $vendorId = null): Media
    {
        $media = $this->repository->findScoped($tenantId, $id, $vendorId);
        if (! $media) {
            throw new ModelNotFoundException('Media not found.');
        }
        return $media;
    }

    public function delete(int $tenantId, int $id, ?int $vendorId = null): bool
    {
        $media = $this->find($tenantId, $id, $vendorId);
        Storage::disk($media->disk)->delete(array_merge([$media->path], array_values($media->variants ?? [])));
        return (bool) $media->delete();
    }

    public function quota(int $tenantId): array
    {
        $used = (int) DB::table('media')->where('tenant_id', $tenantId)->sum('size');
        $limit = (int) (DB::table('media_quotas')->where('tenant_id', $tenantId)->value('quota_bytes')
            ?? config('mediaupload.default_quota_bytes'));
        return ['used_bytes' => $used, 'quota_bytes' => $limit, 'remaining_bytes' => max(0, $limit - $used)];
    }

    public function setQuota(int $tenantId, int $quotaBytes): void
    {
        DB::table('media_quotas')->updateOrInsert(
            ['tenant_id' => $tenantId],
            ['quota_bytes' => $quotaBytes, 'updated_at' => now(), 'created_at' => now()],
        );
    }

    public function quarantine(int $id): Media
    {
        $media = Media::query()->findOrFail($id);
        $media->update(['status' => MediaStatus::QUARANTINED]);
        return $media->fresh();
    }

    public function findAny(int $id): Media
    {
        return Media::query()->findOrFail($id);
    }

    private function checkQuota(int $tenantId, int $incomingBytes): void
    {
        $quota = $this->quota($tenantId);
        if ($incomingBytes < 0 || $incomingBytes > $quota['remaining_bytes']) {
            throw new \OverflowException('Media storage quota exceeded.');
        }
    }

    private function assertAllowedMime(?string $mimeType, string $path): void
    {
        $allowed = (array) config('mediaupload.allowed_mime_types', []);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $extensionMime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'pdf' => 'application/pdf'][$extension] ?? null;
        if (! $mimeType || ! in_array($mimeType, $allowed, true) || ($extensionMime && $extensionMime !== $mimeType)) {
            throw new \UnexpectedValueException('Uploaded file content does not match the allowed media type.');
        }
    }
}
