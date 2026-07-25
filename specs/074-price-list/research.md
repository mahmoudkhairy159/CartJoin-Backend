# Research: PriceList Module Implementation

## R1 — Confirming the missing `min_quantity` column

**Decision**: Add `price_list_items.min_quantity` (nullable, default `1`).

**Evidence**: The Brief's own MVP acceptance criterion: "`min_quantity`
honored per line." `price_list_items`'s migration has only `price_list_id`,
`variant_id`, `price` — no quantity-related column at all.

**Rationale**: Same pattern as several other Tier 9/10 findings this
session (Review's `review_auto_approve`, Seo's 6 `tenant_settings`
columns) — a doc-referenced field that's simply missing gets added
directly, scoped to exactly what the MVP criterion needs (a single
threshold), not the harder multi-tier feature the doc's own open decision
leaves unresolved.

## R2 — PriceListStage position in the real pipeline

**Decision**: New `PriceListStage`, positioned immediately after
`FlashSaleStage`, before `PromotionStage`.

**Evidence**: Doc's own explicit numbered order: "1. Active flash sale,
2. Price list for user's group ← THIS MODULE, 3. Bulk pricing tier,
4. Regular `product_variants.price`." `Modules/Pricing/App/Services/
PriceResolver.php`'s actual constructor confirms the current real stage
order: `BasePriceStage → FlashSaleStage → PromotionStage → CouponStage →
TaxStage`.

**Rationale**: Directly matches the doc's own stated position (immediately
after flash sale) and reuses the exact "add a new stage to the real
pipeline" pattern already established for `GiftCardStage`/`LoyaltyStage`
in Tier 8 — a proven, low-risk way to extend this pipeline.

**Alternatives considered**: Have `PriceListService::resolvePrice()`
called directly by `FlashSalePriceResolver` (as the doc's "Key Service
Methods" section literally states) rather than as a separate pipeline
stage — rejected; the doc's own "Price Resolution Integration" section
describes a numbered *stage* position, and the established, working
precedent in this rollout is stage-based extension (Coupon/FlashSale/
Promotion/Tax/GiftCard/Loyalty all being independent stages), not one
stage calling into another module's service directly. Consistency with
that precedent is more valuable than a literal reading of one internal
sentence.

## R3 — "Bulk pricing tier" is out of scope (no such module exists)

**Decision**: Step 3 in the doc's own numbered chain ("bulk pricing tier")
is not built — no module in this rollout owns that concept.

**Rationale**: A search of this rollout's module list confirms no
"BulkPricing" or equivalent module exists. Since this spec's job is to
close PriceList's own gap (step 2), not invent a module for a different,
unbuilt step, step 3 stays entirely out of scope.

## R4 — Segment-leakage prevention

**Decision**: `PriceListStage`'s resolved price is a plain number in the
`PriceQuote`; no `price_list_id`/`user_group_id`/list name is ever attached
to any API response.

**Evidence**: Doc's own listed risk: "segment leakage (never expose which
list won to the client)."

**Rationale**: Directly implements the doc's own explicitly named risk
mitigation — exposing which list/segment produced a price would let a
customer (or competitor) probe the tenant's B2B pricing structure, which
the doc explicitly wants to avoid.

## R5 — Deferring vendor-covered discount funding

**Decision**: Tenant-wide price lists apply uniformly to vendor products in
this MVP, with no consent-flag or funding-split mechanism.

**Rationale**: The Brief's own open decision ("who funds tenant-wide
discounts on vendor items?") is unresolved, and Vendor price lists
themselves are explicitly Phase 2 — building a consent/funding mechanism
for a scenario whose actor (Vendor Admin managing their own price lists)
doesn't exist yet in this MVP would be solving a problem this spec's own
scope doesn't yet create.
