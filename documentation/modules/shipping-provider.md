# Shipping Provider Module

## Bosta outbound pilot

Booking is disabled unless `BOSTA_BOOKINGS_ENABLED` is enabled and the tenant ID
is present in `BOSTA_BOOKING_TENANTS`. Configure the active Bosta tenant binding
with encrypted `api_key` and `webhook_secret` credentials. Configure
`/api/webhooks/shipping-providers/bosta` with the matching
`X-CartJoin-Bosta-Authorization` header in Bosta. `BOSTA_TEST_MODE` defaults
to true and is allowed only in local and testing environments. The booking
retains test provenance and test callbacks cannot authorize cash collection.
Explicit live mode requires the canonical HTTPS Bosta endpoint.

Tenant staff queue bookings from shipment detail or
`POST /api/tenant/v1/shipments/{shipment}/bosta-booking` with the carrier district
ID and package size. The order must be financially eligible and the parcel
must be allocated in a sealed manifest. Booking uses the effective delivery
address. The pilot supports prepaid multiple parcels and single-seller,
single-parcel COD in EGP. GET shows the booking, observation, and collection
details. Use `/waybill` for the private outbound PDF. `POST /withdraw` releases
an unsent queued request. For a submission with unknown outcome, look up the
booking in Bosta and use `POST /recover` with its tracking number. Recovery
attaches a verified booking with the original business reference.

Authenticated API lookup corroborates shipment events. Older callbacks without
corroborating event history are retained as observations for review. Only
corroborated observations advance fulfillment. Collection and remittance are
separate records. Before live activation, verify the carrier’s account-specific
responses, missed and out-of-order events, waybill retrieval, and statements.
An operator can use the existing authorized parcel confirmation flow when a
missing callback leaves verifiable handoff evidence in the carrier workspace.
Only a corroborated carrier termination before handoff can close a submitted
booking and release its hold from a callback.
Callbacks preserve observations for a closed booking without advancing its
shipment.
Complete two consecutive COD remittance cycles with zero unexplained variance
before expanding the pilot.

The enable flag and tenant allowlist also govern carrier requests for retained
outbound and reverse bookings. While disabled, workers and callbacks leave the
retained work available for authorized inspection. They make no lookup,
submission, or document download request to Bosta.
Deactivate a carrier account with retained Bosta evidence to pause new work
and preserve its booking, pickup, and reconciliation history. The API rejects
account deletion and changes to the provider code while that evidence exists.

## Bosta COD remittance reconciliation

Tenant finance staff with `shipping-providers.reconcile-cod` can submit up to
100 normalized EGP statement rows to
`POST /api/tenant/v1/shipping-providers/bosta/remittances`. The input has a
tenant Bosta `binding_id` and `rows` with `tracking_number`,
`transfer_reference`, `collected_amount`, `fee_amount`, `net_amount`, and
`transferred_at` (Egyptian calendar date, YYYY-MM-DD). Money is provided as
decimal strings. The collected amount must equal the fees plus net amount.
The same account, transfer, and tracking number replays the retained row.
Changing its values returns 409.

A match requires the carrier booking, authenticated delivered collection,
and the tenant-approved COD payment to agree on currency and exact amount.
The retained record IDs identify each supporting source. A booking can be
matched once. Outstanding rows remain visible to finance as `attention`.
Use the GET listing and POST `/{line}/retry` after resolving the discrepancy.
Matching records remittance evidence. Payment capture and vendor payout
remain separate authorized actions.

### Version 2 synthetic COD statements

Tenant finance can preview or import a versioned fixture with the same
`shipping-providers.reconcile-cod` permission. For the dashboard CSV, use these
columns in order and repeat the version, account binding and statement reference
on each row.

```csv
version,binding_id,statement_reference,line_reference,tracking_number,occurred_at,currency,type,amount
2,17,STAT-2026-11,A-001,ABC123,2026-11-19,EGP,collection,500.00
2,17,STAT-2026-11,A-002,ABC123,2026-11-19,EGP,fee,10.00
2,17,STAT-2026-11,A-003,ABC123,2026-11-19,EGP,adjustment,-5.00
2,17,STAT-2026-11,A-004,ABC123,2026-11-19,EGP,transfer,480.00
```

