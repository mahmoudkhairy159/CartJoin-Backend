<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\User\PresignedUpload;

use Modules\Core\App\Http\Requests\PresignedUpload\BaseGeneratePresignedUploadRequest;

class GeneratePresignedUploadRequest extends BaseGeneratePresignedUploadRequest
{
    protected function allowedModels(): array
    {
        return ['User', 'SupportTicket'];
    }
}
