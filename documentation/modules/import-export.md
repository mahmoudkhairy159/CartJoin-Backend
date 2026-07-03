# Import Export Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: Shared import/export services in `Core`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 - catalog and operations productivity

## Responsibility

Provides asynchronous CSV/XLSX import and export workflows for catalog, inventory, orders, Users, vendors, reports, coupons, and settlements. Jobs are tenant-scoped and auditable.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `ImportJob` | `import_jobs` | `tenant_id`, `actor_type`, `actor_id`, `module`, `status`, `file_path`, `error_count` |
| `ImportRowError` | `import_row_errors` | `tenant_id`, `import_job_id`, `row_number`, `field`, `message` |
| `ExportJob` | `export_jobs` | `tenant_id`, `actor_type`, `actor_id`, `module`, `status`, `file_path`, `expires_at` |

## Database Tables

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

---

## Rules

- Imports validate tenant, vendor, SKU, category, and branch ownership row by row.
- Vendor imports affect only products, variants, inventory, and media owned by their vendor in the current tenant.
- Exports are generated on the `exports` queue and delivered through signed URLs.
- Failed rows are reported without exposing another tenant's identifiers.

## TODOs

- [ ] Standardize import preview, commit, and rollback flow.
- [ ] Add file templates per module and locale.
- [ ] Add progress notifications and retention cleanup.

---

## ImportExport — Business Feature Brief

### Problem & outcome

Bulk data movement already exists piecemeal (admins/users/tenants/vendors Excel pipelines in their modules, `import_jobs` tables in Core). Outcome: a unified framework — template registry, dry-run validation preview (exists), chunked queued execution, row-error reporting, and per-guard scoping — that commerce modules (products, inventory, prices) plug into.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | Any registered import/export, cross-tenant | All tenants |
| Tenant Admin | `auth:tenant-api` | Tenant-scoped types (products, inventory, users) | Own tenant |
| Vendor Admin | `auth:vendor-api` | Own-catalog types (products, stock, prices) | Own vendor + current tenant |

**MVP stories:** vendor bulk-imports 5k products — acceptance: dry-run returns row-level errors before any write; execution is chunked + resumable; every created row is force-scoped to `(vendor, tenant)` regardless of file contents (file can never inject another tenant_id); job progress pollable; failures produce a downloadable error file.

**Marketplace scenarios:** tenant exports include vendor attribution; vendor exports contain only their dual-scoped rows.

**KPIs / risks / open decisions:** import success rate, rows/minute, error-file usage. Risks: memory blowups on giant files (streaming readers, already chunked), formula injection in exported CSV (escape leading `=+-@`). Open: unified `import_jobs` schema migration for existing module pipelines, or adapter layer over them?
