# Gift Cards & Loyalty

> **Status**: Draft
> **Phase**: 10
> **Feature ID**: 013

## Overview

This feature adds retention and incentive tools to the platform. Gift Cards allow tenants to sell digital codes with a fixed monetary value that customers can redeem at checkout, with support for stacking multiple cards. Store Credit Wallets hold balances issued as refund alternatives or manual grants, tracked through an immutable transaction ledger. The Loyalty Points program rewards customers for purchases with points that can be redeemed for discounts at checkout, supports tier levels (Silver, Gold, Platinum) with earn multipliers, enforces point expiry with advance notifications, and awards bonus points on birthdays.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | View cross-tenant gift card and loyalty summaries |
| Tenant Admin | auth:tenant-admin | Configure programs, issue store credit, manage gift cards |
| Customer | auth:api | Redeem gift cards, use store credit, earn and spend loyalty points |

## User Stories

- As a **Customer**, I want to redeem a gift card code at checkout so that I can apply my gift card balance to my purchase.
- As a **Customer**, I want to see my store credit balance so that I know how much I can apply to my next order.
- As a **Customer**, I want to earn points on every purchase so that I am rewarded for my loyalty.
- As a **Customer**, I want to redeem my points at checkout so that I get a discount on my order.
- As a **Tenant Admin**, I want to issue store credit to a customer as a refund alternative so that I retain the revenue and satisfy the customer.
- As a **Tenant Admin**, I want to configure a loyalty program with tier multipliers so that my best customers earn points faster.
- As a **Customer**, I want to receive a warning before my points expire so that I can use them in time.

## Functional Requirements

### Gift Cards

**REQ-013-001**: Tenants can create and issue gift cards with a unique code, a monetary value, an optional expiry date, and an optional recipient email and gift message.
- Acceptance: A Tenant Admin creates a gift card worth $50 for a specific customer's email; the customer receives the code by email and can check the balance using the code.

**REQ-013-002**: Gift card codes are auto-generated and unique per tenant. Codes use brute-force protection: five consecutive failed redemption attempts for the same code block further attempts for one hour.
- Acceptance: An attacker guessing random codes is blocked after five failed attempts within the hour window; legitimate codes remain accessible after the block period.

**REQ-013-003**: Customers can apply one or more gift card codes to their cart. Multiple gift cards can be stacked on the same order.
- Acceptance: A customer applies a $30 gift card and a $20 gift card to a $40 order; both balances are partially consumed ($30 from the first and $10 from the second) and the remaining $10 is charged to the normal payment method.

**REQ-013-004**: A gift card balance is never negative. If an order total is less than the applied gift card balance, only the order total is deducted and the remainder stays on the card.
- Acceptance: A customer with a $50 gift card applies it to a $30 order; the order is covered entirely and the gift card balance shows $20 remaining afterward.

**REQ-013-005**: Gift card discounts are applied after coupon discounts and automatic promotions but before tax in the total calculation.
- Acceptance: A $100 order with a 10% coupon results in a $90 subtotal; a $30 gift card covers $30 of that, leaving $60 charged to the payment method (plus applicable tax).

**REQ-013-006**: Gift card transactions are recorded in an immutable ledger. Every credit, debit, and expiry event is logged with the balance before and after.
- Acceptance: Viewing a gift card's transaction history shows every usage, the amount deducted, the remaining balance, and the order reference for each transaction.

**REQ-013-007**: Expired or cancelled gift cards are rejected at checkout.
- Acceptance: A customer attempting to apply an expired gift card code receives a message that the code has expired.

### Store Credit Wallet

**REQ-013-008**: Each customer has a store credit wallet per tenant. Credits can be issued by a Tenant Admin manually or automatically as part of a refund resolution.
- Acceptance: A Tenant Admin issues $25 store credit to a customer as a goodwill gesture; the customer sees the balance in their wallet immediately.

**REQ-013-009**: Customers can apply their available store credit balance at checkout as a full or partial payment.
- Acceptance: A customer with $40 store credit applies it to a $60 order; $40 is deducted from the wallet and the remaining $20 is charged to their payment method.

**REQ-013-010**: The store credit wallet maintains an immutable transaction ledger. Every credit and debit is a permanent record; balances cannot be modified by overwriting existing records.
- Acceptance: A Tenant Admin reviews a customer's wallet history and sees every credit and debit with the date, amount, and reason for each entry.

### Loyalty Points Program

**REQ-013-011**: Tenant Admins can configure a loyalty program defining the earn rate (points per currency unit spent) and the redemption rate (currency value per point).
- Acceptance: A Tenant Admin sets "1 point per $1 spent" and "1 point = $0.10 when redeemed"; a $50 order earns 50 points worth $5.00 in future discounts.

**REQ-013-012**: Points are awarded to the customer's loyalty account when their order is confirmed (payment received). Points are proportionally revoked if the order is subsequently cancelled or refunded.
- Acceptance: A customer earns 100 points on a confirmed $100 order. They later return $40 worth of items; 40 points are revoked from their account.

**REQ-013-013**: Customers can redeem a specified number of points at checkout as a discount, subject to minimum redemption limits and a maximum percentage of the order total.
- Acceptance: A loyalty program requiring a minimum of 50 points and allowing a maximum of 30% of the order to be paid by points means a customer with 200 points cannot use all 200 on a $10 order; they are limited to a $3.00 discount.

