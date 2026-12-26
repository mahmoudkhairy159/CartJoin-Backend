# Wallet Module (Store Credit)

Phase 10 store-credit instrument. Tenant/currency-scoped, immutable ledger,
atomic checkout holds, wallet-only and mixed-tender Order integration,
successful Refund credit/restoration, maker-checker adjustments, lifecycle
controls, reconciliation, liability reporting, audit, and queued exports.

See `specs/061-wallet/` for the full specification, plan, data model, API
contracts, and task graph.

## Repository and transaction boundaries

The [provider](App/Providers/WalletServiceProvider.php) binds the account, ledger,
hold, payment, refund, cashback, review and export repositories. Services keep
the money calculations and transaction boundaries. Every write uses the
resolved store or a locked row obtained within that store.

- A ledger entry, balance projection and audit event commit together. A cancelled
  model save raises an error and rolls back the operation.
- A cart hold change and its replay receipt share one transaction. A customer
  cannot remove a later reservation by replaying an earlier removal.
- A scheduled hold scan selects active rows by store and expiry. Checkout
  reloads the hold, verifies the handoff and locks the account before expiring it.
- Reconciliation records store-specific scan limits and resumes from the last
  committed cursor. Compensation checks retain their original case and account.
- Export completion requires the matching store, export ID and processing lease
  before expiry. A superseded worker cannot publish a stale file.

The regression suite includes [rejected ledger and account writes](Tests/Feature/WalletTenantIsolationTest.php),
[cart command rollback](Tests/Feature/WalletAttachOrdersSplitTest.php),
[hold expiry](Tests/Feature/PhysicalTenderRetentionTest.php) and
[export replay and lease checks](Tests/Feature/WalletReportingHistoryTest.php).

## Wallet list and ledger queries

Customer accounts and ledger entries are scoped to the signed-in buyer and store. Staff queries use the resolved store. A different buyer's account, a different store's account or a run outside the selected scope returns 404 even if the page or dates are invalid. Only the platform reporting guard accepts an optional tenant selector. Omit the selector for the platform view. Blank or inconsistent selectors return 422.

* Lists take a positive `page`. Accounts, ledger entries, adjustments and reconciliation cases default to 15 rows and cap `per_page` at 100. Runs and cashback activity have 25 rows per page. Run detail uses `findings_page` with 50 findings per page.
* The API accepts camelCase and snake_case aliases for supported list filters. Status, entry type, adjustment direction, case type and severity must use the numeric values from their own enums.
* Ledger filters accept either date boundary independently. A date-only `date_to` includes the full calendar day. A date and time such as `2026-08-31 14:15:00` is an exact bound. An impossible or reversed date range returns the localized 422 validation envelope.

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

## Refund funding and receipts

Refund derives each new wallet-funded refund leg from the captured share of the selected order items and shipping. It subtracts completed restorations and pending reservations before allocating another refund. Wallet checkout uses the purchased, discounted item amounts and paid shipping as its allocation basis. Each captured component has its own restoration ceiling. A reversed capture requires review.

For a new refund, the ledger posting, source-component receipts and refund settlement commit together. The refund API returns `funding_rail`, `destination`, `settled_at` and `wallet_ledger_public_id`. A refund with an external funding rail can credit the wallet when the customer selects store credit. An original-payment refund restores the captured wallet portion and routes the other legs to their original tenders. Repeating a refund command with the same idempotency key uses the stored destination. New commands reject conflicting terms under that key.

Customer return previews accept `refund_method` values `1` for original payment and `2` for wallet credit. The preview returns eligible methods and the projected refund legs under `refund`. Creating a return records the explicit choice in `requested_refund_method`. Staff settle using the accepted method after inspection. Omitting the preference preserves the existing staff selection workflow.

Historical refunds that predate funding rails use successful refund items in settlement order. The listener separates the original wallet share from a wallet-destination credit and verifies prior postings on replay. Missing component evidence, conflicting postings and uncreditable accounts create recovery cases. Finance can inspect the originating order, refund and ledger entries before deciding how to discharge the obligation.

## Account closure

Both beginning and finishing closure check the posted and held balances and recheck source evidence while the tenant and account are locked. Open adjustments, blocking cases, pending wallet refunds, affected returns, unsettled wallet orders and reserved or unresolved captures can prevent closure. Wallet-funded purchases remain relevant while their captured amounts can still be returned. Pending or unresolved cashback also counts.

The account must be active to begin closing. Finance can abort closing before final closure. A later valid restoration against a closed account opens a recovery case and preserves the closed account and existing balance.

## Cashback

Cashback is opt-in per tenant and currency and defaults to zero. Tenant finance uses `GET` and `PUT /api/tenant/v1/wallet/cashback-policy` with the `wallet.cashback.manage` permission. Both requests identify the currency. Updates take integer `basis_points` from 0 to 10,000. For example, 250 means 2.5 percent. Rate changes apply to subsequent orders, and zero disables future awards. Earlier eligible purchases keep their original rate.

The maintenance queue checks settled customer purchases every five minutes. The calculation starts with discounted merchandise, removes tax and settled merchandise refunds, and applies the externally funded share of the purchase and the retained cashback rate. Shipping, replacement orders, guest purchases and test transactions do not earn cashback. Real delivery evidence releases the credit. Reprocessing uses the same grant and posts only changes to its entitlement. Later refunds can trigger a debit. Insufficient available funds or blocked postings open a recovery case.

