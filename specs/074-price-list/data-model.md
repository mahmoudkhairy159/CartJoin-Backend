# Data Model: PriceList Module Implementation

## New Migration

### `price_list_items` — add `min_quantity`

| Column | Type | Notes |
|---|---|---|
| `min_quantity` | unsigned integer, nullable, default `1` | New — the quantity a cart line must meet for this item's override to apply |

`down()` drops the column.

## Entities (existing schema, unchanged otherwise)

### UserGroup (`user_groups` table)

No field changes. `is_default` remains a plain boolean flag (not resolved
into an automatic-assignment mechanism in this MVP — membership is always
explicit, per REQ-074-001).

### PriceList (`price_lists` table)

No field changes. `user_group_id` nullable → a `NULL` value represents a
tenant-wide list (not scoped to one group), per the doc's own schema note.

### PriceListItem (`price_list_items` table)

Gains `min_quantity` (above). `(price_list_id, variant_id)` uniqueness
already enforced by the existing schema — `syncPriceListItems()` upserts
against this constraint.

## New Contract (no additional schema)

### `PriceListServiceInterface`

```php
resolvePrice(int $variantId, ?int $userId, int $tenantId, int $quantity = 1): ?string
getGroupForUser(int $userId, int $tenantId): ?UserGroup
createGroup(array $data, int $tenantId): UserGroup
addMembers(int $groupId, array $userIds): void
syncPriceListItems(int $priceListId, array $items): void
```

`resolvePrice()` returns `null` (falls through to the next pipeline stage)
if: no matching, active, currently-valid list exists for the user's
group(s); or a matching item exists but `$quantity < min_quantity`.

## Pricing Integration (no schema — new file only)

### `Pricing\App\Services\Stages\PriceListStage`

Positioned immediately after `FlashSaleStage`, before `PromotionStage`
(research.md R2). Calls `PriceListServiceInterface::resolvePrice()`; if it
returns a price, that becomes the quote's subtotal basis for subsequent
stages; if `null`, the quote passes through unchanged to `PromotionStage`.

## State / Lifecycle

No status enum — `PriceList.is_active` (boolean) combined with
`valid_from`/`valid_to` (date range) determines whether a list is
currently eligible; both conditions are checked at resolution time, never
cached past a list's own validity window.
