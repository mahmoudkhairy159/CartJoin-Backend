# Checkout verification record

Tests ran on Windows against local synthetic data. The backend branch `codex/checkout-idempotency` starts at `c0e5b5d9`, and the storefront branch of the same name starts at `f355116`. These were the fetched `origin/master` tips. The local storefront folder is `CartJoin-Customer-Frontend`. Its origin is `Angular-Multitenancy-Ecommerce-Storefront-Frontend`. The original local master branches lacked the current guest and checkout flows. No deployment, push, live provider call, real message or shared database reset was used.

## Changes and failures reproduced

- `Modules/Cart` owns server cycles, basket versions, tender reviews, guest capability rechecks and order-scoped OTP targets. A valid tracking code previously worked on another order for the same guest and phone. The test now gets 404 and the intended order remains accessible exactly once. A substituted shipping phone also fails the original purchase fingerprint check.
- `Modules/Invoice` owns checkout sessions, operation keys, status, recovery and repeat actions. Before the change, a legacy request lacking purchase identity returned 201. It now returns 409 without writing. Replays, claims, expiry, stale terms, credit changes and rollback have HTTP and service coverage. The real MySQL run also exposed a nonexistent `vendors.name` selection after commit. Orders now load vendor translations. Separate throttle prefixes stop start, confirmation and guest tracking from consuming each other's limits.
- `Modules/Payment` owns initial operations, guarded dispatch, reconciliation, expiry, payment summaries and webhook replay. The tests caught an invalid Carbon type, a COD replacement blocked by the initial-attempt guard, an inquiry lock released too early and a maintenance backlog that could hide older work. The suite also distinguishes a confirmed decline from an unresolved payment. See [payment details](../../../Modules/Payment/README.md).
- The storefront changes are in the checkout store, API and recovery components, guest and auth storage, cart state, invoice actions, payment-return screen, translations and specs. Regressions include lost starts and confirmations, a committed `invoice_id` in an error, 409 pending, concurrent clicks, changed credentials, stale address callbacks, out-of-order cart results, blocked storage and restore at 29, 30 and 31 minutes.
- Existing fixtures now provide reviewed cart references, distinguish assisted drafts, create active vendor owners and central-customer relationships, and pin USD in a test that expects USD-to-EGP conversion. The PriceList pilot ran in memory. Its public-channel refusal remains 422.

## Versions and results

PHP 8.4.11, Laravel 12.58.0, Laravel Modules 12.0.5, PHPUnit 11.5.55, Pint 1.29.1 and MySQL 8.4.3. The storefront used Node.js 24.18.0, Bun 1.3.11, Angular 22.2.0, TypeScript 6.0.3 and Vitest 4.1.11. Browser automation used Playwright 1.67.0-alpha-2026-12-17 with Chrome Headless Shell 159.0.8154.6 (revision 1255).

| Final selection | Passed | Assertions | Failed or errored | Skipped |
| --- | ---: | ---: | ---: | ---: |
| Invoice | 187 | 1,342 | 0 | 0 |
| Cart | 77 | 291 | 0 | 0 |
| Payment | 204 | 997 | 0 | 0 |
| Webhook | 48 | 281 | 0 | 0 |
| Notification | 76 | 2,227 | 0 | 0 |
| Selected related Laravel tests | 71 | 389 | 0 | 0 |
| Angular, 55 files | 268 | — | 0 | 0 |
| Storefront SSR | 16 | — | 0 | 0 |

The Laravel selections totaled 663 tests and 5,527 assertions. Related coverage includes Coupon 11, Inventory 7, Order 18, Reports 6, GiftCard 5, Loyalty 12, Wallet 11 and PriceList 1. These are targeted regressions. No claim is made about unrelated Laravel suites. The initial plain Invoice run had 182 tests with four errors and three failures during development. The affected cases and new ones passed in a plain 13-test rerun with 176 assertions. The final suite runs used a temporary module-path cache described below. A vendor PHP 8.4 deprecation in `prettus/l5-repository` appeared during some runs.

### Database evidence

