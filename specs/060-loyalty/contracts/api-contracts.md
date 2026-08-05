# API and Integration Contracts: Loyalty Program

All API responses use `{data, success, statusCode, message}`. Validation failures use `{errors, message, statusCode: 422}`. Cross-tenant/cross-user identifiers return `404`. `tenant_id` is never accepted as a mutation field.

## Enum and Boolean representation

- Persisted enum/closed-set fields are integer-backed `TINYINT` values whose first valid value is `1`; `0` is invalid for enums.
- Persisted Boolean flags are `TINYINT` values restricted to `0` or `1`.
- Public resources expose stable enum names and localized labels where useful, not undocumented raw integers. Requests may accept documented stable names and map them to the integer-backed enum, or accept integer values only when the contract explicitly lists the mapping.
- Boolean request values are normalized and validated to Boolean semantics, then persisted as `0` or `1`; arbitrary integers are rejected.

## User surface — `/api/user/v1`

| Method and path | Purpose | Request / response notes |
|---|---|---|
| `GET /loyalty/account` | Own active/default-program account | Balance, reserved/available, status, tier, qualification summary; lazily create only when policy permits |
| `GET /loyalty/transactions` | Paginated own ledger | Filter by type/date; safe calculation reason, no internal risk metadata |
| `GET /loyalty/expiring-points` | Own lot-based expiry summary | Buckets/dates/points, excluding consumed/reserved as policy dictates |
| `POST /cart/loyalty-redemption/preview` | Side-effect-free preview | `{points_requested}`; returns applicable points/value, cap reason, expiry impact, policy checksum, payable remainder |
| `PUT /cart/loyalty-redemption` | Create/update active reservation | `{points_requested, idempotency_key, policy_checksum}`; returns reservation public ID, expiry, allocation summary and refreshed cart totals |
| `DELETE /cart/loyalty-redemption` | Release current cart reservation | Idempotent; returns refreshed cart totals |

User authentication and resolved tenant/cart ownership are mandatory. Rate limits apply to preview and apply.

## Tenant surface — `/api/tenant/v1`

### Program and versions

| Method and path | Permission | Purpose |
|---|---|---|
| `GET /loyalty/program` | `loyalty.program.show` | Current program, active version, lifecycle, wind-down summary |
| `PUT /loyalty/program` | `loyalty.program.manage` | Update non-financial draft/program metadata or create next draft version |
| `GET /loyalty/program/versions` | `loyalty.program.show` | List immutable versions/effective dates |
| `GET /loyalty/program/versions/{version}` | `loyalty.program.show` | Version detail and safe policy snapshot |
| `POST /loyalty/program/versions` | `loyalty.program.manage` | Create draft version from current or supplied rules |
| `POST /loyalty/program/versions/{version}/activate` | `loyalty.program.activate` | Validate and schedule/activate effective version |
| `POST /loyalty/program/pause` | `loyalty.program.activate` | Pause new earning/redemption |
| `POST /loyalty/program/resume` | `loyalty.program.activate` | Resume under current effective version |
| `POST /loyalty/program/wind-down` | `loyalty.program.activate` | Select redeem, published-expiry, or replacement-migration handling for outstanding points and begin wind-down |
| `POST /loyalty/program/deactivate` | `loyalty.program.activate` | Finalize only after the wind-down deadline/selected handling has completed |

Program/version inputs include rational conversion fields, caps/increments, eligibility/exclusion policies, expiry/restoration, tier settings, notifications, negative floor, rate/earning limits, adjustment thresholds, effective time, and localized program text. `currency_id` and referenced entity IDs are tenant-validated.

### Tiers

| Method and path | Permission | Purpose |
|---|---|---|
| `GET /loyalty/tiers` | `loyalty.tiers.show` | List active/inactive tiers in threshold order |
| `POST /loyalty/tiers` | `loyalty.tiers.manage` | Create stable code, translated text, threshold/window/multiplier/effective dates |
| `GET /loyalty/tiers/{tier}` | `loyalty.tiers.show` | Tenant-scoped tier detail |
| `PUT /loyalty/tiers/{tier}` | `loyalty.tiers.manage` | Update future-effective configuration; referenced historical meaning remains immutable |
| `POST /loyalty/tiers/{tier}/deactivate` | `loyalty.tiers.manage` | Deactivate; never hard-delete referenced tier |

### Accounts and adjustments

| Method and path | Permission | Purpose |
|---|---|---|
| `GET /loyalty/accounts` | `loyalty.accounts.view` | Paginated tenant account list with status/tier/balance filters |
| `GET /loyalty/accounts/{account}` | `loyalty.accounts.view` | Account, projections, safe recent history, reconciliation summary |
| `POST /loyalty/accounts/{account}/suspend` | `loyalty.accounts.manage_status` | Suspend with reason/risk link |
| `POST /loyalty/accounts/{account}/resume` | `loyalty.accounts.manage_status` | Resume if risk/policy permits |
| `POST /loyalty/accounts/{account}/adjustments` | `loyalty.accounts.adjust` | Create idempotent credit/debit request; post immediately only below threshold |
| `GET /loyalty/adjustments` | `loyalty.accounts.adjust` | List own/tenant pending and historical requests |
| `POST /loyalty/adjustments/{adjustment}/approve` | `loyalty.accounts.approve_large_adjustment` | Different actor + step-up verification; posts once |
| `POST /loyalty/adjustments/{adjustment}/reject` | `loyalty.accounts.approve_large_adjustment` | Different actor; requires decision note |

