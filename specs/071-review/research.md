# Research: Review Module Implementation

## R1 — Confirming the missing `auto_approve` column

**Decision**: Add `tenant_settings.review_auto_approve` (boolean, default
`false`) via a new migration.

**Evidence**: `grep -n "auto_approve" Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php`
returns no match — the doc's claimed column doesn't exist.

**Rationale**: Mirrors the naming convention of the already-real
`vendor_product_auto_publish` column (MarketplaceOperations, 068) —
consistent per-tenant boolean-flag naming across the codebase.

## R2 — Relaxing verified-purchase enforcement

**Decision**: `is_verified_purchase` is always `false` in this pass; review
submission does not require a delivered order line reference.

**Evidence**: Per Clarifications — the doc's own MVP acceptance criterion
demands a delivered order line, but `Order` (050) has zero real data.

**Rationale**: This is the same class of resolution already applied
repeatedly in Tiers 9–10 (Dashboard's widgets, Reports' generators,
Webhook's event wiring, RecommendationEngine's FBT/personalized types) —
build what's real, defer what isn't, never fabricate. Here, uniquely, the
"deferred" part is a single boolean flag rather than an entire capability,
so nearly all of Review's scope ships now; only the specific
verification-enforcement logic waits for `Order`.

**Alternatives considered**: Block all review submission until `Order`
exists — rejected; this would make a large, otherwise-complete module
(moderation, Q&A, vendor replies, rating summaries, photos, voting) totally
unusable for a single field's sake, when the rest of it has nothing to do
with `Order` at all.

## R3 — Vendor dual-scoping via join, no denormalized column

**Decision**: A Vendor Admin's own-product reply capability resolves
`vendor_id` via `reviews.product_id → products.vendor_id`, not a
denormalized `vendor_id` column on `reviews` itself.

**Rationale**: Matches the established pattern from `OrderReturn` (053)
and `Commission` (057) — avoid adding a denormalized FK when the
relationship is already derivable via an existing join, keeping schema
changes to the true gap (the missing `auto_approve` column) rather than
adding convenience columns unprompted by the doc.

## R4 — Pre-moderation as the safer default

**Decision**: `tenant_settings.review_auto_approve` defaults to `false`
(pre-moderation).

**Evidence**: The `reviews.status` column itself already defaults to
`pending`, per the existing migration — consistent with treating
moderation as the default posture.

**Rationale**: Resolves the doc's own open decision #1 ("default
moderation mode?") toward the option that's both safer (prevents
unmoderated content from appearing immediately) and consistent with the
schema's own existing default.

## R5 — No anonymous display names in this MVP

**Decision**: Reviews show the reviewer's real display name; no
anonymization feature is built.

**Rationale**: Resolves the doc's own open decision #2. Internal identity
is already fully retained via the `user_id` FK regardless of what's shown
publicly — anonymization would be a presentation-layer addition, not a
data-model requirement, and isn't needed to close the confirmed
implementation gap this spec addresses.
