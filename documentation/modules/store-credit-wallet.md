# Store Credit Wallet Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Wallet`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`
**Route files**: `tenant-api.php`, `user-api.php`, `admin-api.php`
**Priority**: P2 - refunds, loyalty, retention, and User balance

## Responsibility

Maintains tenant-scoped User balances for store credit, refund credit, goodwill adjustments, and loyalty conversion. The wallet is ledger-based; balances are derived from immutable entries.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `WalletAccount` | `wallet_accounts` | `tenant_id`, `user_id`, `currency_id` (FK→currencies), `status` |
| `WalletLedgerEntry` | `wallet_ledger_entries` | `tenant_id`, `wallet_account_id`, `type`, `amount`, `balance_after`, `source_type`, `source_id` |
| `WalletHold` | `wallet_holds` | `tenant_id`, `wallet_account_id`, `amount`, `reference_type`, `reference_id`, `expires_at` |

## Database Tables

### `wallet_accounts`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | FK → users, cascade |
| `currency_id` | bigint unsigned | FK → currencies, restrict |
| `balance` | decimal(12,2) | default `0` |
| `status` | enum(active, frozen, closed) | default `active` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, user_id)`. Indexes: `INDEX(tenant_id, status)`

---

### `wallet_ledger_entries`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `wallet_account_id` | bigint unsigned | FK → wallet_accounts, cascade |
| `type` | enum(credit, debit) | default `credit` |
| `amount` | decimal(12,2) | default `0` |
| `balance_after` | decimal(12,2) | default `0` |
| `source_id` | bigint unsigned | nullable (nullableMorphs) |
| `source_type` | varchar | nullable (nullableMorphs) |
| `description` | varchar | nullable |
| `created_at` | timestamp | useCurrent (append-only) |

Indexes: `INDEX(tenant_id, wallet_account_id)`

---

### `wallet_holds`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `wallet_account_id` | bigint unsigned | FK → wallet_accounts, cascade |
| `amount` | decimal(12,2) | default `0` |
| `reference_id` | bigint unsigned | nullable (nullableMorphs) |
| `reference_type` | varchar | nullable (nullableMorphs) |
| `status` | enum(active, captured, released) | default `active` |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, wallet_account_id)`, `INDEX(tenant_id, expires_at)`

---

## Rules

- Wallet balances are scoped to one tenant and cannot transfer across tenants.
- Credits and debits are append-only ledger entries.
- Checkout wallet usage creates a hold that is captured after order confirmation or released on failure.
- Refund-to-wallet entries link to the original order/refund.

## TODOs

- [ ] Add wallet payment method integration at checkout.
- [ ] Add admin adjustment workflow with approval and audit log.
- [ ] Add User-visible ledger endpoint.
