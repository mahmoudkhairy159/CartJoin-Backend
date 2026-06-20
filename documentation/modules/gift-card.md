# GiftCard Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\GiftCard`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:api`
**Route files**: `admin-api.php`, `tenant-api.php`, `api.php`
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
GET    /api/gift-cards/balance?code=GC-xxx
POST   /api/cart/gift-cards             { code }
DELETE /api/cart/gift-cards/{code}
GET    /api/store-credit               (own balance across all gift cards/credit)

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
