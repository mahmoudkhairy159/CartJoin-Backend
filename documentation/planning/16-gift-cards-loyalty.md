# 16 — Gift Cards, Store Credit & Loyalty

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

---

## Part A: Gift Cards & Store Credit

### Module: `GiftCard`
**Namespace**: `Modules\GiftCard`
**Dependencies**: User, Order, Payment, Notification

### Concepts

| Concept | Description |
|---|---|
| **Gift Card** | A purchasable code with a fixed monetary value, redeemable at checkout |
| **Store Credit** | Credit issued by tenant (refund alternative, manual grant, loyalty reward) |

Both are treated as a balance on the User's account within a tenant.
Store credit is a sub-type of gift card issued at $0 purchase price.

### Data Model

```
gift_cards
  id, tenant_id,
  code (varchar, unique per tenant)
  type (purchased|store_credit|promotional)
  initial_balance (decimal 10,2)
  current_balance (decimal 10,2)
  currency
  status (active|depleted|expired|cancelled)
  purchaser_user_id (nullable — who bought it)
  recipient_email (nullable — send to recipient)
  recipient_name (nullable)
  gift_message (text, nullable)
  expires_at (nullable timestamp)
  order_id (nullable — the order that purchased this card)
  created_by_id, created_by_type
  created_at, updated_at
  UNIQUE(tenant_id, code)
  INDEX(tenant_id, status)

gift_card_transactions
  id, gift_card_id, tenant_id,
  type (credit|debit|expiry_debit)
  amount (decimal 10,2)
  balance_after (decimal 10,2)
  reference_type (order|refund|manual), reference_id
  notes (varchar, nullable)
  created_at
  INDEX(gift_card_id)

-- order_gift_card_redemptions (link to orders)
  id, order_id, gift_card_id, amount_used (decimal 10,2)
```

### Gift Card Code Generation

Codes are auto-generated: `GC-{TENANT_CODE}-{16_CHAR_RANDOM_UPPERCASE}`.
Stored hashed in DB? No — codes are meant to be sharable. Store as-is but
apply brute-force protection: 5 failed redemption attempts → block for 1 hour.

### Purchasing a Gift Card

```
User adds "Gift Card - EGP 500" product to cart
  → Product type = gift_card (special type in Product module)
  → On order confirmed:
      OrderConfirmed listener → CreateGiftCardJob
      → Generate code, create gift_card record
      → Send code to recipient_email via email notification
```

### Applying at Checkout

Multiple gift cards (and/or store credit) can be stacked:
```
POST /api/user/cart/gift-cards   { code }
  → Validate: code exists, is_active, current_balance > 0, not expired
  → Record on cart: applied_gift_cards[] (json)
  → Recalculate cart: gift_card discount applied after coupon, before tax
```

Payment split: if order total > gift card balance, remaining is paid via gateway.

### Store Credit Issuance

```
RefundService: issue_store_credit option
  → Create gift_card (type = store_credit, recipient = refund User)
  → Send "You have received EGP X store credit" notification
```

Manual grant by tenant admin:
```
POST /api/tenant/gift-cards/store-credit
  { user_id, amount, notes, expires_at }
```

### API Endpoints

```
// user surface
GET   /api/user/gift-cards/balance?code=GC-xxx
POST  /api/user/cart/gift-cards       { code }
DELETE /api/user/cart/gift-cards/{code}
GET   /api/user/store-credit           (User's own store credit balance)

// Tenant admin surface
GET|POST         /api/tenant/gift-cards
GET              /api/tenant/gift-cards/{code}
POST             /api/tenant/gift-cards/store-credit   { user_id, amount }
PUT              /api/tenant/gift-cards/{code}/cancel
GET              /api/tenant/gift-cards/export

// Admin surface
GET              /api/admin/gift-cards    (platform-wide moderation)
```

### ACL Keys
```
gift_cards.show / create / cancel / grant_credit / export
```

---

## Part B: Loyalty & Rewards

### Module: `Loyalty`
**Namespace**: `Modules\Loyalty`
**Dependencies**: User, Order, Notification, Core

### Data Model

