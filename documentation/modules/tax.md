# Tax Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Tax`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 — integrate into checkout before launch

> **Status: Implemented (CRUD foundation + checkout integration).** Tax rate
> CRUD, translations, dropdown, export, and toggle-active are live across all
> four guards. Checkout-time tax calculation is **live today** through
> `Modules\Pricing\App\Services\Stages\TaxStage`, which resolves the active
> rate via Tax's own `TaxResolverInterface` (see Services & Contracts below)
> — the old "not yet built / Future" framing is obsolete. The broader
> tax-class / tax-zone / compound-rate engine remains deferred (see
> `planning/15-tax-strategy.md`).

## Responsibility

Stores tenant-scoped tax rates keyed by a human-readable code (e.g. `VAT`, `GST`,
`SALES_US`) and optionally scoped to a country. Each tax has a translatable
`name` (via `tax_translations`) and a percentage `rate`.

This is the **Phase-1 CRUD foundation + checkout rate resolution**. The full
tax engine — tax classes per product, tax zones per geographic region,
compound/priority rates, and B2B exemptions — is deferred to a later phase
(see `planning/15-tax-strategy.md` for the original multi-table design that
this consolidated model supersedes). Checkout-time rate resolution, however,
is **already live**: `Modules\Pricing\App\Services\Stages\TaxStage` resolves
the active general rate per tenant through the producer-owned
`TaxResolverInterface` (constitution Principle II), so Tax owns the contract
its consumer calls rather than Pricing reaching into Tax's Eloquent model
directly. The `tax_class_id` column on `products` is a dormant,
schema-ready placeholder for a future tax-class feature — no code path reads
it for rate resolution today (it is documented as such, not silently
ignored).

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Tax` | `taxes` | `tenant_id`, `code` (unique per tenant), `rate` (decimal 8,4), `country_id` (nullable FK → countries), `is_active` (unsignedTinyInteger, default 1), polymorphic `created_by`/`updated_by` |
| `TaxTranslation` | `tax_translations` | `tax_id`, `locale`, `name` |

### Traits used by `Tax`

- `Translatable` (astrotomic) — `$translatedAttributes = ['name']`
- `Filterable` (eloquentfilter) — `modelFilter()` → `TaxFilter`
- `HasActiveScope`, `HasFactory`
- `TracksUserActionsTrait` (Core) — auto-stamps `created_by`/`updated_by` morphs from the authenticated user

## Services & Contracts

| Interface | Implementation | Purpose |
|---|---|---|
| `TaxServiceInterface` | `TaxService` | CRUD + export + toggle (Tax's own four-guard surface) |
| `TaxResolverInterface` | `TaxResolverService` | Cross-module rate resolution for checkout (consumed by `Modules\Pricing\TaxStage`) |

`TaxService` extends `BaseService` (BaseModule) and adds:
- `toggleIsActive(int $id): bool`
- `export(array $filters, int $chunkSize)` → `TaxesExport` xlsx download
- `createOne()` honours tenant isolation: on scoped guards (tenant/user/vendor)
  `tenant_id` is stripped from the request body and stamped from the
  authenticated user; only the platform admin trusts a request-supplied
  `tenant_id`.

`TaxResolverInterface` is the **producer-owned** contract (constitution
Principle II) that `Modules\Pricing\App\Services\Stages\TaxStage` consumes at
checkout time instead of importing Tax's Eloquent model directly — the same
pattern as `CouponPriceResolverInterface` and Shipping's rate interfaces. It
exposes a single tenant-scoped method:

```php
public function resolveRate(int $tenantId): ?string;
```

`TaxResolverService` runs the "most recent active row" selection
(`where('tenant_id', $tenantId)->where('is_active', true)->orderByDesc('id')->first()`)
and returns the rate as a decimal string (matching `Tax.rate`'s `decimal:4`
cast) for bcmath-safe math in the consumer, or `null` when no active row
exists (zero-rated). Scope is general per-tenant rate only; a tax-class
parameter is intentionally omitted until a real tax-class feature exists
(see spec `054-tax-audit` Clarifications / research.md R4). Bound in
`TaxServiceProvider::registerServices()` next to `TaxServiceInterface`.

## Observers

| Observer | Model | Purpose |
|---|---|---|
| `TaxObserver` | `Tax` | Mirrors the tenant's effective rate onto `tenant_settings.tax_rate` after every save and delete |

`taxes` remains the source of truth; `tenant_settings.tax_rate` is a
denormalised read cache so storefront, pricing-preview and vendor-terms callers
can read one column instead of re-running the resolver query per request. The
observer RECOMPUTES through the same `TaxResolverInterface` that Pricing
consumes (never increments), so the mirrored value cannot disagree with what
the resolver would return; a tenant with no active tax row settles back to `0`.
A row that moves between tenants recomputes both the old and the new tenant.
The write skips timestamps — a rate mirror is not an actor's settings edit and
must not show up as configuration drift in the settings audit trail.

`tenant_settings.tax_rate` is therefore READ-ONLY on every API surface: it is
absent from the settings registry, so a PUT naming it is rejected 422.

## Tax Modes (driven by `config('pricing.tenant_tax_mode')`)

Tax mode is a single platform-wide setting owned by `Modules/Pricing`, not a
per-tenant column — the former `tenant_settings.tax_mode` was removed
(2026-08-25). `TaxStage` applies it, and Commission's `inherit` tax treatment
reads the same key so the commission base and the tax it derives from always
agree.

| Mode | Formula | Display |
|---|---|---|
| `exclusive` (default) | `tax = price × rate` | Price + tax shown separately |
| `inclusive` | `tax = price − (price ÷ (1 + rate))` | "incl. VAT" |

A zero/absent rate yields no tax line regardless of mode.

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
| `code` | varchar(50) | unique **per tenant** (`UNIQUE(tenant_id, code)`); e.g. `VAT`, `GST`, `SALES_US` — two tenants can each use the same code (054-tax-audit, REQ-054-001) |
| `rate` | decimal(8,4) | percentage, e.g. `15.0000` |
| `country_id` | bigint unsigned | nullable, FK → countries, cascade |
| `is_active` | tinyint unsigned | default `1`; `0=Inactive, 1=Active` |
| `created_at` / `updated_at` | timestamp | — |
| `created_by_type` / `created_by_id` | morph | nullable; author of the record |
| `updated_by_type` / `updated_by_id` | morph | nullable; last editor |

Indexes:
`UNIQUE(tenant_id, code)` (per-tenant since 054-tax-audit; previously a global
`UNIQUE(code)` plus a redundant non-unique `INDEX(tenant_id, code)`, both
replaced by the composite unique),
`INDEX(tenant_id)`, `INDEX(tenant_id, country_id)`,
`INDEX(tenant_id, is_active)`, `INDEX(tenant_id, country_id, is_active)`,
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

Tax exposes the `TaxResolverInterface` consumed by `Pricing` (specifically
`Modules\Pricing\App\Services\Stages\TaxStage`); Pricing depends on the
interface only — never on Tax's Eloquent model — so the dependency direction
is correct (producer owns the contract). `Cart` and `Order` consume Tax
transitively through Pricing's quote. A future tax-class feature would add a
direct `Product` dependency (rates keyed by `products.tax_class_id`, which is
a dormant column today).

## Tenancy Ownership (Feature 077)

Taxes are `T` with per-tenant codes; tax translations are `P→T`.
