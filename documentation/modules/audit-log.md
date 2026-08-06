# AuditLog Module

> **Status:** Implemented — Spatie Activity Log integration, queued persistence,
> Admin/Tenant read-only APIs, and retention job.

## Responsibility

Provides an append-only, tenant-aware activity trail: who changed what, when,
and which values changed. The implementation follows the ActivityLogger module
in D:/10-Wardlin/enverdian-back-end while adapting it to this repository's
single-database tenant isolation and immutable-log rule.

## Architecture

- Dependency: spatie/laravel-activitylog:^4.0.
- AuditLog extends Spatie Activity.
- QueuedActivityLogger replaces the package ActivityLogger binding when
  auditlog.queue.enabled is true.
- PersistAuditLogJob stores captured Activity attributes asynchronously,
  preserving the database connection; failed jobs call report().
- Auditable composes Spatie LogsActivity and defaults to fillable,
  dirty-only, non-empty, redacted properties.
- Consumer models are not retrofitted automatically; each module opts in with
  Auditable (or the package trait) in its own spec.

## Storage

The table remains audit_logs for repository compatibility. Its columns are
Spatie-compatible: log_name, description, subject_type/id, causer_type/id,
properties, event, batch_uuid, timestamps, and nullable tenant_id.
tenant_id = NULL represents platform activity.

Sensitive property keys are removed using auditlog.redacted_fields before a
queued job is dispatched. The default list includes password, token, secret,
and API-key fields.

## API

Admin (auth:admin-api):

- GET /api/admin/v1/audit-logs
- GET /api/admin/v1/audit-logs/{id}
- GET /api/admin/v1/audit-logs/export

Tenant (auth:tenant-api):

- GET /api/tenant/v1/audit-logs
- GET /api/tenant/v1/audit-logs/{id}
- GET /api/tenant/v1/audit-logs/export

Admin can query across tenants. Tenant queries always use the authenticated
tenant's tenant_id; request-body/query-string tenant IDs are ignored, and
cross-tenant rows return 404. There are no User or Vendor routes and no
POST/PUT/PATCH/DELETE AuditLog route.

ACL keys:

    audit-logs.show
    audit-logs.export

## Retention

PurgeAuditLogsJob runs monthly on the configured queue. It removes rows older
than auditlog.retention_years (default two years), optionally archiving each
bounded chunk as JSON to the configured filesystem disk/path first.

## Follow-up work

The Product, Order, Inventory, Payment, Coupon, Shipping, Tenant, Return, and
Review modules should adopt Auditable in their own dependency-ordered specs.
Vendor visibility and dual-scoped vendor audit views remain future scope.
