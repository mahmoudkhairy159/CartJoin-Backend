<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Concerns;

use App\Support\ImportPreviewResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

trait ValidatesMaintenanceImportPreview
{
    /**
     * @param  callable(int): object{getStats(): array<string, mixed>}  $importFactory
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    protected function validateMaintenanceImportPreview(
        UploadedFile $file,
        int $chunkSize,
        string $uploadDirectory,
        callable $importFactory
    ): array {
        try {
            $allowedMimes = ['xlsx', 'xls', 'csv'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedMimes, true)) {
                return [
                    'success' => false,
                    'message' => __('maintenance::app.import.invalid_file_type'),
                    'errors' => ['file' => [__('maintenance::app.import.invalid_file_type')]],
                ];
            }
            if ($file->getSize() > 10 * 1024 * 1024) {
                return [
                    'success' => false,
                    'message' => __('maintenance::app.import.file_too_large'),
                    'errors' => ['file' => [__('maintenance::app.import.file_too_large')]],
                ];
            }

            $filePath = $this->uploadFile($file, $uploadDirectory, 'local');
            if ($filePath === '') {
                return [
                    'success' => false,
                    'message' => __('maintenance::app.import.failed_to_upload'),
                    'errors' => ['file' => [__('maintenance::app.import.failed_to_upload')]],
                ];
            }

            try {
                $import = $importFactory($chunkSize);
                Excel::import($import, $filePath, 'local');

                return [
                    'success' => true,
                    'message' => __('maintenance::app.import.preview_completed'),
                    'data' => ImportPreviewResponse::fromImportStats($import->getStats()),
                ];
            } finally {
                if ($filePath !== '') {
                    Storage::disk('local')->delete($filePath);
                }
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('maintenance::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}
