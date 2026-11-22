<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Modules\User\App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

interface CustomerDataExportInterface
{
    public function request(User $user, string $password): array;

    public function status(User $user): ?array;

    public function download(User $user, string $id): StreamedResponse;
}
