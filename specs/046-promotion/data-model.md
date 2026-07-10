# Data Model: Promotion Module Implementation

## Entities

### Promotion (`promotions` table)

| Field | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | — |
| `tenant_id` | bigint unsigned, FK → `tenants`, cascade | — |
| `name` | string | — |
| `type` | string | Free-form campaign-type label (e.g. "buy_x_get_y") |
| `status` | enum(`draft`,`active`,`ended`,`cancelled`) | **Cast to a new `PromotionStatus` backed enum** (this spec) |
| `starts_at` / `ends_at` | nullable timestamp | Defines the active window |
| `priority` | integer, default 0 | Higher wins when multiple are eligible |
| `is_stackable` | **boolean, default `true` — NEW column (REQ-046-005)** | Replaces the dead `payload_json`-based read |
| `created_by_id` / `created_by_type` | nullable morph | Existing `nullableMorphs('created_by')` |

### PromotionRule (`promotion_rules` table — unchanged)

| Field | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | — |
| `tenant_id` | bigint unsigned, FK → `tenants`, cascade | — |
| `promotion_id` | bigint unsigned, FK → `promotions`, cascade | — |
| `condition_type` | string | e.g. `min_quantity_of_product`, `min_cart_subtotal`, `category_in_cart`, `product` |
| `payload_json` | nullable json | Condition-specific parameters (e.g. `product_id`/`product_ids`) |

### PromotionReward (`promotion_rewards` table — unchanged)

| Field | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | — |
| `tenant_id` | bigint unsigned, FK → `tenants`, cascade | — |
| `promotion_id` | bigint unsigned, FK → `promotions`, cascade | — |
| `reward_type` | string | `percentage`, `fixed`, `free_item`, `free_gift_item`, `percentage_off_category_items` |
| `payload_json` | nullable json | Reward-specific parameters (e.g. `value`, `amount`) |

### PromotionRedemption (`promotion_redemptions` table — unchanged)

| Field | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | — |
| `tenant_id` | bigint unsigned, FK → `tenants`, cascade | — |
| `promotion_id` | bigint unsigned, FK → `promotions` (no cascade) | — |
| `user_id` | nullable bigint, soft ref (no FK) | — |
| `order_id` | nullable bigint, soft ref (no FK) | — |
| `discount_amount` | decimal(10,2), default 0 | Actual amount granted, written by REQ-046-006 |

## New Migration

**`add_is_stackable_to_promotions_table`**: adds `is_stackable` (boolean,
`default(true)`, nullable: no) to `promotions`. Additive, with a correct
`down()` dropping the column. No data backfill needed — the default matches
the current hardcoded fallback, so no existing (currently-inert, since the
resolver never worked correctly) promotion's effective behavior changes on
migration.

## New Value Objects (Contracts layer, no schema)

- **`PromotionCartContext`**: `tenantId`, `variantId`/`productId`,
  `cartSubtotal`, `evaluatedAt` — input to `PromotionResolverInterface::resolve()`.
- **`PromotionResolution`**: `applied` (bool), `promotionId` (nullable),
  `rewardType` (nullable string), `discountAmount` (nullable Money-shaped
  value), `isStackable` (bool), `reason` (nullable string for the
  not-applied case) — mirrors the fields `PromotionStage` already produces
  via `withSource('promotion', [...])`.

## State / Lifecycle

`Promotion.status`: `draft → active → ended` (auto-transition via a scheduled
job when `ends_at` passes, per the doc's Key Workflows §3 — out of this
spec's CRUD scope but the `PromotionStatus` enum must support it) or
`draft → active → cancelled` (manual, Tenant Admin action). `REQ-046-002`'s
overlap validation only runs on the `draft → active` transition.
