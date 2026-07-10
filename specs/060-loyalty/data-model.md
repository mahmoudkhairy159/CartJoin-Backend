# Data Model: Loyalty Module Implementation

## Modified Migration

### `loyalty_programs` — uniqueness constraint fix

| Change | Before | After |
|---|---|---|
| `code` uniqueness | `unique()` (global) | `unique(['tenant_id', 'code'])` |

New migration `Modules/Loyalty/database/migrations/2026_07_10_xxxxxx_fix_loyalty_programs_code_unique_per_tenant.php`:
- `up()`: drop the existing global unique index on `code`; add a composite unique index on `['tenant_id', 'code']`.
- `down()`: reverse both steps.

## Entities (existing schema, enum casts added)

### LoyaltyProgram (`loyalty_programs` table)

No other field changes — `points_per_currency_unit`, `currency_per_point_redemption`,
`min_redemption_points`, `max_redemption_percentage`, `points_expiry_days`,
and the bonus fields are all consumed as-is by the new service.

### LoyaltyTier (`loyalty_tiers` table — unchanged)

`min_points_required` (evaluated against `lifetime_points_earned`, never
`points_balance` — a tier is earned by cumulative history, not spendable
by redemption).

### LoyaltyAccount (`loyalty_accounts` table — unchanged)

`unique(['tenant_id', 'user_id'])` already correct — confirmed, no change.

### LoyaltyTransaction (`loyalty_transactions` table)

| Field | Type | Notes |
|---|---|---|
| `type` | enum → **new `LoyaltyTransactionType` backed enum cast** | earn/redeem/expire/manual_credit/manual_debit/referral/birthday |

Append-only by convention.

## New Backed Enum

- **`LoyaltyTransactionType`** — all 7 values, with the standard helper set.

## New Contracts (no schema)

- **`LoyaltyServiceInterface`**:
  - `getOrCreateAccount(int $userId, int $tenantId): LoyaltyAccount`
  - `awardPoints(LoyaltyAccount $account, int $points, string $type, $reference): LoyaltyTransaction` — called at delivery, excludes points-paid portion of the order (R4)
  - `redeemPoints(LoyaltyAccount $account, int $points, int $orderId): LoyaltyTransaction` — atomic, cap-enforced (REQ-060-004)
  - `revokePoints(LoyaltyAccount $account, int $points, $reference): void` — proportional refund clawback (REQ-060-003)
  - `recalculateTier(LoyaltyAccount $account): void`
  - `expirePoints(LoyaltyAccount $account): void` — scheduled job entry point

## Pricing Integration (no schema — new file only)

- **`Pricing\App\Services\Stages\LoyaltyStage`**: reads a `pointsToRedeem`
  field on `PriceContext` (new, alongside `giftCardCodes` from 059), calls
  `LoyaltyServiceInterface`'s balance/cap validation (read-only), computes
  the discount as `points_to_redeem × currency_per_point_redemption` capped
  at `max_redemption_percentage` of the order, applies via
  `$quote->withAmounts(...)` — no database write.

## State / Lifecycle

`LoyaltyAccount.points_balance` changes only via `LoyaltyTransaction`
writes (`earn` increases, `redeem`/`expire`/`manual_debit` decrease,
`manual_credit`/`referral`/`birthday` increase). `lifetime_points_earned`
only ever increases (via `earn`/`referral`/`birthday`/`manual_credit`),
independent of subsequent redemption/expiry — it is the tier-evaluation
input, not the spendable balance.
