# Maintenance Module

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

## Status

Removed from the current workspace.

## Domain Migration Classification

| Field | Value |
| --- | --- |
| Classification | Removed Legacy Transport Domain Component |
| Current workspace state | Modules/Maintenance is absent and modules_statuses.json does not list Maintenance. |
| Target e-commerce action | No new e-commerce work should depend on this module. Verify no stale deployed tables, permissions, routes, jobs, imports, exports, or documentation references remain. |

## Historical Context

The removed module previously represented transport/fleet maintenance workflows such as service routes, maintenance routes, fuel brands, gas stations, offices, service centers, car washes, emergencies, and maintenance jobs. Those concepts are outside the Laravel Multitenancy E-Commerce target domain.

## Cleanup Checklist

- Confirm no application code imports Modules\Maintenance namespaces.
- Confirm no active permissions remain for maintenance_routes, service_routes, fuel_brands, gas_stations, service_centers, offices, car_washes, or emergencies.
- Confirm deployed databases no longer require historical Maintenance tables, or document the retention/migration plan.
- Keep future commerce modules focused on Product, Inventory, Order, Payment, Shipping, and Reports instead.
