# 15 — Tax Strategy

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Why a Dedicated Tax Module

Tax is not a simple percentage field. Real commerce involves:
- Different rates per product type (standard VAT, reduced rate for food, zero for medicine)
- Different rates per geographic zone (EU VAT, US state sales tax, GCC VAT)
- Tax-inclusive vs exclusive pricing display
- Tax registration numbers shown on invoices
- B2B tax exemptions
- Tax reports for accounting compliance

The current plan has `tax_mode` and `tax_percentage` in `tenant_settings`, which
covers simple cases. A dedicated **Tax module** handles the full complexity.

---

## Module: `Tax`
**Namespace**: `Modules\Tax`
**Dependencies**: Core, Tenant, Area (User/Product/Order when checkout integration ships)

---

## Phase 1 — Consolidated MVP (IMPLEMENTED)

The first cut collapses the original 5-table design (classes / zones /
zone-regions / rates / exemptions) into a single tenant-scoped `taxes` table
plus a `tax_translations` table for the translatable name. This covers the
common case: one rate per tax code, optionally scoped to a country.

```
taxes
  id, tenant_id (FK → tenants cascade)
  code varchar(50) UNIQUE              -- e.g. VAT, GST, SALES_US
  rate decimal(8,4)                    -- percentage, e.g. 15.0000
  country_id (nullable FK → countries cascade)
  is_active unsignedTinyInteger default 1
  created_by / updated_by (nullable morphs)
  timestamps
  INDEX(tenant_id), INDEX(tenant_id, code), INDEX(tenant_id, country_id),
  INDEX(tenant_id, is_active), INDEX(tenant_id, country_id, is_active)

tax_translations
  id, tax_id (FK → taxes cascade), locale, name
  UNIQUE(tax_id, locale), INDEX(locale)
```

ACL keys (granular): `taxes.{show,create,update,destroy,export}` for admin;
the tenant surface drops `export`. Vendor and User guards are read-only.

---

## Phase 2 — Full Multi-Table Engine (FUTURE)

When per-product-type classes, geographic zones, compound/priority rates, and
B2B exemptions are needed, the original design below will be reintroduced on
top of the MVP. The MVP `taxes` table can either be retained as a
"simple-rate" fast path or migrated into `tax_rates`.

### Data Model (target, Phase 2)

```
tax_classes
  id, tenant_id, name, description, is_default (unsignedTinyInteger, default 0)
  -- Examples: Standard Rate, Reduced Rate, Zero Rate, Exempt
  INDEX(tenant_id)

tax_zones
  id, tenant_id, name
  -- Examples: Egypt, GCC, European Union, US California

tax_zone_regions (geographic mapping)
  id, tax_zone_id, region_type (country|state|city), region_id

tax_rates
  id, tenant_id, tax_zone_id, tax_class_id
  rate (decimal 5,4)   -- e.g. 0.1400 = 14%
  name (varchar)        -- e.g. "Egypt VAT 14%"
  is_compound (unsignedTinyInteger, default 0)    -- whether this rate stacks on top of another
  priority (int)        -- order of application for compound taxes
  created_at, updated_at
  UNIQUE(tenant_id, tax_zone_id, tax_class_id)

tax_exemptions (B2B user exemptions)
  id, tenant_id, user_id, tax_registration_number
  is_active (unsignedTinyInteger, default 1), expires_at (nullable)
  created_at, updated_at

-- product_tax_class (on products table, not a separate pivot)
-- products.tax_class_id FK → tax_classes.id
```

---

## Tax Calculation at Checkout

```
TaxCalculationService::calculate(Cart $cart, Address $address): TaxBreakdown

1. Resolve tax zone from delivery address (city → state → country fallback)
2. For each cart item:
   a. Get product.tax_class_id
   b. Query tax_rates WHERE tax_zone_id = resolved_zone AND tax_class_id = product_class
   c. If user has tax_exemption → tax = 0 for this item
   d. If tax_mode = inclusive:
      item_tax = item_price - (item_price / (1 + rate))
   e. If tax_mode = exclusive:
      item_tax = item_price × rate
3. Return TaxBreakdown: { items: [{variant_id, tax_rate, tax_amount}], total_tax }
```

Tax is calculated and snapshotted into `order_items.tax_amount` at checkout.
Tax totals are stored in `orders.tax_total`. They are **immutable** after placement.

---

## Price Display (Inclusive vs Exclusive)

Controlled by `tenant_settings.tax_mode`:

| Mode | Display | Checkout |
|---|---|---|
| `inclusive` | Price includes tax; show "incl. VAT" | Extract tax from price |
| `exclusive` | Price excludes tax; add tax at checkout | Add tax on top |
| `none` | No tax applied | No tax calculation |

The storefront product listing respects this setting for price display.

---

## Invoice & Tax Reporting

Every order should generate a tax breakdown:
- Per-item tax amount in `order_items`
- Total tax in `orders.tax_total`
- Tenant's tax registration number on invoice (stored in `tenant_settings.tax_number`)

Tax reports (in CommerceReport module):
```
GET /api/tenant/reports/tax?period=monthly&from=...&to=...
→ total_tax_collected, breakdown_by_rate, breakdown_by_zone
```

---

## VAT Number on Invoice

```
tenant_settings additions:
  tax_number (varchar, nullable)     -- tenant's VAT/GST registration number
  show_tax_on_invoice (unsignedTinyInteger, default 1)
  invoice_footer_text (text, nullable)
```

---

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
GET              /api/admin/tax/rates               (cross-tenant review)
```

---

## ACL Keys

### Phase 1 (implemented) — granular per-action keys
Admin (`config/acl.php`): `taxes.show`, `taxes.create`, `taxes.update`,
`taxes.destroy`, `taxes.export`.
Tenant (`config/tenant_acl.php`): same minus `taxes.export`.

### Phase 2 (future) — additional resource keys
```
tax.classes.manage
tax.zones.manage
tax.rates.manage
tax.exemptions.manage
```

---

## Default Tax Setup for New Tenants

When a tenant is provisioned, seed:
- One default `tax_class` (Standard Rate) assigned to all products
- `tenant_settings.tax_mode = none` (no tax until tenant configures it)
- Tenant admin configures tax zones and rates in their settings

---

## B2B Tax Exemption Flow

```
1. Tenant admin creates tax_exemption for a specific User (user_id)
   with their VAT registration number
2. At checkout, TaxCalculationService checks for active exemption
3. If exempt → all tax rates = 0 for that User
4. Order invoice shows "Tax Exempt — VAT Reg: [number]"
```
