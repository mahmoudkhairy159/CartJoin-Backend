# {Module} Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** `Active | Scaffolded | Planned | Deferred` — must match the
> [Module Status Matrix](../README.md#module-status-matrix).

<!--
HOW TO USE THIS TEMPLATE
- Copy this file to {module}.md and fill every section in order. Do not reorder or drop sections.
- Active modules: sections 7–11 (Models, Enums, Services, ACL, Endpoints) MUST reflect actual code —
  verify against migrations, route files, and Modules/{Name}/config/{acl,tenant_acl,vendor_acl}.php.
  Never invent endpoints.
- Scaffolded/Planned modules: prefix speculative content with `> Planned:` and keep
  business rules complete. Do not present designed endpoints as implemented.
- Layering reference: [base-module.md](base-module.md).
-->

## 1. Metadata

| Field | Value |
|---|---|
| Namespace | `Modules\{Name}` |
| Status | Active / Scaffolded / Planned / Deferred |
| Priority | P0 / P1 / P2 / P3 |
| Guards | `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api` (list only the surfaces this module ships) |
| Route files | `Modules/{Name}/routes/{admin,tenant,vendor,user}-api.php` |
| Route prefixes | `/api/admin/v1/...`, `/api/tenant/v1/...`, `/api/vendor/v1/...`, `/api/user/v1/...` |

## 2. Responsibility

One paragraph: what this module owns, and what it explicitly does NOT own.

## 3. Actor & Guard Matrix

| Actor | Guard | Surface | Capabilities |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | `/api/admin/v1/...` | e.g. full CRUD across tenants |
| Tenant Admin | `auth:tenant-api` | `/api/tenant/v1/...` | e.g. CRUD within own tenant |
| Vendor Admin | `auth:vendor-api` | `/api/vendor/v1/...` | e.g. read-only / CRUD on own vendor's records in active tenant workspace |
| User (buyer) | `auth:user-api` | `/api/user/v1/...` | e.g. read-only, active records only |
| Guest (public) | none (routes in `user-api.php` without auth middleware) | `/api/user/v1/...` | e.g. public storefront reads |

## 4. Tenant & Vendor Scoping Rules

Mandatory for every catalog/commerce module. State explicitly, per surface:

- `tenant_id` comes from resolved context (`tenant()`, middleware, auth claim, validated `X-Tenant-ID`) — **never** from the request body.
- Cross-tenant (or cross-vendor) resource access returns **404, not 403**.
- Vendor-surface queries are dual-scoped: `vendor_id = auth.vendor_id AND tenant_id = current_tenant`, and the tenant-vendor link must be `approved` in `tenant_vendors`.
- Unique business identifiers (slug, SKU, code, …) are unique **per tenant**, not globally.
- Validation `unique`/`exists` rules include `->where('tenant_id', tenant('id'))`.

## 5. Architecture

```
Controller → ServiceInterface → Service → Repository → Model
```

Follows [base-module.md](base-module.md): `ApiResponseTrait`, Form Requests
(overriding `failedValidation()`), API Resources per surface
(`resources/{Admin,Tenant,Vendor,User}/...`), EloquentFilter
(`Filters/{Entity}Filter.php`), repository extends
`Prettus\Repository\Eloquent\BaseRepository`, interface bound in the module
ServiceProvider.

## 6. Models & Tables

| Model | Table | tenant_id | vendor_id | Notes |
|---|---|---|---|---|
| `{Entity}` | `{entities}` | ✅ FK → `tenants`, cascade | — / ✅ | uniques, translations, soft-removal pattern |
| `{Entity}Translation` | `{entity}_translations` | — (scoped via parent) | — | `astrotomic/laravel-translatable` |

Call out indexes, per-tenant unique constraints, and money columns (`DECIMAL(10,2)`).

## 7. Enums & State Machines

| Enum | Backing | Values |
|---|---|---|
| `{Entity}Status` | int (tinyInteger) / string | `1=..., 2=...` |

State machine (if any):

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> active
```

State transitions: who may trigger each, and what side effects fire.

## 8. Services & Contracts

Key public methods only (no exhaustive listings):

| Contract | Method | Purpose |
|---|---|---|
| `{Entity}ServiceInterface` | `create(dto)` | ... |

## 9. ACL Permissions

Keys from the module's ACL config files:

| File | Keys |
|---|---|
| `Modules/{Name}/config/acl.php` | `{entities}.index`, `{entities}.store`, ... |
| `Modules/{Name}/config/tenant_acl.php` | ... |
| `Modules/{Name}/config/vendor_acl.php` | ... (if vendor surface exists) |

Middleware: `permission:<key>` (admin), `tenantPermission:<key>` (tenant).

## 10. API Endpoints

Grouped by guard. Note read-only vs CRUD. For Active modules this list is
verified against the route files (`apiResource` calls expanded).

### Admin — `/api/admin/v1/`

| Method | Path | Name | Permission |
|---|---|---|---|
| GET | `/{entities}` | `admin-api.{entities}.index` | `{entities}.index` |

### Tenant — `/api/tenant/v1/`

### Vendor — `/api/vendor/v1/`

### User / Public — `/api/user/v1/`

## 11. Business Rules

Validation, uniqueness (per-tenant), immutability/snapshot rules, money
handling (`DECIMAL(10,2)` + `bcmath`, server-side totals only), side effects.

## 12. Events, Jobs, Notifications

| Type | Name | Trigger | Queue |
|---|---|---|---|
| Event | `{Entity}Created` | after create | — |
| Job | `Export{Entities}Job` | admin export | `exports` |
| Notification | ... | ... | `default` |

## 13. Dependencies

Upstream modules this depends on; downstream consumers. Must agree with
[dependency-map.md](../dependency-map.md) — no illegal imports.

## 14. Implementation Status

- [ ] Migrations
- [ ] Models + factories
- [ ] Services + contracts + bindings
- [ ] Form Requests + Resources + Filters
- [ ] Routes (admin / tenant / vendor / user)
- [ ] ACL configs + seeders
- [ ] Events / jobs / notifications
- [ ] Tests (PHPUnit feature tests through guard + permission middleware)
- [ ] Postman regenerated (`postman/_build_*.cjs`)

## 15. Acceptance Criteria

Testable bullets, e.g.:

- A tenant admin of tenant A requesting a tenant-B record receives **404**.
- A vendor admin sees only rows where `vendor_id = own AND tenant_id = active workspace`.
- Creating a duplicate slug within the same tenant fails 422; the same slug in another tenant succeeds.

## 16. Related Docs

- Planning: [planning/NN-....md](../planning/)
- Workflow: [workflows/....md](../workflows/)
- Business requirements: [business-requirements/....md](../business-requirements/)
- Spec-kit: `specs/NNN-.../spec.md` (if applicable)
