<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Contracts\Tenancy\TenantStatusPolicyInterface;
use App\Jobs\Tenancy\ResumeHeldTenantWork;
use App\Services\Tenancy\TenantContext;
use App\Services\Tenancy\TenantStatusPolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Listeners;

final class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContextInterface::class, TenantContext::class);
        $this->app->singleton(TenantStatusPolicyInterface::class, TenantStatusPolicy::class);
    }

    public function boot(): void
    {
        foreach ($this->events() as $event => $listeners) {
            foreach ($listeners as $listener) {
                Event::listen($event, $listener);
            }
        }

        $this->app->booted(fn () => $this->app->make(Schedule::class)
            ->job(new ResumeHeldTenantWork, 'maintenance')->everyFiveMinutes()->onOneServer()->withoutOverlapping());
    }

    /** @return array<class-string, list<class-string>> */
    private function events(): array
    {
        return [
            Events\CreatingTenant::class => [],
            Events\TenantCreated::class => [],
            Events\SavingTenant::class => [],
            Events\TenantSaved::class => [],
            Events\UpdatingTenant::class => [],
            Events\TenantUpdated::class => [],
            Events\DeletingTenant::class => [],
            Events\TenantDeleted::class => [],
            Events\InitializingTenancy::class => [],
            Events\TenancyInitialized::class => [Listeners\BootstrapTenancy::class],
            Events\EndingTenancy::class => [],
            Events\TenancyEnded::class => [Listeners\RevertToCentralContext::class],
        ];
    }
}
