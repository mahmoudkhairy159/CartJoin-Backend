# Data Model: GiftCard Module Implementation

No new migrations. Existing schema is sufficient.

## Entities (existing schema, enum casts added)

### GiftCard (`gift_cards` table)

| Field | Type | Notes |
|---|---|---|
| `type` | enum → **new `GiftCardType` backed enum cast** | purchased/store_credit/promotional |
| `status` | enum → **new `GiftCardStatus` backed enum cast** | active/depleted/expired/cancelled |
| `code` | varchar, `unique(['tenant_id','code'])` | Already correct — confirmed, no change |
| `current_balance` | decimal(12,2) | Debited only via `redeem()`, credited via `issueStoreCredit()`/manual grant |

### GiftCardTransaction (`gift_card_transactions` table)

| Field | Type | Notes |
|---|---|---|
| `type` | enum → **new `GiftCardTransactionType` backed enum cast** | credit/debit/expiry_debit |
| `reference` (`nullableMorphs`) | — | Links to the triggering Order/Refund/manual-grant record |

Append-only by convention (no `updated_at` usage after creation;
`created_at` uses `useCurrent()`).

### OrderGiftCardRedemption (`order_gift_card_redemptions` table — unchanged)

`unique(['order_id', 'gift_card_id'])` already prevents a duplicate
redemption row for the same order/card pair — confirmed correct, no change.

## New Backed Enums

- **`GiftCardType`**, **`GiftCardStatus`**, **`GiftCardTransactionType`** — all with the standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`).

## New Contracts (no schema)

- **`GiftCardServiceInterface`**:
  - `generate(array $data): GiftCard` — unique code generation (`GC-{TENANT_CODE}-{16_CHAR_ALPHANUMERIC}`).
  - `validate(string $code, int $tenantId): GiftCard` — active + positive-balance check, rate-limited.
  - `getBalance(string $code, int $tenantId): string` — read-only balance lookup.
  - `redeem(GiftCard $giftCard, string $amount, int $orderId): GiftCardTransaction` — atomic, concurrency-safe debit (REQ-059-002).
  - `issueStoreCredit(int $userId, string $amount, string $notes, $actor): GiftCard` — creates/credits a `store_credit` card.
  - `cancel(int $giftCardId): GiftCard` — sets `status = cancelled`.

## Pricing Integration (no schema — new file only)

- **`Pricing\App\Services\Stages\GiftCardStage`**: reads any gift-card codes
  applied to the current cart (via a small addition to `PriceContext`, e.g.
  `giftCardCodes: array`), calls `GiftCardServiceInterface::validate()`/
  `getBalance()` for each, sums the usable discount (capped at the
  outstanding total after prior stages), and calls
  `$quote->withAmounts(...)` — no database write.

## State / Lifecycle

`GiftCard.status`: `active` → `depleted` (balance reaches 0 via `redeem()`)
or `expired` (via a scheduled job checking `expires_at`, out of this spec's
build scope but the status value exists) or `cancelled` (manual, via
`cancel()`). No transition out of a terminal state.
