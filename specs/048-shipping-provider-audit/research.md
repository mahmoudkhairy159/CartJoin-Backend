# Research: ShippingProvider Module Audit

No `NEEDS CLARIFICATION` markers remain — the one architectural ambiguity
(opt-in vs. default-on vendor label purchase) was resolved in
`/speckit.clarify`. This file documents the remaining implementation-pattern
decisions.

## Decision: Vendor dual-scoping reuse

**Decision**: `ShipmentLabelService::createForVendor()` calls into
`Modules\Shipping\App\Contracts\ShipmentServiceInterface` (or a lightweight
`DB::table` re-check identical in shape to `ensureVendorOwnsOrderItems()`/
`ensureVendorApproved()`) rather than duplicating the ownership-check SQL
independently.

**Rationale**: `047-shipping-audit` already fixes and tests this exact
dual-scoping logic for Shipping's own Vendor controller. Reusing it (via a
service call, since ShippingProvider already depends on `Modules\Shipping`'s
`Shipment` model per its own doc's dependency list) avoids a second,
potentially-diverging implementation of the same security-critical check.

**Alternatives considered**: Writing an independent ownership check inside
`ShippingProvider` — rejected: two independent implementations of the same
rule is exactly the kind of duplication Principle III warns against, and a
future fix to one (like 047's own fix) could leave the other silently broken.

## Decision: Carrier-adapter-first label creation

**Decision**: `ShipmentLabelService::createForShipment()`/`createForVendor()`
first resolve the tenant's enabled `CarrierInterface` implementation (same
named-binding resolution pattern already used by
`ShippingWebhookService::resolveCarrier()`) and call a new
`CarrierInterface::createLabel(ShipmentLabelRequestDTO $dto): LabelResult`
method. On success, the returned `label_path`/`tracking_number` populate the
row. On any failure (no carrier enabled, adapter throws, or times out within
a bounded window), the method falls back to the existing behavior — using
whatever `label_path`/`tracking_number` fields the request supplied — with no
behavior change from today in that fallback case.

**Rationale**: This is the doc's own documented Key Workflow #2 and its
"provider outage fallback" rule combined into one path: try automation
first, degrade gracefully, never block the tenant/vendor from recording a
label. Reuses the same carrier-resolution pattern already correct in
`ShippingWebhookService`, rather than inventing a second one.

**Alternatives considered**: Queuing label creation as an async job with the
API responding immediately and a webhook/poll updating the record later —
this matches the doc's own TODO ("Add label generation queue and retry
strategy") more completely, but is deferred: it's a larger architectural
change than this audit's scope, and the doc's own "Phase 1 manual" framing
suggests synchronous-with-fallback is an acceptable interim step. Flagged as
a natural follow-up, not blocking this spec.

## Decision: `vendor_label_purchase_enabled` column placement

**Decision**: Add the boolean directly to `tenant_shipping_providers`
(per-tenant, per-provider), default `false`, rather than a tenant-wide
setting or a separate policy table.

**Rationale**: The doc's "(per policy)" phrasing is naturally per-provider
(a tenant might enable vendor purchase for their cheap regional carrier but
not their premium express one) — a single tenant-wide flag would be a
coarser default than the doc implies, and a separate table would be
over-engineering for one boolean.

**Alternatives considered**: A tenant-wide setting on the `Tenant` model
itself — rejected: `TenantShippingProvider` is already the natural per-tenant,
per-provider join row; adding the flag anywhere else duplicates its scoping
purpose.

## Decision: Test coverage scope

**Decision**: `VendorShipmentLabelTest.php` (dual-scoping 404s, the
opt-in-flag gate, happy path) and `LabelCarrierAdapterTest.php`
(adapter-success path, adapter-failure-falls-back-to-manual path). Confirm
`Modules/ShippingProvider/tests` is added to `phpunit.xml`.

**Rationale**: Matches this rollout's established test-scope pattern; the
adapter-fallback path specifically needs its own test since it's the
riskiest behavior change (must not regress the existing manual-entry path).

**Alternatives considered**: None — this is the minimum coverage needed to
prove both new requirements without regressing the existing manual path.
