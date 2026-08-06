# Data Model: Wallet (Store Credit)

**Feature:** `061-wallet`
**Date:** 2026-08-06
**Money:** canonical strings, `DECIMAL(10,2)`, bcmath scale 2

## Global Rules

- Every table is tenant-scoped by `tenant_id`.
- `tenant_id` is resolved context, never a request-owned attribute.
- Currency-bearing children repeat `currency_id` and must match their account/
  order/refund context.
- Persisted enums are positive `tinyInteger` values beginning at `1`.
- Persisted Booleans are `tinyInteger` restricted to `0/1`.
- Public API identity uses a non-sequential UUID `public_id`.
- Every Wallet-owned `tenant_id` foreign key cascades on tenant hard deletion as
  required by the constitution. User/account/order/refund/source relationships
  use restrict/null semantics so they cannot independently erase financial
  authority; tenant offboarding exports/retains evidence before hard deletion.
- All financial amounts are positive. Entry semantics determine direction.
- `created_at` is immutable for financial rows; ordinary update/delete is blocked
  where the entity is append-only.

## Enum Catalog

| Enum | Values |
|---|---|
| `WalletAccountStatus` | `1 ACTIVE`, `2 FROZEN`, `3 CLOSING`, `4 CLOSED` |
| `WalletLedgerEntryType` | `1 REFUND_CREDIT`, `2 REFUND_RESTORATION_CREDIT`, `3 GOODWILL_CREDIT`, `4 MANUAL_CREDIT`, `5 MANUAL_DEBIT`, `6 CHECKOUT_DEBIT`, `7 REVERSAL_CREDIT`, `8 REVERSAL_DEBIT`, `9 CORRECTION_CREDIT`, `10 CORRECTION_DEBIT`, `11 MIGRATION_CREDIT`, `12 MIGRATION_DEBIT`, `13 RECOVERY_OFFSET_DEBIT` |
| `WalletHoldStatus` | `1 ACTIVE`, `2 CAPTURED`, `3 RELEASED`, `4 EXPIRED` |
| `WalletAdjustmentDirection` | `1 CREDIT`, `2 DEBIT` |
| `WalletAdjustmentStatus` | `1 PENDING`, `2 APPROVED`, `3 POSTED`, `4 REJECTED`, `5 EXPIRED`, `6 FAILED` |
| `OrderWalletPaymentStatus` | `1 RESERVED`, `2 CAPTURED`, `3 RELEASED`, `4 RECOVERY_REQUIRED` |
| `WalletReconciliationCaseType` | `1 BALANCE_DRIFT`, `2 HELD_BALANCE_DRIFT`, `3 STALE_HOLD`, `4 CAPTURE_MISMATCH`, `5 ORDER_ALLOCATION_MISMATCH`, `6 REFUND_RESTORATION_MISMATCH`, `7 TENANT_CURRENCY_MISMATCH`, `8 IDEMPOTENCY_CONFLICT`, `9 NEGATIVE_RECOVERY`, `10 INTEGRATION_FAILURE` |
| `WalletReconciliationSeverity` | `1 LOW`, `2 MEDIUM`, `3 HIGH`, `4 CRITICAL` |
| `WalletReconciliationStatus` | `1 OPEN`, `2 INVESTIGATING`, `3 RESOLVED`, `4 DISMISSED` |
| `WalletExportStatus` | `1 QUEUED`, `2 PROCESSING`, `3 COMPLETED`, `4 FAILED`, `5 EXPIRED` |
| `WalletAuditOutcome` | `1 SUCCEEDED`, `2 DENIED`, `3 FAILED` |

Every enum implements `getValues()`, `getNames()`, `toArray()`,
`isValidValue()`, `isValidName()`, and `label()`.

## 1. WalletAccount (`wallet_accounts`)

| Field | Type | Rules |
|---|---|---|
| `id` | bigint | primary key |
| `public_id` | uuid/string | unique, immutable |
| `tenant_id` | FK | tenant, cascade delete (constitution mandate) |
| `user_id` | FK | user, restrict/anonymize on offboarding |
| `currency_id` | FK | currency, restrict delete |
| `balance` | decimal(10,2) | posted projection, default `0.00`, non-negative |
| `held_balance` | decimal(10,2) | active-hold projection, default `0.00`, non-negative, `<= balance` |
| `status` | tinyInteger | `WalletAccountStatus`, default ACTIVE |
| `status_reason_code` | string(64) nullable | controlled reason code |
| `status_note` | text nullable | protected operator note |
| `status_changed_by_type/id` | nullable morph | trusted actor only |
| `frozen_at` | timestamp nullable | lifecycle evidence |
| `closing_at` | timestamp nullable | lifecycle evidence |
| `closed_at` | timestamp nullable | lifecycle evidence |
| `last_activity_at` | timestamp nullable | reporting |
| `lock_version` | unsigned integer | default `0`; diagnostic/optimistic version |
| timestamps | timestamps | standard account lifecycle |

