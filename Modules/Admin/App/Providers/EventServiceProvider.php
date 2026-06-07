<?php
namespace Modules\Admin\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Core\App\Events\ContactMessageCreated;
use Modules\Admin\App\Listeners\NotifyAdminsOfContactMessage;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        ContactMessageCreated::class => [
            NotifyAdminsOfContactMessage::class,
        ],
    ];

    public function boot()
    {
        parent::boot();
    }
}
