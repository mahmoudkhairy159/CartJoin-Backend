<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnforceBranchStaffAccess
{
    private const SCOPED_ACTIONS = [
        'tenant-api.auth.login',
        'tenant-api.auth.get-info',
        'tenant-api.auth.logout',
        'tenant-api.auth.refresh-token',
        'tenant-api.auth.update-info',
        'tenant-api.auth.delete-account',
        'tenant-api.auth.setFcmToken',
        'tenant-api.change-password',
        'tenant-api.tenant-branches.index',
        'tenant-api.tenant-branches.show',
        'tenant-api.orders.index',
        'tenant-api.orders.show',
        'tenant-api.orders.add-note',
        'tenant-api.orders.update-status',
        'tenant-api.orders.cancel',
        'tenant-api.orders.export',
        'tenant-api.orders.exports.store',
        'tenant-api.orders.exports.show',
        'tenant-api.orders.exports.download',
        'tenant-api.reports.branch-operations',
        'tenant-api.inventory.locations.index',
        'tenant-api.inventory.locations.show',
        'tenant-api.inventory.balances.index',
        'tenant-api.inventory.balances.show',
        'tenant-api.shipments.index',
        'tenant-api.shipments.show',
        'tenant-api.shipments.store',
        'tenant-api.shipments.update',
        'tenant-api.shipments.tracking',
        'tenant-api.shipments.events',
        'tenant-api.packing.state',
        'tenant-api.packing.events',
        'tenant-api.packing.save',
        'tenant-api.packing.seal',
        'tenant-api.packing.reopen',
        'tenant-api.packing.void-parcel',
        'tenant-api.packing.confirm-physical',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $route = (string) $request->route()?->getName();
        if (str_starts_with($route, 'tenant-api.') && $request->user('tenant-api')?->branch_access_restricted
            && ! in_array($route, self::SCOPED_ACTIONS, true)) {
            return response()->json(['data' => null, 'success' => false, 'statusCode' => 403,
                'message' => __('tenant::branch.staff-scope-required')], 403);
        }

        return $next($request);
    }
}
