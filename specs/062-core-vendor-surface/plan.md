# Implementation Plan: Core Vendor Surface Hardening

**Branch**: `master` | **Date**: 2026-08-06 | **Spec**: [spec.md](spec.md)

## Summary

Harden the already-implemented Core vendor surface by mounting the shared `ResolveVendorTenantMiddleware` on Core's `api/vendor` route group, updating vendor feature tests to create an authentic vendor/tenant approval context, and adding strict declarations to feature-062 PHP files. Existing controllers, permissions, services, payloads, and platform-wide reference-data semantics remain unchanged.

## Technical Context

**Language/Version**: PHP 8.2+, Laravel 12

**Dependencies**: Existing JWT `vendor-api` guard, custom `vendorPermission` middleware, and the application-level `vendorWorkspace` alias for the Vendor-owned resolver

**Storage**: Existing `tenant_vendors` approval lookup; no schema changes

**Testing**: PHPUnit feature coverage is updated but test execution requires separate user confirmation per repository instructions

**Target**: `api/vendor/v1` routes owned by `Modules/Core`

**Constraints**: No request-body tenant authority; wrong/non-approved workspace is 404; Core references remain global; no non-vendor behavior change

## Constitution Check

- **I — Tenant Isolation**: PASS after implementation. `tenant_id` is resolved from `X-Tenant-ID`, never the body; invalid relationships return 404.
- **II — Module-First Architecture**: PASS. The route provider composes the shared Vendor middleware; controllers continue through Core service interfaces.
- **III — Convention Over Invention**: PASS. Matches Product, Pricing, Shipping, Order, Refund, and other vendor-capable route providers.
- **IV — Layered Guards and RBAC**: PASS after implementation. Workspace approval, JWT auth, and per-route vendor permission are all present.
- **V — Migration Discipline**: Not applicable.
- **VI — API Surface Consistency**: PASS. Routes and payloads are unchanged.
- **VII — Observability and Testability**: PASS by updated feature coverage for approved and missing-workspace cases; execution is deferred pending user confirmation.

No complexity exception is required.

## Design

1. Register the Vendor-owned resolver as the application middleware alias `vendorWorkspace` in `bootstrap/app.php`.
2. Apply that alias to Core's complete `api/vendor` group after `api`. The alias prevents base-infrastructure Core from importing a higher-level Vendor class.
3. Keep controller-level `auth:vendor-api` and `vendorPermission:*` middleware unchanged.
4. Update Core vendor feature fixtures to create Vendor, VendorRole, VendorAdmin, Tenant, and an approved TenantVendor relationship, then send `X-Tenant-ID` on successful and RBAC-denied calls.
5. Add an explicit missing-workspace 404 regression scenario.
6. Add strict declarations to vendor-surface controllers, resources, route/config files, provider, and tests touched by this refresh.
7. Update the Core module documentation and feature artifacts to remove the obsolete deferral.

## Project Structure

```text
Modules/Core/
├── App/Providers/RouteServiceProvider.php
├── App/Http/Controllers/Vendor/*.php
├── App/resources/Vendor/{Color,Tag}/*.php
├── config/vendor_acl.php
├── routes/vendor-api.php
└── tests/
    ├── Concerns/InteractsWithApprovedVendorWorkspace.php
    └── Feature/Vendor*Test.php
bootstrap/app.php
```

## Validation Strategy

- Static inspection: every Core vendor route resolves through the provider group containing the shared middleware.
- Syntax/style: PHP lint and Pint check may be run without executing tests.
- Behavioral tests to run only after user confirmation: the three Core vendor feature files.
- Regression review: confirm the diff contains no admin, tenant, or user route changes.

## Post-Design Constitution Check

PASS. The design closes the only critical current-context violation and does not introduce schema, scoping, layering, or API-contract changes.
