<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Http\UploadedFile;

/**
 * Centralizes the boilerplate shared by every module's import/export flow:
 * file-type/size validation, local-disk upload, and byte formatting.
 *
 * Each consumer overrides the small set of declaration members below so the
 * trait can produce correctly-namespaced validation messages and route the
 * temp file to a per-module directory:
 *
 *   - importLangNamespace()  e.g. 'admin::app.import'
 *   - importStorageDirectory() e.g. 'admin_imports'
 *
 * The defaults match the majority of existing services; subclasses only
 * override what differs.
 */
trait HandlesExcelImport
{
    /**
     * File extensions permitted for import.
     */
    protected function importAllowedExtensions(): array
    {
        return ['xlsx', 'xls', 'csv'];
    }

    /**
     * Maximum import file size in bytes (10 MB).
     */
    protected function importMaxFileSize(): int
    {
        return 10 * 1024 * 1024;
    }

    /**
     * Translation namespace for import messages, e.g. 'admin::app.import'.
     * Override in the consumer.
     */
    abstract protected function importLangNamespace(): string;

    /**
     * Local-disk directory used to stage the uploaded import file.
     * Override in the consumer.
     */
    abstract protected function importStorageDirectory(): string;

    /**
     * Validate the import file type/size and move it to local storage.
     * Shared by import() and validateImport() to avoid duplicating the checks.
     *
     * @return array{success: bool, file_path?: string, message?: string, errors?: array}
     */
    protected function validateAndUploadImportFile(UploadedFile $file): array
    {
        $namespace = $this->importLangNamespace();

        $fileExtension = strtolower($file->getClientOriginalExtension());
        if (! in_array($fileExtension, $this->importAllowedExtensions(), true)) {
            return $this->importError(__($namespace.'.invalid_file_type'));
        }

        if ($file->getSize() > $this->importMaxFileSize()) {
            return $this->importError(__($namespace.'.file_too_large'));
        }

        $filePath = $this->uploadFile($file, $this->importStorageDirectory(), 'local');
        if (! $filePath) {
            return $this->importError(__($namespace.'.failed_to_upload'));
        }

        return [
            'success' => true,
            'file_path' => $filePath,
        ];
    }

    /**
     * Build a normalized failure payload for import validation/upload errors.
     *
     * @return array{success: bool, message: string, errors: array<string, array<int, string>>>}
     */
    protected function importError(string $message): array
    {
        return [
            'success' => false,
            'message' => $message,
            'errors' => ['file' => [$message]],
        ];
    }

    /**
     * Human-readable byte size, e.g. "1.5 MB".
     */
    protected function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = $bytes > 0 ? (int) floor(log($bytes, 1024)) : 0;

        return round($bytes / (1024 ** $i), 2).' '.($units[$i] ?? 'B');
    }
}
