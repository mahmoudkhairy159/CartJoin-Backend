# Quickstart Validation: Wallet (Store Credit)

**Feature:** `061-wallet`
**Audience:** Human implementer/reviewer
**Important:** Repository policy requires explicit user confirmation before any
test command is executed. These are planned validation steps, not commands this
replanning run executed.

## 1. Prerequisites

- Wallet implementation tasks are complete.
- Corrective migrations have been reviewed for existing data preconditions.
- Tenant, User, Currency, Cart, Order, Payment, Refund, Notification, GiftCard,
  and Loyalty modules are enabled as required by each scenario.
- Queue uses `sync` in the test environment.
- `Modules/Wallet/tests` is registered in `phpunit.xml`.

## 2. Static Review Gate

Before running code, inspect:

1. No original Wallet scaffold migration was edited.
2. Every new PHP file has `declare(strict_types=1);`.
3. No Wallet migration uses database-native enum/boolean or money other than
   `DECIMAL(10,2)`.
4. Every controller injects a service interface and never queries a model or
   repository.
5. Every tenant repository path requires `tenant_id`.
6. `tenant_id`, balance, held balance, actor, state, source, and computed totals
   are absent from untrusted request validation/fill paths.
7. Admin/Tenant routes have guard plus exact permission; customer routes have
   `auth:user-api`; vendor routes remain empty.
8. Ledger update/delete is blocked and every posting path uses the sole ledger
   service.
9. Order/Refund integrations use Wallet contracts/events, not Wallet models.
10. All queued financial listeners are retry-safe and after-commit.

## 3. Migration Validation

Human-approved command options:

```bash
php artisan module:migrate-fresh-ordered
php artisan test Modules/Wallet/tests/Feature/WalletSchemaTest.php
```

Expected:

- account unique key is tenant/user/currency;
- money columns are `DECIMAL(10,2)`;
- enum columns are positive tiny integers;
- account includes posted and held projections;
- ledger/holds contain exact-once and lifecycle fields;
- workflow/allocation/audit/export tables exist;
- down migrations reverse in dependency order without silent coercion;
- tenant foreign keys cascade as mandated; non-tenant financial relationships
  are retention-safe.

## 4. Tenant and Ownership Isolation

Seed tenant A and tenant B, users in each tenant, and accounts in the same
currency. Authenticate each surface.

Validate:

- user A sees only user A/tenant A accounts and entries;
- tenant A staff cannot view/mutate tenant B Wallet resources;
- platform aggregate permission does not imply record mutation permission;
- wrong-tenant account, adjustment, hold, case, and export IDs return 404;
- request-supplied `tenant_id` cannot change scope;
- queue/export identifiers remain tenant-separated;
- vendor routes/permissions do not exist.

Planned focused test:

```bash
php artisan test Modules/Wallet/tests/Feature/WalletTenantIsolationTest.php
```

## 5. Ledger and Idempotency

1. Credit `100.00` with key `credit-1`.
2. Replay the same canonical command.
3. Reuse `credit-1` with `101.00`.
4. Debit `25.00` with a semantic debit type.
5. Reverse the debit.

Expected:

- replay returns the original ledger entry;
- altered payload returns conflict and adds no value;
- balance chain is `0.00 → 100.00 → 75.00 → 100.00`;
- ledger contains the original and linked compensation;
- direct update/delete is rejected;
- account balance equals signed ledger sum.

## 6. Concurrent Holds

Start with posted `100.00`, held `0.00`. Race two `80.00` holds for different
checkout attempts.

Expected:

- at most one full `80.00` hold succeeds;
- posted remains `100.00`;
- held never exceeds `100.00`;
- available equals posted minus held;
- retrying a successful reservation returns the original hold;
- changed payload under the same key conflicts.

Planned focused test:

```bash
php artisan test Modules/Wallet/tests/Integration/WalletConcurrencyTest.php
```

## 7. Capture, Release, and Expiry

For separate holds, exercise:

- capture twice;
- release twice;
- capture versus release race;
- capture versus expiry race;
- frozen account with a pre-existing hold;
- closing account with a pre-existing hold.

Expected:

- capture posts exactly one checkout debit and reduces both posted/held value;
- release/expiry reduce held value without any ledger entry;
- terminal race has one winner;
- frozen/closing blocks new holds but permits valid existing hold resolution.

## 8. Wallet-Only and Mixed Checkout

### Wallet-only

Use an order whose eligible remainder is fully covered by Wallet.

Expected:

- one Wallet hold and capture;
- Payment uses normal `system_credit` settlement;
- no external driver receives a request;
- Order reaches the same paid/confirmed flow as other paid orders;
- allocations sum exactly to Wallet capture.

### Mixed tender

