# Feature 020 — Shipping Provider

> Status: **Specified** · Owner: platform · Started: 2026-07-05
> Source requirement: [`documentation/modules/shipping-provider.md`](../../documentation/modules/shipping-provider.md)

## 1. Problem

Tenants cannot scale shipping once they outgrow flat-rate tables. They want to
enable carriers (Aramex, DHL, FedEx, local couriers, tenant-owned fleet,
pickup, marketplace delivery), negotiate per-tenant credentials, get live
rate quotes cached briefly at checkout, purchase labels (PDF/ZPL), and
ingest carrier tracking webhooks mapped onto the normalized shipment state
machine. The Shipping module owns shipment rows and statuses; ShippingProvider
owns the **carrier adapter layer**: credentials, rate quotes, label storage,
tracking sync.

Real carrier APIs (DHL/FedEx/Aramex) carry NDA-gated credentials,
country-specific signing schemes, and per-carrier SDK choices the team has
not yet picked. ShippingProvider MVP therefore ships the **contract layer**
plus a `ManualCarrier` driver that returns tenant-stored manual rates, stores
label uploads, and accepts manual tracking numbers. Live drivers slot in
behind the same `CarrierInterface` later — no rewrite.

## 2. Outcome

A tenant admin can enable a carrier from the platform registry, store
encrypted credentials, and publish manual rate quotes that the Cart
estimator surface (and any future checkout flow) can read. A user can track
a shipment by ID through a normalized read endpoint. A carrier webhook route
exists with signature verification + idempotency scaffolding so a real
driver can be slotted in without touching routing. Vendor label-purchase is
deferred (its prerequisite — Shipment/Order flows — is not yet feature-complete).

## 3. Actors & surfaces

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Manage the global provider registry (`code`, `name`, capabilities); enable/disable; view tenant bindings | All tenants |
| Tenant Admin | `tenant-api` | Enable/disable providers for own tenant; encrypt credentials; CRUD manual rate quotes; upload labels; view tracking | Own tenant |
| Vendor Admin | `vendor-api` | _(MVP: no vendor surface — deferred until Shipment module is feature-complete)_ | — |
| User | `user-api` | Read-only tracking lookup by shipment ID | Own tenant's shipments |

## 4. Functional requirements

### Registry (admin)

- **REQ-020-001** — Platform admin can list all `shipping_providers` (filtered, paginated).
- **REQ-020-002** — Platform admin can create / update / delete a provider.
  `code` is globally unique. `supports_labels` / `supports_tracking` are
  boolean capability flags.
- **REQ-020-003** — Provider records are **global** (no `tenant_id`); they
  are the platform's carrier catalog. Tenant activation is a separate row.

### Tenant activation + credentials

- **REQ-020-004** — Tenant admin can list providers enabled on their tenant
  (read from `tenant_shipping_providers` filtered by `tenant_id`).
- **REQ-020-005** — Tenant admin can **enable** a provider on their tenant
  (creates `tenant_shipping_providers` row, unique on `(tenant_id, provider_id)`).
- **REQ-020-006** — Tenant admin can store / update **encrypted credentials**
  for an enabled provider. Credentials are encrypted at rest via
  `Illuminate\Support\Facades\Crypt`. The stored value is **never echoed** in
  any response (write-only field).
- **REQ-020-007** — Tenant admin can activate / deactivate (`is_active`) or
  detach a provider for their tenant.

### Rate quotes (manual driver)

- **REQ-020-008** — Tenant admin can create a manual `provider_rate_quotes`
  row: pick an enabled provider + currency, enter `amount` and `expires_at`,
  optional `metadata`. No live carrier call.
- **REQ-020-009** — Tenant admin can list / delete rate quotes for their tenant.
- **REQ-020-010** — Rate quotes are advisory — expiry is enforced at read
  time; expired quotes are excluded from estimator results.

### Labels

- **REQ-020-011** — Tenant admin can attach a label (file upload, PDF/ZPL) to
  a shipment via a `shipment_labels` row, recording `tracking_number`. Stored
  under `shipment-labels/` disk path, served by signed URL via
  `UploadFileTrait`. (Manual path — no carrier API.)

### Tracking

- **REQ-020-012** — User can `GET /api/user/v1/shipments/{id}/track` for any
  shipment ID. Resolves the most recent tracking state from the Shipping
  module's `ShipmentEvent` rows for that shipment.
- **REQ-020-013** — Wrong-tenant shipment ID returns **404, not 403**
  (Principle I).

### Webhook ingestion (scaffold)

- **REQ-020-014** — A webhook route `POST /api/webhooks/shipping-providers/{provider}`
  accepts carrier push payloads. Verifies signature via a per-driver verifier
  bound through `CarrierInterface`. Enforces an **idempotency key**
  (`X-Webhook-Id` header) so duplicate deliveries do not double-write tracking
  events.
