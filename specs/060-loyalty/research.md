# Research: Loyalty Module Implementation

## R1 — Confirming the `code` uniqueness defect

**Decision**: Fix `loyalty_programs.code` to `unique(['tenant_id', 'code'])`.

**Evidence**: `Modules/Loyalty/Database/migrations/2026_06_20_295000_create_loyalty_programs_table.php`
declares `$table->string('code')->unique();` — a bare global constraint.
`documentation/modules/loyalty.md` describes `code` as a per-tenant program
identifier (each tenant configures its own program), the same category of
value as Tax's (054) `code` finding.

**Rationale**: Same constitution violation, same fix shape as `054`.

## R2 — Resolving the earning-trigger contradiction

**Decision**: Points accrue only at `delivered`, never at placement/
confirmation; a refund claws back proportionally.

**Evidence**: Doc's main "Points Earning Triggers" table lists
`OrderConfirmed` as the trigger; "Checkout Integration" section states
"Points confirmed (balance deducted) only on `OrderConfirmed`. Released
back on `OrderCancelled` before confirmation." The doc's own "Business
Feature Brief" MVP stories state: "points accrue on `delivered` (not
placed) orders — acceptance: refund claws back proportionally," and lists
the specific risk this addresses: "gaming via cancel-after-earn (accrue on
delivery + clawback)."

**Rationale**: The Brief's model is strictly more complete — it has an
explicit answer for what happens on a *post-delivery* refund (proportional
clawback), which the main section's confirm/cancel model has no equivalent
for at all (it only discusses pre-confirmation cancellation). A model that
only accrues at confirmation can't be gamed by "cancel after earn" the way
the Brief's risk note describes, unless "confirmed" actually means
something closer to "delivered" than "placed" — which is exactly what the
Brief clarifies explicitly and the main section leaves ambiguous.

**Alternatives considered**: Build both triggers (award tentatively at
confirmation, finalize at delivery) — rejected; this doubles the state
machine complexity for no doc-stated benefit, and the Brief's own MVP
stories describe a single trigger point (delivery), not a two-phase one.

## R3 — Adding `LoyaltyStage` to Pricing

**Decision**: Add `Pricing\LoyaltyStage`, positioned after `GiftCardStage`
(059), before `TaxStage`.

**Rationale**: Identical reasoning to `059-gift-card`'s R2 — the doc's own
checkout formula requires this line item in the pricing pipeline, and
without it the module's core MVP redemption story is unbuildable/
untestable. Cart is already real; adding one more sibling stage is
consistent with the established pattern (`CouponStage`/`FlashSaleStage`/
`PromotionStage`/`TaxStage`/`GiftCardStage`).

## R4 — Anti-loop rule: no points on points-paid amount

**Decision**: `awardPoints()`'s qualifying-spend calculation excludes
whatever portion of `grand_total` was itself paid via redeemed loyalty
points (and, by the same logic already established for GiftCard, via
redeemed gift-card balance) — points are only earned on cash/gateway-paid
value.

**Evidence**: Doc's own "Risks" note: "earn-redeem loops (no points on the
points-paid portion)."

**Rationale**: Directly implements the doc's own explicitly stated
anti-abuse rule; omitting it would let a customer earn points on value they
never actually paid in new money, an infinite-loop risk the doc itself
flags.

## R5 — Redemption caps

**Decision**: `redeemPoints()` enforces both `min_redemption_points` (a
floor before any redemption is allowed) and `max_redemption_percentage`
(a ceiling on how much of a single order's total can be points-paid) —
both already present as configurable fields on `LoyaltyProgram`.

**Rationale**: Directly implements the doc's own schema fields; no new
design decision needed, just wiring existing configuration into the
redemption path.
