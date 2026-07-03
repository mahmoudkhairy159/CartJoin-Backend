# Tax Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Tax`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 — integrate into checkout before launch

> **Status: Implemented (CRUD foundation).** Tax rate CRUD, translations,
> dropdown, export, and toggle-active are live across all four guards. The
> checkout-time `TaxCalculationService` described below is **not yet built** —
> see "Future" note.

## Responsibility

Stores tenant-scoped tax rates keyed by a human-readable code (e.g. `VAT`, `GST`,
`SALES_US`) and optionally scoped to a country. Each tax has a translatable
`name` (via `tax_translations`) and a percentage `rate`.

This is the **Phase-1 CRUD foundation**. The full tax engine — tax classes per
product, tax zones per geographic region, compound/priority rates, and B2B
exemptions — is deferred to a later phase (see `planning/15-tax-strategy.md` for
the original multi-table design that this consolidated model supersedes). The
`TaxCalculationService` consumed by Cart/Checkout will be added when those
features land; until then this module exposes CRUD + dropdown + export surfaces
across all four guards.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Tax` | `taxes` | `tenant_id`, `code` (unique), `rate` (decimal 8,4), `country_id` (nullable FK → countries), `is_active` (unsignedTinyInteger, default 1), polymorphic `created_by`/`updated_by` |
| `TaxTranslation` | `tax_translations` | `tax_id`, `locale`, `name` |

### Traits used by `Tax`

- `Translatable` (astrotomic) — `$translatedAttributes = ['name']`
- `Filterable` (eloquentfilter) — `modelFilter()` → `TaxFilter`
- `HasActiveScope`, `HasFactory`
- `TracksUserActionsTrait` (Core) — auto-stamps `created_by`/`updated_by` morphs from the authenticated user

## Services & Contracts

| Interface | Implementation |
|---|---|
| `TaxServiceInterface` | `TaxService` |

`TaxService` extends `BaseService` (BaseModule) and adds:
- `toggleIsActive(int $id): bool`
- `export(array $filters, int $chunkSize)` → `TaxesExport` xlsx download
- `createOne()` honours tenant isolation: on scoped guards (tenant/user/vendor)
  `tenant_id` is stripped from the request body and stamped from the
  authenticated user; only the platform admin trusts a request-supplied
  `tenant_id`.

> **Future**: `TaxCalculationServiceInterface` / `TaxCalculationService` will be
> added when the checkout-integration phase ships.

## Tax Modes (planned, driven by `tenant_settings.tax_mode`)

| Mode | Formula | Display |
|---|---|---|
| `exclusive` | `tax = price × rate` | Price + tax shown separately |
| `inclusive` | `tax = price − (price ÷ (1 + rate))` | "incl. VAT" |
| `none` | `tax = 0` | No tax line |

## ACL Permission Keys

### Platform admin — `config/acl.php` (merged into `acl`)
```
taxes.show
taxes.create
taxes.update
taxes.destroy
taxes.export
```

### Tenant admin — `config/tenant_acl.php` (merged into `tenant-acl`)
```
taxes.show
taxes.create
taxes.update
taxes.destroy
```
(No `taxes.export` on the tenant surface.)

Vendor and User guards are read-only and do not contribute to `vendor_acl.php`.

## API Endpoints

```
// Admin (auth:admin-api) — full CRUD + dropdown + export + toggle
GET|POST         /api/admin/v1/taxes
GET|PUT|DELETE   /api/admin/v1/taxes/{tax}
GET              /api/admin/v1/taxes/list-dropdown
GET              /api/admin/v1/taxes/export
PATCH            /api/admin/v1/taxes/{id}/toggle-is-active

// Tenant admin (auth:tenant-api) — full CRUD scoped to own tenant
GET|POST         /api/tenant/v1/taxes
GET|PUT|DELETE   /api/tenant/v1/taxes/{tax}
GET              /api/tenant/v1/taxes/list-dropdown
PATCH            /api/tenant/v1/taxes/{id}/toggle-is-active

// Vendor (auth:vendor-api) — read-only, scoped to vendor's tenant
GET              /api/vendor/v1/taxes
GET              /api/vendor/v1/taxes/{id}

// User (auth:user-api) — read-only, scoped to user's tenant, active only
GET              /api/user/v1/taxes
GET              /api/user/v1/taxes/{id}
```

## Database Tables

### `taxes`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `code` | varchar(50) | unique; e.g. `VAT`, `GST`, `SALES_US` |
| `rate` | decimal(8,4) | percentage, e.g. `15.0000` |
| `country_id` | bigint unsigned | nullable, FK → countries, cascade |
| `is_active` | tinyint unsigned | default `1`; `0=Inactive, 1=Active` |
| `created_at` / `updated_at` | timestamp | — |
| `created_by_type` / `created_by_id` | morph | nullable; author of the record |
| `updated_by_type` / `updated_by_id` | morph | nullable; last editor |

Indexes:
`UNIQUE(code)`, `INDEX(tenant_id)`, `INDEX(tenant_id, code)`,
`INDEX(tenant_id, country_id)`, `INDEX(tenant_id, is_active)`,
`INDEX(tenant_id, country_id, is_active)`,
`INDEX(created_by_type, created_by_id)`, `INDEX(updated_by_type, updated_by_id)`

---

### `tax_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tax_id` | bigint unsigned | FK → taxes, cascade |
| `locale` | varchar | indexed |
| `name` | varchar | translatable tax display name |

Indexes: `UNIQUE(tax_id, locale)`, `INDEX(locale)`

---

## Filters (`TaxFilter`)

`search` (translation name OR code), `code`, `name`, `tenantId`, `countryId`,
`isActive`, `dateRange`.

## Layering (follows BaseModule conventions)

```
Controller → TaxServiceInterface → TaxService → TaxRepository → Tax
                                                                ↳ TaxFilter (eloquentfilter)
```

- Admin controller extends `BaseController`; uses `permission:` middleware.
- Tenant controller extends `BaseController`; uses `tenantPermission:` middleware
  and force-scopes every list/record via `resolvedTenantId()` (404 on
  cross-tenant, never 403 — Principle I).
- Vendor & User controllers extend `App\Http\Controllers\Controller`; read-only.

## Invoice Tax Display (planned)

Order resources will eventually expose:
```json
{
  "tax_total": 42.00,
  "tax_mode": "exclusive",
  "tax_lines": [
    { "name": "Egypt VAT 14%", "rate": 0.14, "amount": 42.00 }
  ],
  "tenant_tax_number": "EGP-VAT-12345678"
}
```

## Dependencies

`Core`, `Tenant`, `Area` (for the optional `country_id` FK), `User`.
Future checkout integration will add `Product`, `Order`, `Cart`.
