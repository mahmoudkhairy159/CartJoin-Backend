<?php

declare(strict_types=1);

namespace Modules\Core\App\Contracts;

use Modules\Core\App\Models\UploadSession;

interface UploadSessionRepositoryInterface
{
    public function open(array $attributes): UploadSession;
}
