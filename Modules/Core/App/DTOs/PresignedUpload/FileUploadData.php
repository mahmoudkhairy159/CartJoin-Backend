<?php

declare(strict_types=1);

namespace Modules\Core\App\DTOs\PresignedUpload;

class FileUploadData
{
    public function __construct(
        public readonly string $fileName,
        public readonly string $fileType,
        public readonly string $fileUuid,
        public readonly string $sanitizedFileName,
        public readonly string $finalFileName,
    ) {}
}
