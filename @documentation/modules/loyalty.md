# Loyalty Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Loyalty`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:api`
**Route files**: `admin-api.php`, `tenant-api.php`, `api.php`
**Priority**: P2 — build after Order and Payment are stable

## Responsibility

Manages customer loyalty programs: points earning on purchases, redemption
at checkout, optional tier upgrades (Silver/Gold/Platinum), points expiry,
and special earning events (referral, birthday, review). Increases customer
lifetime value and repeat purchase rates.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `LoyaltyProgram` | `loyalty_programs` | `tenant_id`, `name`, `is_active`, `points_per_currency_unit`, `currency_per_point_redemption`, `min_redemption_points`, `max_redemption_percentage`, `points_expiry_days` |
| `LoyaltyTier` | `loyalty_tiers` | `loyalty_program_id`, `name`, `min_points_required`, `earn_multiplier`, `benefits` (json) |
| `LoyaltyAccount` | `loyalty_accounts` | `tenant_id`, `user_id`, `points_balance`, `lifetime_points_earned`, `tier_id` |
| `LoyaltyTransaction` | `loyalty_transactions` | `loyalty_account_id`, `tenant_id`, `type` (earn\|redeem\|expire\|manual_credit\|manual_debit\|referral\|birthday), `points`, `balance_after`, `reference_type`, `reference_id`, `expires_at`, `notes` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `LoyaltyServiceInterface` | `LoyaltyService` |

### Key Service Methods
- `getOrCreateAccount(User $user, int $tenantId): LoyaltyAccount`
- `awardPoints(LoyaltyAccount $account, int $points, string $type, $reference): LoyaltyTransaction`
- `redeemPoints(LoyaltyAccount $account, int $points, Order $order): LoyaltyTransaction`
- `revokePoints(LoyaltyAccount $account, int $points, $reference): void` — on order cancel/refund
- `recalculateTier(LoyaltyAccount $account): void`
- `expirePoints(LoyaltyAccount $account): void` — called by scheduled job

## Points Earning Triggers

| Event | Points Awarded | Notes |
|---|---|---|
| `OrderConfirmed` | `FLOOR(grand_total × points_per_currency_unit)` | Main earning mechanism |
| First order | Bonus points (configurable) | One-time new customer bonus |
| Review published | Configurable bonus | Encourages reviews |
| Referral signup | Configurable bonus | Both referrer and new customer |
| Birthday | Configurable bonus | Auto-awarded on `users.date_of_birth` |
| Manual grant | Admin-defined | Tenant admin gesture |

## Checkout Integration

```
POST /api/cart/loyalty-points   { points_to_redeem }
  → Validate minimum, percentage cap, balance
  → Calculate discount = points × currency_per_point_redemption
  → Apply to cart totals

Final order total:
  grand_total = subtotal
              - coupon_discount
              - gift_card_redemption
              - loyalty_points_discount   ← NEW
              + tax + shipping
```

Points confirmed (balance deducted) only on `OrderConfirmed`.
Released back on `OrderCancelled` before confirmation.

## ACL Permission Keys (`config/acl.php`)

```
loyalty.program.manage
loyalty.tiers.manage
loyalty.accounts.view
loyalty.accounts.adjust
loyalty.export
```

## API Endpoints

```
// Customer surface
GET   /api/loyalty/account
GET   /api/loyalty/transactions
POST  /api/cart/loyalty-points   { points_to_redeem }
DELETE /api/cart/loyalty-points

// Tenant admin surface
GET|PUT      /api/tenant/loyalty/program
GET|POST     /api/tenant/loyalty/tiers
GET|PUT|DELETE /api/tenant/loyalty/tiers/{tier}
GET          /api/tenant/loyalty/accounts
GET          /api/tenant/loyalty/accounts/{user}
POST         /api/tenant/loyalty/accounts/{user}/adjust  { points, reason }
GET          /api/tenant/loyalty/export

// Admin surface
GET          /api/admin/loyalty/programs
```

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `ExpireLoyaltyPointsJob` | Daily 01:00 | Find and expire old transactions |
| `AwardBirthdayPointsJob` | Daily 08:00 | Award birthday bonus to qualifying users |

## Events

| Event | Action |
|---|---|
| `PointsEarned` | Notify customer of points earned |
| `PointsExpiring` | Warn customer 7 days before expiry |
| `PointsExpired` | Notify expired points |
| `LoyaltyTierUpgraded` | Congratulate customer, send benefits summary |

## Dependencies

`Core`, `Tenant`, `User`, `Order`, `Notification`
