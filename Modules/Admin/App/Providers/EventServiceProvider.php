<?php

declare(strict_types=1);

namespace Modules\Admin\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [

    ];

    public function boot()
    {
        parent::boot();
    }
}
