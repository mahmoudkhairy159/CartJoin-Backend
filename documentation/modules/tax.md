# Tax Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Tax`
**Guards**: `auth:admin-api`, `auth:tenant-api`
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P1 — integrate into checkout before launch

## Responsibility

Manages jurisdiction-based tax rules: tax classes per product, tax zones
per geographic region, tax rates per zone+class combination, and B2B tax
exemptions. Provides `TaxCalculationService` consumed by Cart and Checkout
to compute item-level and order-level tax amounts.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `TaxClass` | `tax_classes` | `tenant_id`, `name`, `description`, `is_default` (unsignedTinyInteger, default 0) |
| `TaxZone` | `tax_zones` | `tenant_id`, `name` |
| `TaxZoneRegion` | `tax_zone_regions` | `tax_zone_id`, `region_type` (country\|state\|city), `region_id` |
| `TaxRate` | `tax_rates` | `tenant_id`, `tax_zone_id`, `tax_class_id`, `rate` (decimal 5,4), `name`, `is_compound` (unsignedTinyInteger, default 0), `priority` |
| `TaxExemption` | `tax_exemptions` | `tenant_id`, `user_id`, `tax_registration_number`, `is_active` (unsignedTinyInteger, default 1), `expires_at` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `TaxServiceInterface` | `TaxService` |
| `TaxCalculationServiceInterface` | `TaxCalculationService` |

### Key Service Methods — TaxCalculationService
```php
calculate(Cart $cart, Address $deliveryAddress, ?User $user): TaxBreakdown
// Returns per-item tax amounts and total_tax
```

Calculation steps:
1. Resolve tax zone from delivery address (city → state → country fallback)
2. For each cart item: get `product.tax_class_id`
3. Check if user has active `tax_exemption` → if yes, tax = 0
4. Query matching `tax_rates` for zone + class
5. Apply `inclusive` or `exclusive` mode per `tenant_settings.tax_mode`
6. Sum all item taxes into `TaxBreakdown`

## Tax Modes

| Mode | Formula | Display |
|---|---|---|
| `exclusive` | `tax = price × rate` | Price + tax shown separately |
| `inclusive` | `tax = price − (price ÷ (1 + rate))` | "incl. VAT" |
| `none` | `tax = 0` | No tax line |

## Product–Tax Class Assignment

`products.tax_class_id` FK → `tax_classes.id` (nullable).
If null, falls back to the tenant's `is_default` tax class.

## ACL Permission Keys (`config/acl.php`)

```
tax.classes.manage
tax.zones.manage
tax.rates.manage
tax.exemptions.manage
```

## API Endpoints

```
// Tenant admin
GET|POST         /api/tenant/tax/classes
GET|PUT|DELETE   /api/tenant/tax/classes/{class}

GET|POST         /api/tenant/tax/zones
GET|PUT|DELETE   /api/tenant/tax/zones/{zone}
GET|POST         /api/tenant/tax/zones/{zone}/regions

GET|POST         /api/tenant/tax/rates
GET|PUT|DELETE   /api/tenant/tax/rates/{rate}

GET|POST         /api/tenant/tax/exemptions
PUT|DELETE       /api/tenant/tax/exemptions/{exemption}

// Admin
GET              /api/admin/tax/rates
```

## Database Tables

### `tax_classes`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `name` | varchar | — |
| `description` | text | nullable |
| `is_default` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, is_default)`

---

### `tax_zones`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `name` | varchar | — |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`

---

### `tax_zone_regions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tax_zone_id` | bigint unsigned | FK → tax_zones, cascade |
| `region_type` | enum(country, state, city) | default `country` |
| `region_id` | bigint unsigned | soft ref (no FK) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tax_zone_id, region_type)`

---

### `tax_rates`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `tax_zone_id` | bigint unsigned | FK → tax_zones, cascade |
| `tax_class_id` | bigint unsigned | soft ref (no FK) |
| `name` | varchar | — |
| `rate` | decimal(5,4) | default `0` |
| `is_compound` | tinyint unsigned | default `0` |
| `priority` | integer unsigned | default `1` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, tax_zone_id, tax_class_id)`

---

### `tax_exemptions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | FK → users, cascade |
| `tax_registration_number` | varchar | nullable |
| `is_active` | tinyint unsigned | default `1` |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, user_id)`, `INDEX(tenant_id, is_active)`

---

## Invoice Tax Display

Order resources expose:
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

`Core`, `Tenant`, `Product`, `Order`, `Area`, `User`