- **REQ-020-015** — The `ManualCarrier` driver's signature verifier accepts
  any signed payload (returns true) — sufficient to scaffold routing and
  idempotency today. Real HMAC schemes ship with real drivers.

### Carrier abstraction

- **REQ-020-016** — The module ships a `CarrierInterface` contract
  (`getRates`, `purchaseLabel`, `verifyWebhookSignature`, `normalizeTrackingEvent`).
  The `ManualCarrier` implementation is bound by default. Future live drivers
  register additional named bindings (e.g. `carrier.dhl`) and select per row.

## 5. User stories

1. **As a Platform Admin**, I manage the carrier catalog so tenants can opt in.
2. **As a Tenant Admin**, I enable Aramex on my tenant and store my API key
   (encrypted), so my checkout can later quote live rates.
3. **As a Tenant Admin**, I publish a flat $9.99 rate good for 24h so my
   storefront shows a sensible shipping option even before live carriers ship.
4. **As a Tenant Admin**, I upload a courier-issued PDF label and tracking
   number for shipment #1234 so the customer can track it.
5. **As a Customer**, I track my shipment by ID and see its latest status.
6. **As a Carrier webhook**, I deliver a tracking update signed with my
   secret; the platform records it once even if I redeliver.

## 6. Non-goals (MVP)

- Live API calls to DHL / FedEx / Aramex / Bosta — deferred (contracts only).
- Vendor label purchase (`vendor-api` surface) — deferred until Shipments +
  Orders are feature-complete.
- Automatic scheduled tracking polling — webhook push is the only ingestion
  path MVP supports; a poller ships with the first live driver.
- Rate quote → order charge settlement — quotes are advisory; settlement is
  the Payment module's job.

## 7. Clarifications (Session 2026-07-05)

| Q | A |
|---|---|
| Carrier integration depth | **Contracts + Manual driver.** `CarrierInterface` + `ManualCarrier` bound by default. No live carrier calls in MVP. |
| Rate quote source | **Manual entry by tenant admin.** `ManualCarrier::getRates()` reads the tenant's stored `provider_rate_quotes`. No live API. |
| Webhook ingestion | **Scaffold only.** Route + signature verifier contract + idempotency key handling ship now; `ManualCarrier::verifyWebhookSignature()` returns true. Real HMAC schemes ship per-carrier. |
| API surfaces | **All four guards incl. user tracking.** Admin (registry), tenant (activation, credentials, rate quotes, labels), user (read-only tracking). Vendor surface is **deferred** (Shipment module not yet complete). |

## 8. Constraints (constitution-aligned)

- **Principle I** — Tenant-owned tables (`tenant_shipping_providers`,
  `provider_rate_quotes`, `shipment_labels`) carry `tenant_id` from resolved
  context only; cross-tenant reads return 404.
- **Principle II** — Full module layering inside `Modules/ShippingProvider/`,
  `Controller → ServiceInterface → Service → Repository → Model`. No `app/`
  business logic.
- **Principle III** — Reuse `BaseController` CRUD handlers,
  `BaseFormRequest`, `ApiResponseTrait`, `CustomBaseRepository`,
  `eloquentfilter`, existing `ShippingProviderFilter` / `TenantShippingProviderFilter`
  / `ProviderRateQuoteFilter` / `ShipmentLabelFilter` scaffolds.
- **Principle IV** — Four guards + per-module ACL catalogs (`config/acl.php`,
  `config/tenant_acl.php`). Vendor surface deferred so no `vendor_acl.php`
  ships yet. Every endpoint has guard + permission middleware.
- **Principle V** — Existing migrations already conform; no schema changes
  are required. All four tables exist with correct FKs and indexes.
- **Principle VII** — Webhook ingestion writes a tracking event inside a
  transaction guarded by an idempotency key check.

## 9. Acceptance criteria

- Platform admin CRUD on `/api/admin/v1/shipping-providers` works end-to-end
  with `permission:shipping-providers.*` middleware.
- Tenant admin can enable Aramex, store encrypted credentials (never echoed),
  create a manual rate quote, and list them — all scoped to their tenant.
- A second tenant's admin cannot see the first tenant's rate quotes (404 on
  direct access, exclusion from list).
- User can `GET /api/user/v1/shipments/{id}/track` and receive normalized
  tracking events; wrong-tenant ID yields 404.
- Webhook route accepts a payload with `X-Webhook-Id`, records the tracking
  event once, and is a no-op on a second delivery of the same key.

## 10. Open decisions (parking lot)

- First real carrier to implement (regional — Aramex/Bosta? global — DHL?).
- Whether vendor-own carrier accounts ship in Phase 2 (currently tenant-level
  in MVP).
- Polling job interval for the first live driver's tracking sync.
