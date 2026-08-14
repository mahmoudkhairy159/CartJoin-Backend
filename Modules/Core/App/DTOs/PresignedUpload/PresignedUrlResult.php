<?php

declare(strict_types=1);

namespace Modules\Core\App\DTOs\PresignedUpload;

use Carbon\Carbon;

class PresignedUrlResult
{
    public function __construct(
        public readonly string $uploadUrl,
        public readonly string $s3Key,
        public readonly Carbon $expiresAt,
        public readonly ?string $fileName = null,
        public readonly ?string $fileType = null,
        public readonly ?int $fileSizeBytes = null,
        public readonly ?int $uploadSessionId = null,
        public readonly ?string $uploadGroupUuid = null,
    ) {}

    public function toArray(): array
    {
        $result = [
            'upload_url' => $this->uploadUrl,
            's3_key' => $this->s3Key,
            'expires_at' => $this->expiresAt->toIso8601String(),
        ];

        if ($this->fileName !== null) {
            $result['file_name'] = $this->fileName;
        }

        if ($this->fileType !== null) {
            $result['file_type'] = $this->fileType;
        }

        if ($this->fileSizeBytes !== null) {
            $result['file_size_bytes'] = $this->fileSizeBytes;
        }

        if ($this->uploadSessionId !== null) {
            $result['upload_session_id'] = $this->uploadSessionId;
        }

        if ($this->uploadGroupUuid !== null) {
            $result['upload_group_uuid'] = $this->uploadGroupUuid;
        }

        return $result;
    }
}
