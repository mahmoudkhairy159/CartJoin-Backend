# AuditLog Module — Spatie Activity Log Integration

> **Status**: Ready for implementation
> **Spec Type**: IMPLEMENT
> **Feature ID**: 065
> **Module**: `Modules/AuditLog/`

## Overview

Build the project’s audit trail on the same Activity Log design used by
`D:/10-Wardlin/enverdian-back-end`: Spatie Activity Log, a module-owned
Activity model, a queued logger that persists captured activity attributes, and
`LogsActivity`-compatible model integration. The current AuditLog scaffold is
not a functioning feature: it has an incompatible custom `audit_logs` schema,
an empty Admin/Tenant surface, and an out-of-scope customer `apiResource`.

The project adaptation keeps the module’s existing `audit_logs` table name and
adds the project-required nullable `tenant_id` dimension. It does not copy the
reference system’s destructive log endpoint: audit rows are append-only and
there is no API write or delete route.

## Actors and scope

| Actor | Guard | Capability | Scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Query and export all activity | All tenants and platform rows |
| Tenant Admin | `tenant-api` | Query and export activity | Authenticated tenant only |
| Vendor Admin | `vendor-api` | Not in this phase | Future dual-scoped surface |
| Customer | `user-api` | No audit visibility | No route |

The reusable producer trait is delivered, but retrofitting every Product,
Order, Inventory, Payment, Coupon, Shipping, Tenant, Return, and Review model
is a separate cross-cutting rollout. This mirrors the reference system’s
pattern: consumers opt into Spatie’s `LogsActivity` contract and configure
`LogOptions` locally.

## Functional requirements

**REQ-065-001 — Reference-compatible persistence.** The module shall depend on
`spatie/laravel-activitylog` and configure its Activity model to
`Modules\AuditLog\App\Models\AuditLog`. The model shall use the `audit_logs`
table with Spatie-compatible `log_name`, `description`, `subject_*`,
`causer_*`, `properties`, `event`, `batch_uuid`, timestamps, plus nullable
`tenant_id`.

**REQ-065-002 — Queued writes.** When queueing is enabled, the ActivityLogger
binding shall dispatch a `PersistAuditLogJob` containing plain attributes and
the connection name. The job shall use three attempts, a 60-second timeout,
and call `report()` from `failed()`. Request-derived values must be captured
before dispatch; queue failure must never fail the business request.

**REQ-065-003 — Consumer integration.** A module-owned `Auditable` trait shall
compose Spatie `LogsActivity` and default to `logFillable()`,
`logOnlyDirty()`, `dontSubmitEmptyLogs()`, and the configured redaction list.
No existing consumer model is changed in this feature.

**REQ-065-004 — Tenant isolation.** Every Tenant Admin query shall apply the
authenticated tenant’s `tenant_id` in the repository. Request-body tenant IDs
are ignored. Cross-tenant and platform-wide rows are returned as 404/empty
results, never exposed through filtering.

**REQ-065-005 — Admin query.** Admin may filter by search, tenant, event,
subject type/id, causer type/id, and date range. Admin may include
`tenant_id = NULL` platform activity.

**REQ-065-006 — Read-only API.** Admin and Tenant expose only `index`, `show`,
and `export`. There are no `store`, `update`, or `destroy` routes. The only
write path is internal Activity Log persistence.

**REQ-065-007 — Retention.** `PurgeAuditLogsJob` shall run monthly, archive
expired rows as JSON to the configured filesystem disk when archival is
enabled, then delete them in bounded chunks. The default retention is two
years and recent rows are untouched.

**REQ-065-008 — ACL and conventions.** Register `audit-logs.show` and
`audit-logs.export` in Admin and Tenant ACL catalogs, use the project response
envelope, API Resources, Repository → Service → Controller layering, strict
types, and `phpunit.xml` module-suite registration.

## Acceptance scenarios

1. A consumer model using `Auditable` creates a queued activity containing the
   subject, event, dirty properties, authenticated causer, and tenant ID.
2. A failed persistence job reports the exception and does not throw back into
   the originating request.
3. Password/token/secret fields are excluded from activity properties.
4. Admin can list and show rows across tenants; Tenant Admin cannot see another
   tenant or a platform (`NULL`) row even when query parameters request it.
5. Route inspection shows no AuditLog write or customer route.
6. Purge archives and removes only rows older than the configured threshold.

## Key decisions

- Table name remains `audit_logs` for compatibility with this repository; the
  column vocabulary follows the reference package (`subject`/`causer` and
  `properties`) rather than the obsolete custom `auditable`/`actor` shape.
- The project’s manual tenant scoping remains in the repository until the
  planned global tenant scope exists.
- Export is a read operation; large exports must use the project’s existing
  queued-export conventions when expanded beyond the initial JSON response.
- Reference-system package version is `spatie/laravel-activitylog:^4.0`.

## Out of scope

- Vendor visibility and vendor dual-visibility flags.
- Applying `Auditable` to the nine consumer module groups.
- Partitioning, cold-storage lifecycle management, and a full export job UI.
- Customer or web audit-log routes.

## Clarifications

Resolved from the reference system and repository constitution: use Spatie’s
Activity Log schema/extension point, preserve this project’s table name and
tenant isolation, and keep audit rows immutable through the API.
