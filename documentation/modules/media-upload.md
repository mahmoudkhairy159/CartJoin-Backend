# Media Upload Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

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

---

## MediaUpload — Business Feature Brief

### Problem & outcome

Every module needs images/files; today each rolls its own via `UploadFileTrait` with no dedup, variants, or quotas. Outcome: a central media service — presigned direct uploads (endpoint already live in Core), a `media` registry with morphs to owners, image variant generation (thumb/medium/large) on queue, and per-tenant storage quotas.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | Library view, replace/delete, quota visibility | Own tenant |
| Vendor Admin | `auth:vendor-api` | Upload/manage media on own entities | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Quota config, abuse takedown | All tenants |

**MVP stories:** vendor uploads product images via presigned URL → registry row `pending` → variant job → `ready` — acceptance: MIME sniffed server-side (not extension-trusted), EXIF stripped, per-tenant quota enforced at presign time, orphan sweeper deletes unattached media after TTL.

**Marketplace scenarios:** media rows carry `tenant_id` (+ `vendor_id` when vendor-owned); vendor suspension doesn't delete media (products are hidden, not destroyed).

**KPIs / risks / open decisions:** storage per tenant, orphan ratio, variant job latency. Risks: malicious file upload (sniff + re-encode images), hotlinking costs (signed CDN URLs). Open: local disk vs S3-compatible as default? WebP/AVIF conversion in MVP?
