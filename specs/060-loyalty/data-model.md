# Data Model: Loyalty Program — Business-Complete Implementation

All operational tables are tenant-owned and include `tenant_id` even when it can be derived through a parent. Exposed records use non-sequential `public_id`. Financial rows are append-only at the application layer. Points are integers; money allocations use integer minor units plus `currency_id`.

## Mandatory scalar storage conventions

- Every persisted enum or other closed-set field uses a database `TINYINT` column and a PHP integer-backed enum. The first case is `1`; subsequent cases use positive integers. `0` is invalid for every enum.
- Every persisted Boolean uses a database `TINYINT` column with only `0` (false) and `1` (true) accepted. Models may cast these fields to `bool`, but migrations must not declare database Boolean columns.
- Migrations, Form Requests, DTO validation, model casts, factories, seeders, filters, API serialization, and tests must use the same numeric mapping.
- Existing string/native-enum data is converted explicitly during migration; rollback maps the values back without relying on enum declaration order.

### Canonical enum mappings

| Enum | Values |
|---|---|
| ProgramStatus | `1=draft`, `2=scheduled`, `3=active`, `4=paused`, `5=winding_down`, `6=inactive` |
| ProgramVersionStatus | `1=draft`, `2=pending_approval`, `3=scheduled`, `4=active`, `5=retired` |
| AccountStatus | `1=active`, `2=suspended`, `3=closed` |
| TierStatus | `1=active`, `2=inactive` |
| QualificationMetric | `1=rolling_points`, `2=rolling_spend` |
| TransactionType | `1=purchase_earn`, `2=first_order_bonus`, `3=referral_bonus`, `4=birthday_bonus`, `5=review_bonus`, `6=campaign_bonus`, `7=manual_credit`, `8=manual_debit`, `9=redemption_debit`, `10=redemption_restore`, `11=earn_reversal`, `12=expiry_debit`, `13=tier_adjustment`, `14=migration_credit`, `15=migration_debit` |
| LotStatus | `1=available`, `2=reserved`, `3=consumed`, `4=expired`, `5=reversed` |
| ReservationStatus | `1=active`, `2=consumed`, `3=released`, `4=expired` |
| OrderRedemptionStatus | `1=consumed`, `2=partially_restored`, `3=restored` |
| AdjustmentStatus | `1=pending`, `2=approved`, `3=rejected`, `4=posted`, `5=cancelled` |
| RiskAlertStatus | `1=open`, `2=investigating`, `3=resolved`, `4=dismissed` |
| ExportStatus | `1=queued`, `2=processing`, `3=completed`, `4=failed`, `5=expired` |
| NotificationDeliveryStatus | `1=pending`, `2=sent`, `3=failed` |

Additional closed sets such as rounding mode, restored-points policy, adjustment reason, risk type/severity, report type, and tax-treatment policy must follow the same `TINYINT`/integer-backed/starts-at-`1` rule when persisted.

## Existing tables to expand

### `loyalty_programs`

| Field | Change / rule |
|---|---|
| `public_id` | Add unique non-sequential public identifier |
| `tenant_id` | Existing tenant FK; always context-derived |
| `code` | Replace global unique with `UNIQUE(tenant_id, code)` |
| `status` | Add `TINYINT` using `ProgramStatus` mapping |
| `is_default` | Add Boolean `TINYINT`, allowed values `0/1`; one current default program per tenant enforced transactionally |
| `starts_at`, `ends_at` | Add effective lifecycle timestamps |
| `timezone` | Add tenant/program scheduling timezone |
| `currency_id` | Add FK; cross-currency redemption rejected |
| `current_rule_version_id` | Add nullable FK after version table exists |
| `wind_down_ends_at` | Add nullable outstanding-points deadline |
| `metadata` | Add non-sensitive operational metadata |
| legacy ratio/bonus columns | Retain during migration for compatibility; new activity reads immutable versions; deprecate after backfill |

Indexes: `(tenant_id,status)`, `(tenant_id,is_default,status)`, `(tenant_id,starts_at,ends_at)`.

### `loyalty_program_translations`

Retain translated `name`, `slug`, and `description`. Normalize uniqueness to `(loyalty_program_id, locale)` and tenant/program-scoped slug validation in the service; historical URLs are not financial keys.

### `loyalty_tiers`

| Field | Change / rule |
|---|---|
| `tenant_id` | Add defense-in-depth FK and index |
| `public_id`, `code` | Add stable identifiers; `UNIQUE(tenant_id, loyalty_program_id, code)` |
| `name` | Migrate to translation table; keep only during compatibility migration |
| `qualification_metric` | `TINYINT` using `QualificationMetric` mapping |
| `threshold_value` | Integer points or money minor units according to metric |
| `evaluation_window_days` | Versioned rolling window |
| `grace_period_days` | Optional downgrade grace |
| `earn_multiplier_numerator/denominator` | Rational multiplier, positive denominator |
| `benefit_codes` | Validated array; MVP permits label/multiplier capability only |
| `status`, `sort_order` | `status` is `TINYINT` using `TierStatus`; `sort_order` is a positive integer |
| `effective_from`, `effective_to` | Effective dates |

