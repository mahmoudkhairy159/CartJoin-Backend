<?php

declare(strict_types=1);

namespace Modules\Driver\App\Observers;

use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Models\Driver;

class DriverObserver
{
    /**
     * Handle the Driver "creating" event.
     */
    public function creating(Driver $driver): void
    {
        // Check if the current guard is admin-api and set created_by
        if (Auth::guard('admin-api')->check()) {
            $driver->created_by = Auth::guard('admin-api')->id();
        }
    }

    /**
     * Handle the Driver "created" event.
     */
    public function created(Driver $driver): void
    {
  
    }

    /**
     * Handle the Driver "updating" event.
     */
    public function updating(Driver $driver): void
    {
        // Check if the current guard is admin-api and set updated_by
        if (Auth::guard('admin-api')->check()) {
            $driver->updated_by = Auth::guard('admin-api')->id();
        }
    }


}
