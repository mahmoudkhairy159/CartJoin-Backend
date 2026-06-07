<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;


return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'localize' => \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRoutes::class,
            'localizationRedirect' => \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
            'localeSessionRedirect' => \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            'localeCookieRedirect' => \Mcamara\LaravelLocalization\Middleware\LocaleCookieRedirect::class,
            'localeViewPath' => \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath::class,
            'permission' => \Modules\Admin\App\Http\Middleware\CheckPermission::class,
            'tenantPermission' => \Modules\Tenant\App\Http\Middleware\CheckPermission::class,
            'driver.session' => \Modules\Driver\App\Http\Middleware\EnforceSingleSession::class,
            'adminContractScope' => \Modules\Admin\App\Http\Middleware\EnsureAdminCanManageTenantContractData::class,
        ]);
        $middleware->api(prepend: [
            \App\Http\Middleware\SetApiLanguage::class,
            \App\Http\Middleware\SetTimezone::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Handle authentication exceptions for API routes
        $exceptions->render(function (Illuminate\Auth\AuthenticationException $e, $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => __('app.unauthenticated'),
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
                'message' => __('app.unauthenticated'),
                'statusCode' => 401,
            ], 401);
        });

        // Handle route not found exceptions
        $exceptions->render(function (Symfony\Component\Routing\Exception\RouteNotFoundException $e, $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Route not found',
                    'statusCode' => 404,
                ], 404);
            }

            return response()->json([
                'success' => false,
                'message' => 'Route not found',
                'statusCode' => 404,
            ], 404);
        });
    })->withProviders(
        [
            Prettus\Repository\Providers\RepositoryServiceProvider::class,
            Maatwebsite\Excel\ExcelServiceProvider::class,
            PHPOpenSourceSaver\JWTAuth\Providers\LaravelServiceProvider::class,
        ]
    )->withSchedule(function (Schedule $schedule) {

        // Schedule the queue worker to run every minute
        $schedule->command('queue:work --sleep=3 --tries=3')->everyMinute()->withoutOverlapping();
        // Schedule the queue restart command to run daily
        $schedule->command('queue:restart')->everyTwoHours();

        $schedule
            ->command('backup:run --only-db --disable-notifications')
            ->hourly();

        $schedule
            ->call(function () {
            DB::statement("PURGE BINARY LOGS BEFORE DATE_SUB(NOW(), INTERVAL 12 HOUR)");
             })->hourly();
    })
    ->create();
