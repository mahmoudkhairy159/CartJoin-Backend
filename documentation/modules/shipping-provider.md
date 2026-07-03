# Shipping Provider Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Shipping\App\Provider`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P2 - carrier integrations and tracking automation

## Responsibility

Manages carrier/provider integrations such as Aramex, DHL, FedEx, local couriers, tenant-owned fleet, pickup, and marketplace-delivery networks. Shipping owns shipments; Shipping Provider owns credentials, labels, tracking synchronization, and provider capabilities.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `ShippingProvider` | `shipping_providers` | `code`, `name`, `status`, `supports_labels`, `supports_tracking` |
| `TenantShippingProvider` | `tenant_shipping_providers` | `tenant_id`, `provider_id`, encrypted credentials, `status` |
| `ProviderRateQuote` | `provider_rate_quotes` | `tenant_id`, `provider_id`, `shipment_id`, `amount`, `currency_id` (FK→currencies), `expires_at` |
| `ShipmentLabel` | `shipment_labels` | `tenant_id`, `shipment_id`, `provider_id`, `label_path`, `tracking_number` |

## Database Tables

### `shipping_providers`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `code` | varchar | unique |
| `name` | varchar | — |
| `status` | enum(active, inactive) | default `active` |
| `supports_labels` | tinyint unsigned | default `0` |
| `supports_tracking` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `tenant_shipping_providers`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `provider_id` | bigint unsigned | FK → shipping_providers, cascade |
| `credentials` | text | nullable |
| `is_active` | tinyint unsigned | default `1` |
| `status` | enum(active, inactive) | default `active` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, provider_id)`. Indexes: `INDEX(tenant_id, is_active)`

---

### `provider_rate_quotes`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `provider_id` | bigint unsigned | FK → shipping_providers, cascade |
| `shipment_id` | bigint unsigned | nullable |
| `amount` | decimal(10,2) | — |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `expires_at` | timestamp | nullable |
| `metadata` | json | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, provider_id)`

---

### `shipment_labels`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `shipment_id` | bigint unsigned | — |
| `provider_id` | bigint unsigned | FK → shipping_providers, cascade |
| `label_path` | varchar | nullable |
| `tracking_number` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, shipment_id)`, `INDEX(tracking_number)`

---

## Key Workflows

1. **Rate quote** — at checkout/cart estimation, `ShippingCalculatorService`
   asks each active `TenantShippingProvider` (via a shared `CarrierInterface`)
   for a rate; results are cached as `ProviderRateQuote` rows with a short
   `expires_at`.
2. **Label creation** — on shipment creation, `ShippingProviderService::createLabel()`
   calls the provider adapter, stores the returned PDF/ZPL at `label_path`,
   and records `tracking_number`.
3. **Tracking sync** — either polled (`PollProviderTrackingJob`, scheduled)
   or pushed (carrier webhook with signature verification) — both paths
   converge on the same `Shipping` module status-update service so tracking
   state is consistent regardless of source.
4. **Provider outage fallback** — if a provider adapter call fails or times
   out, the tenant admin can still create a shipment manually (no label,
   manual tracking number entry) — Shipping module continues to function
   without ShippingProvider.

## API Endpoints (planned)

```
GET|POST  /api/tenant/v1/shipping-providers                tenantPermission:shipping.providers.manage
PUT       /api/tenant/v1/shipping-providers/{id}/credentials
POST      /api/tenant/v1/shipments/{id}/label                generates via active provider
GET       /api/user/v1/shipments/{id}/track
POST      /api/webhooks/shipping-providers/{provider}        signed carrier webhook, tenant resolved from payload
```

## Rules

- Credentials are encrypted and tenant-scoped.
- Provider webhooks validate signatures and idempotency keys.
- Vendor admins create labels only for shipments containing their order items and assigned tenant context.
- Provider downtime falls back to manual shipment workflows.
- Rate quotes are advisory until a label is purchased — the quoted amount is not charged to the customer if it expires before checkout completes (re-quote required).

## Dependencies

`Shipping`, `Order`, `Tenant`, `Vendor`, `Currency`.

## TODOs

- [ ] Define provider adapter contract.
- [ ] Add label generation queue and retry strategy.
- [ ] Add tracking poller and webhook ingestion.

---

## ShippingProvider — Business Feature Brief

### Problem & outcome

Manual rates stop scaling when tenants want live carrier pricing, label purchase, and tracking webhooks. Outcome: a carrier adapter layer (contract + per-carrier drivers) with encrypted per-tenant credentials, live rate quoting cached briefly, label/manifest generation, and normalized tracking-event ingestion feeding Shipping's statuses.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | Enable carriers, credentials, service-level mapping | Own tenant |
| Vendor Admin | `auth:vendor-api` | Buy labels for own shipments using tenant-enabled carriers (per policy) | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Driver registry, webhook health | All tenants |

**MVP stories:** checkout asks the enabled carrier for live rates — acceptance: quote failures degrade to tenant's manual rate tables (never block checkout); credentials encrypted, never echoed; tracking webhooks signature-verified and idempotent, mapping carrier statuses to the normalized shipment state machine.

**Marketplace scenarios:** label cost attribution per vendor shipment (charged to vendor settlement or tenant per policy); carrier accounts are tenant-level in MVP (vendor-own accounts Phase 2).

**KPIs / risks / open decisions:** quote latency/success rate, label cost variance, tracking-event lag. Risks: carrier API downtime (fallback path is a hard requirement), address-format mismatches per country (validation layer). Open: first carriers to implement (regional — Aramex/Bosta? global — DHL?); label purchase in MVP or tracking-only first?
