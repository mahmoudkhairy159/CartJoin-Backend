# Loyalty Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Loyalty`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php`
**Priority**: P2 — build after Order and Payment are stable

## Responsibility

Manages User loyalty programs: points earning on purchases, redemption
at checkout, optional tier upgrades (Silver/Gold/Platinum), points expiry,
and special earning events (referral, birthday, review). Increases User
lifetime value and repeat purchase rates.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `LoyaltyProgram` | `loyalty_programs` | `tenant_id`, `name`, `is_active`, `points_per_currency_unit`, `currency_per_point_redemption`, `min_redemption_points`, `max_redemption_percentage`, `points_expiry_days` |
| `LoyaltyTier` | `loyalty_tiers` | `loyalty_program_id`, `name`, `min_points_required`, `earn_multiplier`, `benefits` (json) |
| `LoyaltyAccount` | `loyalty_accounts` | `tenant_id`, `user_id`, `points_balance`, `lifetime_points_earned`, `tier_id` |
| `LoyaltyTransaction` | `loyalty_transactions` | `loyalty_account_id`, `tenant_id`, `type` (earn\|redeem\|expire\|manual_credit\|manual_debit\|referral\|birthday), `points`, `balance_after`, `reference_type`, `reference_id`, `expires_at`, `notes` |

## Database Tables

### `loyalty_programs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `code` | varchar | unique |
| `is_active` | tinyint unsigned | default `1` |
| `points_per_currency_unit` | decimal(10,4) | default `1` |
| `currency_per_point_redemption` | decimal(10,4) | default `0` |
| `min_redemption_points` | int unsigned | default `0` |
| `max_redemption_percentage` | decimal(5,2) unsigned | default `100` |
| `points_expiry_days` | int unsigned | default `365` |
| `first_order_bonus` | int unsigned | default `0` |
| `referral_bonus` | int unsigned | default `0` |
| `birthday_bonus` | int unsigned | default `0` |
| `review_published_bonus` | int unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, is_active)`, `INDEX(code)`

---

### `loyalty_program_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `loyalty_program_id` | bigint unsigned | FK → loyalty_programs, cascade |
| `locale` | varchar(10) | index |
| `name` | varchar | — |
| `slug` | varchar | index |
| `description` | text | nullable |

Unique: `(loyalty_program_id, locale, slug)`

---

### `loyalty_tiers`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `loyalty_program_id` | bigint unsigned | FK → loyalty_programs, cascade |
| `name` | varchar | — |
| `min_points_required` | bigint unsigned | default `0` |
| `earn_multiplier` | decimal(5,2) | default `1` |
| `benefits` | json | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(loyalty_program_id)`

---

### `loyalty_accounts`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | FK → users, cascade |
| `loyalty_program_id` | bigint unsigned | nullable; FK → loyalty_programs, set null |
| `tier_id` | bigint unsigned | nullable; FK → loyalty_tiers, set null |
| `points_balance` | bigint | default `0` |
| `lifetime_points_earned` | bigint | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, user_id)`. Indexes: `INDEX(tenant_id, loyalty_program_id)`

---

### `loyalty_transactions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `loyalty_account_id` | bigint unsigned | FK → loyalty_accounts, cascade |
| `type` | enum(earn, redeem, expire, manual_credit, manual_debit, referral, birthday) | default `earn` |
| `points` | integer | — |
| `balance_after` | bigint | default `0` |
| `reference_id` | bigint unsigned | nullable (nullableMorphs) |
| `reference_type` | varchar | nullable (nullableMorphs) |
| `expires_at` | timestamp | nullable |
| `notes` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, loyalty_account_id)`, `INDEX(tenant_id, expires_at)`

---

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
| First order | Bonus points (configurable) | One-time new User bonus |
| Review published | Configurable bonus | Encourages reviews |
| Referral signup | Configurable bonus | Both referrer and new User |
| Birthday | Configurable bonus | Auto-awarded on `users.date_of_birth` |
| Manual grant | Admin-defined | Tenant admin gesture |

## Checkout Integration

```
POST /api/user/cart/loyalty-points   { points_to_redeem }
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
// user surface
GET   /api/user/loyalty/account
GET   /api/user/loyalty/transactions
POST  /api/user/cart/loyalty-points   { points_to_redeem }
DELETE /api/user/cart/loyalty-points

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
| `PointsEarned` | Notify User of points earned |
| `PointsExpiring` | Warn User 7 days before expiry |
| `PointsExpired` | Notify expired points |
| `LoyaltyTierUpgraded` | Congratulate User, send benefits summary |

## Dependencies

`Core`, `Tenant`, `User`, `Order`, `Notification`

---

## Loyalty — Business Feature Brief

### Problem & outcome

Repeat purchase economics: points on qualifying spend, tiers with perks, and redemption as checkout value. Outcome: tenant-scoped earn rules, an append-only points ledger with expiry, tier evaluation, and redemption integrated into the PriceResolver as a payment-like adjustment.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | Earn rules, tier thresholds, redemption ratios, manual grants | Own tenant |
| User | `auth:user-api` | View balance/history/tier, redeem at checkout | Own account per tenant |
| Vendor Admin | — | None in MVP (vendor-funded boosts Phase 2) | — |

**MVP stories:** points accrue on `delivered` (not placed) orders — acceptance: refund claws back proportionally; redemption converts at the tenant ratio, atomically debited; balance never negative; expiry via scheduled job with pre-expiry notification.

**Marketplace scenarios:** points are per `(tenant, user)` — no cross-tenant balances; multi-vendor orders accrue on the full qualifying total (tenant funds the program).

**KPIs / risks / open decisions:** repeat-purchase rate lift, liability (points outstanding × ratio), redemption rate. Risks: earn-redeem loops (no points on the points-paid portion), gaming via cancel-after-earn (accrue on delivery + clawback). Open: tier perks in MVP (free shipping? multiplier?) or points-only first?
