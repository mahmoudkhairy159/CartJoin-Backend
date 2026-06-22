# AuditLog Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\AuditLog`
**Guards**: `auth:admin-api`, `auth:tenant-api`
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P2 — add before production launch

## Responsibility

Provides a tamper-evident audit trail of all significant data changes across
the platform. Records who changed what, when, from what value to what value.
Supports security investigation, User dispute resolution, GDPR compliance,
and production debugging.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `AuditLog` | `audit_logs` | `tenant_id` (nullable), `auditable_type`, `auditable_id`, `event` (created\|updated\|deleted\|restored\|custom), `actor_type`, `actor_id`, `actor_name`, `old_values` (json), `new_values` (json), `ip_address`, `user_agent`, `url` |

## Services

`AuditLogService::record(string $event, Model $model, array $changes = [], ?Actor $actor = null): void`

Called from model observers or explicit service calls.

## Auditable Trait

Applied to models that require audit tracking:

```php
trait Auditable
{
    protected static function bootAuditable(): void
    {
        static::created(fn ($m) => AuditLog::record('created', $m));
        static::updated(fn ($m) => AuditLog::record('updated', $m, $m->getChanges()));
        static::deleted(fn ($m) => AuditLog::record('deleted', $m));
        static::restored(fn ($m) => AuditLog::record('restored', $m));
    }
}
```

## Models With Audit Tracking

| Module | Audited Models |
|---|---|
| Product | Product, ProductVariant, ProductImage |
| Order | Order (status changes), OrderNote |
| Inventory | InventoryAdjustment, InventoryBalance |
| Payment | Payment, Refund |
| Coupon | Coupon |
| Shipping | ShippingZone, ShippingMethod, ShippingRate, Shipment |
| Tenant | TenantAdmin, TenantRole, TenantSetting |
| Return | ReturnRequest |
| Review | Review (moderation events) |

NOT audited: notifications, search logs, view counts, sessions (high-volume).

## ACL Permission Keys (`config/acl.php`)

```
audit_logs.view
audit_logs.export
```

## API Endpoints

```
// Admin (cross-tenant full access)
GET   /api/admin/audit-logs
      ?entity_type=products&entity_id=5&actor_type=TenantAdmin&from=...&to=...

// Tenant admin (own tenant only)
GET   /api/tenant/audit-logs
GET   /api/tenant/audit-logs/export
```

## Retention Policy

- Logs retained for 2 years (configurable per platform)
- `PurgeAuditLogsJob` runs monthly, archives old records to S3 before deletion

## Database Tables

### `audit_logs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | nullable (NULL = platform-wide) |
| `auditable_type` | varchar | — |
| `auditable_id` | bigint unsigned | — |
| `event` | enum(created, updated, deleted, restored, custom) | default `custom` |
| `actor_id` | bigint unsigned | nullable (nullableMorphs) |
| `actor_type` | varchar | nullable (nullableMorphs) |
| `actor_name` | varchar | nullable |
| `old_values` | json | nullable |
| `new_values` | json | nullable |
| `ip_address` | varchar | nullable |
| `user_agent` | varchar | nullable |
| `url` | varchar | nullable |
| `created_at` | timestamp | useCurrent (append-only) |

Indexes: `INDEX(tenant_id, auditable_type, auditable_id)`, `INDEX(tenant_id, actor_type, actor_id, created_at)`, `INDEX(created_at)`

> Append-only table — no `updated_at`. Consider partitioning by `created_at` on large installs.

## Dependencies

`Core`, `Admin`, `Tenant`
