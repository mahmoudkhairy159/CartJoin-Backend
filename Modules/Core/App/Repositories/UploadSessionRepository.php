<?php

declare(strict_types=1);

namespace Modules\Core\App\Repositories;

use Modules\Core\App\Contracts\UploadSessionRepositoryInterface;
use Modules\Core\App\Models\UploadSession;
use RuntimeException;

final class UploadSessionRepository implements UploadSessionRepositoryInterface
{
    public function open(array $attributes): UploadSession
    {
        $session = new UploadSession($attributes);
        if (! $session->save()) {
            throw new RuntimeException('Unable to open the upload session.');
        }

        return $session;
    }
}
