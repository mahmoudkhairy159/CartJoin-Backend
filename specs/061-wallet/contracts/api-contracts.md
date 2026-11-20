# Contracts: Wallet (Store Credit)

**Feature:** `061-wallet`
**Date:** 2026-08-06

All HTTP responses use the project envelope:

```json
{
  "data": {},
  "success": true,
  "statusCode": 200,
  "message": "..."
}
```

Validation failures use the project Form Request envelope with `statusCode: 422`.
Wrong-tenant, wrong-owner, and inaccessible IDs return `404`. Financial state or
idempotency conflicts return `409`. Missing required integration returns `503`.
All amounts are canonical two-decimal strings.

## 1. Customer HTTP API

### `GET /api/user/v1/wallet/accounts`

Returns authenticated customer's accounts for the resolved tenant.

Query: `currency_id`, `status`, `page`, `per_page`.

Account representation:

```json
{
  "public_id": "uuid",
  "currency": { "id": 1, "code": "EGP" },
  "posted_balance": "100.00",
  "held_balance": "25.00",
  "available_balance": "75.00",
  "status": { "value": 1, "name": "ACTIVE", "label": "Active" },
  "last_activity_at": "2026-08-06T10:00:00Z"
}
```

### `GET /api/user/v1/wallet/accounts/{publicId}`

Returns one own account plus recent entries. No account from another user or
tenant can be distinguished from missing.

### `GET /api/user/v1/wallet/accounts/{publicId}/ledger`

Query: `entry_type`, `date_from`, `date_to`, `page`, `per_page`.

Ledger item contains public ID, semantic type, positive amount, direction,
balance after, masked description/source, effective time, and created time. It
does not expose payload hashes, internal metadata, actor private data, or risk
notes.

### `POST /api/user/v1/cart/wallet/preview`

Request:

```json
{
  "currency_id": 1,
  "requested_amount": "25.00",
  "use_maximum": 0
}
```

`requested_amount` is nullable only when `use_maximum = 1`.

Response:

```json
{
  "eligible": true,
  "requested_amount": "25.00",
  "maximum_wallet_amount": "75.00",
  "wallet_amount": "25.00",
  "external_remainder": "40.00",
  "currency_id": 1,
  "policy_checksum": "sha256",
  "reason_codes": []
}
```

Preview reads the live cart. Supply both `shipping_address` and `shipping_method_id` to include a selected shipping rate. The server prices the items and shipping, then subtracts loyalty and gift-card applications. It returns `quote_revision`, `spend_limit_percent` and `spend_limit_amount` in addition to the fields above. The tenant's `wallet_spend_limit_percent` setting accepts whole percentages from 0 through 100 and defaults to 100. The maximum is the smaller of available funds (including the cart's own replaceable reservation) and the percentage of the eligible remainder, rounded down to the currency cent.

### `PUT /api/user/v1/cart/wallet`

Headers: required `Idempotency-Key`.

Request:

```json
{
  "currency_id": 1,
  "requested_amount": "25.00",
  "use_maximum": 0,
  "policy_checksum": "sha256"
}
```

Returns hold public ID, amount, expiry, posted/held/available balances, and
external remainder. Repeating the same key/payload returns the original hold;
changed payload returns `409` with code `wallet-idempotency-conflict`. The apply command uses the same shipping selection as preview and accepts its `quote_revision`. A changed quote, spending limit or active hold generation requires a fresh preview.

### `DELETE /api/user/v1/cart/wallet`

Headers: required `Idempotency-Key`.

Pass `hold_public_id` from the cart's `wallet_hold_public_id` to target the displayed reservation. A successful remove returns `{"released":true}`. Retrying the same key returns its original result even after checkout or replacement. A new remove targeting another active generation returns 409.

Ordinary checkout accepts the cart's displayed `wallet_hold_public_id`, including explicit null for a cart without a hold. A changed or expired reservation returns 409 before orders or payment are created. Older clients can omit this field.

A new invoice payment attempt verifies each positive wallet leg before initiating a provider charge. When the wallet authorization is unavailable, the customer payment action returns `reason_code=wallet-authorization-unavailable`. A fresh attempt is `closed`. An existing hosted attempt is `reconciling` and the redirect is withheld while previously submitted provider evidence can still settle.

### Paid order settlement recovery

Payment success writes an order settlement request before commit. A tenant job checks pending requests every five minutes. A capture error rolls back inventory and tender changes together, persists the order review reason, and opens a wallet reconciliation case when an account can be identified. Terminal authorization errors stop automatic attempts. Other wallet errors retry after 5, 10, 20 and 40 minutes, up to five total failures.

