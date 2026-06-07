<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Modules\Core\App\Constants\PresignedUploadConstants;

class PresignedOrUploadedFile implements ValidationRule
{
    /**
     * @param  array<int, string>  $mimeTypes
     */
    public function __construct(
        private readonly array $mimeTypes = PresignedUploadConstants::ALLOWED_IMAGE_MIME_TYPES,
        private readonly ?int $maxKilobytes = null,
        private readonly ?string $tempDirectory = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null) {
            return;
        }

        if (is_string($value)) {
            $expectedPrefix = PresignedUploadConstants::TEMP_PATH_PREFIX.'/';
            if ($this->tempDirectory !== null) {
                $expectedPrefix .= $this->tempDirectory.'/';
            }

            if (! str_starts_with($value, $expectedPrefix)) {
                $fail("The {$attribute} must be a valid temporary S3 key.");

                return;
            }

            return;
        }

        if (! $value instanceof UploadedFile) {
            $fail("The {$attribute} must be a file or a temporary S3 key.");

            return;
        }

        if (! in_array($value->getMimeType(), $this->mimeTypes, true)) {
            $fail("The {$attribute} must be a file of type: ".implode(', ', $this->mimeTypes));

            return;
        }

        if ($this->maxKilobytes !== null && $value->getSize() > ($this->maxKilobytes * 1024)) {
            $fail("The {$attribute} must not be greater than {$this->maxKilobytes} kilobytes.");
        }
    }
}
