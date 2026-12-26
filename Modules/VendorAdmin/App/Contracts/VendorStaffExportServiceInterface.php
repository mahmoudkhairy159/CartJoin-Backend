<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

interface VendorStaffExportServiceInterface
{
    public function start(string $guard, array $filters, int $chunkSize): array;

    public function status(string $guard, string $publicId): array;

    public function download(string $guard, string $publicId): BinaryFileResponse;
}