The API accepts `{version, binding_id, statement_reference, rows}` at
`POST /api/tenant/v1/shipping-providers/bosta/statements/preview` and
`POST /api/tenant/v1/shipping-providers/bosta/statements`. Each `rows` entry
uses the remaining six CSV columns. Dates use `YYYY-MM-DD`. Amounts are exact
two-decimal strings. Adjustments can be signed. Preview saves nothing. Import
retains immutable batch receipts, entries, allocations, and review evidence.
The account binding and external statement or line identity scope replay.
Changing previously imported evidence under the same identity returns 409.
When the imported lines are waiting for matching source evidence, use
`POST /api/tenant/v1/shipping-providers/bosta/statements/{batch}/recheck` with
the same finance permission. The recheck evaluates the saved entries and adds
allocations or review results. It preserves the original receipt and input.

For eligible single-seller, single-parcel EGP COD orders, verified collection
less fees plus adjustments is the expected transfer. Compare that with the
sum of recorded transfers for the parcel. In the sample, EGP 480.00 against
an expected EGP 485.00 leaves a short transfer of EGP 5.00. The difference
stays visible until additional verified statement evidence accounts for it.
COD payment approval, fulfillment, and vendor payout stay with their owning
workflows.

Platform finance can read statement exceptions at
`GET /api/admin/v1/shipping-providers/bosta/statement-exceptions?tenant_id={id}`
with `shipping-providers.show-cod-statements`. The store filter is required.
Review rows include the statement identity, comparison amounts, and any scoped
links to source records. The list shows the latest unresolved evidence.
The legacy remittance endpoints and attention queue
remain available. Version 2 uses synthetic fixtures pending a separately
authorized pilot and verified carrier statement contract.

## Bosta customer return pickup

The Tenant return detail can queue a Bosta customer return pickup for an
approved return with one verified live outbound Bosta booking and an Egyptian
delivery address. `POST /api/tenant/v1/returns/{return}/bosta-pickup` requires
`returns.update` and `shipping-labels.create`. The same route supports scoped
GET with `returns.show`. Submission uses a retained reference, rechecks the
original operator and return before carrier I/O, and recovers a missed enqueue
every five minutes. A booking with an uncertain response stays in Needs review.
The worker checks the retained carrier account, reference and reverse service
type before attaching a newly created pickup.
When available, `POST /api/tenant/v1/returns/{return}/bosta-pickup/recover`
accepts `tracking_number` and the current `revision` from the pickup GET.
The action checks both queue permissions and verifies the carrier account,
retained reference, tracking number, provider delivery ID, and reverse service
type. It attaches an existing pickup. Definitive authenticated evidence that
the pickup ended before collection can release manual scheduling. The current
HTTP lookup cannot establish that timing. A missing booking response or a
standalone cancellation status leaves the pickup in review. Local tests use a
fake transport to verify the definitive evidence path. Both actions require the
enabled pilot configuration.

Authenticated customer-return-pickup observations are corroborated against the
registered carrier account, return reference, booking number and carrier
state. Booking records a ReturnShipment tracking number. Staff still inspect
actual goods, record physical receipt and decide whether to refund or exchange.
Bosta customer return pickup does not issue a waybill. Continue using external
labels for manual reverse shipments.

