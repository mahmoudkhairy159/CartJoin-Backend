# Legacy Review

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

## Legacy Transport Domain Components

This repository was cloned from a transport/fleet operations platform. The components below are not part of the target Laravel Multitenancy E-Commerce domain and should be removed, refactored, replaced, or verified as already removed.

| Component | Current evidence | Recommendation |
| --- | --- | --- |
| Driver module | Driver accounts, auth/profile/license/session data, imports, status control, notification settings, driver-api routes | Remove or replace with a newly designed Vendor/Fulfillment actor only if required |
| Vehicle module | Vehicle brands, models, model types, fleet vehicles, images, special options, statuses, imports, tenant-facing vehicle access | Remove and replace with Product/Catalog modules |
| HR module | Driver leave requests, resignation requests, payslips, approvals, statistics, exports | Remove unless generic staff management is intentionally added |
| Maintenance module | Previously contained service routes, maintenance routes, fuel brands, gas stations, offices, service centers, car washes, emergencies, jobs | Already removed from current workspace; verify no stale deployed tables, permissions, or docs remain |
| TenantRoute references | Route shifts, route passengers, reroute requests, tenant routes | Remove unresolved references |
| Trip references | Trip request/status enums and trip controller actions | Remove unresolved references |
| Reports module status | Enabled in modules_statuses.json but no module directory exists | Recreate as commerce Reports or disable |

## Broken Or Drifted Components

- TenantContract and ContractAdditionalRequest model files are absent while services/controllers/observers still reference them. TenantServiceProvider no longer registers those observers, so this is no longer the current Artisan boot blocker. Requires Manual Review.
- TenantContractRepository and TenantContractService reference TenantContract while the model is missing. Requires Manual Review.
- EnsureAdminCanManageTenantContractData references Modules\TenantRoute and Modules\Trip classes, but those module directories are absent. Requires Manual Review.
- modules_statuses.json marks Reports enabled, but Modules/Reports does not exist. Requires Manual Review.
- Driver routes/controllers use auth:driver-api, but config/auth.php has no driver-api guard. Requires Manual Review.

## Missing Reference Sample

- Modules\TenantRoute\App\Enums\RouteShiftRerouteRequest\RouteShiftRerouteRequestStatusEnum
- Modules\TenantRoute\App\Enums\TenantRouteTypeEnum
- Modules\TenantRoute\App\Models\RouteShift
- Modules\TenantRoute\App\Models\RouteShiftPassenger::class
- Modules\TenantRoute\App\Models\RouteShiftRerouteRequest::class
- Modules\TenantRoute\App\Models\TenantRoute
- Modules\TenantRoute\App\Repositories\RouteShiftRepository
- Modules\TenantRoute\App\Repositories\TenantRouteRepository
- Modules\Trip\App\Enums\TripRequestCarTypeEnum
- Modules\Trip\App\Enums\TripRequestStatusEnum
- Modules\Trip\App\Enums\TripRequestTypeEnum
- Modules\Trip\App\Enums\TripStatusEnum
- Modules\Trip\App\Http\Controllers\Admin\TripController@approve
- Modules\Trip\App\Http\Controllers\Admin\TripController@cancel
- Modules\Trip\App\Http\Controllers\Admin\TripController@generateTrips
- Modules\Trip\App\Http\Controllers\Admin\TripController@splitTrip

## Recommended Removal List

1. Remove Driver, Vehicle, and HR modules; Maintenance has already been removed after dependency review.
2. Remove driver-api route files and driver.session middleware alias unless a redesigned commerce actor replaces them.
3. Remove route-shift, reroute, trip, vehicle, driver, and maintenance tables from future migrations after deciding data retention requirements.
4. Remove transport permissions from config/acl.php and config/tenant_acl.php.
5. Remove transport import/export templates, jobs, reports, dashboards, and seeders.

## Recommended Refactoring List

1. Refactor User into Customer/Account semantics.
2. Refactor TenantContract into plans, subscriptions, tenant agreements, or entitlements if the e-commerce product needs that boundary.
3. Refactor Core dashboards and reports to commerce metrics.
4. Refactor Notification audiences to admin, tenant admin, customer, vendor, and order-event targets.
5. Extract generic import/export helpers before deleting legacy modules.

## Cleanup Sequence

1. Fix local database readiness so runtime route introspection can run, starting with the missing core_configs table.
2. Generate a runtime route list and compare it with this static inventory.
3. Disable legacy modules one at a time in modules_statuses.json in a working branch.
4. Run tests and static analysis after each removal.
5. Add replacement commerce modules only after the legacy surface is isolated.
