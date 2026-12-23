# MySQL checkout races

Run from the backend root, as a non-service user with the existing Composer dependencies, PHP 8.4, `pdo_mysql`, `bcmath`, process creation enabled, and a local MySQL 8 server executable. No Docker, active database service or application credentials are needed. If `mysqld` is on PATH, run

```sh
php tests/Integration/checkout-race/isolated.php
```

For a specific Windows installation, use

```powershell
$env:CHECKOUT_TEST_MYSQLD = 'C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqld.exe'
php tests/Integration/checkout-race/isolated.php
```

The runner initializes a private temporary data directory, binds to an ephemeral loopback port, checks the actual MySQL data directory and assigns a random password. It only creates fresh databases on that instance. Child processes verify the server UUID, database and application environment. They reject cached Laravel configuration. The runner shuts down the temporary instance and removes its own data directory on exit. Allow several minutes for two full ordered migrations. Run on a trusted development host because the temporary server uses passwordless bootstrap before the first connection.

## What passes

- `prepare.php` applies root and ordered module migrations and creates two published products on separate approved vendors with real balances, delivery to Cairo and cash on delivery. External HTTP is blocked through Laravel's HTTP client, and mail, notifications and queue dispatch are faked.
- `run.php` obtains a real guest capability and a buyer JWT. Each pair of PHP workers enters Laravel's HTTP kernel with independent PDO connections and synchronizes immediately before its first tenant write lock. Workers return only connection and HTTP status codes after transaction completion. The client loses both response bodies and retrieves the checkout and invoice through authorized API calls.
- Both buyers race starts and confirmations twice, first using identical keys and then different keys after a double-click on **Buy again**. Starts and repeat clicks return 200/200. Each confirmation pair returns 200/201. Late start and confirmation of A must leave B intact. The test also replays A after B.
- Four invoices must have eight orders, eight separate reservations, four local payment operations, four intents, four COD records and eight queued notification deliveries. There are no external delivery attempts. MySQL must reject a second session per cycle, key per scope and invoice per checkout with duplicate error 1062. This test makes no claim about a live provider.
- `upgrade.php` runs a fresh migration excluding the three new migrations. It seeds an active and expired cart, one item, three existing invoices with nullable and populated keys and an order draft. It then applies the migrations, checks the backfill and absence of payment work, rolls back only that batch, compares the original rows and reapplies the changes.

## Browser fixture

For an interactive local test, use a separate disposable loopback MySQL 8 instance on a non-default port and a **new, empty** schema. Set `CHECKOUT_TEST_PORT`, `CHECKOUT_TEST_SERVER_UUID` (from `SELECT @@server_uuid` on that instance), `CHECKOUT_TEST_DATABASE` (for example `checkout_race_browser`), `CHECKOUT_TEST_USER`, `CHECKOUT_TEST_PASSWORD` and a random `CHECKOUT_TEST_SECRET` of at least 32 characters. Keep the environment identical across these two commands.

```sh
php tests/Integration/checkout-race/prepare.php
php -S 127.0.0.1:18993 tests/Integration/checkout-race/server.php
```

In a separate terminal from the Angular storefront root (`CartJoin-Customer-Frontend` here), run

```sh
node node_modules/@angular/cli/bin/ng.js serve --host 127.0.0.1 --port 18994 --no-live-reload --no-hmr
```

The Playwright script `browser.cjs` rewrites the storefront's API requests to `http://127.0.0.1:18993/api/user/v1` with tenant 1. The default Angular development environment targets port 8000, so do not open the storefront manually until all API calls are routed to the test backend.

Use a clean browser profile. Start from `/product/race-1`, optionally add `/product/race-2`, ship to Cairo, Egypt, then choose COD. For guest testing use the synthetic phone `01012345678`. An optional test login is `01012345677` with password `TestBuyer@123`. To simulate response loss, forward the first confirmation to Laravel, wait for HTTP 201 and abort delivery of that response. Reload, select the committed checkout explicitly, then buy again and confirm a second purchase. Stop both servers and dispose of the dedicated test instance afterward.

### Run the browser assertions

Run the following from the backend root with both fixture servers above listening, Node.js, Playwright and a matching Chromium executable. If Playwright is already installed outside this repository, set `NODE_PATH` to its parent `node_modules` directory. Set `CHROMIUM_EXECUTABLE` if the browser is outside Playwright's default installation.

```sh
node tests/Integration/checkout-race/browser.cjs
```

Use a freshly prepared browser schema. The script uses the synthetic guest and customer details above. It intercepts requests before opening the app, blocks external origins and forwards only the local user API to the fixture server. Each simulated lost confirmation is aborted only after a successful creation response from Laravel. It checks explicit receipt navigation, one refill on double-click, confirmation of a distinct purchase, a second tab, a browser restart with the same local storage, clearing all proof and a signed-in lost response. Browser state stays in memory and the script closes its own browsers.
