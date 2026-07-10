# Loyalty Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Finance (Tier 8, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 060
> **Module**: `Modules/Loyalty/`

## Overview

Loyalty manages per-tenant points programs: earning on qualifying purchases,
tier upgrades, redemption as checkout value, and expiry. It closes the
finance/retention tier alongside GiftCard (059), the sibling module whose
checkout-integration gap it mirrors closely.

## Problem / Current State

`Modules/Loyalty/` has real `LoyaltyProgram`, `LoyaltyTier`, `LoyaltyAccount`,
`LoyaltyTransaction` models with filters and translations, matching the
doc's schema — but no Contracts/Services/Repositories/ACL exist, and the
only wired controller (User guard) is a default Laravel resource stub.
`vendor-api.php` is correctly empty — the doc's own Actors table explicitly
states Vendor Admin has no MVP capability ("vendor-funded boosts are Phase
2"), confirming this is by design, not a gap.

**Confirmed defect — per-tenant uniqueness violation.** `loyalty_programs.code`
is declared with a bare `->unique()` constraint, not
`unique(['tenant_id', 'code'])`. This is the same class of confirmed defect
found in Tax's audit (054): a genuinely tenant-configurable program code —
unlike Currency's ISO code, which is inherently globally unique by nature —
two different tenants cannot both use the same program code today.

**Doc-internal inconsistency found and resolved.** The doc's main "Points
Earning Triggers" and "Checkout Integration" sections describe points as
awarded/confirmed on an `OrderConfirmed` event and released on
`OrderCancelled`. The doc's own "Business Feature Brief" section explicitly
and deliberately states a *different* model: "points accrue on `delivered`
(not placed) orders — acceptance: refund claws back proportionally" — and
gives a specific anti-gaming rationale the main section doesn't address
("gaming via cancel-after-earn (accrue on delivery + clawback)"). This spec
treats the Brief's more specific, reasoned delivery-triggered model as
authoritative: points accrue only once an order reaches `delivered`, and a
subsequent refund claws back proportionally — never a blanket
confirm-then-cancel-and-release model that doesn't account for post-delivery
refunds at all.

**Missing checkout integration.** Mirrors the exact gap just closed in
GiftCard (059): the doc's own checkout formula places
`loyalty_points_discount` in the pricing pipeline (after
`gift_card_redemption`, before tax), but `Modules/Pricing/App/Services/Stages/`
has no `LoyaltyStage`. This spec adds it, following the same pattern
`GiftCardStage` established — a read-only cart-time redemption preview; the
actual permanent point deduction is finalized only at delivery (per the
resolved trigger model above), consumed lazily from Order (050, specced,
not yet implemented).

## Outcome

`Modules/Loyalty` gains a full Controller→Service→Repository→Contract
stack across Admin/Tenant/User surfaces (no Vendor surface, confirmed
correct per the doc); a `LoyaltyServiceInterface` implementing tenant-scoped
per-user account provisioning, atomic no-double-spend point redemption,
tier recalculation, scheduled expiry, and delivery-triggered
earning-with-refund-clawback; a new `Pricing\LoyaltyStage` for cart-time
redemption preview; and the `loyalty_programs.code` tenant-scoping fix.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Cross-tenant read-only oversight | All tenants |
| Tenant Admin | `tenant-api` | Configure earn rules, tier thresholds, redemption ratios, manual grants | Own tenant |
| Customer | `user-api` | View balance/history/tier, redeem at checkout | Own account per tenant |
| *(internal)* Cart module | — | Previews a points-redemption discount at cart-quote time (no permanent debit) | Per tenant, own cart |

Vendor Admin has no Loyalty capability in this MVP — confirmed correct per
the doc's own Actors table.

## User Stories

- As a **Customer**, I want to earn points once my order is actually delivered, not just placed, so that the program isn't gamed by placing-then-cancelling orders.
- As a **Customer**, I want to redeem points at checkout and see my total reduced immediately, so that I know what I'll pay before confirming.
- As a **Tenant Admin**, I want a refund to claw back the proportional points it earned, so that the program's liability stays accurate.
- As a **Customer**, I want to be warned before my points expire, so that I have a chance to use them.

## Functional Requirements

### Tenant-Scoped Program Code

**REQ-060-001**: `loyalty_programs.code` uniqueness is enforced per-tenant (`unique(['tenant_id', 'code'])`), not globally.
- Acceptance: Two different tenants can each create a program with `code = 'DEFAULT'`; the same tenant creating a second `DEFAULT` row is rejected.

### Account Provisioning

**REQ-060-002**: `LoyaltyServiceInterface::getOrCreateAccount(int $userId, int $tenantId): LoyaltyAccount` provisions a `LoyaltyAccount` scoped to the `(tenant_id, user_id)` pair (already uniquely constrained in schema), lazily on first need rather than at registration.
- Acceptance: Calling this twice for the same user/tenant pair returns the same account, never creating a duplicate.

### Delivery-Triggered Earning with Clawback

**REQ-060-003**: Points are awarded only once an order reaches `delivered` status (`FLOOR(grand_total × points_per_currency_unit)`, excluding any portion of the order that was itself paid for with redeemed points — no earn-redeem loop), via `LoyaltyServiceInterface::awardPoints()`; a subsequent refund against a delivered, points-earning order calls `revokePoints()` to claw back the proportional amount, never a blanket full reversal unless the refund is for the full amount.
- Acceptance: A delivered order earns points; a 50% refund against it claws back 50% of the points originally earned for that order, not the full amount; points are never awarded for an order that never reaches `delivered`.

### Atomic Redemption

**REQ-060-004**: `LoyaltyServiceInterface::redeemPoints(LoyaltyAccount $account, int $points, int $orderId): LoyaltyTransaction` atomically debits the account's `points_balance` (via `DB::transaction()` + `lockForUpdate()`) subject to the program's `min_redemption_points` and `max_redemption_percentage` caps — never allowing a negative balance under concurrent redemption attempts.
- Acceptance: A redemption request for more points than the account holds, or below `min_redemption_points`, is rejected with a specific reason; two concurrent redemption attempts against the same account never both succeed if their combined total would overdraw the balance.

### Checkout Preview (Cart Integration)

**REQ-060-005**: A new `Pricing\LoyaltyStage` computes a points-redemption discount preview during Cart's existing quote pipeline (positioned after `GiftCardStage`, before `TaxStage`, per the doc's own formula) by validating the requested `points_to_redeem` against the account's balance and the program's caps — a read-only preview that does not debit the ledger; the permanent debit only happens via `redeemPoints()`/`awardPoints()` at delivery (Order, lazily consumed).
- Acceptance: Applying a valid points-redemption request to a cart reduces the quoted `grand_total` by `points_to_redeem × currency_per_point_redemption`, capped at `max_redemption_percentage` of the order; no `LoyaltyTransaction` row is written until delivery.