- Fresh schema passed 535 migrations. Starting from the previous 532, the harness applied three changes, reversed them and reapplied them. It preserved two carts, one line, three legacy invoices including two null keys and a draft. It created no payment work for historical rows.
- Ten pairs synchronized inside real Laravel requests immediately before the tenant lock. The final standalone run used 20 different MySQL connection IDs from 10 through 29. Both guest and customer ran identical-key and different-key starts (200/200) and confirmations (201/200), plus a double-click refill each (200/200). Both responses were discarded per pair. Authorized recovery without a key and late replay returned the original IDs before and after the next purchase.
- Invoices 1, 2, 3 and 4 mapped to orders 1/2, 3/4, 5/6 and 7/8. Database checks found four sessions, 14 scoped keys, four initial operations, four intents and four COD payments of 20.00 each. Eight lines held eight reservations. Each variant had 100 on hand and four reserved. There were eight notification records and zero external attempts. MySQL rejected duplicate cycle, scoped key and invoice checkout references with error 1062.
- The second-vendor failure and an injected fault during final cart consumption rolled placement back. The funded two-vendor test found no residual order, reservation, coupon redemption, payment operation or notification. Retry plus replay produced two inventory holds, one coupon use, one 60.00 COD payment, two gift card reservations (50.00 balance, 30.00 available), a split wallet authorization with two order legs (100.00 balance, 10.00 held) and unchanged notification count on replay.

### Browser and provider evidence

The final browser run against the separate local MySQL fixture dropped a guest 201 for invoice/order 11, reloaded, opened the exact receipt, double-clicked **Buy again** and submitted a new review. It observed one refill request and a distinct invoice/order 12. Both receipts appeared in a second tab and after closing and restarting Chromium with the same local storage. Clearing storage hid both and left **Track order** available. A signed-in 201 was also dropped. Reload showed the authorized link to invoice 13. The three explicit confirmations accounted for all three confirmation POSTs. Direct SQL verification found the two guest purchases used cart 11 with different cycles. The account used cart 8. Each of invoices 11–13 had one order, one reservation for one unit, one linked intent, one payment operation and one COD payment of 10.00. Both carts were empty after the last confirmations, and external delivery attempts remained at zero. The harness checks the API through the real Angular client and local Laravel server. Its loopback routing supplies test CORS headers, so production proxy and CORS configuration remain outside the test.

Payment crash tests use local workers and a stateful HTTP fake. Simulated acceptance was recorded once before the response was lost. Two recovery passes used the same merchant reference and observed one payment, one success event and a resolved review case. A separate test recovers work abandoned between placement and dispatch and repeats notification delivery after a missing receipt. Verified callbacks were duplicated, processed in reverse order and replayed. A timeout stays unresolved. A verified decline allows only eligible retries during the existing window and unpaid cleanup after its deadline. The fake cannot establish live gateway availability, timing or exactly-once charging.

## Reproduction

