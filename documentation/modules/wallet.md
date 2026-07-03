# Wallet Module (Store Credit)

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — P2. Canonical folder: `Modules/Wallet` (the former `StoreCreditWallet` scaffold was merged in, 2026-07; models `WalletAccount`, `WalletLedgerEntry`, `WalletHold` + 3 migrations now live under `Modules\Wallet`).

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

## Key Workflows

1. **Refund to wallet** — `Refund` (when the user chooses store credit
   instead of original-payment-method reversal) calls
   `WalletService::credit($userId, $amount, source: $refund)`, writing a
   `WalletLedgerEntry` and bumping `wallet_accounts.balance`.
2. **Checkout hold** — at checkout, if the user applies wallet balance,
   `WalletService::hold()` creates a `WalletHold` for the requested amount
   (balance is provisionally reduced); on order confirmation the hold is
   captured (converted to a debit ledger entry), on payment failure/cart
   abandonment it is released back.
3. **Admin adjustment** — tenant admin issues a manual credit/debit
   (goodwill, correction) through an approval-gated endpoint; every
   adjustment writes a ledger entry with `source_type = manual_adjustment`
   and an `AuditLog` record.
4. **Balance read** — `balance` on `wallet_accounts` is a cached
   denormalization; the ledger is the source of truth and a reconciliation
   job periodically verifies `balance == SUM(ledger entries)`.

## API Endpoints (planned)

```
GET  /api/user/v1/wallet                          balance + recent ledger entries
GET  /api/user/v1/wallet/ledger                    paginated full history
POST /api/tenant/v1/wallet/{userId}/adjust         tenantPermission:wallet.adjust  { type, amount, reason }
```

## Rules

- Wallet balances are scoped to one tenant and cannot transfer across tenants.
- Credits and debits are append-only ledger entries.
- Checkout wallet usage creates a hold that is captured after order confirmation or released on failure.
- Refund-to-wallet entries link to the original order/refund.
- A wallet cannot go negative — a debit that would exceed `balance` is rejected at the service layer, not just at the DB constraint.
- Frozen/closed wallets accept no new debits; existing holds still resolve normally.

## Dependencies

`User`, `Order`, `Refund`, `Currency`, `AuditLog`, `Tenant`.

## TODOs

- [ ] Add wallet payment method integration at checkout.
- [ ] Add admin adjustment workflow with approval and audit log.
- [ ] Add User-visible ledger endpoint.
- [ ] Add scheduled reconciliation job comparing `balance` to ledger sum.

---

## Wallet — Business Feature Brief

### Problem & outcome

Refund-to-credit, goodwill, and loyalty conversion need a trustworthy per-tenant balance. Outcome: ledger-derived wallet per `(tenant, user)` with holds at checkout, admin adjustments under approval, and nightly reconciliation — the models/migrations already scaffolded in `Modules/Wallet`.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| User | `auth:user-api` | View balance + ledger, pay with wallet at checkout | Own `(tenant, user)` account |
| Tenant Admin | `auth:tenant-api` | Credit/debit adjustments (approval-gated), freeze/close | Own tenant |
| Platform Admin | `auth:admin-api` | Reconciliation oversight | All tenants |
| Vendor Admin | — | None (tenant instrument; settlement covers vendor share) | — |

**MVP stories:** checkout hold → capture on confirmation / release on failure — acceptance: hold + available-balance math atomic; ledger append-only with `balance_after`; frozen wallets accept credits, reject debits; reconciliation job verifies `balance == SUM(ledger)`.

**Marketplace scenarios:** wallet-paid amounts are tenant liability spent across vendor lines — settlement owes vendors identically to gateway-paid orders.

**KPIs / risks / open decisions:** wallet liability, hold-expiry rate, adjustment volume by reason. Risks: negative balance via concurrent debits (guard at service + DB), hold leakage on crashed checkouts (TTL sweeper). Open: wallet + gateway split payment in MVP (recommended: yes, wallet first then charge remainder)? transfer between users (recommended: never)?
