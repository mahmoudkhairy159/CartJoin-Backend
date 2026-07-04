# Data Model — Feature 020 Shipping Provider

## Schema status

**No schema changes.** All four tables already exist and conform to the
spec. This section documents what's there for the implementer.

## Tables

### `shipping_providers` — global carrier catalog (Principle I: NOT tenant-scoped)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `code` | varchar | UNIQUE — e.g. `aramex`, `dhl`, `manual` |
| `name` | varchar | Display name |
| `is_active` | tinyInteger | default 1 — `HasActiveScope` |
| `supports_labels` | tinyInteger | default 0 |
| `supports_tracking` | tinyInteger | default 0 |
| `created_at`, `updated_at` | timestamps | |

**Relations:** none on this table; it is referenced by `tenant_shipping_providers.provider_id`,
`provider_rate_quotes.provider_id`, `shipment_labels.provider_id`.

### `tenant_shipping_providers` — tenant activation + encrypted credentials

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants cascade |
| `provider_id` | bigint unsigned | FK → shipping_providers cascade |
| `credentials` | text nullable | `Crypt::encryptString` payload, write-only |
| `is_active` | tinyInteger | default 1 — `HasActiveScope` |
| `created_at`, `updated_at` | timestamps | |

UNIQUE (`tenant_id`, `provider_id`). INDEX (`tenant_id`, `is_active`).

**Relations:** `tenant()`, `provider()`.

### `provider_rate_quotes` — manual rate quotes (MVP source of truth)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants cascade |
| `provider_id` | bigint unsigned | FK → shipping_providers cascade |
| `shipment_id` | bigint unsigned nullable | optional link to Shipment |
| `amount` | decimal(10,2) | rate amount |
| `currency_id` | bigint unsigned | FK → currencies restrict |
| `expires_at` | timestamp nullable | NULL = never expires |
| `metadata` | json nullable | free-form carrier metadata |
| `created_at`, `updated_at` | timestamps | |

INDEX (`tenant_id`, `provider_id`).

**Relations:** `tenant()`, `provider()`, `currency()`.

### `shipment_labels` — label storage (MVP = manual upload)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants cascade |
| `shipment_id` | bigint unsigned | — |
| `provider_id` | bigint unsigned | FK → shipping_providers cascade |
| `label_path` | varchar nullable | stored path under `shipment-labels/` |
| `tracking_number` | varchar nullable | manual entry in MVP |
| `created_at`, `updated_at` | timestamps | |

INDEX (`tenant_id`, `shipment_id`). INDEX (`tracking_number`).

**Relations:** `tenant()`, `provider()`. **Appended:** `label_url` (via `UploadFileTrait`).

## Model work required (no migrations)

| Model | Change |
|---|---|
| `ShippingProvider` | Add `HasActiveScope`, `casts` for `supports_labels`/`supports_tracking` to bool, fillable already correct (`status` aliased to `is_active`), `tenantBindings()` HasManyThrough |
| `TenantShippingProvider` | Add `credentials` cast/encryption accessors (`setCredentialsAttribute` encrypts, no decrypt-on-read accessor) |
| `ProviderRateQuote` | Add `currency()` BelongsTo, `scopeUnexpired` |
| `ShipmentLabel` | Already has `UploadFileTrait` + `label_url`; add `shipment()` soft ref to `Shipment` |

## Why no `tenant_id` on `shipping_providers`?

Principle I (tenant isolation) does not require **every** table to be
tenant-scoped — it requires tenant-owned tables to be scoped. The carrier
registry is a platform catalog, like `currencies` or `countries`. Tenant
ownership begins at `tenant_shipping_providers`, which carries the FK +
unique constraint enforcing one activation per tenant per provider.
