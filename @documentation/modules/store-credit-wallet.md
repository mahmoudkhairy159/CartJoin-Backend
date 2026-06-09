# Store Credit Wallet Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Wallet` or `Modules\StoreCredit`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:api`
**Route files**: `tenant-api.php`, `api.php`, `admin-api.php`
**Priority**: P2 - refunds, loyalty, retention, and customer balance

## Responsibility

Maintains tenant-scoped customer balances for store credit, refund credit, goodwill adjustments, and loyalty conversion. The wallet is ledger-based; balances are derived from immutable entries.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `WalletAccount` | `wallet_accounts` | `tenant_id`, `user_id`, `currency`, `status` |
| `WalletLedgerEntry` | `wallet_ledger_entries` | `tenant_id`, `wallet_account_id`, `type`, `amount`, `balance_after`, `source_type`, `source_id` |
| `WalletHold` | `wallet_holds` | `tenant_id`, `wallet_account_id`, `amount`, `reference_type`, `reference_id`, `expires_at` |

## Rules

- Wallet balances are scoped to one tenant and cannot transfer across tenants.
- Credits and debits are append-only ledger entries.
- Checkout wallet usage creates a hold that is captured after order confirmation or released on failure.
- Refund-to-wallet entries link to the original order/refund.

## TODOs

- [ ] Add wallet payment method integration at checkout.
- [ ] Add admin adjustment workflow with approval and audit log.
- [ ] Add customer-visible ledger endpoint.
