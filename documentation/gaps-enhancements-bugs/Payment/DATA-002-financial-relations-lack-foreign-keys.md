# [DATA] Financial relations lack foreign keys

**Module:** Payment
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/Database/migrations/2026_06_20_210100_create_payment_intents_table.php:11-30`
- `Modules/Payment/Database/migrations/2026_06_20_210200_create_payments_table.php:11-30`

**Related code:**
- `Modules/Payment/App/Models/Payment.php:75-83`
- `Modules/Payment/App/Models/PaymentIntent.php:57-60`

**Related documentation:**
- `documentation/database.md:126-139`
- `documentation/multitenancy.md:152-156`

**Related specs:**
- `specs/051-payment/spec.md`

## Description

Payment intents and payments declare `order_id`, and payments declare `payment_intent_id`, but migrations add no foreign keys for those financial relationships. Tenant and currency keys are enforced, proving relational enforcement was otherwise intended.

## Evidence

The columns and model relationships exist; only tenant/currency foreign keys are created.

## Expected behavior

Financial rows cannot reference nonexistent Orders/intents, with deliberate restrict/archive behavior preserving audit history.

## Actual behavior

Partial writes/manual cleanup/order deletion can leave detached intents/payments that webhook and refund code cannot reconcile.

## Why it matters

Orphan financial records break ownership, webhook resolution, reporting, and audit traceability.

## Root cause

The initial scaffold omitted relation constraints and later migrations did not restore them.

## Reproduction / Failure scenario

1. Insert a Payment with a nonexistent order/payment-intent ID.
2. Database accepts it.
3. Ownership/reconciliation relationships resolve null.

## Suggested direction

Choose explicit restrict/cascade/archive semantics, clean existing orphans, and add foreign keys/indexes compatible with financial retention.

## Tests required

- Invalid order/intent references are rejected.
- Deletion/archival behavior preserves required financial audit history.
- Migration handles existing orphan rows safely.

## Dependencies / Related findings

- `BUG-004-webhook-processing-is-not-atomic-or-retry-safe.md`

## Recommendation

Schedule for next release — enforce referential integrity after defining retention semantics.

## Acceptance criteria

- Order/payment-intent relations are database-enforced.
- Delete/archive behavior is documented and migration-safe.

## Resolution (2026-08-14)

Added migration `2026_08_14_040200_add_foreign_keys_to_payment_financial_tables.php`: `payment_intents.order_id → orders.id`, `payments.order_id → orders.id`, and `payments.payment_intent_id → payment_intents.id`, all `ON DELETE RESTRICT` — Orders are never hard-deleted by any existing flow, so RESTRICT preserves financial audit history without needing cascade/archive semantics. The migration nulls/deletes any pre-existing orphan rows before adding the constraint so the `ALTER` can't fail on already-broken data.
