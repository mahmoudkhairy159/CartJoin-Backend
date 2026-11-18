<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Illuminate\Http\UploadedFile;

interface ProductImportServiceInterface
{
    public function queue(UploadedFile $file, bool $override = true): array;

    public function result(int $id): array;

    public function run(int $id, int $tenantId, bool $override = true): void;

    public function failed(int $id, int $tenantId): void;
}
