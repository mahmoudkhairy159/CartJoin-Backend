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
                // BE-3 item 4: replay a stored unmatched webhook event once
                // it resolves to a payment. Tenant scoping (own payments
                // only) is enforced in the controller/service; unresolved
                // events are visible only to the admin surface, which uses
                // the admin `payment-reconciliation.review` key.
                Route::post('unmatched-events/{event}/replay', 'replayUnmatchedEvent')
                    ->whereNumber('event')->defaults('area', $area)
                    ->middleware($guard.':'.$resource.'.review')->name('unmatched-events.replay');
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
