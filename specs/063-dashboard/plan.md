# Implementation Plan: Dashboard Module

**Feature**: `063-dashboard` | **Replanned**: 2026-08-06

## Summary

Replace the scaffold with guarded Admin, Tenant, and Vendor widget endpoints. Controllers depend on `DashboardServiceInterface`; the service owns registry/caching; `DashboardRepository` extends `CustomBaseRepository` and centralizes all read-only aggregates and manual tenant/vendor predicates. Add optional snapshot storage without scheduling speculative refresh work.

## Technical Context

- PHP 8.1+, Laravel 12, modular monolith
- Laravel cache, default TTL 300 seconds
- MySQL/MariaDB production; SQLite test environment
- PHPUnit feature tests planned but not executed without repository-owner confirmation
- Existing producer tables: orders, order_items, payments, inventory_balances, product_variants, products, tenant_vendors, support_tickets

## Constitution Check

- **I Tenant isolation**: tenant scope is auth-derived; vendor requests use the shared approved-workspace middleware and repository predicates; wrong scope is 404.
- **II Module-first**: `Controller → DashboardServiceInterface → DashboardService → DashboardRepository → DashboardWidgetSnapshot`; no producer Model imports.
- **III Conventions**: standard API envelope and Form Request validation.
- **IV Guards/RBAC**: all three routes have JWT guard plus `dashboard.show`; vendor routes mount `ResolveVendorTenantMiddleware`.
- **V Migration discipline**: additive module migration with a working `down()`.
- **VI API consistency**: `/api/{surface}/v1/dashboard/widgets/{key}` and `<surface>-api.dashboard.show`.
- **VII Testability**: Dashboard test suite registered; endpoint, scope, cache, and reconciliation tests are specified.

All non-negotiable gates pass.

## Structure

- `Modules/Dashboard/App/Contracts/DashboardServiceInterface.php`
- `Modules/Dashboard/App/Services/DashboardService.php`
- `Modules/Dashboard/App/Repositories/DashboardRepository.php`
- `Modules/Dashboard/App/Models/DashboardWidgetSnapshot.php`
- `Modules/Dashboard/App/Http/Controllers/{Admin,Tenant,Vendor}/DashboardController.php`
- `Modules/Dashboard/App/Http/Requests/WidgetRequest.php`
- `Modules/Dashboard/Database/migrations/*_create_dashboard_widget_snapshots_table.php`
- `Modules/Dashboard/config/{acl,tenant_acl,vendor_acl}.php`
- `Modules/Dashboard/routes/{admin-api,tenant-api,vendor-api,user-api}.php`

## Rollout

Add schema, bind service, publish guarded routes, validate route discovery and PHP syntax, then add/run feature tests only with explicit approval. Rollback is route removal plus the migration `down()`.
