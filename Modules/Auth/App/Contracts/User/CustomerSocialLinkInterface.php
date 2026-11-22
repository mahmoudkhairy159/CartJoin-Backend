<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

use Modules\User\App\Models\User;

interface CustomerSocialLinkInterface
{
    public function status(User $user): array;

    public function start(User $user, string $password): array;

    public function receive(string $state, string $code): void;

    public function confirm(User $user, string $state): void;

    public function unlink(User $user, string $password): void;
}