Adjustment request: `{points, reason_code, explanation, idempotency_key, credit_expiry_policy?, credit_expires_at?}`. Signed points may be used internally; API validation may expose direction + positive amount for clarity.

### Reports and exports

| Method and path | Permission | Purpose |
|---|---|---|
| `GET /loyalty/liability` | `loyalty.liability.view` | Outstanding/available/reserved/negative points and estimated value by version/currency |
| `GET /loyalty/reports/aging` | `loyalty.liability.view` | Point aging and upcoming expiry buckets |
| `GET /loyalty/reports/engagement` | `loyalty.reports.view` | Active accounts, tier distribution, earn/redeem/expiry/adjustment volumes |
| `GET /loyalty/reconciliation` | `loyalty.reconcile` | Latest account/ledger/lot differences and alerts |
| `POST /loyalty/exports` | `loyalty.export` | Queue report export, audit request |
| `GET /loyalty/exports/{export}` | `loyalty.export` | Tenant-scoped status/download metadata; authorization rechecked |
| `GET /loyalty/exports/{export}/download` | `loyalty.export` | Stream a completed, unexpired, checksum-verified tenant export without exposing its storage path |

## Platform Admin surface — `/api/admin/v1`

| Method and path | Permission | Purpose |
|---|---|---|
| `GET /loyalty/overview` | `loyalty.programs.show_all` | Aggregate operational adoption/liability by tenant/status; no user-detail browsing by default |
| `GET /loyalty/reconciliation` | `loyalty.reconcile` | Cross-tenant reconciliation health and unresolved mismatches |
| `GET /loyalty/risk-alerts` | `loyalty.risk_monitor` | Restricted operational risk alerts with explicit filters |

## Vendor surface

No routes, controller, resource, or ACL in MVP. `vendor-api.php` remains empty.

## Internal producer-owned contracts

```php
interface LoyaltyCheckoutInterface
{
    public function preview(RedemptionPreviewData $data): RedemptionPreviewResult;
    public function reserve(RedemptionReservationData $data): RedemptionReservationResult;
    public function release(int $tenantId, string $reservationPublicId, string $idempotencyKey): void;
    public function consume(int $tenantId, int $orderId, string $reservationPublicId, string $idempotencyKey): OrderLoyaltyRedemptionResult;
}

interface LoyaltyEarningInterface
{
    public function awardDeliveredItems(DeliveredOrderData $data): AwardResult;
}

interface LoyaltyRefundInterface
{
    public function applySuccessfulRefund(SuccessfulRefundData $data): RefundLoyaltyResult;
}

interface LoyaltyAllocationInterface
{
    public function forOrder(int $tenantId, int $orderId): array;
}
```

DTOs carry explicit tenant, user/account, cart/order/item, currency, authoritative amounts, source/idempotency keys, and occurred time. They do not accept arbitrary Eloquent models from consumers.

## Consumed events

| Event | Loyalty behavior |
|---|---|
| `OrderDelivered` | Queue delivered-item earning after commit, idempotent per order item/program version |
| `OrderConfirmed` | Consume active order/cart loyalty reservation exactly once |
| `OrderCancelled` / `OrderFailed` | Release active reservation; if later compensations are relevant, route through refund data |
| `RefundSucceeded` (new producer event) | Restore redemption and reverse earning using persisted refund-item allocations |

Future events `ReviewPublished`, `ReviewRemovedForViolation`, and `ReferralQualified` bind to the bonus architecture only when their source/risk contracts are enabled.

## Published events

`PointsEarned`, `PointsReserved`, `PointsRedeemed`, `PointsRestored`, `PointsReversed`, `PointsExpiring`, `PointsExpired`, `LoyaltyTierChanged`, `LoyaltyAccountSuspended`, `LoyaltyReconciliationMismatch`, and `LoyaltyAllocationRecorded`.

Each event carries tenant ID, public/account reference, source event key, occurred time, and safe metadata; dependent queued work dispatches after commit.

## Error semantics

| Condition | Outcome |
|---|---|
| Cross-tenant/cross-user resource | `404` |
| Invalid status transition or stale policy checksum | `409` or project-standard validation conflict, no mutation |
| Insufficient/negative/blocked balance, cap/minimum/increment/currency violation | `422` with field-specific safe reason |
| Duplicate idempotency/source key | Return prior successful result when semantically identical; reject conflicting reuse |
| Rate limit | `429` without revealing fraud thresholds |
| Missing optional integration | Explicit feature-unavailable response/log; never silently calculate fabricated data |