**REQ-013-014**: Points are deducted from the customer's account only after the order is confirmed. If the order is not completed, the points are not deducted.
- Acceptance: A customer who starts checkout with 100 points earmarked for redemption but abandons the payment has all 100 points returned to their balance.

### Loyalty Tiers

**REQ-013-015**: Tenant Admins can configure optional loyalty tiers (such as Silver, Gold, and Platinum) with a minimum lifetime points threshold for each tier and a points earn multiplier.
- Acceptance: A Gold tier with a 1.5x earn multiplier results in a customer purchasing a $100 order earning 150 points instead of 100.

**REQ-013-016**: A customer's tier is recalculated based on their lifetime points earned every time they earn points. Tier upgrades trigger a congratulation notification.
- Acceptance: A customer accumulating enough lifetime points to cross the Gold tier threshold receives a notification congratulating them on reaching Gold tier.

**REQ-013-017**: Tier demotion is not automatic; customers retain their tier even if their current balance drops due to redemptions. Only spending behavior (lifetime earn) determines tier level.
- Acceptance: A Platinum customer who redeems many points and has a low current balance remains Platinum; their tier is based on total lifetime points earned, not current balance.

### Points Expiry

**REQ-013-018**: The loyalty program can be configured with an optional points expiry period. Points expire the configured number of days after they were earned if not redeemed.
- Acceptance: A loyalty program with 365-day expiry means points earned on January 1 expire on December 31 of the same year if unused.

**REQ-013-019**: Customers receive an advance warning notification (7 days before expiry) for any points about to expire.
- Acceptance: A customer receives an email and in-app notification 7 days before their points expire with the amount expiring and the expiry date.

**REQ-013-020**: Expired points are recorded as a negative transaction in the loyalty ledger; they cannot be reinstated once expired.
- Acceptance: A customer's transaction history shows an "expired" entry for the points that lapsed with the exact date of expiry.

### Birthday Rewards

**REQ-013-021**: When a customer has a birthday on file and the loyalty program has birthday rewards configured, the customer automatically receives bonus points on their birthday.
- Acceptance: A customer whose birthday is today and whose tenant has a "100 bonus birthday points" configuration sees 100 points credited to their account with the transaction type "birthday."

## Success Criteria

- Multiple gift cards can be stacked on a single order, with each card's balance deducted in order and the remainder charged to the payment method.
- Loyalty points are correctly awarded after order confirmation and proportionally revoked on partial refund.
- A customer crossing a tier threshold receives an upgrade notification and their subsequent purchases earn points at the new tier multiplier.
- The expiry warning notification is sent to customers exactly 7 days before their earliest-expiring points batch.

## Tenant Isolation Rules

- Gift cards, store credit wallets, loyalty programs, and loyalty accounts are fully scoped to the tenant. A customer's $50 gift card from Store A cannot be applied at Store B.
- Loyalty points earned on one tenant cannot be redeemed on a different tenant.
- Store credit balances and gift card balances are per-tenant; a customer may have different balances on different tenants.
- Tenant Admin management of gift cards and loyalty accounts is scoped to their own tenant; they cannot view or modify another tenant's customers' balances.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| GiftCard | A code-bearing instrument with a monetary balance | Yes |
| GiftCardTransaction | An immutable ledger entry for a gift card debit, credit, or expiry | Yes |
| StoreCreditWallet | A customer's store credit balance per tenant | Yes |
| StoreCreditTransaction | An immutable ledger entry for a wallet debit or credit | Yes |
| LoyaltyProgram | The earn and redemption configuration for a tenant | Yes |
| LoyaltyTier | A named tier level with threshold and earn multiplier | Yes |
| LoyaltyAccount | A customer's loyalty account with balance and tier | Yes |
| LoyaltyTransaction | An immutable ledger entry for every points event | Yes |

## Edge Cases

- Applying a gift card to a cart and then removing items from the cart reduces the order total; the gift card balance should not be rededucted beyond the adjusted order amount.
- A customer attempting to redeem more points than their current balance holds receives an error with their current balance.
- If a gift card is exhausted (balance reaches zero), it transitions to "depleted" status and is rejected at checkout.
- Birthday rewards are granted once per birthday per program year even if a customer logs in multiple times on their birthday.

## Assumptions

- Gift cards are digital only in Phase 1; physical gift card printing is out of scope.
- Store credit does not expire by default; an optional expiry date can be set by the Tenant Admin at the time of issuance.
- Loyalty points are rounded down to whole numbers at the time of earning; fractional points are not accumulated.
- Gift card codes are stored unhashed (to allow display and lookup by code) but are protected against brute-force with attempt rate limiting.
- The birthday reward job runs daily at midnight in the tenant's timezone.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 007-orders-inventory (points earned on confirmed orders), 008-payments-finance (store credit issued as refund alternative), 006-shopping-cart (gift cards and loyalty points applied at cart stage)
- **Enables**: No direct feature dependencies; supports customer retention and repeat purchase behavior

## Out of Scope

- Physical gift card production and fulfillment
- Gift card resale marketplace
- Cashback programs (distinct from loyalty points)
- Cross-tenant loyalty program sharing
