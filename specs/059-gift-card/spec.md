# GiftCard Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Finance (Tier 8, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 059
> **Module**: `Modules/GiftCard/`

## Overview

GiftCard manages prepaid value instruments — purchasable/admin-issued gift
cards and refund-issued store credit — tracked as a tenant-scoped balance
against a User account, redeemable at checkout alongside other payment
methods. It is both a customer-facing payment method and a formal
liability the tenant must track.

## Problem / Current State

`Modules/GiftCard/` has real `GiftCard`, `GiftCardTransaction`,
`OrderGiftCardRedemption` models with filters, matching the doc's schema
exactly — `gift_cards.code`'s `unique(['tenant_id', 'code'])` constraint is
already correctly tenant-scoped (no Tax-054-style bug here). No
Contracts/Services/Repositories/ACL exist; the only wired controller (User
guard) is a default Laravel resource stub. `vendor-api.php` is correctly
empty — the doc's own Actors table explicitly states Vendor Admin has no
GiftCard capability at all ("tenant-funded instrument"), confirming this is
by design, not a gap.

**Missing checkout integration.** The doc's own checkout formula places
`gift_card_redemption_total` inside the pricing pipeline ("applied after
coupon, before tax"), but `Modules/Pricing/App/Services/Stages/` has no
`GiftCardStage` at all, despite already having `CouponStage`/
`FlashSaleStage`/`PromotionStage`/`TaxStage` following exactly this pattern.
Cart (already real, audited in `045-cart-audit`) is the module whose
checkout formula this describes — this spec adds the missing stage so
Cart's quote pipeline can preview a gift-card discount, mirroring the
existing sibling stages, rather than leaving GiftCard's core MVP story
("buyer applies a card at checkout") unimplementable.

**Dependency reality.** `Order` (050) is specced in this rollout but not
yet implemented (per this rollout's human-run `/speckit.implement` rule).
The *permanent* balance debit (writing a `GiftCardTransaction` debit row
plus an `OrderGiftCardRedemption` row) only happens at order placement —
this spec exposes `GiftCardServiceInterface::redeem()` for Order to call
once implemented, consumed lazily for now. `Refund` (052, also specced, not
yet implemented) similarly calls `issueStoreCredit()` on refund-to-credit;
both are lazy consumers of this spec's producer-owned contract, mirroring
how `Commission` (057) exposed a contract for Order/Payment to bind to
later.

## Outcome

`Modules/GiftCard` gains a full Controller→Service→Repository→Contract
stack across Admin/Tenant/User surfaces (no Vendor surface, per the doc's
own explicit exclusion); a `GiftCardServiceInterface` implementing
code generation, atomic no-double-spend balance validation/redemption,
append-only transaction ledger, and store-credit issuance; and a new
`Pricing\GiftCardStage` so Cart's existing quote pipeline can preview a
gift-card discount at cart time.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Cross-tenant read-only oversight | All tenants |
| Tenant Admin | `tenant-api` | Issue (manual/comp), void, liability report | Own tenant |
| Customer | `user-api` | Purchase-free check balance, apply/redeem at checkout, view own store credit | Own cards / entered codes |
| *(internal)* Cart module | — | Previews a gift-card discount at cart-quote time via `validate()`/`getBalance()` (no permanent debit) | Per tenant, own cart |

Vendor Admin has no GiftCard capability at all — confirmed correct per the
doc's own Actors table (a tenant-funded instrument, not vendor-specific).

## User Stories

- As a **Customer**, I want to apply a gift card code at checkout and see my order total reduced immediately, so that I know exactly what I'll be charged before confirming.
- As a **Customer**, I want a partial redemption to leave the remaining balance available for a future order, so that a single gift card can span multiple purchases.
- As a **Tenant Admin**, I want to issue store credit as a refund alternative, so that a customer dispute can be resolved without a gateway refund.
- As a **Tenant Admin**, I want a full liability report of outstanding gift card balances, so that I know what the business owes across all issued cards.

## Functional Requirements

### Code Generation and Validation

**REQ-059-001**: `GiftCardServiceInterface::generate(array $data): GiftCard` creates a gift card with a unique code in the format `GC-{TENANT_CODE}-{16_CHAR_ALPHANUMERIC}`; `validate(string $code, int $tenantId): GiftCard` checks the card is `active` (not `depleted`/`expired`/`cancelled`) and has a positive balance, rate-limited to 5 failed balance checks per IP per hour (429 beyond that) and requiring the full code (no partial-code enumeration).
- Acceptance: A 6th failed balance check from the same IP within an hour returns 429; an expired or cancelled card fails validation with a specific reason, not a generic error.

### Atomic Redemption

**REQ-059-002**: `GiftCardServiceInterface::redeem(GiftCard $giftCard, string $amount, int $orderId): GiftCardTransaction` atomically decrements `current_balance` (via `DB::transaction()` + `lockForUpdate()`, `bcmath` math) — no double-spend under concurrent redemption attempts — writes an append-only `debit` `GiftCardTransaction` row and an `OrderGiftCardRedemption` row, and never permits `current_balance` to go negative (partial redemption when the requested amount exceeds the balance, using only what's available).
- Acceptance: Two concurrent redemption requests against the same gift card for amounts that together exceed its balance result in exactly one succeeding for its full amount and the other only partially (or failing, if the balance is already exhausted) — never both succeeding for their full requested amounts.

### Checkout Preview (Cart Integration)

**REQ-059-003**: A new `Pricing\GiftCardStage` computes a gift-card discount preview during Cart's existing quote pipeline (positioned after `CouponStage`, before `TaxStage`, per the doc's own formula) by calling `GiftCardServiceInterface::validate()`/`getBalance()` — a read-only preview that does **not** debit the ledger; the permanent debit only happens via `redeem()` at order placement (Order, lazily consumed).
- Acceptance: Applying a valid gift card code to a cart reduces the quoted `grand_total` by the lesser of the card's balance or the outstanding total; no `GiftCardTransaction` row is written until the order is actually placed.

### Store Credit Issuance

**REQ-059-004**: `GiftCardServiceInterface::issueStoreCredit(int $userId, string $amount, string $notes, $actor): GiftCard` creates a `store_credit`-type `GiftCard` (or credits an existing one for the user, per tenant configuration) attributable to the issuing actor — callable directly by a Tenant Admin for a manual grant, or by `Refund` (052, lazily consumed once implemented) as a refund-to-credit alternative.
- Acceptance: A manual store-credit grant requires a `notes` reason and is attributed to the issuing Tenant Admin; the resulting balance is immediately usable at checkout like any other gift card.

### Liability Reporting

**REQ-059-005**: A Tenant Admin can view a liability report — the sum of `current_balance` across all `active` gift cards for the tenant — and export it.
- Acceptance: The reported total matches `SUM(gift_cards.current_balance) WHERE tenant_id = ? AND status = 'active'` exactly.

## Compliance Gaps

> IMPLEMENT spec — no business logic exists yet beyond models/migrations/filters; this section lists gaps found while speccing.

| Gap | Source | Severity |
|---|---|---|
| No `GiftCardStage` exists in Pricing despite the doc's own checkout formula requiring one, and Cart (already real) having the exact sibling-stage pattern to follow | Scope gap — blocks the module's core MVP story without it | Medium |
| No `GiftCardType`/`GiftCardStatus`/`GiftCardTransactionType` backed enums exist despite the migrations defining exact enum value sets | Constitution Principle III | Medium |

## Success Criteria

- A customer can apply a gift card at checkout and see an accurate, immediate total reduction.
- No concurrent redemption attempt can ever overdraw a gift card's balance.
- Every balance change is traceable to a specific, append-only ledger entry.
- A tenant's liability report total is always exactly reproducible from the underlying data.

## Tenant Isolation Rules

- `gift_cards`, `gift_card_transactions` are tenant-scoped via `tenant_id`,
  always resolved from context, never the request body. `code` uniqueness is
  already correctly `unique(['tenant_id', 'code'])` (confirmed, no fix
  needed).
- `order_gift_card_redemptions` has no direct `tenant_id` column but is
  always accessed scoped through its parent `gift_card`'s tenant.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `GiftCard` | A purchasable, admin-issued, or store-credit balance instrument | Yes |
| `GiftCardTransaction` | An append-only ledger entry (credit/debit/expiry_debit) against a gift card | Yes (via parent) |
| `OrderGiftCardRedemption` | A record of how much of a gift card's balance was applied to a specific order | Yes (via parent `GiftCard`) |

## Reference Modules

- `Pricing` (`CouponStage`/`FlashSaleStage`/`PromotionStage`/`TaxStage`) — the existing stage pattern `GiftCardStage` mirrors exactly.
- `Commission` (`057-commission`) — the lazy-consumption pattern (`RefundServiceInterface`/`Order` calls resolved via container, wrapped in `FeatureUnavailableException` when unbound) this spec's `redeem()`/`issueStoreCredit()` reuse for their own not-yet-implemented callers.
- `Tax` (`054-tax-audit`) — the producer-owns-the-contract-for-a-Pricing-stage pattern (`TaxResolverInterface`) this spec's `GiftCardStage`/`GiftCardServiceInterface` relationship mirrors.

## Documentation Sources

- `documentation/modules/gift-card.md`
- `.specify/memory/constitution.md`
- `Modules/Pricing/App/Services/Stages/` (the existing stage pattern this spec's `GiftCardStage` follows)
- `specs/057-commission/spec.md` (the lazy-consumption pattern this spec reuses for Order/Refund)

## Edge Cases

- A gift card that expires between cart-quote preview and order placement — the preview at cart time is advisory only; `redeem()` at order placement re-validates the card is still `active` and fails cleanly (order placement itself handles the resulting checkout error, out of scope for this spec).
- Multiple gift cards applied to the same cart — the doc allows stacking; `GiftCardStage` sums each valid card's contribution, capped at the outstanding total after coupon/flash-sale discounts.
- `grand_total` going negative after gift-card application — capped at `0` (over-redemption capped), consistent with the doc's own rule; the unused remainder stays on the card for a future order.

## Assumptions

- Per the doc's own open decision ("are gift cards a Product type buyable in cart, or admin-issued only in MVP"), this MVP resolves toward admin-issued/manual-issuance and Refund-triggered store-credit only — no separate "purchase a gift card as a cart line item" checkout flow. The `type` enum's `purchased` value remains schema-ready for that future flow.
- `GiftCardStage`'s cart-time preview is read-only (no `GiftCardTransaction` written) specifically to avoid a lost-cart double-application risk (applying a card to an abandoned cart should never actually debit its balance) — the permanent debit is deliberately deferred to order placement.
- Redemption's "no negative balance, partial redemption" rule (REQ-059-002) matches the doc's own MVP acceptance criteria exactly — no additional design decision needed there.

## Dependencies

- **Requires**: `Currency` (already real, supplies `currency_id` FK), `Cart` (already real — this spec's `GiftCardStage` is added to Cart's existing Pricing pipeline).
- **Enables**: `Order` (050, once implemented) calls `redeem()` at placement; `Refund` (052, once implemented) calls `issueStoreCredit()` for refund-to-credit; `Wallet` (next in this tier) and `Loyalty` are siblings, not dependents, of this module.

## Out of Scope

- A separate "purchase a gift card as a product" checkout flow — per the doc's own open decision, resolved toward admin-issued/store-credit-only for MVP (see Assumptions).
- Per-tenant expiry-legality policy variation (doc's own listed risk: "expiry legality varies by jurisdiction") — a single `expires_at` mechanism is built; jurisdiction-specific legal rules are a future policy layer, not this spec's concern.
- The actual `Order`/`Refund` call sites themselves — those modules are specced but not implemented in this rollout; this spec only exposes the contract they will call.

## Clarifications

### Session 2026-07-10

- Q: Given the doc's own open decision on whether gift cards are a purchasable product in MVP, should this spec (A) build a full "buy a gift card" cart/checkout flow, or (B) scope MVP to admin-issued and refund-triggered store credit only? → A: (B) Admin-issued/store-credit only for MVP; building a purchasable-gift-card-as-product flow would require Product/Cart changes beyond this module's own gap-closing scope, and the doc's own Brief already treats "issue" (not "purchase") as the Tenant Admin's primary MVP capability — the schema's `purchased` type value stays reserved for that future flow.
