<?php

declare(strict_types=1);

namespace Modules\Core\App\Services\PresignedUpload;

use Carbon\Carbon;
use Illuminate\Support\Str;
use Modules\Core\App\Constants\PresignedUploadConstants;
use Modules\Core\App\Contracts\PresignedUploadServiceInterface;
use Modules\Core\App\DTOs\PresignedUpload\PresignedUrlResult;

class PresignedUploadService implements PresignedUploadServiceInterface
{
    public function generateSingle(
        string $fileName,
        string $fileType,
        string $uploadGroupUuid,
        string $modelName
    ): PresignedUrlResult {
        $fileDirectory = $this->resolveFileDirectory($modelName);
        $expiresAt = $this->getExpirationTime();

        $s3Key = $this->buildS3Key($fileDirectory, $uploadGroupUuid, $this->buildFinalFileName($fileName));

        return new PresignedUrlResult(
            uploadUrl: $this->generatePresignedUrl($s3Key, $fileType, $expiresAt),
            s3Key: $s3Key,
            expiresAt: $expiresAt,
            fileName: $fileName,
            fileType: $fileType,
        );
    }

    /**
     * @param  array<int, array{file_name: string, file_type: string}>  $files
     * @return array{files: array<PresignedUrlResult>, expires_at: Carbon, count: int}
     */
    public function generateBatch(array $files, string $uploadGroupUuid, string $modelName): array
    {
        $fileDirectory = $this->resolveFileDirectory($modelName);
        // One shared expiry for the whole batch so every URL in the response
        // reports (and is signed for) the exact same deadline.
        $expiresAt = $this->getExpirationTime();

        $results = [];

        foreach ($files as $file) {
            $fileName = $file['file_name'];
            $fileType = $file['file_type'];

            $s3Key = $this->buildS3Key($fileDirectory, $uploadGroupUuid, $this->buildFinalFileName($fileName));

            $results[] = new PresignedUrlResult(
                uploadUrl: $this->generatePresignedUrl($s3Key, $fileType, $expiresAt),
                s3Key: $s3Key,
                expiresAt: $expiresAt,
                fileName: $fileName,
                fileType: $fileType,
            );
        }

        return [
            'files' => $results,
            'expires_at' => $expiresAt,
            'count' => count($results),
        ];
    }

    public function isModelSupported(string $modelName): bool
    {
        return ModelRegistry::isSupported($modelName);
    }

    private function resolveFileDirectory(string $modelName): string
    {
        $fileDirectory = ModelRegistry::getFileDirectory($modelName);

        if (! $fileDirectory) {
            throw new \InvalidArgumentException("Model '{$modelName}' is not supported for file uploads");
        }

        return $fileDirectory;
    }

    private function buildFinalFileName(string $fileName): string
    {
        return Str::uuid().'-'.FileNameSanitizer::sanitize($fileName);
    }

    private function buildS3Key(string $fileDirectory, string $uploadGroupUuid, string $finalFileName): string
    {
        return sprintf(
            '%s/%s/%s/%s',
            PresignedUploadConstants::TEMP_PATH_PREFIX,
            $fileDirectory,
            $uploadGroupUuid,
            $finalFileName
        );
    }

    private function generatePresignedUrl(string $s3Key, string $fileType, Carbon $expiresAt): string
    {
        $s3Client = S3ClientFactory::create();

        $command = $s3Client->getCommand('PutObject', [
            'Bucket' => config('filesystems.disks.s3.bucket'),
            'Key' => $s3Key,
            'ContentType' => $fileType,
        ]);

        return $s3Client->createPresignedRequest($command, $expiresAt)
            ->getUri()
            ->__toString();
    }

    private function getExpirationTime(): Carbon
    {
        return now()->addMinutes(PresignedUploadConstants::URL_EXPIRATION_MINUTES);
    }
}