Constraints/indexes:

- unique `(tenant_id, user_id, currency_id)`;
- unique `public_id`;
- index `(tenant_id, status)`;
- index `(tenant_id, currency_id, status)`;
- check `balance >= 0`, `held_balance >= 0`, `held_balance <= balance` where
  supported; service invariants remain mandatory on SQLite/MySQL.

Derived value: `available_balance = balance - held_balance` (not persisted).

## 2. WalletLedgerEntry (`wallet_ledger_entries`)

| Field | Type | Rules |
|---|---|---|
| `id` | bigint | primary key |
| `public_id` | uuid/string | unique, immutable |
| `tenant_id` | FK | tenant, cascade delete |
| `wallet_account_id` | FK | restrict delete |
| `currency_id` | FK | must equal account currency |
| `entry_type` | tinyInteger | semantic enum |
| `amount` | decimal(10,2) | positive |
| `balance_before` | decimal(10,2) | non-negative |
| `balance_after` | decimal(10,2) | non-negative |
| `idempotency_key` | string(191) | required, immutable |
| `source_event_key` | string(191) | required, immutable; distinguishes effect kind |
| `payload_hash` | char(64) | SHA-256 canonical command hash |
| `source_type/id` | nullable morph | retained even if source disappears; no cascade |
| `source_line_key` | string(191) nullable | refund/order allocation identity |
| `reversal_of_entry_id` | nullable self FK | restrict delete; one compensation may reference original |
| `actor_type/id` | nullable morph | null means system actor |
| `reason_code` | string(64) nullable | controlled reason |
| `description` | string(500) nullable | non-sensitive display text |
| `metadata` | JSON nullable | non-sensitive structured evidence |
| `correlation_id` | string(191) nullable | request/job/event correlation |
| `effective_at` | timestamp | business effective time |
| `created_at` | timestamp | immutable creation time |

Constraints/indexes:

- unique `(tenant_id, idempotency_key)`;
- unique `(tenant_id, source_event_key)`;
- index `(tenant_id, wallet_account_id, created_at)`;
- index `(tenant_id, entry_type, created_at)`;
- index `(tenant_id, source_type, source_id)`;
- check `amount > 0` and balances non-negative.

No `updated_at`; update/delete throws a domain exception from model lifecycle
guards except migration-only query-builder operations.

Balance equation:

```text
credit type: balance_after = balance_before + amount
debit type:  balance_after = balance_before - amount
```

## 3. WalletHold (`wallet_holds`)

| Field | Type | Rules |
|---|---|---|
| `id`, `public_id` | bigint + UUID | internal/public identity |
| `tenant_id` | FK | tenant, cascade delete |
| `wallet_account_id` | FK | restrict delete |
| `currency_id` | FK | account/order currency |
| `amount` | decimal(10,2) | positive |
| `status` | tinyInteger | active/captured/released/expired |
| `idempotency_key` | string(191) | unique per tenant |
| `source_event_key` | string(191) | unique per tenant |
| `payload_hash` | char(64) | conflict detection |
| `cart_id` | nullable bigint | cart reference, no cascade |
| `order_id` | nullable bigint | order reference, no cascade |
| `payment_attempt_key` | string(191) nullable | external attempt correlation |
| `captured_ledger_entry_id` | nullable FK | unique, restrict delete |
| `expires_at` | timestamp | required for active hold |
| `captured_at` | timestamp nullable | terminal evidence |
| `released_at` | timestamp nullable | terminal evidence |
| `expired_at` | timestamp nullable | terminal evidence |
| `release_reason` | string(191) nullable | controlled reason |
| `metadata` | JSON nullable | non-sensitive context |
| `correlation_id` | string(191) nullable | operation correlation |
| timestamps | timestamps | state lifecycle |

Constraints/indexes:

- unique `(tenant_id, idempotency_key)`;
- unique `(tenant_id, source_event_key)`;
- unique `captured_ledger_entry_id` where non-null;
- index `(tenant_id, wallet_account_id, status)`;
- index `(tenant_id, status, expires_at)`;
- index `(tenant_id, cart_id, status)` and `(tenant_id, order_id, status)`;
- check `amount > 0`.

## 4. WalletAdjustmentRequest (`wallet_adjustment_requests`)

