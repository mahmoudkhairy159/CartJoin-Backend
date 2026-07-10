# ShippingProvider Module Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Fulfillment core (Tier 6, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 048
> **Module**: `Modules/ShippingProvider/`

## Overview

ShippingProvider owns carrier credentials, rate quoting, label generation, and
tracking-webhook ingestion — a layer above `Shipping`, which owns the
shipment record itself. This audit verifies the module's real,
already-built implementation against `documentation/modules/shipping-provider.md`
and the constitution.

## Problem / Current State

`Modules/ShippingProvider/` is **far more built-out than its doc's stale
"Scaffolded — stubs" banner claims** — the same documentation-drift pattern
already seen in Wishlist, Cart, and Shipping this rollout. Reading the code
confirms a genuinely substantial implementation:

- **Present and correct**: full Controller→Service→Repository→Contract
  layering across Admin (provider registry CRUD)/Tenant (enable/credentials/
  rate-quotes/labels)/User (tracking) surfaces; a `CarrierInterface` contract
  with a working `ManualCarrier` driver; `config/acl.php`/`tenant_acl.php`;
  encrypted, write-only credential storage on `TenantShippingProvider`
  (`setCredentialsAttribute()` encrypts on write, `$hidden` blocks the raw
  value from ever serializing, `decryptCredentials()` is the only read path
  and is documented as "reserved for carrier driver use only"). The public
  carrier-webhook surface (`ShippingWebhookController`/`ShippingWebhookService`)
  correctly treats the carrier signature — not a JWT — as its trust boundary,
  verifies it before trusting the payload's `tenant_id`, dedupes by
  `X-Webhook-Id`, and scopes the shipment lookup by `(id, tenant_id)` with a
  404 (not 403) on mismatch — a textbook-correct implementation of the
  documented signed-webhook exception to "never trust the request body."
- **Missing entirely: the Vendor Admin capability the doc itself documents.**
  `documentation/modules/shipping-provider.md`'s own actor table lists
  "Vendor Admin | `auth:vendor-api` | Buy labels for own shipments using
  tenant-enabled carriers (per policy)," and its Rules section states
  "Vendor admins create labels only for shipments containing their order
  items and assigned tenant context." `Modules/ShippingProvider/routes/vendor-api.php`
  is **entirely empty** (`<?php` only) — there is no Vendor controller, no
  Vendor route, no vendor-scoped label-creation path anywhere in the module.
  Only `Tenant/ShipmentLabelController` exists, meaning only Tenant Admins
  can create labels today, for any shipment in the tenant (including vendor
  sub-orders) — the documented vendor self-service capability simply doesn't
  exist.
- **Label creation never actually calls a carrier adapter.**
  `ShipmentLabelService::createForShipment()` persists a `ShipmentLabel` row
  directly from whatever fields the request supplies — it never calls
  `CarrierInterface` to generate a real label, and there is no queued job
  (confirmed: no `Jobs/` directory exists in the module at all) despite the
  doc's own Key Workflow #2 ("`ShippingProviderService::createLabel()` calls
  the provider adapter, stores the returned PDF/ZPL... records
  `tracking_number`") and its own TODO list ("Add label generation queue and
  retry strategy" — unstarted). Today, "label creation" is purely a manual
  data-entry endpoint, functionally equivalent to Shipping's own
  Phase-1-manual tracking-number entry, not the provider-adapter-driven
  workflow the doc describes as the module's actual purpose.
- **Three Provider files are missing `declare(strict_types=1);`**:
  `ShippingProviderServiceProvider.php`, `RouteServiceProvider.php`,
  `EventServiceProvider.php` — the same recurring pattern flagged in every
  module audited this rollout.

## Outcome