Thresholds must be strictly increasing and non-overlapping within a program/version policy.

### `loyalty_accounts`

| Field | Change / rule |
|---|---|
| `public_id` | Add unique public identifier |
| `tenant_id`, `user_id`, `loyalty_program_id` | Program becomes non-null after backfill; `UNIQUE(tenant_id,user_id,loyalty_program_id)` |
| `status` | `TINYINT` using `AccountStatus` mapping |
| `points_balance` | Posted balance projection; may reach configured negative floor |
| `reserved_points` | Active reservation projection; non-negative |
| `lifetime_points_earned` | Qualifying lifetime credits projection |
| `qualifying_points`, `qualifying_spend_minor` | Tier metric projections |
| `tier_id` | Current tier, tenant/program consistent |
| `tier_qualified_at`, `tier_expires_at` | Current tier lifecycle |
| `lock_version` | Optimistic diagnostic/version counter; row lock remains authoritative |
| `last_activity_at` | Operational timestamp |

Derived: `available_points = max(0, points_balance - reserved_points)` when balance is non-negative; redemption is blocked whenever `points_balance < 0`.

### `loyalty_transactions`

| Field | Change / rule |
|---|---|
| `public_id`, `tenant_id`, `loyalty_account_id` | Stable identity and scope |
| `program_version_id` | Immutable rule version used |
| `type` | `TINYINT` using `TransactionType` mapping; replaces the existing native database enum |
| `points` | Signed integer; credits positive, debits negative |
| `balance_before`, `balance_after` | Locked projections around posting |
| `idempotency_key` | `UNIQUE(tenant_id,idempotency_key)` |
| `source_event_key` | Nullable; `UNIQUE(tenant_id,source_event_key)` when present |
| `reversal_of_transaction_id` | Link compensating entry to original |
| `reference_type`, `reference_id` | Business reference |
| `actor_type`, `actor_id` | Nullable system/user/admin actor |
| `effective_at` | Business-effective timestamp |
| `calculation_snapshot`, `metadata` | Non-sensitive reproducibility data |
| `expires_at` | Compatibility/read hint only; lot expiry is authoritative |
| `created_at` | Posting timestamp; no application update/delete paths |

Indexes: `(tenant_id,loyalty_account_id,effective_at,id)`, `(tenant_id,type,effective_at)`, reversal link.

## New core tables

### `loyalty_program_versions`

Immutable complete rule snapshot:

- identity/scope: `id`, `public_id`, `tenant_id`, `loyalty_program_id`, `version_number`;
- lifecycle: `status` as `ProgramVersionStatus` `TINYINT`, `effective_from`, `effective_to`, `created_by`, `approved_by`, timestamps;
- earning: earn numerator/denominator, eligible order/item statuses, product/category/brand/vendor exclusions, discount/tax/shipping/fee/gift-card/loyalty funding flags as Boolean `TINYINT(0|1)`, multiplier stacking order, rounding-mode `TINYINT` enum, order/daily/account limits;
- redemption: value numerator/denominator, minimum, increment, percentage/amount caps, reservation TTL, eligible/excluded components, stacking rules;
- expiry/restoration: expiry days/null, reminder offsets, restored-points policy, minimum grace days;
- tier/bonus/risk: qualification metric/window, first-order/referral/birthday/review settings, negative floor, adjustment/maker-checker thresholds, risk/rate limits;
- notification/tax/funding: tenant timezone, template toggles and tenant-funded marker as Boolean `TINYINT(0|1)`, tax-treatment policy as a `TINYINT` enum;
- `policy_snapshot` for validated extensible fields and `checksum` for immutability verification.

Constraints: `UNIQUE(tenant_id,loyalty_program_id,version_number)`, one effective active version enforced in service transaction, denominator > 0, caps/ranges validated.

### `loyalty_tier_translations`

`tenant_id`, `loyalty_tier_id`, `locale`, `name`, nullable `description`; `UNIQUE(loyalty_tier_id,locale)`.

### `loyalty_point_lots`

`public_id`, `tenant_id`, `loyalty_account_id`, `source_transaction_id`, `program_version_id`, `original_points`, `remaining_points`, `reserved_points`, `earned_at`, nullable `expires_at`, `status` as `LotStatus` `TINYINT`, `lock_version`, timestamps.

Constraints: one lot per eligible source credit; values non-negative; `remaining_points + consumed/reversed history` reconciles to original; `reserved_points <= remaining_points`. Index FIFO query `(tenant_id,loyalty_account_id,status,expires_at,created_at,id)`.

### `loyalty_redemption_reservations`

`public_id`, `tenant_id`, `loyalty_account_id`, `cart_id`, nullable `order_id`, `program_version_id`, `currency_id`, `requested_points`, `reserved_points`, `value_minor`, `status` as `ReservationStatus` `TINYINT`, `idempotency_key`, `policy_checksum`, `expires_at`, nullable terminal timestamps, metadata, timestamps.