```
loyalty_programs
  id, tenant_id, name, is_active (unsignedTinyInteger, default 1)
  points_per_currency_unit (decimal)  -- e.g. 1.0 = 1 point per EGP 1
  currency_per_point_redemption (decimal) -- e.g. 0.10 = 1 point = EGP 0.10
  min_redemption_points (int)         -- minimum to redeem
  max_redemption_percentage (decimal) -- max % of order total payable by points
  points_expiry_days (int, nullable)  -- NULL = never expire
  created_at, updated_at

loyalty_tiers (optional — for tiered programs)
  id, loyalty_program_id, name
  min_points_required (int)           -- lifetime points threshold
  earn_multiplier (decimal)           -- e.g. 1.5 = earn 1.5× points
  benefits (json)                     -- free_shipping, early_access, etc.

loyalty_accounts
  id, tenant_id, user_id,
  points_balance (int)
  lifetime_points_earned (int)        -- for tier calculation
  tier_id (FK loyalty_tiers, nullable)
  created_at, updated_at
  UNIQUE(tenant_id, user_id)

loyalty_transactions
  id, loyalty_account_id, tenant_id,
  type (earn|redeem|expire|manual_credit|manual_debit|referral|birthday)
  points (int)                        -- positive = earn, negative = redeem/expire
  balance_after (int)
  reference_type (order|return|manual), reference_id (nullable)
  expires_at (timestamp, nullable)    -- for expiry tracking
  notes (varchar, nullable)
  created_at
  INDEX(loyalty_account_id)
  INDEX(tenant_id, expires_at)         -- for expiry jobs
```

### Points Earning Rules

Triggered by `OrderConfirmed` event:
```
points = FLOOR(order.grand_total × loyalty_program.points_per_currency_unit)
         × tier.earn_multiplier (if tiered)
```

Deducted on order cancellation/refund proportionally.

Special earning: referral, birthday, review submission (configurable).

### Points Redemption at Checkout

```
POST /api/user/cart/loyalty-points   { points_to_redeem }
  → Validate: account.points_balance >= points_to_redeem
  → Validate: points_to_redeem >= min_redemption_points
  → Validate: discount ≤ order.subtotal × max_redemption_percentage
  → Apply discount: redeem_discount = points × currency_per_point_redemption
  → Record pending redemption on cart
```

Points deducted from balance only after order `confirmed` (payment paid).
Released back if order cancelled before confirmation.

### Tier Management

Tiers are recalculated on every points earn:
```
LoyaltyTierService::recalculate($account):
  tier = loyalty_tiers
            .where('min_points_required', '<=', account.lifetime_points_earned)
            .orderByDesc('min_points_required')
            .first()
  if tier != account.tier → update tier, fire LoyaltyTierUpgraded event
```

### Points Expiry

`ExpireLoyaltyPointsJob` runs daily:
```
SELECT loyalty_transactions
WHERE expires_at <= NOW() AND type = 'earn'
  AND NOT EXISTS (related expiry debit)
→ Create negative 'expire' transaction
→ Update loyalty_accounts.points_balance
→ Notify User
```

### API Endpoints

```
// user surface
GET   /api/user/loyalty/account          { balance, tier, lifetime_points }
GET   /api/user/loyalty/transactions     paginated history
POST  /api/user/cart/loyalty-points      { points_to_redeem }
DELETE /api/user/cart/loyalty-points

// Tenant admin surface
GET|PUT  /api/tenant/loyalty/program
GET|POST /api/tenant/loyalty/tiers
GET|PUT|DELETE /api/tenant/loyalty/tiers/{tier}
GET      /api/tenant/loyalty/accounts
GET      /api/tenant/loyalty/accounts/{user}
POST     /api/tenant/loyalty/accounts/{user}/adjust  { points, reason }
GET      /api/tenant/loyalty/export

// Admin surface
GET      /api/admin/loyalty/programs  (cross-tenant overview)
```

### ACL Keys
```
loyalty.program.manage
loyalty.tiers.manage
loyalty.accounts.view
loyalty.accounts.adjust
loyalty.export
```

### Events

| Event | Trigger | Action |
|---|---|---|
| `PointsEarned` | Order confirmed | Notify User of points earned |
| `PointsRedeemed` | Order placed with points | Notify balance deducted |
| `PointsExpiring` | 7 days before expiry | Warn User via email/push |
| `PointsExpired` | Expiry job runs | Notify expired points |
| `LoyaltyTierUpgraded` | Tier threshold crossed | Congratulate User, notify benefits |
