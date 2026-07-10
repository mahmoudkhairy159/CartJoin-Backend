# Data Model: Commission Module Implementation

No new migrations. Existing schema is sufficient (per Clarifications — no
`product_id` column needed).

## Entities (existing schema, enum casts added)

### CommissionRule (`commission_rules` table)

| Field | Type | Notes |
|---|---|---|
| `type` | enum → **new `CommissionRuleType` backed enum cast** | percentage/fixed |
| `status` | enum → **new `CommissionRuleStatus` backed enum cast** | active/inactive |
| `vendor_id` | nullable bigint | Null = tenant-default rule |
| `category_id` | nullable bigint | Optional further filter on a vendor rule; no standalone category-only tier in this MVP (per Clarifications) |
| `priority` | integer | Highest wins among matching active rules |

### OrderItemCommission (`order_item_commissions` table — unchanged)

Already immutable-by-convention (no `updated_at`, `created_at` uses
`useCurrent()`). No casts needed beyond standard decimal casting on
`gross_amount`/`commission_amount`/`commission_percentage`.

### CommissionAdjustment (`commission_adjustments` table — unchanged)

`actor_id`/`actor_type` (`nullableMorphs('actor')`) already supports
attributing both refund-triggered (system) and manual (admin) adjustments.

## New Backed Enums

- **`CommissionRuleType`** (`percentage`, `fixed`), **`CommissionRuleStatus`** (`active`, `inactive`) — both with the standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`).

## New Contracts (no schema)

- **`CommissionServiceInterface`**:
  - `resolveRate(int $tenantId, int $vendorId, ?int $categoryId = null): array` — returns the resolved rate plus which source it came from (rule id / `tenant_vendors` / platform default), for the resolution-trace requirement (REQ-057-001).
  - `calculate(int $orderItemId): OrderItemCommission` — idempotent per order item (REQ-057-002).
  - `reverse(int $orderItemId, string $refundedGrossAmount): CommissionAdjustment` — proportional clawback, capped at the original commission amount (REQ-057-003).
  - `recordAdjustment(int $tenantId, int $vendorId, string $amount, string $reason, $actor): CommissionAdjustment` — manual adjustment (REQ-057-004).

## State / Lifecycle

`OrderItemCommission` rows are write-once (created by `calculate()`, never
updated). `CommissionAdjustment` rows are append-only ledger entries
(clawback or manual) — the running "net commission" for a vendor/period is
always `SUM(order_item_commissions.commission_amount) + SUM(commission_adjustments.amount)`,
computed at read time by `SettlementPayout` (058), not stored denormalized
anywhere in Commission itself.
