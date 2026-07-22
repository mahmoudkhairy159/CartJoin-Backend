<?php

declare(strict_types=1);

namespace Modules\Core\App\Services\PresignedUpload;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\App\Constants\PresignedUploadConstants;
use Modules\Core\App\Contracts\PresignedUploadServiceInterface;
use Modules\Core\App\DTOs\PresignedUpload\FileUploadData;
use Modules\Core\App\DTOs\PresignedUpload\PresignedUrlResult;

class PresignedUploadService implements PresignedUploadServiceInterface
{
    public function generateSingle(
        string $fileName,
        string $fileType,
        string $uploadGroupUuid,
        string $modelName
    ): PresignedUrlResult {
        // REQ-022-004: wrap the side-effecting URL generation in a transaction
        // so any future persistence added here stays atomic with the URL mint.
        return DB::transaction(function () use ($fileName, $fileType, $uploadGroupUuid, $modelName): PresignedUrlResult {
            $fileDirectory = ModelRegistry::getFileDirectory($modelName);

            if (! $fileDirectory) {
                throw new \InvalidArgumentException("Model '{$modelName}' is not supported for file uploads");
            }

            $fileData = $this->createFileData($fileName);
            $s3Key = $this->buildS3Key($fileDirectory, $uploadGroupUuid, $fileData->finalFileName);
            $presignedUrl = $this->generatePresignedUrl($s3Key, $fileType);
            $expiresAt = $this->getExpirationTime();

            return new PresignedUrlResult(
                uploadUrl: $presignedUrl,
                s3Key: $s3Key,
                expiresAt: $expiresAt,
                fileName: $fileName,
                fileType: $fileType,
            );
        });
    }

    /**
     * @param  array<int, array{file_name: string, file_type: string}>  $files
     * @return array{files: array<PresignedUrlResult>, expires_at: Carbon, count: int}
     */
    public function generateBatch(array $files, string $uploadGroupUuid, string $modelName): array
    {
        // REQ-022-004: wrap the whole batch in a transaction so the set of
        // minted URLs is all-or-nothing against any future persistence.
        return DB::transaction(function () use ($files, $uploadGroupUuid, $modelName): array {
            $fileDirectory = ModelRegistry::getFileDirectory($modelName);

            if (! $fileDirectory) {
                throw new \InvalidArgumentException("Model '{$modelName}' is not supported for file uploads");
            }

            $expiresAt = $this->getExpirationTime();
            $results = [];

            foreach ($files as $file) {
                $fileName = $file['file_name'];
                $fileType = $file['file_type'];

                $fileData = $this->createFileData($fileName);
                $s3Key = $this->buildS3Key($fileDirectory, $uploadGroupUuid, $fileData->finalFileName);
                $presignedUrl = $this->generatePresignedUrl($s3Key, $fileType);

                $results[] = new PresignedUrlResult(
                    uploadUrl: $presignedUrl,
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
        });
    }

    private function createFileData(string $fileName): FileUploadData
    {
        $fileUuid = (string) Str::uuid();
        $sanitizedFileName = FileNameSanitizer::sanitize($fileName);
        $finalFileName = "{$fileUuid}-{$sanitizedFileName}";

        return new FileUploadData(
            fileName: $fileName,
            fileType: '',
            fileUuid: $fileUuid,
            sanitizedFileName: $sanitizedFileName,
            finalFileName: $finalFileName,
        );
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

    private function generatePresignedUrl(string $s3Key, string $fileType): string
    {
        $s3Client = S3ClientFactory::create();
        $bucket = config('filesystems.disks.s3.bucket');
        $expiresAt = $this->getExpirationTime();

        $command = $s3Client->getCommand('PutObject', [
            'Bucket' => $bucket,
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

    public function isModelSupported(string $modelName): bool
    {
        return ModelRegistry::isSupported($modelName);
    }
}