### Tier Recalculation and Expiry

**REQ-060-006**: `LoyaltyServiceInterface::recalculateTier()` re-evaluates an account's tier against its program's `LoyaltyTier` thresholds (by `lifetime_points_earned`, per the doc's `min_points_required` field) after every earning event; `expirePoints()` (invoked by a scheduled job) writes an `expire`-type `LoyaltyTransaction` for any earned-points batch past its `expires_at`.
- Acceptance: Crossing a tier threshold immediately updates the account's `tier_id`; a scheduled expiry run never expires points before their recorded `expires_at`.

## Compliance Gaps

> IMPLEMENT spec — no business logic exists yet beyond models/migrations/filters; this section lists doc-internal inconsistencies found while speccing.

| Gap | Source | Severity |
|---|---|---|
| `loyalty_programs.code` uses a bare global `unique()` instead of `unique(['tenant_id','code'])` | Constitution per-tenant-uniqueness rule (Principle I) | High |
| Doc's main sections describe an `OrderConfirmed`/`OrderCancelled` earning-and-release model, contradicting the Business Feature Brief's own more specific, reasoned delivery-triggered-earning-with-clawback model | `documentation/modules/loyalty.md` internal inconsistency | Resolved — Brief's model treated as authoritative |
| No `LoyaltyStage` exists in Pricing despite the doc's own checkout formula requiring one, mirroring the exact gap just closed for GiftCard (059) | Scope gap | Medium |
| No `LoyaltyTransactionType` backed enum exists despite the migration defining an exact 7-value enum set | Constitution Principle III | Medium |

## Success Criteria

- Two tenants can each register their own loyalty program code without collision.
- Points are never awarded for an order that isn't actually delivered.
- A refund always claws back points proportionally, never leaving the ledger overstated.
- No concurrent redemption attempt can ever overdraw an account's points balance.

## Tenant Isolation Rules

- `loyalty_programs`, `loyalty_accounts`, `loyalty_transactions` are all
  tenant-scoped via `tenant_id`, always resolved from context, never the
  request body. `loyalty_accounts` is additionally uniquely constrained per
  `(tenant_id, user_id)` — a User's points never cross tenants (per the
  doc's own "Marketplace scenarios" note: "points are per `(tenant, user)` —
  no cross-tenant balances").

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `LoyaltyProgram` | A tenant's points-earning/redemption configuration | Yes |
| `LoyaltyTier` | A points threshold unlocking benefits, belongs to a program | Yes (via parent program) |
| `LoyaltyAccount` | A single user's points balance within one tenant | Yes |
| `LoyaltyTransaction` | An append-only ledger entry against an account | Yes (via parent) |

## Reference Modules

- `GiftCard` (`059-gift-card`) — the near-identical checkout-integration gap (missing Pricing stage) and its resolution (`GiftCardStage`), directly mirrored here by `LoyaltyStage`.
- `Tax` (`054-tax-audit`) — the confirmed per-tenant-uniqueness defect pattern this spec's `loyalty_programs.code` fix reuses.
- `OrderReturn` (`053-order-return`) / `SettlementPayout` (`058-settlement-payout`) — the doc-internal-contradiction resolution methodology (treat the more specific, reasoned section as authoritative) this spec applies to the earning-trigger contradiction.

## Documentation Sources

- `documentation/modules/loyalty.md`
- `.specify/memory/constitution.md`
- `specs/059-gift-card/spec.md` (the Pricing-stage-gap pattern this spec mirrors)

## Edge Cases

- A points-redeeming cart is abandoned before order placement — no permanent
  effect, since `LoyaltyStage`'s preview never debits (mirrors GiftCard's own
  same reasoning).
