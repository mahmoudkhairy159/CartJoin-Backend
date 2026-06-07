<?php

declare(strict_types=1);

namespace Modules\User\App\Observers;

use Illuminate\Support\Facades\Auth;
use Modules\User\App\Models\User;

class UserObserver
{
    /**
     * Handle the User "creating" event.
     */
    public function creating(User $user): void
    {
        // Check if the current guard is admin-api and set created_by
        if (Auth::guard('admin-api')->check()) {
            $user->created_by = Auth::guard('admin-api')->id();
        }

    }

    /**
     * Handle the User "updating" event.
     */
    public function updating(User $user): void
    {
        // Check if the current guard is admin-api and set updated_by
        if (Auth::guard('admin-api')->check()) {
            $user->updated_by = Auth::guard('admin-api')->id();
        }

    }

}