Use an isolated checkout of both repositories with dependencies already present. Verify no cached configuration or shared database connection is in effect. From the backend root in PowerShell, use these test settings.

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
$env:QUEUE_CONNECTION='sync'
$env:CACHE_STORE='array'
$env:MAIL_MAILER='array'
$env:SESSION_DRIVER='array'
$env:LOG_CHANNEL='null'
$env:TENANCY_PACKAGE_ENABLED='true'
$env:APP_CONFIG_CACHE='bootstrap/cache/cj-test-config.php'
if (Test-Path -LiteralPath $env:APP_CONFIG_CACHE) { throw 'Use an uncached testing configuration' }
php vendor/bin/phpunit --testsuite Invoice
php vendor/bin/phpunit --testsuite Invoice,Cart --filter "guest_cod_checkout_creates_owned_invoice|child_cancellation_preserves_the_remaining|zero_due_sibling_settles|alternate_billing_currency|repriced_draft_requires|existing_draft_remains_readable|draft_is_hidden_from_another|disabling_guest_checkout_keeps|guest_claim_only_attaches|replaced_delivery_phone|rollback_at_consumption|conflicting_replay_and_late|checkout_returns_422_with_invoice_id"
```

The installed module loader rescans every module on each path lookup in testing mode. The following optional process-local helper kept the paths fixed for each final run. No vendor file or application setting was changed on disk. The commands below reproduce the accelerated runs. They also work without the PHP flags using the standard loader.

```powershell
@'
<?php
function module_path(string $name, string $path=''): string {
    static $paths = [];
    $base = $paths[$name] ??= app('modules')->find($name)->getPath();
    return $base.($path ? DIRECTORY_SEPARATOR.$path : $path);
}
'@ | Set-Content -Encoding utf8 -LiteralPath "$env:TEMP/cj-module-path.php"
$flags = @('-d','zend_extension=opcache','-d','opcache.enable_cli=1','-d','opcache.memory_consumption=256','-d',"auto_prepend_file=$env:TEMP/cj-module-path.php")
php @flags vendor/bin/phpunit --testsuite Invoice,Cart --log-junit "$env:TEMP/cj-suites.xml"
php @flags vendor/bin/phpunit --testsuite Invoice --log-junit "$env:TEMP/cj-invoice-final.xml"
php @flags -d opcache.cache_id=paymentRun vendor/bin/phpunit --testsuite Payment --log-junit "$env:TEMP/cj-payment-final-report.xml"
php @flags vendor/bin/phpunit --testsuite Webhook,Notification --log-junit "$env:TEMP/cj-delivery.xml"
php @flags vendor/bin/phpunit --testsuite Coupon,Wallet,GiftCard,Loyalty,Inventory,Webhook,Order,PriceList,Reports --filter "Checkout|WalletAttachOrdersSplit|ReservationLifecycle|LoyaltyAttachOrdersSplit|PhysicalTenderRetention|OrderPlaced|InvoiceLevel|Idempotency|OrderRoutesRemoved|MerchantLifecycleCommerceSourceTest|ContractPriceListPilotTest|MerchantLifecycleSourceIntegrationTest" --log-junit "$env:TEMP/cj-related3.xml"
php artisan route:list --path=api/user/v1/checkout
php artisan route:list --path=api/user/v1/guest/checkout
php artisan schedule:list | Select-String -Pattern "payment"
```

All five routes per buyer type and the payment maintenance schedules were present. For MySQL use a separate shell and the [harness setup](README.md), including the browser fixture. Run from the backend root.

```powershell
$env:CHECKOUT_TEST_MYSQLD='C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqld.exe'
php tests/Integration/checkout-race/isolated.php
# After starting the dedicated browser fixture and Angular as described in README.md
$env:NODE_PATH="$env:LOCALAPPDATA/npm-cache/_npx/9833c18b2d85bc59/node_modules"
$env:CHROMIUM_EXECUTABLE="$env:LOCALAPPDATA/ms-playwright/chromium_headless_shell-1255/chrome-headless-shell-win64/chrome-headless-shell.exe"
node tests/Integration/checkout-race/browser.cjs
```

Adjust the three machine-specific executable or package locations to your installation. A machine clock jump caused one browser launch to time out and one Vitest timeout. Both passed on rerun. All dedicated test servers stopped. The standalone runner removed its data directory. Automatic approval blocked permanent deletion of the separate browser fixture. Windows confirmed that fixture in the Recycle Bin.

Pint and `php -l` passed on 66 PHP files. There is no configured PHPStan or Psalm executable. The browser script passed Prettier. Both Git diffs passed whitespace checks.

```powershell
$areas = @('Modules/Cart','Modules/Invoice','Modules/Reports','Modules/PriceList','Modules/Order','Modules/Payment','tests/Integration/checkout-race')
$files = @(git diff --name-only -- $areas; git ls-files --others --exclude-standard -- $areas) | Where-Object { $_.EndsWith('.php') }
php vendor/bin/pint --test $files
foreach ($f in $files) { php -l $f }
node ../CartJoin-Customer-Frontend/node_modules/prettier/bin/prettier.cjs --check tests/Integration/checkout-race/browser.cjs
git diff --check
```

From the storefront root run the following commands.

```powershell
bun run test --watch=false
bun run test --watch=false --include "src/app/features/checkout/**/*.spec.ts" --include "src/app/core/state/cart.store.spec.ts"
bun run typecheck
bun run i18n:check
bun run build
node --test scripts/render-storefront.test.mjs
git diff --check
$paths = @(git diff --name-only; git ls-files --others --exclude-standard -- src/app public/i18n/fragments) | Where-Object { $_ -match '\.(html|ts|scss)$|^public/i18n/fragments/.*\.json$' }
node node_modules/prettier/bin/prettier.cjs --list-different --end-of-line auto $paths
```

The focused rerun passed 72 tests in four files. Type checking, English/Arabic parity (1,936 keys) and production build passed. The existing homepage stylesheet is 15.54 kB against a 12 kB warning budget. Prettier passed 21 scoped files, including all new files. The wider check reported 13 files already outside the formatting rules on the base branch (11 source files and two translation fragments). Unrelated formatting was left intact.