- An order is delivered, earns points, and is refunded in full — the entire
  earned-points batch for that order is clawed back, not just a partial
  amount.
- A user redeems points, then the order is cancelled before delivery (i.e.
  before points would have been awarded on that order, per REQ-060-003) —
  the *redeemed* points (from a prior order's earnings) must be released
  back to the account, since the redemption never actually completed a paid
  order; this is a lazy consumer responsibility for Order (050) once
  implemented, not built here.

## Assumptions

- Tier perks beyond a points multiplier (e.g. free shipping) are Phase 2 per
  the doc's own listed open decision ("tier perks in MVP ... or points-only
  first?") — this MVP builds `earn_multiplier` only; `benefits` (json)
  remains schema-ready but unconsumed by any enforcement logic.
- `LoyaltyStage`'s cart-time preview is read-only for the same reason as
  GiftCard's `GiftCardStage` (059) — avoiding a lost-cart double-application
  risk; the permanent earn/redeem confirmation happens only at delivery.
- First-order/referral/birthday bonuses are built as `awardPoints()` call
  sites triggered by their respective events (registration, referral
  signup, birthday date match) — independent of the delivery-triggered main
  earning path, since they are one-time bonuses, not qualifying-spend-based.

## Dependencies

- **Requires**: `Currency` (already real — programs' redemption ratio math doesn't need a currency FK on this schema, but redemption discount amounts are computed in the cart's already-resolved currency), `Cart` (already real — this spec's `LoyaltyStage` is added to Cart's existing Pricing pipeline, alongside `GiftCardStage`).
- **Enables**: `Order` (050, once implemented) calls `awardPoints()` at delivery and `revokePoints()` on refund; completes the finance/retention tier's checkout-pipeline stages (Coupon → FlashSale → Promotion → GiftCard → Loyalty → Tax).

## Out of Scope

- Tier perks beyond a points multiplier (free shipping, exclusive access, etc.) — Phase 2 per the doc's own open decision.
- Vendor-funded loyalty boosts — explicitly Phase 2 per the doc's own Actors table.
- The actual `Order` delivery/cancellation call sites themselves — Order is specced but not implemented in this rollout; this spec only exposes the contract it will call.

## Clarifications

### Session 2026-07-10

- Q: The doc's main sections describe points awarded on `OrderConfirmed` (placement) and released on `OrderCancelled`, but the Business Feature Brief explicitly states points accrue on `delivered` orders with proportional refund clawback, specifically to prevent a cancel-after-earn gaming risk — which model should this spec build? → A: The Brief's delivery-triggered-earning-with-clawback model; it is more specific, gives an explicit anti-gaming rationale the main sections don't address, and its acceptance criteria ("refund claws back proportionally") wouldn't make sense under a confirm-then-release model that has no concept of a *post-delivery* refund at all — the Brief is the more carefully-considered of the two contradicting sections.
