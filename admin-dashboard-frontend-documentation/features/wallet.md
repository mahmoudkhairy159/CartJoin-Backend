# Wallet — Finance (platform compliance view)

The platform-admin wallet surface is **not a ledger browser** — it is a compliance dashboard:
one flat liability aggregate, a paginated reconciliation-case queue (with case detail), and the
freeze/unfreeze compliance actions. Accounts, transactions, and holds are *not* listable here.
Verified against source 2026-09-04.

## Backend contract (verified against source)

`Modules/Wallet/routes/admin-api.php` — five routes under `/api/admin/v1/wallet`; permissions at
**route level** (the controller applies only `auth:admin-api`):

| Verb | Path | Permission | Purpose |
|---|---|---|---|
| GET  | `/wallet/overview`                      | `wallet.overview.show`            | Flat platform liability aggregate |
| GET  | `/wallet/reconciliation-cases`          | `wallet.reconciliation.show`      | Case queue (paginated) |
| GET  | `/wallet/reconciliation-cases/{case}`   | `wallet.reconciliation.show`      | Single case — `{case}` is a **UUID `whereUuid`**, not an int |
| POST | `/wallet/accounts/{account}/freeze`     | `wallet.accounts.compliance-freeze`   | Freeze an account (ACTIVE only) |
| POST | `/wallet/accounts/{account}/unfreeze`   | `wallet.accounts.compliance-unfreeze` | Unfreeze (FROZEN only) |

ACL (`config/acl.php`, group `wallet-platform`): exactly those four keys. No export, no
transaction/account lists on this guard — those are tenant-surface.

## Response shapes — raw arrays, no Resources

The module ships **no admin Resources**. Every payload is a raw array or DB-row dump — type
defensively (unknown keys tolerated), as in `loyalty.md` Constraint 8.

- **`GET /wallet/overview`** — flat, non-paginated:
  `{ total_posted_liability, total_held, total_available, total_accounts, frozen_accounts,
  closed_accounts, open_cases, as_of }`. The three liability figures are **bcmath money
  strings** (2dp) — string end-to-end, never `parseFloat`; the counters are ints; `as_of` is
  ISO8601. Query params (snake_case, hand-rolled): `tenant_id`, `currency_id`.
- **`GET /wallet/reconciliation-cases`** — paginated but **incomplete**: 
  `{ items: [raw rows], pagination: { current_page, last_page, total } }` — no `per_page`, no
  `from`/`to` (same shape as `loyalty.md`'s risk alerts; the shared normalizer handles `items`,
  but `Pagination` must tolerate the missing fields). Hand-rolled params: `status` (int),
  `severity` (int), `per_page` (clamped 1–100, default 15), `page`. **`case_type` is accepted by
  the controller and silently dropped** — do not render a case-type filter. There is **no
  `tenant_id` filter** on cases.
- **Case rows** carry integer `status`/`severity`/`case_type` with **no `*_label`** — map
  client-side from the generated enums: `WalletReconciliationStatus` 1 open, 2 investigating,
  3 resolved, 4 dismissed; `WalletReconciliationSeverity` 1 low, 2 medium, 3 high, 4 critical;
  `WalletReconciliationCaseType` 1 balance_drift … 10 integration_failure (ten values).
- **`GET .../cases/{case}`** — `{ case: { …raw row } }`; unknown id → `WalletNotFoundException`
  → **404** with the standard envelope.
- **freeze/unfreeze response** — `{ account: { public_id, status: {value, name, label},
  frozen_at, closing_at, closed_at } }`.

## Freeze / unfreeze — the write path

Body (`WalletAccountStatusRequest`, shared by both): **`tenant_id` (required int), 
`reason_code` (required, max 64), `note` (nullable, max 2000)**.

- The account is resolved by `public_id` **within the body-supplied `tenant_id`**
  (`WalletAccountRepository.php:21-29`) — the URL id alone is not enough; the form must collect
  the tenant (which the operator already knows from the case row) and send the pair. Wrong pair →
  **404**, never 403.
- Guards: freeze only from `active`, unfreeze only from `frozen`, else `WalletStateConflictException`
  → **409** `wallet-state-conflict`. Both actions are audited and emit
  `WalletAccountFrozen`/`WalletAccountUnfrozen` after commit.
- Domain exceptions render `{data:null, success:false, statusCode, message, errors:[errorCode]}`
  — 404 / 409 / base 400. Add both to the error policy like `settlements.md`.

## Constraints

1. **`tenant_id` is a legitimate request-body field here** (plan §5.1) — freeze/unfreeze require
   it even though the admin never sends `X-Tenant-ID`.
2. Raw rows mean raw column names — snake_case keys, no labels, morphs as FQCN strings. Reuse the
   `auditEntityType()` FQCN-basename treatment from `orders.md` for any actor-ish columns.
3. The overview is a flat aggregate: no `data-table` pager, no filter-bar beyond the two
   snake_case params; "KPI cards" layout shared with `commissions.md` `/reports` and
   `loyalty.md`.
4. Case ids are UUIDs (`whereUuid`) — never assume ints in links.
5. Money strings for the three liability figures; ints for every count.
6. `documentation/modules/wallet.md:238-245` agrees on routes and keys but omits the
   `reconciliation-cases/{case}` show route; the code above is authoritative.

## Feature shape

```
src/app/features/wallet/
  wallet.permissions.ts            # the four wallet.* keys — gate each screen independently
  wallet.routes.ts                 # overview, cases, cases/:id — plus dialog-driven freeze/unfreeze
  models/wallet.models.ts          # defensive types for raw rows
  services/wallet-api.service.ts
  pages/wallet-overview/…          # KPI cards
  pages/wallet-cases/…             # queue + drawer detail (case show exists, so a route is fine too)
  components/account-freeze-dialog/  # tenant_id + reason_code + note form; 409-aware
```

Freeze/unfreeze are opened **from a case row** (or an account id the operator already has) — there
is no account-search endpoint on this surface to browse for accounts.