November 2026: verified callbacks also atomically write the Shipping-owned
[retained evidence ledger](shipping-evidence.md). The test adapter requires actual
absolute timestamps; test provenance cannot be supplied by a caller. This does
not yet connect callbacks to whole-order dispatch/delivery or payment settlement.

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — full Controller→Service→Repository→Contract layering across Admin (provider registry CRUD), Tenant (enable/credentials/rate-quotes/labels), Vendor (label purchase, gated by an opt-in policy flag — REQ-048-001), User (tracking), and a signed carrier-webhook surface. Encrypted write-only credentials, textbook-correct signature trust boundary with idempotency-key dedupe. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\ShippingProvider`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`, plus a public (signature-verified) webhook surface
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`, `webhook.php`
**Priority**: P2 - carrier integrations and tracking automation

> **Conventions** (project-wide rules, apply to this module):
> - Every enum and boolean column is `unsignedTinyInteger`. Enums backed by a
>   PHP native enum; flags (`is_active`, `supports_labels`, `supports_tracking`,
>   `vendor_label_purchase_enabled`) read as plain ints 0/1 with **no**
>   `boolean` cast. The 048 audit removed the forbidden `'boolean'` casts from
>   `TenantShippingProvider.is_active` and `ShippingProvider.supports_*`.
> - Encrypted credentials (`TenantShippingProvider.credentials`) are write-only:
>   `setCredentialsAttribute()` encrypts on write, `$hidden` blocks serialization,
>   `decryptCredentials()` is the only read path (reserved for carrier drivers).

## Responsibility

Manages carrier/provider integrations such as Aramex, DHL, FedEx, local couriers, tenant-owned fleet, pickup, and marketplace-delivery networks. Shipping owns shipments; Shipping Provider owns credentials, labels, tracking synchronization, and provider capabilities.

The carrier connection picker uses `GET /api/tenant/v1/shipping-providers/available`.
It requires `shipping-providers.enable` and returns paginated IDs and names of
active platform carriers with no binding for the authenticated tenant.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `ShippingProvider` | `shipping_providers` | `code`, `name`, `status` (tinyint), `supports_labels`, `supports_tracking` (tinyint flags). Global platform catalog. |
| `TenantShippingProvider` | `tenant_shipping_providers` | `tenant_id`, `provider_id`, encrypted `credentials`, `is_active`, `vendor_label_purchase_enabled` (tinyint flag, REQ-048-001) |
| `ProviderRateQuote` | `provider_rate_quotes` | `tenant_id`, `provider_id`, `shipment_id`, `amount`, `currency_id` (FK→currencies), `expires_at` |
| `ShipmentLabel` | `shipment_labels` | `tenant_id`, `shipment_id`, `provider_id`, `label_path`, `tracking_number` |

## Database Tables

### `shipping_providers`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `code` | varchar | unique |
| `name` | varchar | — |
| `status` | tinyint unsigned | default `1` (manual filtering — this table deliberately does NOT use HasActiveScope, which hard-codes `is_active`) |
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
| `credentials` | text | nullable, encrypted write-only |
| `is_active` | tinyint unsigned | default `1` |
| `vendor_label_purchase_enabled` | tinyint unsigned | default `0` — REQ-048-001 opt-in gate for the Vendor label-purchase surface |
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

## Contracts & Carrier Drivers

`Modules\ShippingProvider\App\Contracts\CarrierInterface` is the carrier-adapter
contract (one implementation per carrier + the default `ManualCarrier`):

- `getRates(int $tenantId, int $providerId, array $address): array` — live/manual rate quotes.
- `purchaseLabel(int $tenantId, int $shipmentId, int $providerId, array $payload): ShipmentLabel` — purchase (or, for the manual driver, store) a shipping label.
- `verifyWebhookSignature(Request $request, string $rawBody): bool` — the webhook trust boundary (ManualCarrier always returns true; real drivers enforce HMAC).
- `normalizeTrackingEvent(array $payload): array{status: int, description: ?string, occurred_at: string}` — map a carrier payload to a `ShipmentStatus` int value (the `ShipmentEvent.status` / `Shipment.status` columns are tinyInt-backed enum casts — a string slug would TypeError).

Drivers are resolved by the named container binding `"carrier.{code}"`
(`carrier.dhl`, `carrier.aramex`, …), falling back to the default
`CarrierInterface` binding (`ManualCarrier`). `ShippingWebhookService::resolveCarrier()`
and `ShipmentLabelService::resolveCarrierForProvider()` both use this pattern.

## Key Workflows

1. **Rate quote** — at checkout/cart estimation, `ShippingCalculatorService`
   asks each active `TenantShippingProvider` (via `CarrierInterface::getRates()`)
   for a rate; results are cached as `ProviderRateQuote` rows with a short
   `expires_at`. (`ManualCarrier::getRates()` reads the tenant's stored manual quotes.)
2. **Label creation** (REQ-048-002) — `ShipmentLabelService::createForShipment()` /
   `createForVendor()` resolve the tenant's **named** carrier driver for the
   request's provider and call `CarrierInterface::purchaseLabel()`, adopting the
   returned `label_path`/`tracking_number`. When no named driver is bound (the
   MVP `ManualCarrier`-only setup) or the adapter call fails/times out, the
   request-supplied manual upload (a `label` file → `label_path` via
   `UploadFileTrait`, plus an optional `tracking_number`) is used as-is — the
   doc's "provider outage fallback" rule. No behavior change from pre-048 when
   only `ManualCarrier` is configured.
3. **Tracking sync** — pushed via the signed carrier webhook
   (`ShippingWebhookController` → `ShippingWebhookService::ingest()`), which
   verifies the carrier signature, dedupes by `X-Webhook-Id`, scopes the
   shipment lookup by `(id, tenant_id)` with a 404 on mismatch (Principle I),
   normalizes the event to a `ShipmentStatus` int, and appends a
   `ShipmentEvent` + syncs `Shipment.status`. A polled tracker
   (`PollProviderTrackingJob`) is an explicit future TODO.
4. **Provider outage fallback** — if a provider adapter call fails or times out,
   manual label upload still works (provider outage fallback rule). Shipping
   module continues to function without a live ShippingProvider binding.

## Vendor label-purchase surface (REQ-048-001)

The Vendor surface is the documented self-service capability that was entirely
absent before this audit (`routes/vendor-api.php` was empty). It is now:

- **HTTP edge** — `ResolveVendorTenantMiddleware` (from `Modules/Vendor`, 030)
  mounted on the `api/vendor` route group: reads `X-Tenant-ID`, validates an
  `approved` `tenant_vendors` row, 404s (anti-enumeration) on missing/invalid/
  non-approved, merges the resolved `tenant_id` into the request.
- **Service layer** — `ShipmentLabelService::createForVendor()` runs three
  checks in order: `ensureVendorApproved()` (Principle IV —
  `TenantVendorStatus::APPROVED->value`), `ensureVendorOwnsShipment()`
  (Principle I — the shipment belongs to this vendor's sub-order in this
  tenant), then `ensureVendorLabelPurchaseEnabled()` (the REQ-048-001 policy
  gate — `tenant_shipping_providers.vendor_label_purchase_enabled` must be 1).
  Ownership/approval failures throw `ModelNotFoundException` → 404; a disabled
  policy flag throws `VendorLabelPurchaseDisabledException` → 403 (a deliberate
  Tenant-Admin decision the vendor may know about, distinct from a missing
  resource). The controller reads the middleware-merged `tenant_id` lazily per
  action, never in the constructor.

## API Endpoints

```
// Admin surface — auth:admin-api (provider registry CRUD)
GET|POST         /api/admin/v1/shipping-providers
GET|PUT|DELETE   /api/admin/v1/shipping-providers/{provider}

