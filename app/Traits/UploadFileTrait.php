<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Constants\PresignedUploadConstants;
use Modules\Core\App\Services\ResponsiveImageService;
use RuntimeException;

trait UploadFileTrait
{
    public function uploadFile(
        UploadedFile $file,
        string $directory,
        string $disk = 's3',
        bool $queueResponsiveImage = true,
    ): string {
        $fileName = $file->hashName();
        $filePath = $directory.'/'.$fileName;
        if (Storage::disk($disk)->putFileAs($directory, $file, $fileName) === false) {
            throw new RuntimeException('Could not store the uploaded file.');
        }

        $this->deleteUploadOnRollback($filePath, $disk);
        if ($queueResponsiveImage && ResponsiveImageService::supportsMime($file->getMimeType())) {
            ResponsiveImageService::queue($disk, $filePath, $this->retainsSourceImage($directory));
        }

        return $filePath;
    }

    /**
     * Store an uploaded file or move a presigned temp S3 key to the model directory.
     */
    public function resolveUploadedOrPresignedFile(
        UploadedFile|string $file,
        string $directory,
        ?Model $model = null,
        string $disk = 's3'
    ): string {
        if (is_string($file)) {
            if ($model !== null && str_starts_with($file, PresignedUploadConstants::TEMP_PATH_PREFIX.'/')) {
                return $this->moveTempFileToModel($file, $model, $disk);
            }

            return $file;
        }

        return $this->uploadFile($file, $directory, $disk);
    }

    public function isPresignedFileKey(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, PresignedUploadConstants::TEMP_PATH_PREFIX.'/');
    }

    public function getFileUrl(string $filePath, int $expirationDays = 6, string $disk = 's3', ?int $expirationMinutes = null): ?string
    {
        // Absolute URLs (vendor-supplied or seeded demo imagery) pass through
        // untouched — only relative storage keys get S3-presigned.
        if (str_starts_with($filePath, 'https://') || str_starts_with($filePath, 'http://')) {
            return $filePath;
        }

        try {
            // Generate temporary URL for S3 - let S3 handle the existence check
            // @phpstan-ignore-next-line
            $temporaryUrl = Storage::disk($disk)->temporaryUrl(
                $filePath,
                $expirationMinutes === null ? now()->addDays($expirationDays) : now()->addMinutes($expirationMinutes)
            );

            return $temporaryUrl;
        } catch (\Exception $e) {
            Log::error("Failed to generate temporary URL for file: {$filePath}. Error: ".$e->getMessage());

            return null;
        }
    }

    public function deleteFile(string $filePath, string $disk = 's3'): void
    {
        try {
            if (ResponsiveImageService::mayBeRaster($filePath)) {
                app(ResponsiveImageService::class)->delete($disk, $filePath);
            } elseif (Storage::disk($disk)->exists($filePath)) {
                Storage::disk($disk)->delete($filePath);
            }
        } catch (\Exception $e) {
            // Log the error but don't throw it to prevent breaking the application
            Log::warning("Failed to delete file from S3: {$filePath}. Error: ".$e->getMessage());
        }
    }

    public function deleteMultipleFiles(array $filePaths, string $disk = 's3'): void
    {
        foreach ($filePaths as $filePath) {
            $this->deleteFile($filePath, $disk);
        }
    }

    /**
     * Resolve the model's upload directory from its FILES_DIRECTORY constant.
     * Every model using this trait is expected to declare that constant, which
     * keeps the storage path colocated with the model itself.
     */
    public function getFilesDirectory(): string
    {
        $constant = PresignedUploadConstants::FILES_DIRECTORY_CONSTANT;

        if (! defined(static::class.'::'.$constant)) {
            throw new \Exception('Model '.static::class.' does not define FILES_DIRECTORY constant');
        }

        return constant(static::class.'::'.$constant);
    }

    public function moveTempFileToModel(string $tempPath, Model $model, string $disk = 's3'): string
    {
        $fileName = basename($tempPath);
        $fileDirectory = $model->getFilesDirectory();
        $modelId = $model->getKey();

        if (! $modelId) {
            throw new \Exception('Model must be saved before moving files');
        }

        $finalPath = "{$fileDirectory}/{$modelId}/{$fileName}";

        $this->validateS3FileExists($tempPath, $disk);

        $copied = Storage::disk($disk)->copy($tempPath, $finalPath);

        if (! $copied) {
            throw new \Exception("Failed to copy file from {$tempPath} to {$finalPath}");
        }

        $this->deleteUploadOnRollback($finalPath, $disk);
        DB::afterCommit(fn () => Storage::disk($disk)->delete($tempPath));

        if (ResponsiveImageService::mayBeRaster($finalPath)) {
            ResponsiveImageService::queue($disk, $finalPath, $this->retainsSourceImage($fileDirectory));
        }

        return $finalPath;
    }

    private function deleteUploadOnRollback(string $path, string $disk): void
    {
        if (DB::transactionLevel() === 0) {
            return;
        }

        $deleted = false;
        $cleanup = function () use ($path, $disk, &$deleted): void {
            if (! $deleted) {
                $deleted = true;
                $this->deleteFile($path, $disk);
            }
        };
        foreach (app('db.transactions')->callbackApplicableTransactions() as $transaction) {
            if ($transaction->connection === DB::connection()->getName()) {
                $transaction->addCallbackForRollback($cleanup);
            }
        }
    }

    private function retainsSourceImage(string $directory): bool
    {
        return in_array(explode('/', $directory, 2)[0], [
            'payment-proofs',
            'shipment-labels',
            'support-ticket-attachments',
            'support_tickets',
            'vendor-documents',
        ], true);
    }

    public function validateS3FileExists(string $path, string $disk = 's3'): void
    {
        try {
            $exists = Storage::disk($disk)->exists($path);
        } catch (\Exception $e) {
            throw new \Exception("Unable to check file existence in storage for path {$path}: ".$e->getMessage());
        }

        if (! $exists) {
            throw new \Exception("File not found in storage: {$path}");
        }
    }
}