Staff with `orders.update_status` can submit `POST /api/tenant/v1/orders/{id}/wallet-settlement/retry` with `expected_attempts` and `reason` for a blocked, paid order. A 202 response queues one review attempt and records the staff note. A version conflict returns 409. The order detail exposes `wallet_settlement_attempts`, `wallet_settlement_error`, `wallet_settlement_retry_at` and `wallet_settlement_blocked_at`. An expired authorization with immutable handoff evidence retains funds for review. Retrying cannot extend its validity.

## 2. Tenant HTTP API

Every route uses `auth:tenant-api` and one exact `tenantPermission:*` key.

| Method and path | Permission | Result |
|---|---|---|
| `GET /wallet/accounts` | `wallet.accounts.show` | Tenant-scoped paginated accounts |
| `GET /wallet/accounts/{account}` | `wallet.accounts.show` | Account detail |
| `GET /wallet/accounts/{account}/ledger` | `wallet.ledger.show` | Tenant-scoped ledger |
| `POST /wallet/accounts/{account}/adjustments` | `wallet.adjustments.request` | Pending immutable adjustment |
| `GET /wallet/adjustments` | `wallet.adjustments.approve` | Adjustment work queue |
| `POST /wallet/adjustments/{adjustment}/approve` | `wallet.adjustments.approve` | Approve and post once |
| `POST /wallet/adjustments/{adjustment}/reject` | `wallet.adjustments.reject` | Reject without value |
| `POST /wallet/accounts/{account}/freeze` | `wallet.accounts.freeze` | Freeze account |
| `POST /wallet/accounts/{account}/unfreeze` | `wallet.accounts.unfreeze` | Unfreeze account |
| `POST /wallet/accounts/{account}/close` | `wallet.accounts.close` | Begin/complete controlled closure |
| `GET /wallet/liability` | `wallet.liability.show` | Currency liability summary |
| `GET /wallet/reconciliation-cases` | `wallet.reconciliation.show` | Case list/detail filters |
| `POST /wallet/exports` | `wallet.exports.create` | Queued export record |

### Adjustment request

Headers: required `Idempotency-Key`.

```json
{
  "direction": 1,
  "amount": "50.00",
  "reason_code": "goodwill",
  "note": "Approved service recovery reference SUP-123",
  "evidence_upload_id": null
}
```

The request cannot include balance, held balance, tenant, currency, state,
requester, approver, source, or posting fields.

### Adjustment decision

Approve request:

```json
{ "decision_note": "Reviewed against support case SUP-123" }
```

Reject request:

```json
{ "decision_note": "Evidence does not support requested amount" }
```

The requester cannot decide. Duplicate/concurrent approval returns the original
posted result or a `409` terminal-state conflict without another entry.

### Account status command

```json
{
  "reason_code": "suspected_account_compromise",
  "note": "Reference RISK-456"
}
```

Unfreeze requires a resolution note. Close returns `409` with stable blocker
codes when balance, holds, pending adjustments, or cases remain.

### Liability response

Grouped by currency and as-of timestamp:

```json
{
  "currency_id": 1,
  "posted_liability": "10000.00",
  "held_amount": "600.00",
  "available_liability": "9400.00",
  "active_accounts": 120,
  "frozen_accounts": 3,
  "open_cases": 1,
  "as_of": "2026-08-06T02:45:00Z"
}
```

### Export request

```json
{
  "export_type": "ledger",
  "filters": {
    "currency_id": 1,
    "date_from": "2026-08-01",
    "date_to": "2026-08-31"
  }
}
```

Returns `202` and an export public ID. Download permission and tenant scope are
rechecked; output neutralizes spreadsheet formula injection.

## 3. Platform Admin HTTP API

| Method and path | Permission | Result |
|---|---|---|
| `GET /api/admin/v1/wallet/overview` | `permission:wallet.overview.show` | Aggregate tenant/currency liability and risk counters |
| `GET /api/admin/v1/wallet/reconciliation-cases` | `permission:wallet.reconciliation.show` | Cross-tenant case queue; record access audited |
| `POST /api/admin/v1/wallet/accounts/{account}/freeze` | `permission:wallet.accounts.compliance-freeze` | Compliance freeze with reason |
| `POST /api/admin/v1/wallet/accounts/{account}/unfreeze` | `permission:wallet.accounts.compliance-unfreeze` | Compliance unfreeze with resolution |

Aggregate results are default. Record-level actions require exact account ID,
reason, and audit evidence.

## 4. Internal Contract: WalletCheckoutInterface

Owned and bound by Wallet; consumed by Cart/Order.