| Field | Type | Rules |
|---|---|---|
| `id`, `public_id` | bigint + UUID | identity |
| `tenant_id` | FK | tenant, cascade delete |
| `wallet_account_id`, `currency_id` | FK | matching account |
| `direction` | tinyInteger | credit/debit |
| `amount` | decimal(10,2) | positive |
| `status` | tinyInteger | adjustment state |
| `reason_code` | string(64) | required |
| `note` | text | required, protected |
| `evidence_path` | string nullable | tenant-scoped protected storage |
| `idempotency_key` | string(191) | request identity |
| `payload_hash` | char(64) | immutable command hash |
| `requested_by_type/id` | morph | required tenant actor |
| `decided_by_type/id` | nullable morph | cannot equal requester |
| `decision_note` | text nullable | required on reject; protected |
| `ledger_entry_id` | nullable unique FK | posted effect |
| `requested_at`, `decided_at`, `posted_at`, `expires_at`, `failed_at` | timestamps nullable | lifecycle |
| `failure_code` | string(64) nullable | stable failure category |
| timestamps | timestamps | row lifecycle; command fields immutable after creation |

Constraints/indexes:

- unique `(tenant_id, idempotency_key)`;
- index `(tenant_id, status, created_at)`;
- index `(tenant_id, wallet_account_id, status)`.

## 5. OrderWalletPayment (`order_wallet_payments`)

| Field | Type | Rules |
|---|---|---|
| `id`, `public_id` | bigint + UUID | identity |
| `tenant_id`, `user_id`, `currency_id` | FK | tenant cascades; user/currency are retention-safe order/account context |
| `order_id` | bigint | required order reference, restrict delete |
| `wallet_account_id` | FK | restrict delete |
| `wallet_hold_id` | FK | unique, restrict delete |
| `capture_ledger_entry_id` | nullable unique FK | capture effect |
| `status` | tinyInteger | reserved/captured/released/recovery |
| `eligible_remainder` | decimal(10,2) | payable remainder after prior GiftCard tender and before Wallet |
| `wallet_amount` | decimal(10,2) | authorized amount |
| `external_amount` | decimal(10,2) | positive remainder or `0.00` |
| `captured_amount` | decimal(10,2) | default `0.00` |
| `restored_amount` | decimal(10,2) | default `0.00`, `<= captured_amount` |
| `idempotency_key`, `source_event_key`, `payload_hash` | strings | tenant-scoped exact-once identity |
| `captured_at`, `released_at`, `recovery_required_at` | timestamps nullable | lifecycle |
| `metadata`, `correlation_id` | JSON/string nullable | non-sensitive evidence |
| timestamps | timestamps | lifecycle |

Constraints/indexes:

- unique `(tenant_id, order_id)` for MVP one Wallet account/leg per order;
- unique `(tenant_id, idempotency_key)` and `(tenant_id, source_event_key)`;
- unique `wallet_hold_id`, `capture_ledger_entry_id`;
- checks: all amounts non-negative;
  `wallet_amount + external_amount = eligible_remainder` at Wallet application boundary;
  `captured_amount <= wallet_amount`; `restored_amount <= captured_amount`.

## 6. OrderWalletPaymentAllocation (`order_wallet_payment_allocations`)

| Field | Type | Rules |
|---|---|---|
| `id` | bigint | primary key |
| `tenant_id` | FK | tenant, cascade delete |
| `order_wallet_payment_id` | FK | restrict delete |
| `order_item_id` | bigint | immutable item reference |
| `vendor_id` | nullable bigint | vendor snapshot/reference |
| `allocated_amount` | decimal(10,2) | positive Wallet funding share |
| `restored_amount` | decimal(10,2) | default `0.00`, not above allocation |
| `allocation_rank` | unsigned integer | deterministic order/remainder target |
| timestamps | timestamps | lifecycle |

Constraints/indexes:

- unique `(order_wallet_payment_id, order_item_id)`;
- index `(tenant_id, vendor_id)` and `(tenant_id, order_item_id)`;
- checks `allocated_amount > 0`, `restored_amount >= 0`,
  `restored_amount <= allocated_amount`.

## 7. WalletReconciliationCase (`wallet_reconciliation_cases`)

| Field | Type | Rules |
|---|---|---|
| `id`, `public_id` | bigint + UUID | identity |
| `tenant_id` | FK | tenant, cascade delete |
| `wallet_account_id` | nullable FK | restrict delete |
| `case_type`, `severity`, `status` | tinyInteger | case enums |
| `deduplication_key` | string(191) | stable mismatch identity |
| `expected_amount`, `actual_amount`, `difference_amount` | decimals nullable | evidence |
| `evidence` | JSON | identifiers and non-sensitive facts |
| `assigned_to_type/id` | nullable morph | operator |
| `resolution_note` | text nullable | required to resolve/dismiss |
| `compensating_ledger_entry_id` | nullable FK | approved compensation only |
| `detected_at`, `last_detected_at`, `resolved_at` | timestamps | lifecycle |
| timestamps | timestamps | case lifecycle |