`GET /api/user/v1/wallet/cashback` lists the customer's own orders with `expected_amount` and `posted_amount`. The status is `pending`, `posted` or `recovery`. Ledger types 14 and 15 identify cashback credits and reversal debits.

## Running reconciliation and reviewing cases

The nightly run checks each tenant's ledger chain, held funds, captured tenders, order and payment allocations, approved adjustments, refund components, reversals and cashback grants. It also checks source rows that lack an owner in the same tenant. Each run saves its upper ID bounds, cursor, counts and links to the findings it observed. A worker commits the findings and the cursor together. Workers resume interrupted runs, and finance can retry a failed run with its original request key.

Tenant finance can start a run with `POST /api/tenant/v1/wallet/reconciliation-runs` using a UUID `request_key`. The tenant and platform admin APIs both expose the run list and detail. Run detail includes up to 50 linked cases per `findings_page`. The account mismatch count covers scanned accounts. The separate `unowned_sources` count covers source records that the account scan could not attribute.

A tenant reviewer can assign, recheck, verify or dismiss a case through `POST /api/tenant/v1/wallet/reconciliation-cases/{case}/{action}`. Send the displayed revision and a distinct UUID per decision. Verification rechecks the source, and dismissal of an active retained hold requires physical handoff evidence. The history preserves each decision, the actor and its supporting evidence. Changes to an underlying finding reopen a previously dismissed case.

When a posted manual adjustment has an identifiable original entry with the wrong amount or direction, the detail response supplies the exact correction in `compensation`. A reviewer with both reconciliation and adjustment-request permission may request it. A separate approver checks the amount still due before posting. The linked adjustment and ledger entry appear in the case timeline. Refunds, checkout captures and cashback recover through their originating workflows.

## Liability reports and CSV exports

Liability is reported separately for each currency. The reporting window uses UTC. Each row shows opening posted balance, credits, debits, closing posted balance, held amount, available liability and the most recent completed reconciliation run at the cutoff. Opening balance includes postings before the reporting window. Closing balance equals opening plus credits minus debits.

The status-baseline migration records the account and reconciliation case states observed at deployment. Subsequent account lifecycle audits and case events record changes. When earlier lifecycle evidence is incomplete, `active_accounts` or `open_cases` is null. The associated `unknown_account_status_count` and `unknown_case_status_count` fields quantify the missing history.

Tenant reports support currency and date filters. Export requests retain the cutoff and source record boundaries. Account and liability CSVs use the most recently completed UTC second, or the requested earlier end date. Account CSV includes the reconstructed posted balance, held balance, historical status and `cutoff_at`. An unknown historical account status is written as `unknown`. Ledger exports include source references and the entries visible through the retained ledger boundary. The response provides an export public ID for status and download requests.

Private downloads require the export permission and a completed, unexpired export. Export metadata includes the row count, checksum, expiry and truncation indicator. A truncated CSV contains only the configured maximum number of rows. Nightly liability snapshots retain the same per-currency report fields and cutoff.

## Wallet checkout and paid-order recovery

Cart preview computes the payable remainder after loyalty, gift cards and any selected shipping rate. The tenant setting `wallet_spend_limit_percent` caps the wallet portion at 0–100 percent and defaults to 100. A command checksum includes the current cart quote, cap and reservation generation. The storefront supplies the displayed hold UUID when removing it or submitting checkout.

A paid wallet order with missing capture evidence remains in settlement review. The recovery job retries transient wallet errors up to five total attempts. A tenant operator can queue a new attempt for a blocked paid order with `orders.update_status`, an expected attempt count and a reason. Cancellations, in-flight refunds, completed refunds and reversed cash movements prevent automatic collection. Expired holds for parcels already handed off retain their reserved value for review.

See the [cart and order contracts](../../specs/061-wallet/contracts/api-contracts.md) and [migration rollout procedure](../../specs/061-wallet/quickstart.md).

## Platform finance

The Admin overview and insights endpoints share the same permission and optional tenant and currency scope. `WalletOverviewServiceInterface` keeps currencies separate and suppresses mixed money totals. The repository collects total, frozen and closed account counts in one aggregate. The overview now performs three reporting reads, covering balances by currency, account counts and open cases. The insights endpoint continues to cache completed ledger days within its scope.

## Account and case history

Account, ledger and reconciliation services use repository contracts for scoped reads. The authenticated tenant always takes precedence over list input. Cases remain visible to their own store if an old account link is inconsistent, but both account identifiers are hidden and searches cannot match the other store's customer. Rows with equal timestamps use the numeric key for stable ordering across pages.

Timeline events load adjustment and ledger references in a single tenant-scoped query. An unresolved adjustment identifier is redacted from the response without changing stored event evidence. Compensation checks use one status lookup for all prior requests. The regression fixture includes four events with a repeated adjustment ID, a missing record and a reference to a different tenant.

Tenant account searches and customer summaries use the same membership rule. A customer belongs to a store through a direct tenant assignment or a matching tenant_customers link. A wallet row alone grants no access to customer contact details. Adjustment and case searches also check the account's store against the parent record.

The tenant adjustment resource preserves integer enums and decimal amounts. A list row includes the account public ID and the permitted customer's ID, name and email. A missing or mismatched account produces null account fields. Idempotency keys, payload hashes, storage paths and unrelated account attributes stay internal. Clients use the public UUID for operations.
