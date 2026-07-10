# Data Model: Wallet Module Implementation

No new migrations. Existing schema is sufficient.

## Entities (existing schema, enum casts added)

### WalletAccount (`wallet_accounts` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `WalletAccountStatus` backed enum cast** | active/frozen/closed |
| `balance` | decimal(12,2) | Cached denormalization; ledger is source of truth (per doc) |

### WalletLedgerEntry (`wallet_ledger_entries` table)

| Field | Type | Notes |
|---|---|---|
| `type` | enum → **new `WalletLedgerEntryType` backed enum cast** | credit/debit |
| `source` (`nullableMorphs`) | — | Links to the triggering refund/manual-adjustment/etc. |

Append-only by convention (`created_at` uses `useCurrent()`).

### WalletHold (`wallet_holds` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `WalletHoldStatus` backed enum cast** | active/captured/released |
| `reference` (`nullableMorphs`) | — | Links to the cart/order the hold is for |
| `expires_at` | nullable timestamp | Consumed by the TTL sweeper job |

## New Backed Enums

- **`WalletAccountStatus`**, **`WalletLedgerEntryType`**, **`WalletHoldStatus`** — all with the standard helper set.

## New Contracts (no schema)

- **`WalletServiceInterface`**:
  - `hold(int $walletAccountId, string $amount, $reference): WalletHold` — atomic, available-balance-aware (REQ-061-001).
  - `capture(int $holdId): WalletLedgerEntry` — converts an active hold to a debit entry (Order-consumed, lazy).
  - `release(int $holdId): void` — no ledger effect.
  - `credit(int $userId, int $tenantId, string $amount, $source): WalletLedgerEntry` — Refund-consumed, lazy (REQ-061-004).
  - `adjust(int $walletAccountId, string $type, string $amount, string $reason, $actor): WalletLedgerEntry` — gated behind the elevated `wallet.adjust` permission (assigned only to specific senior admins), requires `reason`, writes the ledger entry immediately and attributes the actor (REQ-061-005). "Approval-gated" per the doc is satisfied via RBAC scoping to a distinct permission, not a separate persisted pending/approval workflow — no new table needed.
  - `freeze(int $walletAccountId): WalletAccount` / `close(int $walletAccountId): WalletAccount`.
  - `reconcile(int $walletAccountId): bool` — flags drift, never auto-corrects (REQ-061-006).

## State / Lifecycle

`WalletAccount.status`: `active` → `frozen` (rejects new debits/holds,
still accepts credits) → `active` (unfreeze) or `closed` (terminal).

`WalletHold.status`: `active` → `captured` (permanent debit) or `released`
(no effect) — both terminal. A hold past `expires_at` still `active` is
swept to `released` by the scheduled job.

`WalletLedgerEntry` — append-only, never updated once written.
