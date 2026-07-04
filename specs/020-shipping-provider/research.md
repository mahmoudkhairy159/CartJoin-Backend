# Research — Feature 020 Shipping Provider

> Decisions captured during `/speckit.plan`. Each entry records the question,
> the choice, and why.

## R1 — Schema: amend or accept?

**Decision: ACCEPT existing migrations unchanged.**

All four tables (`shipping_providers`, `tenant_shipping_providers`,
`provider_rate_quotes`, `shipment_labels`) already exist with the correct
columns, FKs, and indexes per `documentation/modules/shipping-provider.md`.
Two adjustments vs. the doc, both already reflected in the migration:

- `status` enum (active/inactive) declared in the doc was implemented as
  `is_active tinyInteger default 1` (constitution Principle V: tinyInteger
  over enum). The models' `HasActiveScope` trait already handles this on
  `TenantShippingProvider`. The `ShippingProvider` model needs `HasActiveScope`
  added.
- `tenant_shipping_providers.credentials` is `text` nullable; encryption is
  applied at the PHP layer via `Crypt::encryptString` (write) and never
  decrypted on read paths (write-only).

No new migration is required. This is constitution Principle V compliant
(additive, reversible, module-scoped — we add nothing).

## R2 — Carrier abstraction shape

**Decision: One `CarrierInterface` with named container bindings.**

```php
interface CarrierInterface {
    public function getRates(int $tenantId, int $providerId, array $address): array;
    public function purchaseLabel(int $tenantId, int $shipmentId, int $providerId): ShipmentLabel;
    public function verifyWebhookSignature(Request $request, string $rawBody): bool;
    public function normalizeTrackingEvent(array $payload): array;
}
```

The `ManualCarrier` class is bound as the default
(`CarrierInterface::class`) and as a named binding (`carrier.manual`). Future
live drivers register additional named bindings (`carrier.dhl`,
`carrier.aramex`) and the service resolves the right driver per provider
`code`. This keeps the contract surface stable while letting drivers ship
independently — same lazy-resolution pattern Cart used for Coupon/Shipping.

## R3 — Credentials encryption

**Decision: `Crypt::encryptString` on write; never decrypt on read paths.**

The tenant credentials payload (typically an API key + secret JSON) is
encrypted server-side before persistence. The decrypted value is only ever
passed to a carrier adapter during a live call. The MVP `ManualCarrier`
makes no live call, so decryption is never invoked. The resource layer
always omits the `credentials` attribute — write-only.

## R4 — Where to put the carrier contract?

**Decision: `Modules/ShippingProvider/App/Contracts/CarrierInterface.php`.**

The ShippingProvider module owns the carrier layer. The Shipping module owns
shipment state and will eventually **consume** this contract; it does not
own it. This matches the doc's separation: "Shipping owns shipments;
ShippingProvider owns credentials, labels, tracking synchronization."

## R5 — Webhook signature strategy (MVP)

**Decision: stubbed verifier that returns true.**

`ManualCarrier::verifyWebhookSignature()` returns `true`. The webhook
controller still calls it through the interface so that the verification
**call site** is real — when a DHL/Aramex driver ships, only the verifier
body changes. Idempotency is enforced via the `X-Webhook-Id` header:
the controller checks a cache key (`webhook:shipping:{id}`) before processing
and stores the key for 24h after success.

## R6 — Tenant resolution on the webhook route

**Decision: tenant resolved from the payload, not from the auth context.**

Webhooks are unauthenticated (signed, not JWT). The controller resolves the
tenant from `tenant_id` in the payload (carrier knows the tenant from the
provider mapping) **after** signature verification. This is the one place
where `tenant_id` legitimately arrives in the body — the signature is the
trust boundary, not the auth guard. Constitution Principle I is preserved
because the signature check is the functional equivalent of resolved context.

## R7 — Tracking read endpoint

**Decision: thin read over Shipping's `ShipmentEvent` rows.**

`GET /api/user/v1/shipments/{id}/track` resolves the shipment (scoped by
`tenant_id` from the user's session for cross-tenant protection), then lists
its `events()` rows newest-first. No new model needed. We do **not** modify
the Shipping module — read-only `ShipmentEvent` access via the existing
relation.

## R8 — Vendor surface

**Decision: deferred, no routes in MVP.**

The vendor label-purchase flow depends on:
- A working `Shipment` row owned by an Order placed by a customer of that
  vendor.
- The Order module being feature-complete enough to resolve "this shipment
  contains items sold by vendor X."

Neither is in place today. Adding `vendor-api` routes that 501 would be
dead surface. Ship the contract method (`CarrierInterface::purchaseLabel`)
so the vendor endpoint can land later without changing the carrier layer.

## R9 — Manual rate quote shape

**Decision: explicit `amount`, `currency_id`, `expires_at`, optional `metadata`.**

The tenant admin picks the provider, currency, amount, and TTL. The
`ManualCarrier::getRates()` filter returns rows where
(`expires_at IS NULL OR expires_at > now()`). Amounts are decimal(10,2)
matching the migration; resource layer casts to string for the
decimal-safe pattern used elsewhere.

## R10 — Labels storage

**Decision: reuse `UploadFileTrait` + `FILES_DIRECTORY = 'shipment-labels'`.**

`ShipmentLabel` already uses `UploadFileTrait` and exposes a derived
`label_url` accessor. The tenant controller stores uploaded PDF/ZPL through
the trait, records the `tracking_number` alongside, and the resource surfaces
the signed URL. No new infrastructure.

## R11 — Per-surface controllers

**Decision: four controllers (Admin, Tenant, User, Webhook).**

- `Admin/ShippingProviderController` — global registry CRUD via `BaseController`.
- `Tenant/` — three controllers: `TenantShippingProviderController` (enable
  + credentials), `ProviderRateQuoteController`, `ShipmentLabelController`.
- `User/ShipmentTrackingController` — read-only.
- `Webhook/ShippingWebhookController` — unauthenticated, signature-verified.

This matches FlashSale's per-surface split and keeps each controller thin.

## R12 — ACL catalog shape

**Decision: `config/acl.php` + `config/tenant_acl.php`.**

Admin keys: `shipping-providers.show|create|update|destroy`.
Tenant keys: `shipping-providers.show|enable|credentials|destroy`,
`shipping-rate-quotes.show|create|destroy`,
`shipping-labels.show|create|destroy`.

No `vendor_acl.php` ships (vendor deferred). The user tracking endpoint has
no permission key — authenticated user-api is sufficient (the tenant_id
scoping is the protection).

## R13 — Module name / namespace casing

**Decision: module is `ShippingProvider`, lang namespace is `shippingprovider`.**

The existing scaffold registers as `ShippingProvider` with `nameLower =
shippingprovider`. Lang files live at `Modules/ShippingProvider/lang/{en,ar}/app.php`
and translations resolve under the `shippingprovider::app.*` namespace.
This differs from the doc's `Modules\Shipping\App\Provider` suggestion but
matches the existing scaffold — Principle III (follow existing conventions)
wins.