Unique `(tenant_id, deduplication_key)` prevents case spam while the same
mismatch persists.

## 8. WalletAuditEvent (`wallet_audit_events`)

Append-only durable evidence:

- `id`, `tenant_id`, `wallet_account_id` nullable;
- actor morph nullable for system;
- `action`, `outcome`, `target_type`, `target_public_id`;
- amount/currency nullable;
- source/correlation/idempotency identifiers;
- before/after status and non-sensitive JSON evidence;
- authorization reason/failure code;
- `created_at`; no update/delete workflow.

Indexes: `(tenant_id, action, created_at)`, `(tenant_id, wallet_account_id,
created_at)`, `(tenant_id, correlation_id)`.

## 9. WalletExport (`wallet_exports`)

- `id`, `public_id`, `tenant_id`;
- requester morph;
- export type, filter snapshot, status enum;
- protected storage disk/path, checksum, row count, failure code;
- requested/started/completed/expires timestamps;
- timestamps.

The file path is tenant-specific. Authorization is rechecked on download.

## 10. Refund Integration Amendment

Add a new reversible migration under `Modules/Refund/Database/migrations/`:

- `destination tinyInteger` on `refunds`, positive enum values
  `1 ORIGINAL_PAYMENT`, `2 WALLET`;
- default/backfill existing rows to `ORIGINAL_PAYMENT`;
- index `(tenant_id, destination, status)`.

Refund remains the authority for status and amount. A Wallet destination becomes
successful through Refund's internal-destination path and dispatches the same
`RefundSucceeded` event. Wallet processes destination credit/restoration after
commit idempotently.

## 11. Order Integration Amendment

Order must retain the pre-tender payable total separately from the external
Payment remainder. If the current schema cannot distinguish them, add reversible
Order-owned columns:

- `payable_total DECIMAL(10,2)` — immutable server-calculated total after
  discounts/tax/shipping and Loyalty adjustment, before GiftCard/Wallet tender;
- `gift_card_total DECIMAL(10,2)` default `0.00`;
- `wallet_total DECIMAL(10,2)` default `0.00`;
- `external_payment_due DECIMAL(10,2)` default `0.00`.

Invariant:

```text
gift_card_total + wallet_total + external_payment_due = payable_total
```

Existing `grand_total` consumers must be audited and assigned one unambiguous
meaning. The implementation must not silently overwrite the immutable payable
total with the gateway remainder.

## 12. State Transitions

### Account

- ACTIVE → FROZEN: reason + authorized actor.
- FROZEN → ACTIVE: resolution note + authorized actor.
- ACTIVE/FROZEN → CLOSING: blocks new activity.
- CLOSING → CLOSED: only with zero posted/held balance and no blockers.
- No CLOSED → ACTIVE in MVP; required value opens recovery case.

### Hold

- ACTIVE → CAPTURED: full amount, one ledger debit.
- ACTIVE → RELEASED: explicit failure/removal/cancellation, no ledger.
- ACTIVE → EXPIRED: sweeper/transactional stale cleanup, no ledger.
- Terminal transitions are idempotent and mutually exclusive.

### Adjustment

- PENDING → APPROVED: different authorized actor; no value yet.
- APPROVED → POSTED: atomic ledger effect.
- PENDING → REJECTED/EXPIRED: no value.
- APPROVED → FAILED: no value; reason retained; requires new controlled retry
  command using the same immutable payload/result semantics.

### Order Wallet Payment

- RESERVED → CAPTURED after paid-order confirmation boundary.
- RESERVED → RELEASED on pre-confirmation failure/cancellation.
- RESERVED/CAPTURED → RECOVERY_REQUIRED only when cross-module orchestration
  cannot complete consistently; reconciliation owns resolution evidence.

## 13. Migration Order and Backfill

1. Add replacement nullable columns/index support.
2. Preflight duplicates and numeric range; abort with actionable error if unsafe.
3. Map legacy enum strings to integer values.
4. Backfill currency from account and `balance_before` from ordered ledger chain.
5. Backfill held projection from active holds.
6. Add stable IDs and deterministic migration keys for legacy rows.
7. Validate invariants and duplicate keys.
8. Make required columns non-null; add unique/check/index constraints.
9. Enforce cascading tenant foreign keys and retention-safe non-tenant foreign
   keys.
10. Drop/rename superseded legacy columns only after validation.
11. Create new workflow tables in dependency order.

The reverse migration restores legacy schema only when representable; if new
states/types cannot map losslessly, `down()` must fail explicitly before data
loss rather than silently coerce financial meaning.
