<?php

declare(strict_types=1);

namespace Modules\Payment\App\Providers;

use Illuminate\Support\Facades\Route;
use Modules\Payment\App\Http\Controllers\ReconciliationController;

final class ReconciliationRoutes
{
    /** Mount inside the owning module's authenticated v1 route group. */
    public static function register(string $area, bool $admin = false): void
    {
        $resource = $area.'-reconciliation';
        $guard = $admin ? 'permission' : 'tenantPermission';
        Route::controller(ReconciliationController::class)->prefix($resource)->name($resource.'.')
            ->middleware($guard.':'.$resource.'.show')->group(function () use ($area, $resource, $admin, $guard): void {
                Route::get('/', 'index')->defaults('area', $area)->name('index');
                Route::get('/{case}', 'show')->whereUuid('case')->defaults('area', $area)->name('show');
                if ($area === 'payment') {
                    Route::post('unmatched-events/{event}/replay', 'replayUnmatchedEvent')
                        ->whereNumber('event')
                        ->middleware($guard.':'.$resource.'.review')->name('unmatched-events.replay');
                }
                if ($admin) {
                    return;
                }
                $actions = ['assign' => 'review', 'request-check' => 'review', 'submit-evidence' => 'review'];
                if ($area === 'refund') {
                    $actions['replace-failed-leg'] = 'retry';
                }
                foreach ($actions as $action => $permission) {
                    Route::post('/{case}/'.$action, 'command')->whereUuid('case')
                        ->defaults('area', $area)->defaults('action', $action)
                        ->middleware($guard.':'.$resource.'.'.$permission)->name($action);
                }
            });
    }
}
