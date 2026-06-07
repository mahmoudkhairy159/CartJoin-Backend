<?php

declare(strict_types=1);

namespace Modules\Core\App\Services\PresignedUpload;

use Modules\Core\App\Constants\PresignedUploadConstants;

class FileNameSanitizer
{
    public static function sanitize(string $fileName): string
    {
        $sanitized = str_replace(['/', '\\', '..'], '', $fileName);
        $sanitized = preg_replace('/[^a-zA-Z0-9._-]/', '', $sanitized);

        return substr((string) $sanitized, 0, PresignedUploadConstants::MAX_FILE_NAME_LENGTH);
    }
}