Vendor Admins can create labels for their own sub-order shipments using a
tenant-enabled carrier, scoped and 404-on-mismatch per Principle I; label
creation actually invokes the resolved carrier adapter (falling back to
manual entry only when no adapter is configured or the call fails, per the
doc's own "provider outage fallback" rule) instead of silently accepting
arbitrary client-supplied label data; every PHP file in the module declares
strict types.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Provider registry CRUD (code/name/capabilities) | Cross-tenant (platform-wide catalog) |
| Tenant Admin | `tenant-api` | Enable providers, manage credentials, rate quotes, create labels for any tenant shipment | Own tenant |
| Vendor Admin | `vendor-api` | Create labels for own sub-order shipments using tenant-enabled carriers | Own vendor + active (approved) tenant workspace |
| Customer | `user-api` | Read-only tracking | Own shipments |

## User Stories

- As a **Vendor Admin**, I want to purchase a shipping label for my own sub-order shipment using a carrier my tenant has enabled, so that I don't have to ask the Tenant Admin to do it for me every time.
- As a **Tenant Admin**, I want label creation to actually generate a real carrier label and tracking number when a carrier is enabled, so that I'm not manually typing in tracking numbers I got from a separate carrier portal.

## Functional Requirements

### Vendor Label Creation

**REQ-048-001**: A Vendor Admin must be able to create a shipping label for
a shipment that belongs to their own vendor sub-order, scoped to their
active (approved) tenant workspace, and only when the Tenant Admin has
explicitly enabled vendor label-purchase for that provider — this is an
opt-in setting, not an always-on default, since a tenant enabling a carrier
does not by itself imply vendors may spend against that carrier account.
- Acceptance: A Vendor Admin can list, create, and view labels for shipments
  containing their own order items **only when**
  `TenantShippingProvider.vendor_label_purchase_enabled` is `true` for that
  provider; when disabled (the default for existing and newly-enabled
  providers), the Vendor endpoint returns a clear "not permitted" error, not
  a silent 404. A shipment belonging to another vendor or a different tenant
  still returns 404, mirroring Shipping's (047) own Vendor-scoping pattern
  (`ensureVendorOwnsOrderItems`-style check).

### Real Label Generation

**REQ-048-002**: Creating a label must attempt to call the tenant's enabled
carrier adapter (`CarrierInterface`) to generate the label and tracking
number; only when no carrier is enabled for the tenant (or the adapter call
fails) does the endpoint fall back to accepting manually-supplied
`label_path`/`tracking_number` fields, per the doc's own "provider outage
fallback" rule.
- Acceptance: With a tenant-enabled carrier configured, creating a label
  returns the adapter-generated `label_path`/`tracking_number`, not whatever
  the client happened to submit; with no carrier enabled, manual entry still
  works exactly as it does today (no regression).

### Engineering hygiene

**REQ-048-003**: Every PHP file in the ShippingProvider module declares
`declare(strict_types=1);` per the constitution's mandatory rule.
- Acceptance: `ShippingProviderServiceProvider.php`, `RouteServiceProvider.php`,
  and `EventServiceProvider.php` each carry the declaration.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| No Vendor Admin label-creation surface exists at all (`vendor-api.php` empty) despite being documented as an MVP actor capability | `documentation/modules/shipping-provider.md` actor table + Rules section | High |
| Label creation never calls the carrier adapter — persists arbitrary client-supplied data instead of generating a real label/tracking number | `documentation/modules/shipping-provider.md` Key Workflow #2; doc's own unstarted TODO | High |
| No queued job for label generation/retry | `documentation/modules/shipping-provider.md` TODO; Constitution Principle VII (long-running external-API work must be queued) | Medium |
| `ShippingProviderServiceProvider.php`, `RouteServiceProvider.php`, `EventServiceProvider.php` missing `declare(strict_types=1);` | Constitution (strict types mandatory) | Medium |
| `Modules/ShippingProvider/tests` not registered in `phpunit.xml`; zero existing tests | Constitution Principle VII | Medium |

## Success Criteria

- A Vendor Admin can self-service create a label for their own sub-order shipment without Tenant Admin involvement.
- Label creation reflects what the enabled carrier actually returned, not unvalidated client input, whenever a carrier is configured.
- 100% of ShippingProvider module PHP files declare strict types.

## Tenant Isolation Rules

- `tenant_shipping_providers`, `provider_rate_quotes`, and `shipment_labels`
  are all scoped to a single tenant via their own `tenant_id` column —
  already correct on the Admin/Tenant/User surfaces.
- The new Vendor surface (REQ-048-001) is dual-scoped: `vendor_id` (from the
  active vendor guard) + `tenant_id` (resolved from context, reusing
  Shipping's 047 fix for `ResolvesTenantContext` rather than introducing a
  second copy of the same resolution logic) + the tenant–vendor `approved`
  check, mirroring `047-shipping-audit`'s REQ-047-002 precedent exactly.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `ShippingProvider` | Platform-wide carrier catalog entry (code, capabilities) | No — global catalog |
| `TenantShippingProvider` | A tenant's enablement + encrypted credentials for a provider | Yes |
| `ProviderRateQuote` | A cached live rate quote | Yes |
| `ShipmentLabel` | A generated or manually-entered label/tracking record | Yes (dual-scoped when tied to a vendor sub-order shipment) |

## Reference Modules

- `Shipping` (`047-shipping-audit`) — the corrected `ResolvesTenantContext` trait and the `ensureVendorOwnsOrderItems`/`ensureVendorApproved` dual-scoping pattern this spec's Vendor surface must reuse identically, not reinvent.
- `Cart` (`045-cart-audit`) — the "attempt real integration, fall back gracefully" pattern (`FeatureUnavailableException`) as a model for REQ-048-002's carrier-adapter-first, manual-fallback-second behavior.

## Documentation Sources

- `documentation/modules/shipping-provider.md`
- `documentation/multitenancy.md`
- `.specify/memory/constitution.md` (Principle I, Principle IV, Principle VII)
- `specs/047-shipping-audit/spec.md` (supplies the Vendor dual-scoping pattern to reuse)

## Edge Cases

- A tenant has a provider enabled but the adapter call times out or errors at label-creation time — REQ-048-002 must fall back to manual entry (the doc's own "provider outage fallback" rule), not fail the whole request.
- A Vendor Admin's tenant approval is revoked between listing their labels and attempting to create a new one — must 404, reusing `047-shipping-audit`'s `ensureVendorApproved()` precedent rather than a second implementation.

## Assumptions

- REQ-048-001's Vendor dual-scoping logic is implemented by calling into (or duplicating the already-fixed, already-tested pattern from) `047-shipping-audit`'s `ShipmentService::ensureVendorOwnsOrderItems()`/`ensureVendorApproved()` — this spec does not re-derive the ownership-check SQL from scratch.
- REQ-048-002 only wires the *creation* path through the carrier adapter; it does not add new provider drivers beyond the existing `ManualCarrier` (a real Aramex/DHL driver is out of scope, per the doc's own "first carriers to implement" open decision).
- REQ-048-001's new `vendor_label_purchase_enabled` column defaults to `false` on both the migration and for every already-enabled `TenantShippingProvider` row, so no tenant silently gains new vendor spending capability on deploy — a Tenant Admin must explicitly opt in per provider.

## Dependencies

- **Requires**: `Shipping` (047, audited this same tier — supplies the Vendor dual-scoping fix this spec reuses), `Vendor` (030, already audited — supplies `tenant_vendors.approved` semantics).
- **Enables**: `Inventory` (049, next in this tier) and `Order`/checkout (050, Tier 7) benefit from a ShippingProvider module whose label-creation path is either genuinely carrier-driven or explicitly, correctly falls back to manual — not silently accepting unvalidated data either way.

## Out of Scope

- Real carrier driver implementations (Aramex, DHL, FedEx, Bosta, J&T) beyond the existing `ManualCarrier` — Phase 2 per the doc's own open decision.
- `PollProviderTrackingJob` (scheduled tracking poller) — explicitly an unstarted TODO in the doc; this spec only requires that label *creation* attempt the adapter, not that a full polling pipeline be built.
- Vendor-owned carrier accounts (as opposed to tenant-level accounts) — explicitly Phase 2 per the doc's Marketplace scenarios section.

## Clarifications

### Session 2026-07-10

- Q: The doc says vendors buy labels "using tenant-enabled carriers (per policy)." Should vendor label-purchase require an explicit Tenant Admin opt-in toggle, or be enabled by default whenever a carrier is enabled and the vendor is approved? → A: Require an explicit Tenant Admin opt-in — a new boolean setting (`vendor_label_purchase_enabled`) gates whether vendors can create labels at all for that provider
