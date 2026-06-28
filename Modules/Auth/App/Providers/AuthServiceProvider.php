<?php

declare(strict_types=1);

namespace Modules\Auth\App\Providers;

use Modules\Auth\App\Contracts\Admin\AuthServiceInterface as AdminAuthServiceInterface;
use Modules\Auth\App\Contracts\Admin\PasswordResetServiceInterface as AdminPasswordResetServiceInterface;
use Modules\Auth\App\Contracts\Tenant\AuthServiceInterface as TenantAuthServiceInterface;
use Modules\Auth\App\Contracts\Tenant\PasswordResetServiceInterface as TenantPasswordResetServiceInterface;
use Modules\Auth\App\Contracts\User\AuthServiceInterface as UserAuthServiceInterface;
use Modules\Auth\App\Contracts\User\OtpServiceInterface as UserOtpServiceInterface;
use Modules\Auth\App\Contracts\User\PasswordResetServiceInterface as UserPasswordResetServiceInterface;
use Modules\Auth\App\Contracts\Vendor\AuthServiceInterface as VendorAuthServiceInterface;
use Modules\Auth\App\Contracts\Vendor\PasswordResetServiceInterface as VendorPasswordResetServiceInterface;
use Modules\Auth\App\Services\Admin\AuthService as AdminAuthService;
use Modules\Auth\App\Services\Admin\PasswordResetService as AdminPasswordResetService;
use Modules\Auth\App\Services\Tenant\AuthService as TenantAuthService;
use Modules\Auth\App\Services\Tenant\PasswordResetService as TenantPasswordResetService;
use Modules\Auth\App\Services\User\AuthService as UserAuthService;
use Modules\Auth\App\Services\User\OtpService as UserOtpService;
use Modules\Auth\App\Services\User\PasswordResetService as UserPasswordResetService;
use Modules\Auth\App\Services\Vendor\AuthService as VendorAuthService;
use Modules\Auth\App\Services\Vendor\PasswordResetService as VendorPasswordResetService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AuthServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Auth';

    protected string $nameLower = 'auth';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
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
            AdminAuthServiceInterface::class,
            AdminAuthService::class
        );

        $this->app->bind(
            AdminPasswordResetServiceInterface::class,
            AdminPasswordResetService::class
        );
    }

    // -------------------------------------------------------------------------
    // Tenant guard
    // -------------------------------------------------------------------------

    private function bindTenantAuth(): void
    {
        $this->app->bind(
            TenantAuthServiceInterface::class,
            TenantAuthService::class
        );

        $this->app->bind(
            TenantPasswordResetServiceInterface::class,
            TenantPasswordResetService::class
        );
    }

    // -------------------------------------------------------------------------
    // User guard
    // -------------------------------------------------------------------------

    private function bindUserAuth(): void
    {
        $this->app->bind(
            UserAuthServiceInterface::class,
            UserAuthService::class
        );

        $this->app->bind(
            UserPasswordResetServiceInterface::class,
            UserPasswordResetService::class
        );

        $this->app->bind(
            UserOtpServiceInterface::class,
            UserOtpService::class
        );
    }

    // -------------------------------------------------------------------------
    // Vendor guard
    // -------------------------------------------------------------------------

    private function bindVendorAuth(): void
    {
        $this->app->bind(
            VendorAuthServiceInterface::class,
            VendorAuthService::class
        );

        $this->app->bind(
            VendorPasswordResetServiceInterface::class,
            VendorPasswordResetService::class
        );
    }
}
