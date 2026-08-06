# Wallet Module (Store Credit)

Phase 10 store-credit instrument. Tenant/currency-scoped, immutable ledger,
atomic checkout holds, wallet-only and mixed-tender Order integration,
successful Refund credit/restoration, maker-checker adjustments, lifecycle
controls, reconciliation, liability reporting, audit, and queued exports.

See `specs/061-wallet/` for the full specification, plan, data model, API
contracts, and task graph.

## Migration Safety (read before running)

Wallet ships **corrective migrations** (Phase 2, T012–T022). The original
scaffold migrations under `Modules/Wallet/Database/migrations/2026_06_20_*`
are **not edited** — corrections are applied by new reversible module-scoped
migrations.

### Preflight

Each corrective migration validates preconditions before mutating data:

- `normalize_wallet_accounts` aborts if duplicate `(tenant_id, user_id,
  currency_id)` rows exist or any balance is negative/over-precision.
- `normalize_wallet_ledger_entries` aborts if the historical balance chain
  cannot be reproduced deterministically (ordered by id per account).
- `normalize_wallet_holds` initializes `held_balance` from active holds and
  maps legacy string statuses to positive integers.

If a preflight fails, the migration throws an actionable error and leaves
financial meaning intact — **do not** force it through. Resolve the offending
rows first.

### Rollback limits

`down()` restores legacy schema only where the mapping is lossless. If a new
state/type cannot map back to the legacy string enum, `down()` fails
explicitly rather than silently coercing financial meaning. New workflow
tables (adjustments, order payments, allocations, reconciliation, audit,
exports) drop cleanly in reverse dependency order.

### Human approval points

- Run corrective migrations only against a backed-up database.
- Verify the seeded reconciliation run after the schema settles.
- Cross-module migrations (Refund `destination`, Order tender totals) must be
  reviewed alongside Refund/Order/Payment consumers.

```bash
php artisan module:migrate-fresh-ordered    # human-approved full rebuild
php artisan migrate                          # incremental
```

## Conventions

- `Controller → ServiceInterface → Service → Repository → Model`
- Money: `DECIMAL(10,2)` strings + bcmath (scale 2). No floats.
- Enums: positive `tinyInteger`, first value `1`, `0` never a value.
- Tenant isolation: `tenant_id` from resolved context only; wrong tenant → 404.
- Ledger entries are append-only (model lifecycle blocks update/delete).
- `vendor-api.php` stays intentionally empty (no vendor Wallet surface).
