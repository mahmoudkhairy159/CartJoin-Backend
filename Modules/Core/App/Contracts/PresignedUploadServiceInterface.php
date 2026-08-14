<?php

declare(strict_types=1);

namespace Modules\Core\App\Contracts;

use Carbon\Carbon;
use Modules\Core\App\DTOs\PresignedUpload\PresignedUrlResult;

interface PresignedUploadServiceInterface
{
    /**
     * Generate a single presigned S3 PUT URL.
     */
    public function generateSingle(
        string $fileName,
        string $fileType,
        ?string $uploadGroupUuid,
        string $modelName,
        ?int $fileSizeBytes = null
    ): PresignedUrlResult;

    /**
     * Generate a batch of presigned S3 PUT URLs sharing one expiry.
     *
     * @param  array<int, array{file_name: string, file_type: string, file_size?: int}>  $files
     * @return array{files: array<PresignedUrlResult>, expires_at: Carbon, count: int}
     */
    public function generateBatch(array $files, ?string $uploadGroupUuid, string $modelName): array;

    /**
     * Whether the given model alias is registered for file uploads.
     */
    public function isModelSupported(string $modelName): bool;
}