// Tenant surface — auth:tenant-api
GET              /api/tenant/v1/shipping-providers
GET              /api/tenant/v1/shipping-providers/available?search=&page=&per_page=
POST             /api/tenant/v1/shipping-providers/{providerId}/enable
PUT              /api/tenant/v1/shipping-providers/{providerId}/credentials
POST|DELETE      /api/tenant/v1/shipping-providers/{providerId}/{activate,deactivate,destroy}
GET|POST         /api/tenant/v1/shipping-rate-quotes
GET|DELETE       /api/tenant/v1/shipping-rate-quotes/{id}
GET|POST         /api/tenant/v1/shipments/{shipmentId}/labels
DELETE           /api/tenant/v1/shipments/{shipmentId}/labels/{id}

// Vendor surface — auth:vendor-api + ResolveVendorTenantMiddleware + X-Tenant-ID
GET|POST         /api/vendor/v1/shipments/{shipmentId}/labels

// User surface — auth:user-api (read-only tracking)
GET              /api/user/v1/shipments/{shipmentId}/track

// Carrier webhook surface — public, signature-verified (no JWT)
POST             /api/webhooks/shipping-providers/{provider}
```

## Rules

- Credentials are encrypted, tenant-scoped, and write-only.
- Provider webhooks validate signatures and idempotency keys (`X-Webhook-Id`); the carrier signature — not a JWT — is the trust boundary.
- A Vendor Admin may purchase labels only for shipments containing their own order items, in an approved tenant workspace, AND only when the Tenant Admin has explicitly enabled `vendor_label_purchase_enabled` for that provider (REQ-048-001; default off — no silent capability grant on deploy).
- Provider downtime falls back to manual label upload / manual tracking entry.
- Rate quotes are advisory until a label is purchased — the quoted amount is not charged if it expires before checkout completes (re-quote required).

## Dependencies

`Shipping`, `Order`, `Tenant`, `Vendor`, `Currency`.

## TODOs

- [x] ~~Define provider adapter contract.~~ — `CarrierInterface` exists (`getRates` / `purchaseLabel` / `verifyWebhookSignature` / `normalizeTrackingEvent`) with `ManualCarrier` as the default.
- [x] ~~Add tracking webhook ingestion.~~ — `ShippingWebhookController` / `ShippingWebhookService` (signed, deduped, 048-fixed to emit `ShipmentStatus` int values).
- [ ] Add label generation queue and retry strategy (REQ-048-002 wires creation through the adapter synchronously with manual fallback; a queued retry pipeline is the natural follow-up).
- [ ] Add tracking poller (`PollProviderTrackingJob`) — currently push-only via webhook.
- [ ] Real carrier drivers (Aramex/DHL/FedEx/Bosta/J&T) — Phase 2.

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

## Tenancy Ownership (Feature 077)

Tenant-provider configuration, quotes, and labels are `T`; the provider catalogue is global/parent-linked.

## Signed test adapter and callback hardening — 18 November 2026

The manual carrier now rejects every unauthenticated callback. Progress for manual shipments is recorded through authorized staff operations. A named carrier must verify the sender before any receipt/dedupe lookup. The callback route is explicitly excluded from storefront resolution because its trusted context comes from the verified carrier and persisted label, never an arbitrary storefront header.

`SHIPPING_TEST_ADAPTER_ENABLED=true` enables the named `carrier.test` adapter only in local/testing. Create a global provider with code `test`, enable it for the tenant, and store a private `test_webhook_secret` of at least 32 characters in that tenant's encrypted credentials. Test label creation produces a deterministic private PDF marked TEST / NOT VALID FOR SHIPPING, no remote booking or real charge, and a short-lived local temporary URL. Test execution remains disabled in production even with the flag set. Tenant test label creation does not require a placeholder upload.

`POST /api/webhooks/shipping-providers/test` uses `X-Webhook-ID` and `X-Test-Signature = HMAC-SHA256(eventId + "\n" + exactRawBody, tenantSecret)`. Signed JSON contains tenant_id, shipment_id, status, optional description and occurred_at. The shipment must belong to that tenant and already carry a label for this provider. Invalid signatures return 401; foreign/unrelated resources 404; malformed status/time 422; changed payload under the same event key 409; an identical replay 200; a new accepted event 202. Test secrets and OTPs never belong in client guides or screenshots.

Durable `shipping_webhook_receipts` retain tenant/provider-scoped hashed event identity, payload hash, shipment and normalized event data. Cache clearing cannot reactivate a replay. Receipt and tracking write are atomic; shipment row locks serialize concurrent label retries and deterministic carrier labels are reused. Late progress is retained in history without regressing the parent status, and trusted delivery stamps delivered_at.

New label writes require the owning shipment and an enabled active tenant-provider binding. Carrier-produced labels take precedence over uploaded metadata. An uncertain adapter exception requires review instead of fabricating a successful manual booking; an explicitly selected manual provider remains available. Existing label/history reads remain available for servicing.

### Shipment-scoped label choices and retained evidence

`GET /api/{tenant|vendor}/v1/shipments/{shipmentId}/labels/providers` requires the corresponding shipping-labels.create permission. It returns only active enabled tenant providers; vendor choices also require approved workspace ownership and vendor_label_purchase_enabled. Results contain id/name/code/label_mode/is_test, never credentials. Disabled development carriers are omitted. Wrong-scope shipments return404. Manual providers require a real label file in the service after ownership checks; generated labels do not require a placeholder file.

Label resources retain an is_test marker for generated development PDFs. Tenant deletion now delegates through the service, verifies the nested shipment as well as tenant/label identity, and rejects deleting labels underpinning retained signed tracking receipts. Removing an unused manual label row neither cancels a carrier booking nor deletes its private evidence object.

`PUT /api/tenant/v1/shipping-providers/{providerId}/vendor-label-policy` requires the dedicated `shipping-providers.vendor-labels` permission and `enabled` Boolean. It changes only the resolved tenant binding under lock, queues an audit of old/new values after commit, and never cancels existing labels or shipments. The binding resource now exposes vendor_label_purchase_enabled as 0/1. A provider connection/credentials permission alone cannot authorize this policy. This is fulfillment permission for approved vendors, not a Marketplace-sales entitlement.

Named adapters reuse the existing same-provider label under the shipment lock before invoking purchaseLabel again. New adapter bookings are rejected after dispatch or when the order is cancelled; existing labels remain available to reprint. Manual evidence upload does not claim a new booking. Tests cover avoiding a second adapter call after dispatch and rejecting a new dispatched booking.

### Central customer tracking ownership

The alternate customer `GET /api/user/v1/shipments/{id}/track` now delegates to Shipping's buyer-scoped service. It requires the authenticated buyer and independently resolved storefront, never a raw controller header override or signup attribution. Another buyer in the same store, and the same global buyer in another current store, receive 404. Status/event enum values serialize explicitly as strings with a shipment status label, avoiding the former backed-enum string-cast failure. Shipping's customer repositories also repeat the tenant predicate for list/detail.
