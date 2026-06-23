# Currency Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Currency`
**Guards**: `auth:admin-api`
**Route files**: `admin-api.php`
**Priority**: P0 — foundational; must run before Cart, Order, Payment, PriceList, GiftCard, Wallet, SettlementPayout, ShippingProvider

## Responsibility

Manages the global list of ISO 4217 currencies available on the platform.
Currencies are platform-level (not tenant-scoped) and are referenced by FK
(`currency_id`) from all modules that deal with monetary values.

Tenant admins select their store's active currency from this list via
`tenant_settings.currency_id`. Financial records (orders, payments, refunds,
etc.) each store a direct `currency_id` FK for referential integrity.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Currency` | `currencies` | `code` (ISO 4217, unique), `symbol`, `exchange_rate` (relative to USD), `is_active` (0=Inactive, 1=Active), `created_by`, `updated_by` |
| `CurrencyTranslation` | `currency_translations` | `currency_id`, `locale`, `name` |

## Migrations

| File | Table | Notes |
|---|---|---|
| `2026_06_20_004000_create_currencies_table.php` | `currencies` | Runs before all modules that reference currencies |
| `2026_06_20_004001_create_currency_translations_table.php` | `currency_translations` | Spatie-translatable translation rows |

## Database Tables

### `currencies`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `code` | varchar(10) | unique; ISO 4217 |
| `symbol` | varchar(10) | nullable |
| `exchange_rate` | decimal(15,6) | default `1.000000` (relative to USD) |
| `created_by` | bigint unsigned | nullable; index |
| `updated_by` | bigint unsigned | nullable; index |
| `is_active` | tinyint unsigned | default `1` (0=Inactive, 1=Active); index |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `currency_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `currency_id` | bigint unsigned | FK → currencies, cascade |
| `locale` | varchar | index |
| `name` | varchar | — |

Unique: `(currency_id, locale)`

---

## Modules That Reference `currency_id`

| Module | Table | Nullable |
|---|---|---|
| Tenant | `tenant_settings` | yes (nullable, `onDelete('set null')`) |
| PriceList | `price_lists` | no |
| Cart | `carts` | no |
| Order | `orders` | no |
| Payment | `payment_intents` | no |
| Payment | `payments` | no |
| Payment | `refunds` | no |
| GiftCard | `gift_cards` | no |
| StoreCreditWallet | `wallet_accounts` | no |
| SettlementPayout | `payouts` | no |
| ShippingProvider | `provider_rate_quotes` | no |

## API Endpoints

```
// Admin surface
GET     /api/admin/currencies
POST    /api/admin/currencies
GET     /api/admin/currencies/{currency}
PUT     /api/admin/currencies/{currency}
DELETE  /api/admin/currencies/{currency}
POST    /api/admin/currencies/{currency}/activate
POST    /api/admin/currencies/{currency}/deactivate
```

## Business Rules

- Currency codes must be valid ISO 4217 codes (e.g., `USD`, `EUR`, `SAR`).
- `exchange_rate` is relative to USD (USD = 1.000000).
- Only active currencies may be selected by tenants or used in new financial records.
- Deactivating a currency does not alter existing records; it only prevents new usage.
- Currency records are never deleted — soft-deactivate via `is_active = 0` instead.
- `onDelete('restrict')` on all non-nullable FK columns prevents accidental deletion of a currency still referenced in active records.
