# Media Upload Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Core\App\Media`
**Guards**: all authenticated guards
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 - product, CMS, review, ticket, and vendor documents

## Responsibility

Provides secure chunked file upload sessions, asynchronous CSV/XLSX import and export workflows. File upload sessions enable atomic commit/rollback of uploads (e.g. product images, vendor documents). Import/export jobs are tenant-scoped, actor-tracked, and auditable.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `UploadSession` | `upload_sessions` | `tenant_id`, `actor_type`, `actor_id`, `status`, `expires_at` |
| `ImportJob` | `import_jobs` | `tenant_id`, `actor_type`, `actor_id`, `module`, `file_path`, `status`, `total_rows`, `processed_rows`, `error_count` |
| `ImportRowError` | `import_row_errors` | `tenant_id`, `import_job_id`, `row_number`, `field`, `message` |
| `ExportJob` | `export_jobs` | `tenant_id`, `actor_type`, `actor_id`, `module`, `file_path`, `status`, `expires_at` |

## Database Tables

### `upload_sessions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | nullable |
| `actor_id` | bigint unsigned | nullable (nullableMorphs) |
| `actor_type` | varchar | nullable (nullableMorphs) |
| `status` | enum(open, committed, rolled_back, expired) | default `open` |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, status)`

---

### `import_jobs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `actor_id` | bigint unsigned | nullable (nullableMorphs) |
| `actor_type` | varchar | nullable (nullableMorphs) |
| `module` | varchar | — |
| `file_path` | varchar | — |
| `status` | enum(queued, previewing, processing, completed, failed, cancelled) | default `queued` |
| `total_rows` | int unsigned | default `0` |
| `processed_rows` | int unsigned | default `0` |
| `error_count` | int unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, module)`, `INDEX(tenant_id, status)`

---

### `import_row_errors`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `import_job_id` | bigint unsigned | FK → import_jobs, cascade |
| `row_number` | int unsigned | — |
| `field` | varchar | nullable |
| `message` | text | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, import_job_id)`, `INDEX(import_job_id, row_number)`

---

### `export_jobs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `actor_id` | bigint unsigned | nullable (nullableMorphs) |
| `actor_type` | varchar | nullable (nullableMorphs) |
| `module` | varchar | — |
| `file_path` | varchar | nullable |
| `status` | enum(queued, processing, completed, failed, expired) | default `queued` |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, module)`, `INDEX(tenant_id, status)`

## Rules

- Upload sessions commit or roll back atomically; expired sessions are purged by a scheduled job.
- Vendor uploads require both `vendor_id` and current tenant validation.
- Import row errors are stored per-row to allow selective re-import.
- Exports expire after a configurable TTL; download URLs are signed.

## TODOs

- [ ] Add media lifecycle states: uploaded, scanned, attached, quarantined, deleted.
- [ ] Add CDN invalidation strategy for replaced storefront assets.
- [ ] Add orphan cleanup scheduled job.
- [ ] Standardize import preview, commit, and rollback flow.
- [ ] Add progress notifications and retention cleanup.
