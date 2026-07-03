# GiftCard Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\GiftCard`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php`
**Priority**: P2 — build after core commerce flow is stable

## Responsibility

Manages digital gift cards (purchasable codes with monetary value) and store
credit (issued by tenant as refund alternative or manual grant). Both are
tracked as a balance against a User account within a tenant and redeemable
at checkout alongside other payment methods.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `GiftCard` | `gift_cards` | `tenant_id`, `code`, `type` (purchased\|store_credit\|promotional), `initial_balance`, `current_balance`, `currency_id` (FK→currencies), `status` (active\|depleted\|expired\|cancelled), `purchaser_user_id`, `recipient_email`, `recipient_name`, `gift_message`, `expires_at`, `order_id` |
| `GiftCardTransaction` | `gift_card_transactions` | `gift_card_id`, `tenant_id`, `type` (credit\|debit\|expiry_debit), `amount`, `balance_after`, `reference_type`, `reference_id`, `notes` |
| `OrderGiftCardRedemption` | `order_gift_card_redemptions` | `order_id`, `gift_card_id`, `amount_used` |

## Database Tables

### `gift_cards`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `code` | varchar | — |
| `type` | enum(purchased, store_credit, promotional) | default `purchased` |
| `initial_balance` | decimal(12,2) | default `0` |
| `current_balance` | decimal(12,2) | default `0` |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `status` | enum(active, depleted, expired, cancelled) | default `active` |
| `purchaser_user_id` | bigint unsigned | nullable (soft ref) |
| `order_id` | bigint unsigned | nullable (soft ref) |
| `recipient_email` | varchar | nullable |
| `recipient_name` | varchar | nullable |
| `gift_message` | text | nullable |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, code)`. Indexes: `INDEX(tenant_id, status)`

---

### `gift_card_transactions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `gift_card_id` | bigint unsigned | FK → gift_cards, cascade |
| `type` | enum(credit, debit, expiry_debit) | default `credit` |
| `amount` | decimal(12,2) | default `0` |
| `balance_after` | decimal(12,2) | default `0` |
| `reference_id` | bigint unsigned | nullable (nullableMorphs) |
| `reference_type` | varchar | nullable (nullableMorphs) |
| `notes` | varchar | nullable |
| `created_at` | timestamp | useCurrent (append-only) |

Indexes: `INDEX(tenant_id, gift_card_id)`

---

### `order_gift_card_redemptions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `order_id` | bigint unsigned | — |
| `gift_card_id` | bigint unsigned | — |
| `amount_used` | decimal(12,2) | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(order_id, gift_card_id)`. Indexes: `INDEX(order_id)`, `INDEX(gift_card_id)`

---

## Services & Contracts

| Interface | Implementation |
|---|---|
| `GiftCardServiceInterface` | `GiftCardService` |

### Key Service Methods
- `generate(array $data): GiftCard` — create new gift card with unique code
- `validate(string $code, int $tenantId): GiftCard` — check active + balance
- `redeem(GiftCard $giftCard, float $amount, Order $order): GiftCardTransaction`
- `issueStoreCredit(User $user, float $amount, string $notes, $actor): GiftCard`
- `cancel(GiftCard $giftCard): GiftCard`
- `getBalance(string $code, int $tenantId): float`

## Gift Card Code Format

`GC-{TENANT_CODE}-{16_CHAR_ALPHANUMERIC}` — generated via `Str::upper(Str::random(16))`.

Brute-force protection: 5 failed balance checks per IP per hour → 429.

## Checkout Integration

Multiple gift cards can be stacked. Applied after coupon, before tax:

```
grand_total = subtotal
            - flash_sale_savings
            - coupon_discount
            - gift_card_redemption_total   ← NEW
            + tax
            + shipping
```

If `grand_total < 0` → set to 0 (over-redemption capped).
Remaining gift card balance preserved for future orders.

## ACL Permission Keys (`config/acl.php`)

```
gift_cards.show
gift_cards.create
gift_cards.cancel
gift_cards.grant_store_credit
gift_cards.export
```

## API Endpoints

```
// user surface
GET    /api/user/gift-cards/balance?code=GC-xxx
POST   /api/user/cart/gift-cards             { code }
DELETE /api/user/cart/gift-cards/{code}
GET    /api/user/store-credit               (own balance across all gift cards/credit)

// Tenant admin surface
GET|POST         /api/tenant/gift-cards
GET              /api/tenant/gift-cards/{code}
POST             /api/tenant/gift-cards/store-credit  { user_id, amount, notes }
PUT              /api/tenant/gift-cards/{code}/cancel
GET              /api/tenant/gift-cards/export

// Admin surface
GET              /api/admin/gift-cards
```

## Integration with Refund Module

When `RefundService` issues store credit:
```php
GiftCardService::issueStoreCredit(
    user: $order->user,
    amount: $refundAmount,
    notes: "Refund for order #{$order->order_number}",
    actor: $actor
);
```

## Dependencies

`Core`, `Tenant`, `User`, `Order`, `Payment`, `Notification`

---

## GiftCard — Business Feature Brief

### Problem & outcome

Prepaid value products: sellable, redeemable at checkout, and a formal liability. Outcome: tenant-scoped cards with secure codes, an append-only redemption ledger, partial redemption, expiry policy, and liability reporting.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | Issue (manual/comp), configure denominations/expiry, void, liability report | Own tenant |
| User | `auth:user-api` | Purchase, redeem at checkout, check balance | Own cards / entered codes |
| Vendor Admin | — | None (tenant-funded instrument) | — |

**MVP stories:** buyer applies a card at checkout — acceptance: atomic balance decrement (no double-spend under concurrency), partial redemption leaves remainder, redemption line ties to the order; balance check is rate-limited and requires the full code (no enumeration).

**Marketplace scenarios:** card value spends across vendor lines like cash; the tenant owes vendors their share regardless of payment instrument — settlement treats gift-card-paid amounts identically to gateway captures.

**KPIs / risks / open decisions:** outstanding liability, breakage rate, redemption latency. Risks: code entropy/theft (hash at rest, mask in UI), refund-to-gift-card loops, expiry legality varies by jurisdiction (per-tenant policy). Open: are gift cards a Product type (buyable in cart) in MVP or admin-issued only?
