<?php

declare(strict_types=1);

namespace Modules\User\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\User\App\Models\User;

final class UserRegistered
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly User $user) {}
}
