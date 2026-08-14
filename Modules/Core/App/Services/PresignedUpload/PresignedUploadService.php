<?php

declare(strict_types=1);

namespace Modules\Core\App\Services\PresignedUpload;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Modules\Core\App\Constants\PresignedUploadConstants;
use Modules\Core\App\Contracts\PresignedUploadServiceInterface;
use Modules\Core\App\DTOs\PresignedUpload\PresignedUrlResult;
use Modules\Core\App\Models\UploadSession;

class PresignedUploadService implements PresignedUploadServiceInterface
{
    public function generateSingle(
        string $fileName,
        string $fileType,
        ?string $uploadGroupUuid,
        string $modelName,
        ?int $fileSizeBytes = null
    ): PresignedUrlResult {
        $fileDirectory = $this->resolveFileDirectory($modelName);
        $expiresAt = $this->getExpirationTime();
        $uploadGroupUuid = $uploadGroupUuid ?: (string) Str::uuid();
        $fileSizeBytes = $this->resolveFileSize($fileSizeBytes);

        $s3Key = $this->buildS3Key($fileDirectory, $uploadGroupUuid, $this->buildFinalFileName($fileName));
        $session = $this->createUploadSession($uploadGroupUuid, $modelName, $s3Key, $fileName, $fileType, $fileSizeBytes, $expiresAt);

        return new PresignedUrlResult(
            uploadUrl: $this->generatePresignedUrl($s3Key, $fileType, $fileSizeBytes, $expiresAt),
            s3Key: $s3Key,
            expiresAt: $expiresAt,
            fileName: $fileName,
            fileType: $fileType,
            fileSizeBytes: $fileSizeBytes,
            uploadSessionId: (int) $session->getKey(),
            uploadGroupUuid: $uploadGroupUuid,
        );
    }

    /**
     * @param  array<int, array{file_name: string, file_type: string, file_size?: int}>  $files
     * @return array{files: array<PresignedUrlResult>, expires_at: Carbon, count: int}
     */
    public function generateBatch(array $files, ?string $uploadGroupUuid, string $modelName): array
    {
        $fileDirectory = $this->resolveFileDirectory($modelName);
        // One shared expiry for the whole batch so every URL in the response
        // reports (and is signed for) the exact same deadline.
        $expiresAt = $this->getExpirationTime();
        $uploadGroupUuid = $uploadGroupUuid ?: (string) Str::uuid();

        $results = [];

        foreach ($files as $file) {
            $fileName = $file['file_name'];
            $fileType = $file['file_type'];
            $fileSizeBytes = $this->resolveFileSize($file['file_size'] ?? null);

            $s3Key = $this->buildS3Key($fileDirectory, $uploadGroupUuid, $this->buildFinalFileName($fileName));
            $session = $this->createUploadSession($uploadGroupUuid, $modelName, $s3Key, $fileName, $fileType, $fileSizeBytes, $expiresAt);

            $results[] = new PresignedUrlResult(
                uploadUrl: $this->generatePresignedUrl($s3Key, $fileType, $fileSizeBytes, $expiresAt),
                s3Key: $s3Key,
                expiresAt: $expiresAt,
                fileName: $fileName,
                fileType: $fileType,
                fileSizeBytes: $fileSizeBytes,
                uploadSessionId: (int) $session->getKey(),
                uploadGroupUuid: $uploadGroupUuid,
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
            '%s/%s/%s/%s/%s',
            PresignedUploadConstants::TEMP_PATH_PREFIX,
            $this->actorNamespace(),
            $fileDirectory,
            $uploadGroupUuid,
            $finalFileName
        );
    }

    private function generatePresignedUrl(string $s3Key, string $fileType, int $fileSizeBytes, Carbon $expiresAt): string
    {
        $s3Client = S3ClientFactory::create();

        $command = $s3Client->getCommand('PutObject', [
            'Bucket' => config('filesystems.disks.s3.bucket'),
            'Key' => $s3Key,
            'ContentType' => $fileType,
            'ContentLength' => $fileSizeBytes,
        ]);

        return $s3Client->createPresignedRequest($command, $expiresAt)
            ->getUri()
            ->__toString();
    }

    private function getExpirationTime(): Carbon
    {
        return now()->addMinutes(PresignedUploadConstants::URL_EXPIRATION_MINUTES);
    }

    private function resolveFileSize(?int $fileSizeBytes): int
    {
        if ($fileSizeBytes === null || $fileSizeBytes < 1 || $fileSizeBytes > PresignedUploadConstants::MAX_FILE_SIZE_BYTES) {
            throw new \InvalidArgumentException('File size exceeds the allowed upload limit');
        }

        return $fileSizeBytes;
    }

    private function createUploadSession(
        string $uploadGroupUuid,
        string $modelName,
        string $s3Key,
        string $fileName,
        string $fileType,
        int $fileSizeBytes,
        Carbon $expiresAt
    ): UploadSession {
        $actor = $this->currentActor();

        return UploadSession::create([
            'tenant_id' => app(TenantContextInterface::class)->id(),
            'actor_id' => $actor?->getKey(),
            'actor_type' => $actor?->getMorphClass(),
            'upload_group_uuid' => $uploadGroupUuid,
            'model' => $modelName,
            'disk' => 's3',
            's3_key' => $s3Key,
            'file_name' => $fileName,
            'file_type' => $fileType,
            'file_size_bytes' => $fileSizeBytes,
            'status' => UploadSession::STATUS_OPEN,
            'expires_at' => $expiresAt,
        ]);
    }

    private function actorNamespace(): string
    {
        $actor = $this->currentActor();
        $tenantId = app(TenantContextInterface::class)->id();

        if ($actor === null) {
            throw new \InvalidArgumentException('Authenticated actor is required for upload sessions');
        }

        $parts = [
            class_basename($actor::class),
            (string) $actor->getKey(),
        ];

        if ($tenantId !== null) {
            $parts[] = 'tenant-'.$tenantId;
        }

        return implode('/', $parts);
    }

    private function currentActor(): ?Model
    {
        foreach (['admin-api', 'tenant-api', 'vendor-api', 'user-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                /** @var Model $user */
                $user = Auth::guard($guard)->user();

                return $user;
            }
        }

        return null;
    }
}
