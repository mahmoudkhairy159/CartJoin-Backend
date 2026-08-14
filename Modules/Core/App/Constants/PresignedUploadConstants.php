<?php

declare(strict_types=1);

namespace Modules\Core\App\Constants;

class PresignedUploadConstants
{
    public const URL_EXPIRATION_MINUTES = 10;

    public const MAX_BATCH_SIZE = 10;

    public const MAX_FILE_NAME_LENGTH = 255;

    public const MAX_FILE_SIZE_BYTES = 5 * 1024 * 1024;

    public const TEMP_PATH_PREFIX = 'temp';

    public const FILES_DIRECTORY_CONSTANT = 'FILES_DIRECTORY';

    public const ALLOWED_IMAGE_MIME_TYPES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/gif',
        'image/svg+xml',
        'image/webp',
    ];

    /** @var array<int, string> */
    public const ALLOWED_EMERGENCY_ATTACHMENT_MIME_TYPES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/gif',
        'image/webp',
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];
}
