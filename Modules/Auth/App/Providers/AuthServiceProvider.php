<?php

declare(strict_types=1);

namespace Modules\Auth\App\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class AuthServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Auth';

    protected string $nameLower = 'auth';

    protected array $providers = [
        \Modules\Auth\App\Providers\EventServiceProvider::class,
        \Modules\Auth\App\Providers\RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->bindAdminAuth();
        $this->bindTenantAuth();
        $this->bindUserAuth();
        $this->bindVendorAuth();
    }

    // -------------------------------------------------------------------------
    // Admin guard
    // -------------------------------------------------------------------------

    private function bindAdminAuth(): void
    {
        $this->app->bind(
            \Modules\Auth\App\Contracts\Admin\AuthServiceInterface::class,
            \Modules\Auth\App\Services\Admin\AuthService::class
        );

        $this->app->bind(
            \Modules\Auth\App\Contracts\Admin\PasswordResetServiceInterface::class,
            \Modules\Auth\App\Services\Admin\PasswordResetService::class
        );
    }

    // -------------------------------------------------------------------------
    // Tenant guard
    // -------------------------------------------------------------------------

    private function bindTenantAuth(): void
    {
        $this->app->bind(
            \Modules\Auth\App\Contracts\Tenant\AuthServiceInterface::class,
            \Modules\Auth\App\Services\Tenant\AuthService::class
        );

        $this->app->bind(
            \Modules\Auth\App\Contracts\Tenant\PasswordResetServiceInterface::class,
            \Modules\Auth\App\Services\Tenant\PasswordResetService::class
        );
    }

    // -------------------------------------------------------------------------
    // User guard
    // -------------------------------------------------------------------------

    private function bindUserAuth(): void
    {
        $this->app->bind(
            \Modules\Auth\App\Contracts\User\AuthServiceInterface::class,
            \Modules\Auth\App\Services\User\AuthService::class
        );

        $this->app->bind(
            \Modules\Auth\App\Contracts\User\PasswordResetServiceInterface::class,
            \Modules\Auth\App\Services\User\PasswordResetService::class
        );

        // Re-bind User OtpServiceInterface so Auth controllers can resolve it.
        // The canonical implementation lives in the User module.
        $this->app->bind(
            \Modules\Auth\App\Contracts\User\OtpServiceInterface::class,
            \Modules\User\App\Services\OtpService::class
        );
    }

    // -------------------------------------------------------------------------
    // Vendor guard (stubs — replace with real implementations when ready)
    // -------------------------------------------------------------------------

    private function bindVendorAuth(): void
    {
        $this->app->bind(
            \Modules\Auth\App\Contracts\Vendor\AuthServiceInterface::class,
            \Modules\Auth\App\Services\Vendor\AuthService::class
        );

        $this->app->bind(
            \Modules\Auth\App\Contracts\Vendor\PasswordResetServiceInterface::class,
            \Modules\Auth\App\Services\Vendor\PasswordResetService::class
        );
    }
}