Apply Loyalty/GiftCard as configured, then Wallet `30.00`, leaving an external
remainder.

Expected:

- ordering is Loyalty → GiftCard → Wallet → gateway;
- external payment amount is exact and positive;
- immutable payable total is preserved separately from external due;
- all tender amounts sum to payable total;
- failure before confirmation releases Wallet;
- a capture/confirmation integration failure creates recovery, not an underpaid
  confirmed order.

## 9. Refund Restoration and Destination Credit

Create a mixed-tender, multi-item/multi-vendor order and successful partial
refunds.

Validate:

- original Wallet-funded item shares are restored proportionally/deterministically;
- cumulative restored amount never exceeds captured allocation;
- a gateway-paid refund with Wallet destination creates a distinct refund credit;
- repeated `RefundSucceeded` delivery adds no value;
- closed target account creates a recovery case;
- settlement reversal references contain order/refund allocation facts but no
  customer Wallet details.

## 10. Maker-Checker and Lifecycle

Validate:

- requester cannot approve/reject their own adjustment;
- second authorized actor can post once;
- manual debit respects available balance after active holds;
- duplicate/concurrent approval posts once;
- frozen state matrix matches spec;
- close is blocked by balance, hold, pending adjustment, or blocking case;
- closed history remains readable.

## 11. Reconciliation and Exports

Seed one mismatch at a time:

- account/ledger drift;
- held projection/active hold drift;
- captured hold without debit;
- debit without required captured hold;
- allocation sum mismatch;
- over-restored refund allocation;
- tenant/currency mismatch.

Expected:

- an idempotent case records expected/actual evidence and severity;
- repeated reconciliation updates the same open case;
- no account, ledger, hold, or allocation authority is auto-corrected;
- tenant liability totals have a clear as-of timestamp;
- export is queued, tenant-isolated at download, and formula-safe.

## 12. Suggested Human-Run Test Commands

Run only after explicit approval:

```bash
php artisan test Modules/Wallet/tests
php artisan test --filter=Wallet
./vendor/bin/pint --test Modules/Wallet
```

Cross-module focused suites may also be needed after integration edits:

```bash
php artisan test Modules/Order/tests
php artisan test Modules/Refund/tests
php artisan test Modules/Payment/tests
```

## 13. Completion Evidence

Record:

- migration preflight/backfill result;
- tests executed and exact pass/fail counts (human-run only);
- static style result;
- route list for Wallet surfaces;
- reconciliation seeded-case evidence;
- no-zero-gateway evidence;
- issue/task traceability and any implementation deviations;
- explicit confirmation that no tests were run if approval was not granted.

## 14. Convergence Evidence â€” 2026-08-06

- Reviewed the implementation against `spec.md`, `plan.md`, `data-model.md`,
  contracts, project constitution/memory, module documentation, and live sibling
  integrations.
- Corrected critical ledger reversal, held-balance, checkout replay/locking,
  Order tender, Payment remainder, refund restoration, adjustment, lifecycle,
  reconciliation, export, and liability-job defects.
- Added the Cart-owned `CartContextInterface`; Wallet no longer accepts a
  client-calculated payable remainder.
- Preserved the immutable Order payable total and routed gateways to
  `external_payment_due`.
- Ran `php -l` and Pint on all changed PHP files successfully, and ran
  `git diff --check` successfully during the review.
- Did not run PHPUnit or Artisan migration commands because the owner has not
  separately authorized test execution.
- Automated coverage remains incomplete despite historical checked task markers;
  T160 records the missing suites. T161 records the unresolved SettlementPayout
  adapter. The feature is not release-ready until T160â€“T163 are complete.


## Wallet checkout hardening rollout

Pause checkout writes and drain existing wallet, payment settlement and refund workers before applying the wallet checkout migrations. The database enforces held funds within posted funds. The previous capture implementation updated these two values in the opposite order from the new writer.

1. Check active, unattached holds grouped by tenant and cart for duplicate generations. Check held balances against posted balances and captured amounts against wallet tender amounts. Migration `2026_11_20_190000` stops on violations so finance can review the existing records.
2. Apply the module migrations through the normal ordered deployment. `190000` adds command receipts and the monetary guards. `190100` adds the tenant spending limit with a 100 percent default. `190200` adds the order settlement request and blocking reason. `190300` adds the retry count and next attempt time.
3. Deploy the backend and restart workers before re-enabling wallet writes. Existing holds can be captured using their original terms. Refresh any cart previews made before deployment. New commands retain their replay receipt after checkout consumes the cart.
4. Deploy clients that send the displayed hold ID. Monitor blocked captures, retained handoff cases, and the oldest paid order awaiting settlement. If rolling back the writer, pause wallet writes and remove the new held/posted guard before restarting older workers. Preserve command receipts and review evidence.
