# Research: GiftCard Module Implementation

## R1 — Confirming `code` uniqueness is already correct

**Decision**: No fix needed for `gift_cards.code`.

**Evidence**: `Modules/GiftCard/Database/migrations/2026_06_20_294000_create_gift_cards_table.php`
declares `$table->unique(['tenant_id', 'code']);` — already the correct
per-tenant pattern, unlike Tax's (054) bare global `unique()` finding.

**Rationale**: Worth explicitly confirming given the pattern-matching risk
(seeing a `code` column and assuming the same Tax-054 bug) — checked and
confirmed correct.

## R2 — Adding `GiftCardStage` to Pricing

**Decision**: Add a new `GiftCardStage` to `Modules/Pricing/App/Services/Stages/`,
positioned in the pipeline after `CouponStage` and before `TaxStage`,
matching the doc's own stated checkout formula ordering.

**Evidence**: `Modules/Pricing/App/Services/Stages/` already contains
`CouponStage.php`, `FlashSaleStage.php`, `PromotionStage.php`, `TaxStage.php`
— an established, repeatable pattern for "a pluggable stage that adjusts a
`PriceQuote`." `documentation/modules/gift-card.md`'s own formula:
`grand_total = subtotal - flash_sale_savings - coupon_discount -
gift_card_redemption_total + tax + shipping`.

**Rationale**: Without this stage, GiftCard's core MVP user story ("buyer
applies a card at checkout") has no way to actually affect a cart's quoted
total — the module would be built but functionally invisible to a customer
until Order (050) exists, which could be a long wait given this rollout's
human-only `/speckit.implement` rule. Since Cart is already real (audited in
`045-cart-audit`), adding the one missing sibling stage is a small,
consistent, immediately-testable addition — not scope creep, but the
minimum needed for this spec's own MVP story to be verifiable at all.

**Alternatives considered**: Skip Cart integration entirely and only build
GiftCard's own CRUD/issuance surface, leaving redemption preview for a
future Cart-focused spec — rejected; this would leave "apply a gift card at
checkout" (the doc's own stated MVP acceptance criterion) unbuildable and
untestable in this spec, which fails Constitution Principle VII's
day-one-testability expectation for MVP stories.

## R3 — Read-only preview vs. write-through debit at cart time

**Decision**: `GiftCardStage` only previews (via `validate()`/`getBalance()`,
no mutation); the actual `redeem()` debit happens only at order placement.

**Rationale**: A cart is ephemeral and can be abandoned; permanently
debiting a gift card's balance the moment a code is applied to a cart
(before the order is ever placed) would let an abandoned cart silently lock
away a customer's balance, or let a customer accidentally spend a card on a
cart they never complete. Deferring the actual debit to order placement
(mirroring how Coupon's own "frozen allocation" only finalizes at order
placement, per Commission's 057 doc notes) avoids this failure mode
entirely.

**Alternatives considered**: Debit immediately on cart-application with a
"hold" that expires and refunds automatically after cart expiry — rejected
as unnecessary complexity for an MVP; a read-only preview with a final debit
at placement achieves the same user-facing behavior (accurate quoted total)
without needing a hold/expiry/auto-refund subsystem.

## R4 — Atomic redemption under concurrency

**Decision**: `redeem()` wraps the balance check + debit in
`DB::transaction()` with `lockForUpdate()` on the `GiftCard` row.

**Rationale**: Matches the established money-safety convention already used
in this rollout (e.g. `052-refund`'s amount validation via `bcmath` inside
`DB::transaction()` + `lockForUpdate()`) — the standard pattern for
preventing a race condition on a shared balance.

## R5 — MVP scope: admin-issued vs. purchasable product

**Decision**: Admin-issued (manual Tenant Admin grant) and refund-triggered
store credit only; no "purchase a gift card as a cart line item" flow.

**Rationale**: Per Clarifications — the doc's own Business Feature Brief
already frames "issue" (not "purchase") as the Tenant Admin's primary MVP
capability; building a full purchasable-gift-card-as-product flow would
require Product/Cart changes (a new product type, a checkout line item type)
well beyond a gap-closing IMPLEMENT spec's natural scope. The `purchased`
type value remains in the schema/enum for that future flow.
