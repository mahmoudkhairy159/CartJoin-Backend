<?php

declare(strict_types=1);

namespace Modules\Auth\App\Providers;

use App\Services\SmsMisrOtpSender;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Modules\Auth\App\Console\PruneCustomerVerificationChallenges;
use Modules\Auth\App\Console\ReadCustomerVerificationEmail;
use Modules\Auth\App\Contracts\Admin\AuthServiceInterface as AdminAuthServiceInterface;
use Modules\Auth\App\Contracts\Admin\PasswordResetServiceInterface as AdminPasswordResetServiceInterface;
use Modules\Auth\App\Contracts\CustomerAuthPolicyInterface;
use Modules\Auth\App\Contracts\LoginStateRepositoryInterface;
use Modules\Auth\App\Contracts\StaffProfileRepositoryInterface;
use Modules\Auth\App\Contracts\Tenant\AuthServiceInterface as TenantAuthServiceInterface;
use Modules\Auth\App\Contracts\Tenant\PasswordResetServiceInterface as TenantPasswordResetServiceInterface;
use Modules\Auth\App\Contracts\User\AuthServiceInterface as UserAuthServiceInterface;
use Modules\Auth\App\Contracts\User\CustomerRegistrationServiceInterface;
use Modules\Auth\App\Contracts\User\CustomerSocialLinkInterface;
use Modules\Auth\App\Contracts\User\CustomerVerificationChallengeRepositoryInterface;
use Modules\Auth\App\Contracts\User\CustomerVerificationDeliveryInterface;
use Modules\Auth\App\Contracts\User\GlobalCustomerRecoveryServiceInterface;
use Modules\Auth\App\Contracts\User\OtpServiceInterface as UserOtpServiceInterface;
use Modules\Auth\App\Contracts\User\PasswordResetServiceInterface as UserPasswordResetServiceInterface;
use Modules\Auth\App\Contracts\Vendor\AuthServiceInterface as VendorAuthServiceInterface;
use Modules\Auth\App\Contracts\Vendor\PasswordResetServiceInterface as VendorPasswordResetServiceInterface;
use Modules\Auth\App\Contracts\VerifiedCustomerSocialLinkRepositoryInterface;
use Modules\Auth\App\Guards\VersionedJwtGuard;
use Modules\Auth\App\Repositories\CustomerVerificationChallengeRepository;
use Modules\Auth\App\Repositories\LoginStateRepository;
use Modules\Auth\App\Repositories\StaffProfileRepository;
use Modules\Auth\App\Repositories\VerifiedCustomerSocialLinkRepository;
use Modules\Auth\App\Services\Admin\AuthService as AdminAuthService;
use Modules\Auth\App\Services\Admin\PasswordResetService as AdminPasswordResetService;
use Modules\Auth\App\Services\Tenant\AuthService as TenantAuthService;
use Modules\Auth\App\Services\Tenant\PasswordResetService as TenantPasswordResetService;
use Modules\Auth\App\Services\TestOtpSender;
use Modules\Auth\App\Services\User\AuthService as UserAuthService;
use Modules\Auth\App\Services\User\CustomerAuthPolicy;
use Modules\Auth\App\Services\User\CustomerRegistrationService;
use Modules\Auth\App\Services\User\CustomerSocialLinkService;
use Modules\Auth\App\Services\User\CustomerVerificationDelivery;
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
        $this->app->bind(CustomerAuthPolicyInterface::class, CustomerAuthPolicy::class);
        $this->app->bind(VerifiedCustomerSocialLinkRepositoryInterface::class, VerifiedCustomerSocialLinkRepository::class);
        parent::register();

        $this->app->bind(SmsMisrOtpSender::class, fn ($app) => $app->environment(['local', 'testing']) && config('notification.test_sms_enabled')
            ? $app->make(TestOtpSender::class)
            : new SmsMisrOtpSender);
        $this->bindAdminAuth();
        $this->bindTenantAuth();
        $this->bindUserAuth();
        $this->bindVendorAuth();
        $this->app->bind(CustomerRegistrationServiceInterface::class, CustomerRegistrationService::class);
        $this->app->bind(CustomerSocialLinkInterface::class, CustomerSocialLinkService::class);
        $this->app->bind(GlobalCustomerRecoveryServiceInterface::class, CustomerRegistrationService::class);
        $this->app->bind(CustomerVerificationDeliveryInterface::class, CustomerVerificationDelivery::class);
        $this->app->bind(CustomerVerificationChallengeRepositoryInterface::class, CustomerVerificationChallengeRepository::class);
        $this->app->bind(LoginStateRepositoryInterface::class, LoginStateRepository::class);
        $this->app->bind(StaffProfileRepositoryInterface::class, StaffProfileRepository::class);
    }

    public function boot(): void
    {
        parent::boot();
        if ($this->app->runningInConsole()) {
            $this->commands([ReadCustomerVerificationEmail::class, PruneCustomerVerificationChallenges::class]);
        }
        $this->app->booted(function (): void {
            $this->app->make(Schedule::class)->command('auth:prune-customer-challenges')->hourly()->onOneServer()->withoutOverlapping();
        });

        $this->registerVersionedJwtGuard();
    }

    /**
     * SEC-001 — register a "jwt-strict" guard driver (see VersionedJwtGuard)
     * that every guard in config/auth.php uses in place of the package's
     * plain "jwt" driver, so every authenticated request/refresh across all
     * four guards re-validates the actor's token_version.
     */
    private function registerVersionedJwtGuard(): void
    {
        Auth::extend('jwt-strict', function ($app, $name, array $config) {
            $guard = new VersionedJwtGuard(
                $app['tymon.jwt'],
                Auth::createUserProvider($config['provider']),
                $app['request'],
                $app['events']
            );

            if (Arr::has($config, 'ttl')) {
                $guard->setTTL(Arr::get($config, 'ttl'));
            } else {
                $guard->setTTL($app->make('config')->get('jwt.ttl'));
            }

            $app->refresh('request', $guard, 'setRequest');

            return $guard;
        });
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