Constraints: `UNIQUE(tenant_id,idempotency_key)`; one active logical application per tenant/account/cart; terminal state cannot change.

### `loyalty_reservation_allocations`

`tenant_id`, `reservation_id`, `point_lot_id`, `points`, timestamps; `UNIQUE(reservation_id,point_lot_id)`. Rows are immutable after reservation terminal transition.

### `order_loyalty_redemptions`

`public_id`, `tenant_id`, `order_id`, `loyalty_account_id`, `reservation_id`, `redemption_transaction_id`, `program_version_id`, `currency_id`, `points`, `value_minor`, `restored_points`, `restored_value_minor`, `status` as `OrderRedemptionStatus` `TINYINT`, timestamps.

Constraints: one consumed redemption per reservation and logical order application; restored values never exceed original.

### `order_loyalty_redemption_allocations`

`tenant_id`, `order_loyalty_redemption_id`, `order_item_id`, nullable `vendor_id`, `points`, `value_minor`, `restored_points`, `restored_value_minor`, deterministic `allocation_order`, timestamps.

Constraints: `UNIQUE(order_loyalty_redemption_id,order_item_id)`; allocation sums equal parent; restored values never exceed allocation.

### `loyalty_tier_histories`

`public_id`, `tenant_id`, `loyalty_account_id`, nullable prior/new tier IDs, `program_version_id`, `qualification_metric`, `qualification_value`, `window_start`, `window_end`, `reason`, `effective_from`, nullable `effective_to`, `evaluation_snapshot`, timestamps. Append-only.

## New governance/operations tables

### `loyalty_adjustment_requests`

`public_id`, `tenant_id`, `loyalty_account_id`, `program_version_id`, signed `points`, `reason_code` as a positive `TINYINT` enum, `explanation`, credit-expiry-policy `TINYINT` enum/date, `status` as `AdjustmentStatus` `TINYINT`, maker actor, nullable checker actor, step-up verification timestamp, idempotency key, nullable posted transaction ID, decision note/timestamps.

Constraints: `UNIQUE(tenant_id,idempotency_key)`; maker and checker differ above threshold; only one posted transaction.

### `loyalty_exports`

`public_id`, `tenant_id`, requested actor, report type as a positive `TINYINT` enum, filters, `status` as `ExportStatus` `TINYINT`, storage disk/path, checksum, row count, requested/started/completed/expires timestamps, failure code. Tenant is included in path and authorization is rechecked at download.

### `loyalty_risk_alerts`

`public_id`, `tenant_id`, nullable account/order/refund/adjustment references, type and severity as positive `TINYINT` enums, `status` as `RiskAlertStatus` `TINYINT`, restricted evidence metadata, assigned/resolved actor/timestamps. Never exposed on User surface.

### `loyalty_audit_events`

`public_id`, `tenant_id`, actor guard/type/id, action, target type/public ID, correlation ID, reason, safe before/after metadata, IP/user-agent where appropriate, `occurred_at`, created timestamp. Append-only; indexes by tenant/action/time and target.

### `loyalty_notification_deliveries`

Optional durable deduplication table if Notification cannot guarantee business uniqueness: `tenant_id`, `user_id`, `source_event_key`, `template_key`, `status` as `NotificationDeliveryStatus` `TINYINT`, timestamps; `UNIQUE(tenant_id,source_event_key,template_key)`.

## Relationships

```text
Tenant
└── LoyaltyProgram
    ├── ProgramTranslations
    ├── ProgramVersions
    ├── LoyaltyTiers ── TierTranslations
    └── LoyaltyAccounts (tenant + user + program)
        ├── LoyaltyTransactions
        │   └── LoyaltyPointLots
        ├── RedemptionReservations
        │   └── ReservationAllocations ── PointLots
        ├── OrderLoyaltyRedemptions
        │   └── OrderItem/Vendor Allocations
        ├── TierHistories
        └── AdjustmentRequests
```

## State transitions

```text
Program: draft → scheduled → active ↔ paused → winding_down → inactive
ProgramVersion: draft → pending_approval → scheduled → active → retired
Account: active → suspended → active; active/suspended → closed
Reservation: active → consumed | released | expired
Adjustment: pending → approved → posted; pending → rejected | cancelled
RiskAlert: open → investigating → resolved | dismissed
Export: queued → processing → completed | failed; completed → expired
```

Invalid transitions return a domain conflict/validation response and never mutate financial state.

## Legacy backfill invariants

1. Every legacy program gets tenant-scoped code, currency/timezone defaults, lifecycle status, and immutable version 1.
2. Every legacy account receives a non-null program and new composite unique key.
3. Existing transactions are mapped to canonical types and assigned safe source/idempotency migration keys.
4. If the signed legacy transaction sum matches the cached balance, create lots from eligible remaining credits where determinable.
5. If it does not match, create one explicit `migration_credit`/`migration_debit` opening entry and lot for the difference, record a risk/reconciliation alert, and never fabricate order-level history.
