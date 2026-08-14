# Data Model: PriceList Module Implementation (Replanned 2026-08-07)

## New Migration

### `price_list_items` — add `min_quantity`

| Column | Type | Notes |
|---|---|---|
| `min_quantity` | unsigned integer, nullable, default `1` | The cart-line quantity threshold an item's override requires |

`down()` drops the column. No other schema change.

## Entities (existing schema)

### `UserGroup` (`user_groups`)

No field changes. `id`, `tenant_id` (FK), `name`, `description` (nullable),
`is_default` (unsignedTinyInteger, default `0`), timestamps. `is_default`
stays a plain flag (no auto-assignment mechanism in this MVP — membership is
always explicit via `addMembers`).

Relationships: `tenant()` BelongsTo; `users()` BelongsToMany `User` via
`user_group_members` (`user_group_id`, `user_id`).

### `PriceList` (`price_lists`)

No field changes. `id`, `tenant_id` (FK), `user_group_id` (nullable FK →
`user_groups`, set null on delete — `NULL` = tenant-wide), `name`,
`currency_id` (FK → `currencies`, restrict), `is_active` (default `1`),
`valid_from`/`valid_to` (nullable date), timestamps.

**New relationship (model only, no migration)**: `currency()` BelongsTo
`Modules\Currency\App\Models\Currency` — so the resolver can
`whereHas('currency', fn($q) => $q->where('code', $currency))`.

### `PriceListItem` (`price_list_items`)

Gains `min_quantity` (above). Existing: `id`, `price_list_id` (FK, cascade),
`variant_id` (indexed), `price` (decimal 10,2), timestamps. Unique
`(price_list_id, variant_id)`.

## Contract Changes (no schema — interface edits)

### `PriceListResolverInterface` (MODIFIED)

```php
public function resolve(
    int $variantId,
    int $tenantId,
    string $currency,
    ?int $userId,          // was ?int $userGroupId — groups resolved internally
    int $quantity,         // NEW — for min_quantity gating
    \DateTimeInterface $evaluatedAt,
): ?PriceListPrice;
```

Returns `null` (falls through to the next `BasePriceStage` candidate) if:
no matching active, currently-valid list exists for the user's group(s) or the
tenant-wide (`NULL user_group_id`) case; the currency doesn't match; or a
matching item exists but `$quantity < min_quantity`.

### `PriceListPrice` DTO (UNCHANGED)

`readonly` with `public string $price` and `public int $priceListId`. The
`priceListId` is internal-only (never reaches a client-facing resolved-price
response — research.md R5).

### `UserGroupServiceInterface` (NEW — extends `BaseServiceInterface`)

```php
interface UserGroupServiceInterface extends BaseServiceInterface
{
    public function addMembers(int $groupId, array $userIds): void;
    public function removeMember(int $groupId, int $userId): bool;
    public function getMembers(int $groupId, array $filters = [], int $perPage = 15): LengthAwarePaginator;
    public function getGroupIdsForUser(int $userId, int $tenantId): array;
}
```

### `PriceListServiceInterface` (NEW — extends `BaseServiceInterface`)

```php
interface PriceListServiceInterface extends BaseServiceInterface
{
    public function syncItems(int $priceListId, array $items): void;
    public function getItems(int $priceListId, array $filters = [], int $perPage = 15): LengthAwarePaginator;
    public function deleteItem(int $priceListId, int $itemId): bool;
}
```

## State / Lifecycle

No status enum. `PriceList.is_active` (boolean) combined with
`valid_from`/`valid_to` (date range) determines current eligibility; both
checked at resolution time against `$evaluatedAt`, never cached past the
window. `UserGroup.is_default` is a static flag, not a lifecycle state.

## Pricing Integration (no new file — existing file edited)

`BasePriceStage` keeps calling `PriceListResolverInterface::resolve()` as its
first priority; only the arguments change (`$ctx->userId`, `$ctx->quantity`).
`PriceResolver::displayCacheKey()` segments by `userId`. No new stage class.
