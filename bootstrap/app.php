<?php

declare(strict_types=1);

use App\Exceptions\Tenancy\TenantContextMissing;
use App\Exceptions\Tenancy\TenantNotResolvable;
use App\Http\Middleware\EndTenancyAfterResponse;
use App\Http\Middleware\InitializeCurrentTenant;
use App\Http\Middleware\SetApiLanguage;
use App\Http\Middleware\SetTimezone;
use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Routing\Route;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Maatwebsite\Excel\ExcelServiceProvider;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRoutes;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath;
use Mcamara\LaravelLocalization\Middleware\LocaleCookieRedirect;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Modules\Admin\App\Http\Middleware\CheckPermission;
use Modules\Payment\App\Jobs\RetryFailedPaymentWebhooksJob;
use Modules\Payment\App\Jobs\SweepReconciliationChecks;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Seo\App\Http\Middleware\HandleSeoRedirectsMiddleware;
use Modules\Storefront\App\Http\Middleware\ApplyTenantDefaultLocale;
use Modules\Tenant\App\Http\Middleware\EnforceBranchStaffAccess;
use Modules\TenantAdmin\App\Http\Middleware\CheckPermission as TenantCheckPermission;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;
use Modules\VendorAdmin\App\Http\Middleware\CheckPermission as VendorCheckPermission;
use Modules\Wallet\App\Exceptions\WalletException;
use PHPOpenSourceSaver\JWTAuth\Providers\LaravelServiceProvider;
use Prettus\Repository\Providers\RepositoryServiceProvider;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'localize' => LaravelLocalizationRoutes::class,
            'localizationRedirect' => LaravelLocalizationRedirectFilter::class,
            'localeSessionRedirect' => LocaleSessionRedirect::class,
            'localeCookieRedirect' => LocaleCookieRedirect::class,
            'localeViewPath' => LaravelLocalizationViewPath::class,
            'permission' => CheckPermission::class,
            'tenantPermission' => TenantCheckPermission::class,
            'vendorPermission' => VendorCheckPermission::class,
            'vendorWorkspace' => ResolveVendorTenantMiddleware::class,
            'initializeTenant' => InitializeCurrentTenant::class,
            'endTenancy' => EndTenancyAfterResponse::class,
        ]);
        // A redirect middleware has to see paths that match no route at all —
        // that is the whole point of `seo_redirects`. On Seo's route group,
        // and even on the `web` group, it never ran for an unrouted path:
        // the router 404s before group middleware, so /old-path answered 404
        // instead of 301. Only the global stack runs first. It is registered
        // here rather than from the module, keeping the
        // no-module-self-registers-middleware convention intact, and it
        // ignores API paths and passes through when nothing matches.
        $middleware->append(HandleSeoRedirectsMiddleware::class);
        $middleware->api(prepend: [
            SetApiLanguage::class,
            SetTimezone::class,
        ]);
        $middleware->api(append: [
            InitializeCurrentTenant::class,
            EndTenancyAfterResponse::class,
            EnforceBranchStaffAccess::class,
            ApplyTenantDefaultLocale::class,
        ]);
        $middleware->priority([
            HandlePrecognitiveRequests::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            AuthenticatesRequests::class,
            ResolveVendorTenantMiddleware::class,
            InitializeCurrentTenant::class,
            ThrottleRequests::class,
            ThrottleRequestsWithRedis::class,
            AuthenticatesSessions::class,
            SubstituteBindings::class,
            Authorize::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (TenantNotResolvable|TenantContextMissing $exception, $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'data' => null,
                    'success' => false,
                    'statusCode' => 404,
                    'message' => __('basemodule::app.route-not-found'),
                ], 404);
            }

            return null;
        });

        // Handle authentication exceptions for API routes
        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => __('basemodule::app.unauthenticated'),
                    'statusCode' => 401,
                ], 401);
            }

            // For web routes, redirect to login (if login route exists)
            if (Route::has('login')) {
                return redirect()->guest(route('login'));
            }

            // Fallback for when no login route exists
            return response()->json([
                'success' => false,
                'message' => __('basemodule::app.unauthenticated'),
                'statusCode' => 401,
            ], 401);
        });

        // Handle route not found exceptions
        $exceptions->render(function (RouteNotFoundException $e, $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => __('basemodule::app.route-not-found'),
                    'statusCode' => 404,
                ], 404);
            }

            return response()->json([
                'success' => false,
                'message' => __('basemodule::app.route-not-found'),
                'statusCode' => 404,
            ], 404);
        });

        // Wallet domain exceptions carry their own HTTP status (404/403/409/422)
        // via getStatusCode() but are plain RuntimeException subclasses with no
        // renderer, so they previously fell through to a generic 500 (API-001).
        $exceptions->render(function (WalletException $e, $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'data' => null,
                    'success' => false,
                    'statusCode' => $e->getStatusCode(),
                    'message' => __($e->getTranslationKey()),
                    'errors' => [$e->getErrorCode()],
                ], $e->getStatusCode());
            }

            return null;
        });
    })->withProviders(
        [
            RepositoryServiceProvider::class,
            ExcelServiceProvider::class,
            LaravelServiceProvider::class,
        ]
    )->withSchedule(function (Schedule $schedule) {

        // Supervised deployments can disable these fallback workers.
        if (config('queue.scheduled_workers')) {
            foreach (['critical', 'default', 'exports', 'imports', 'webhooks', 'maintenance', 'search-telemetry'] as $queue) {
                $policy = $queue === 'webhooks' ? '--tries=1 --timeout=30' : '--tries=3 --timeout=60';
                $schedule->command("queue:work --queue={$queue} --sleep=2 {$policy} --max-time=55")
                    ->everyMinute()->runInBackground()->withoutOverlapping(20);
            }
        }

        $schedule->command('queue:prune-failed', ['--hours' => max(24, (int) config('queue.failed_retention_hours', 720))])
            ->daily()->onOneServer()->withoutOverlapping();
        $schedule->command('queue:prune-batches', ['--hours' => 168])
            ->daily()->onOneServer()->withoutOverlapping();

        $schedule
            ->command('backup:run --only-db --disable-notifications')
            ->hourly();

        $schedule
            ->call(function () {
                DB::statement('PURGE BINARY LOGS BEFORE DATE_SUB(NOW(), INTERVAL 12 HOUR)');
            })->hourly();

        $schedule->command('model:prune', ['--model' => [PaymentEvent::class]])
            ->daily()->withoutOverlapping();

        // Sweep payment webhook events that were recorded but never processed.
        // Without this a captured payment whose transition job exhausted its
        // retries leaves the order unpaid forever.
        $schedule
            ->job(new FanOutTenantsJob(RetryFailedPaymentWebhooksJob::class))
            ->everyFiveMinutes()
            ->withoutOverlapping();

        foreach (['payment', 'refund'] as $area) {
            $schedule->job(new FanOutTenantsJob(SweepReconciliationChecks::class, [$area]))
                ->name($area.'-reconciliation-command-sweep')->everyFiveMinutes()->withoutOverlapping(5)->onOneServer();
        }
    })
    ->create();