```php
interface WalletCheckoutInterface
{
    public function preview(WalletPreviewData $data): WalletPreviewResult;

    public function reserve(WalletReservationData $data): WalletReservationResult;

    public function release(WalletReleaseData $data): WalletReleaseResult;

    public function attachOrder(WalletAttachOrderData $data): OrderWalletPaymentData;

    public function capture(WalletCaptureData $data): WalletCaptureResult;

    public function releaseOrder(WalletOrderReleaseData $data): WalletReleaseResult;
}
```

Required DTO context:

- resolved `tenantId`, authenticated `userId`, `currencyId`;
- cart/order IDs and immutable payable/order version;
- requested amount/use-maximum decision;
- current remainder after Loyalty/GiftCard;
- source-event and idempotency keys;
- order items with item ID, vendor ID, quantity, and line amount for allocation;
- correlation ID.

Contract rules:

- preview never mutates;
- reserve/replace is one active hold per checkout attempt;
- capture is full, exact-once, and returns original on safe replay;
- release is exact-once/no-op for already released/expired;
- a captured hold cannot release;
- contract never accepts tenant from an HTTP body or a client-calculated balance.

## 5. Internal Contract: WalletRefundInterface

Owned and bound by Wallet; consumed by a queued after-commit Refund listener.

```php
interface WalletRefundInterface
{
    public function applySuccessfulRefund(SuccessfulWalletRefundData $data): WalletRefundResult;
}
```

`SuccessfulWalletRefundData` contains:

- tenant, user, order, refund, currency IDs;
- persisted refund destination;
- successful total;
- refund items: refund-item ID, order-item ID, quantity, net/tax amount;
- deterministic `refund:{refundId}` base source key;
- correlation ID.

The result separates:

```text
restored_wallet_tender_amount
new_refund_destination_credit_amount
ledger_entry_public_ids[]
recovery_case_public_ids[]
```

Distinct source-event keys:

```text
refund:{refund_id}:wallet-restoration:{allocation_id}
refund:{refund_id}:wallet-destination-credit:{payment_or_refund_leg_id}
```

## 6. Internal Ledger Contract

```php
interface WalletLedgerServiceInterface
{
    public function credit(CreditWalletData $data): WalletLedgerEntry;

    public function debit(DebitWalletData $data): WalletLedgerEntry;

    public function reverse(ReverseWalletEntryData $data): WalletLedgerEntry;
}
```

The service is the sole posted-balance writer. Each DTO includes explicit trusted
tenant/account/currency, positive amount, semantic type, idempotency/source keys,
payload hash inputs, actor/system identity, reason, source, effective time, and
correlation ID.

## 7. Internal Adjustment Contract

```php
interface WalletAdjustmentServiceInterface
{
    public function request(CreateWalletAdjustmentData $data): WalletAdjustmentRequest;

    public function approve(DecideWalletAdjustmentData $data): WalletAdjustmentRequest;

    public function reject(DecideWalletAdjustmentData $data): WalletAdjustmentRequest;
}
```

Approval and posting occur under one outer transaction. Requester and decider
identity are trusted context, not DTO fields derived from request data.

## 8. Error Codes

| Code | HTTP | Meaning |
|---|---:|---|
| `wallet-not-found` | 404 | Missing/inaccessible account/resource |
| `wallet-currency-mismatch` | 422 | Account/cart/order/refund currency differs |
| `wallet-invalid-amount` | 422 | Format, precision, positivity, or range invalid |
| `wallet-insufficient-available-balance` | 409 | Amount exceeds posted minus active holds |
| `wallet-idempotency-conflict` | 409 | Same key with different payload |
| `wallet-state-conflict` | 409 | Operation not allowed in account state |
| `wallet-hold-terminal` | 409 | Capture/release conflicts with terminal state |
| `wallet-hold-expired` | 409 | Capture attempted after expiry |
| `wallet-self-approval-forbidden` | 403 | Requester attempted own decision |
| `wallet-adjustment-terminal` | 409 | Adjustment already decided/posted |
| `wallet-close-blocked` | 409 | Balance/hold/adjustment/case prevents closure |
| `wallet-integration-unavailable` | 503 | Required Wallet integration unavailable |
| `wallet-recovery-required` | 409/202 | Cross-module effect recorded for recovery |

User-facing messages use `wallet::app` translation keys in English and Arabic.

## 9. Events

Wallet publishes after commit:

- `WalletCredited`, `WalletDebited`;
- `WalletHoldCreated`, `WalletHoldCaptured`, `WalletHoldReleased`,
  `WalletHoldExpired`;
- `OrderWalletAllocationRecorded`, `WalletRefundApplied`;
- `WalletAdjustmentPosted`;
- `WalletAccountFrozen`, `WalletAccountUnfrozen`, `WalletAccountClosed`;
- `WalletReconciliationMismatchDetected`.

Event payloads use IDs and stable facts, not serialized sensitive notes. Queued
listeners are idempotent and set `afterCommit = true`.
