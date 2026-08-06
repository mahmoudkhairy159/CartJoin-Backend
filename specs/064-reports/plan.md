# Implementation Plan: Reports Module

**Date:** 2026-08-06
**Spec:** [spec.md](spec.md)

## Technical context

Laravel 12 modular monolith, PHP 8.1+, MySQL/MariaDB, PHPUnit. The module
uses `Modules\BaseModule\App\Repositories\CustomBaseRepository`, Eloquent
models, queued Jobs, the existing `exports` queue, and `ApiResponseTrait`.

## Design

`CommerceReportSnapshot` is the only persisted report projection. A
`ReportGeneratorInterface` registry maps stable string keys to generator
classes. Generators perform read-only batch aggregates against finalized
source tables. `ReportService` validates period input, resolves scope, writes
snapshots, reads matching snapshots, and dispatches export jobs.

The tenant and admin paths share the snapshot service. The vendor path uses a
vendor-aware generator scope and requires an approved `tenant_vendors` row plus
the `X-Tenant-ID` header. Controllers never access models or repositories
directly.

## Registered keys

`revenue`, `orders`, `inventory`, `coupons`, `payments`, `shipping`,
`products`, `users`.

Unregistered documented keys use `{available:false,reason:not_yet_available}`.

## Files

```text
Modules/Reports/App/
  Contracts/{ReportGeneratorInterface,ReportServiceInterface}.php
  Models/CommerceReportSnapshot.php
  Repositories/CommerceReportSnapshotRepository.php
  Services/ReportService.php
  Services/Generators/*.php
  Jobs/{GenerateReportsSnapshotsJob,CleanOldReportSnapshotsJob,ExportReportJob}.php
  Http/Controllers/{Admin,Tenant,Vendor}/ReportController.php
  Http/Requests/{Admin,Tenant,Vendor}/ReportRequest.php
  Http/Resources/{Admin,Tenant,Vendor}/Report/ReportResource.php
  Providers/ReportsServiceProvider.php
config/{acl,tenant_acl,vendor_acl}.php
routes/{admin,tenant,vendor}-api.php
tests/Feature/*.php
```

No new migration is planned. `phpunit.xml` must include the Reports test
directory. Schedule registration is daily at 01:00 and weekly cleanup.

## Constitution gate

- Tenant isolation: scope is resolved from auth/header and wrong scope is 404.
- Module-first: all new business logic stays under `Modules/Reports`; source
  modules are read through narrowly scoped aggregate queries only.
- Layering/RBAC/API: interfaces, service, repository, controllers, ACL, route
  names, and response envelopes follow repository conventions.
- Testability: feature tests cover generators, unavailable responses, job
  resilience, exports, and vendor dual scope. Tests are written but not run in
  this task unless separately authorized.
