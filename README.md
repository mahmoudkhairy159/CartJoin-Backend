<div align="center">

<img src="public/cartjoin-mark.svg" width="64" height="64" alt="" />

# CartJoin — Laravel API

**One checkout for a customer. A separate order for each vendor.**

[![Laravel](https://img.shields.io/badge/Laravel-12-FF2F23?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![Invoice tests](https://github.com/mahmoudkhairy159/CartJoin-Backend/actions/workflows/invoice.yml/badge.svg?branch=master)](https://github.com/mahmoudkhairy159/CartJoin-Backend/actions/workflows/invoice.yml)
[![License](https://img.shields.io/badge/license-MIT-2EA043?style=flat-square)](LICENSE)
[![Live API](https://img.shields.io/badge/%E2%9A%A1-live%20API-app.cartjoin.com-1F6FEB?style=flat-square)](https://app.cartjoin.com)

[Storefront](https://cartjoin.com) · [Merchant platform](https://platform.cartjoin.com/) · [Angular checkout](https://github.com/mahmoudkhairy159/CartJoin-Storefront-Frontend/blob/master/src/app/features/checkout/checkout.store.ts) · [Bilingual guides](https://github.com/mahmoudkhairy159/CartJoin-Client-Docs)

</div>

CartJoin is a multi-tenant marketplace built as a Laravel 12 modular monolith. The Angular storefront, merchant onboarding site and dashboards share a Laravel API and one MySQL database. Each [domain module](Modules/) owns its routes, controllers, services, repositories and models.


## Try it live — demo accounts

Every surface is deployed and bilingual (English / Arabic). Log in with these demo accounts:

| Surface | Link | Login (identity) | Password |
| --- | --- | --- | --- |
| Storefront — shop as a customer | [cartjoin.com](https://cartjoin.com) | `demo.user@cartjoin.test` | `Cartjoin@12345` |
| Admin dashboard | [admin.cartjoin.com](https://admin.cartjoin.com) | `demo.admin@cartjoin.test` | `Cartjoin@12345` |
| Tenant dashboard | [tenant.cartjoin.com](https://tenant.cartjoin.com) | `demo.tenant@cartjoin.test` | `Cartjoin@12345` |
| Vendor dashboard | [vendor.cartjoin.com](https://vendor.cartjoin.com) | `demo.vendor@cartjoin.test` | `Cartjoin@12345` |
| API | [app.cartjoin.com](https://app.cartjoin.com) | — | — |
| Merchant onboarding | [platform.cartjoin.com/en](https://platform.cartjoin.com/en) | — | — |
| Client guides | [docs.cartjoin.com/docs/en](https://docs.cartjoin.com/docs/en) | — | — |

The storefront login accepts the demo email or any registered mobile. Data resets with each deployment — create your own test orders freely.


## How checkout handles retries

Suppose a customer orders from two vendors. The first reservation succeeds, but the second vendor runs out of stock. The customer needs to retry the entire purchase without creating a duplicate order or losing the original basket.

```mermaid
flowchart TD
    A["Storefront submits a basket with an idempotency key"] --> B["Begin transaction and lock the tenant row"]
    B --> C{"Invoice for this tenant, buyer and key?"}
    C -->|Yes| D["Return the existing invoice and payment state"]
    C -->|No| E["Check the quote and group lines by vendor"]
    E --> F["Create each order and reserve its stock"]
    F -->|Reservation fails| G["Roll back all groups and retain the basket"]
    F -->|All groups succeed| H["Link the orders to one invoice and clear the basket"]
    H --> I["Commit the transaction"]
    I --> J["Initiate payment"]
```

The [checkout service](Modules/Invoice/App/Services/CheckoutService.php) commits the orders and invoice before calling the payment provider. If that call fails, the buyer can resume payment against the same invoice. A repeated checkout request returns the recorded result.

| Scenario | Regression test |
| --- | --- |
| Two vendors and one store-owned item produce three orders under one invoice. | [Order grouping and totals](Modules/Invoice/Tests/Feature/MultiVendorCheckoutSplitsOrdersTest.php) |
| A stock failure rolls back every order. The same key works after restocking and a second replay returns the original orders. | [Rollback, retry and replay](Modules/Invoice/Tests/Feature/CheckoutAtomicityTest.php) |
| The gateway is called once even when a successful checkout is replayed. | [Payment and idempotency](Modules/Invoice/Tests/Feature/CheckoutServiceTest.php) |

### Recover an interrupted purchase

The current buyer or guest can read the latest 30 sessions with `GET /api/user/v1/checkout/recover` or the corresponding `guest/checkout/recover` route. Use the original store and guest token for guest purchases. [Session history](Modules/Invoice/App/Repositories/CheckoutSessionRepository.php) limits invoices and order IDs to the buyer and tenant. Reading history never initiates a payment.

For completed invoices the [payment lookup](Modules/Payment/App/Repositories/PaymentRepository.php) selects one attempt per invoice in a single query. The newest capture or refund takes priority over later failed attempts. If no capture exists, the latest attempt wins. Payable invoices still require fresh stock, funding and provider checks. Use `can_retry` to decide whether to offer another attempt. A payment under review must wait for a confirmed result.

The [history regression test](Modules/Payment/Tests/Feature/InvoiceLevelPaymentTest.php) compares query counts for one and five completed purchases. It also covers mixed histories and a payment from another tenant.

### Concurrency trade-off

Checkout locks the tenant row before the cart. That row exists even before the first order of a new month, so two customers cannot allocate the same next order number through this path. The trade-off is that independent checkouts in the same store can queue behind one another. The payment call happens after the lock is released.

SQLite tests exercise the service with [test doubles for inventory and shipping](Modules/Invoice/Tests/Feature/Concerns/BuildsMultiVendorCheckoutFixtures.php). To assess lock contention, use two independent MySQL connections and synthetic baskets in a disposable environment. Compare simultaneous purchases in one store with purchases in separate stores, record lock wait times and check that each order number remains unique within its tenant. A repeat submission for the same buyer and key should return the same invoice.

The [MySQL lock check](tests/Integration/checkout-lock/tenant-lock.php) opens two connections to a disposable MySQL 8.4 instance. While one session holds the store row, the other can lock a different store. It can lock the original store only after commit or rollback. A `NOWAIT` probe makes the conflict deterministic. This checks the database locking mechanism in isolation. End-to-end checkout latency and throughput still require a workload test.

Run `bash tests/Integration/checkout-lock/run.sh` with Docker, OpenSSL and PHP 8.4 with PDO MySQL, or [view the CI results](https://github.com/mahmoudkhairy159/CartJoin-Backend/actions/workflows/tenant-lock.yml).

### Run the invoice tests

Use a clean checkout with PHP 8.4, Composer, BCMath and PDO SQLite. The [test configuration](phpunit.xml) uses in-memory SQLite. Clear any inherited database settings or cached Laravel configuration first. Laravel refreshes the configured database during these tests.

```sh
composer install --no-interaction --prefer-dist --no-plugins --no-scripts
export APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory:
export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
export JWT_SECRET="$(php -r 'echo bin2hex(random_bytes(32));')"
php vendor/bin/phpunit --testsuite Invoice
```

To focus on the rollback and replay scenario, append `--filter CheckoutAtomicityTest` to the last command.

To check the entire backend, select **full** when running the [Invoice tests workflow](.github/workflows/invoice.yml) manually. Pushes and pull requests keep the Invoice suite. The full run distributes every suite in `phpunit.xml` across up to ten clean runners. Each has its own in-memory database. The runners for MySQL fixtures and recently viewed products also start disposable MySQL or Redis containers. Inspect skipped or incomplete tests separately.

For local full runs, omit `--testsuite Invoice` in the command above. Use only disposable services. The dedicated MySQL fixtures use `CARTJOIN_LOCK_TEST_SCHEMA` and `CARTJOIN_ENUM_TEST_SCHEMA` with the MySQL host and credentials. Leave the default test connection on SQLite. Recently viewed tests use phpredis and random guest session IDs. Each test deletes only its own list.

### Verify a purchase and its refund

In the isolated test environment above, run `php vendor/bin/phpunit Modules/Refund/Tests/Feature/SamePurchaseReturnRefundTest.php`. The test follows one EGP invoice from checkout through payment, packing, delivery, restock, refund and credit note. It checks a different buyer and a second store, repeats callbacks and reconciliation, and verifies the final customer receipt. The test payment adapter, operator delivery and synchronous jobs keep the run independent of external providers.

## Domain modules

| Domain | What's inside |
|---|---|
| **Catalog** | Products, variants, categories & tree, brands, price lists, pricing pipeline, taxes |
| **Commerce** | Carts, orders, invoices, refunds, returns, coupons, gift cards, flash sales, promotions |
| **Money** | Wallets (holds + settlement), loyalty points, commissions, payouts & settlements |
| **Fulfillment** | Inventory (multi-location), shipments, shipping zones, vendors & vendor products |
| **People** | Tenants, vendor admins, tenant admins, users & groups, support tickets |
| **Platform** | CMS pages & content blocks, navigation menus, banners, FAQs, SEO meta, notifications (FCM), audit log, imports/exports, recommendations |

## Multitenancy model

The API shares a database and isolates tenant records at three levels.

1. **Eloquent scope** — tenant-classified models use `BelongsToCurrentTenant`
2. **Repository predicates** — explicit `tenant_id` conditions as defence in depth
3. **Tenant resolution** — context resolved from the authenticated token, storefront host, or validated tenant header, *never* trusted from the request body. Cross-tenant reads return **404**

Auth runs on four JWT guards (`admin-api`, `tenant-api`, `vendor-api`, `user-api`), each with its own config-driven RBAC catalogue.

Tenant and vendor staff receive permissions only when the assigned role ID and the role owner both match the staff record. This applies to custom permissions and full access. The [profile repository](Modules/Auth/App/Repositories/StaffProfileRepository.php) applies the same owner constraint when it loads roles. A vendor account can read its own profile before choosing a store. Marketplace actions still require the appropriate workspace and approval. See the [tenant](Modules/Auth/Tests/Feature/TenantAuthTest.php) and [vendor](Modules/Auth/Tests/Feature/VendorAuthTest.php) login tests.

## Cart expiry

Cart line updates and removals require a matching buyer, store and active cart. A stale line returns 404. The mutation rechecks ownership and expiry after taking the cart lock. The scheduled cleaner limits each batch to the job's store and rechecks expiry when deleting, so a renewed cart survives even when the batch already contains its ID.

## Product gallery

The Tenant Dashboard sends one gallery image at a time. Each file must be JPEG, PNG, WebP, GIF or BMP and no larger than 5 MiB. Reordering takes a list of distinct positive image IDs. Invalid submissions return 422. The product must belong to the current store, and a missing image or an image from another product returns 404 on deletion in either language. The separate product create and edit forms have their own upload rules.

## Platform loyalty reconciliation

An administrator with `loyalty.reconcile` can preview the eligible stores with `GET /api/admin/v1/loyalty/reconciliation`. The preview writes nothing. Its mismatch counts are null. To start work, send a POST to the same route. The 202 response includes one job ID per eligible store. Use `GET /api/admin/v1/loyalty/reconciliation/{job_id}` to check the outcome.

Use one positive integer selector, `tenant_id` or `tenantId`, for a store. Omit both for all stores with a program. Supplying both values or an invalid ID returns 422 without dispatching jobs. The same selector rules apply to overview and risk reports. Tenant operators continue to use their own authenticated workspace.

## Dashboard operations

- Reference data lists downloadable workbooks from [ImportTemplateService](Modules/Core/App/Services/ImportTemplateService.php). Platform staff have four templates. Tenant staff have the team workbook only. The `users.import` grant on old store accounts cannot authorize central identity imports. Both preview and submission reject them before queueing.
- Stock adjustments validate positive, distinct variant IDs. A store receives indexed field errors after a single membership lookup. A vendor receives the same 404 for missing and inaccessible variants. The [adjustment service](Modules/Inventory/App/Services/InventoryAdjustmentService.php) checks ownership again under lock and posts all movements in one transaction. Successful adjustment and location creation responses use HTTP 200 and a localized message.
- Generic report periods default to the current UTC day. Supply `from` and `to` as calendar dates and select `daily`, `weekly` or `monthly`. An omitted end date repeats the start. For Admin reports, omit the store selector for the platform view or use one positive `tenantId` or `tenant_id`. Conflicting, empty, fractional or unknown values return 422 before enqueue. Tenant and Vendor reports use authenticated workspace scope.
- [Commission records](Modules/Commission/README.md#api-endpoints) share validated filters across the three guards. Vendor fee summaries and manual credits remain separate.

## Store and customer contracts

List filters are validated by the request class for the route. The [shared query request](Modules/BaseModule/App/Http/Requests/ListQueryRequest.php) accepts camelCase and snake_case query names and separates pagination and sorting from model filters. [Calendar ranges](app/Support/ListDateRange.php) accept two ordered values. Where a list uses this helper for the database query, the last calendar day is included. Explicit timestamps preserve their own cutoff. Malformed filters return the usual validation response with HTTP 422. The [request tests](Modules/BaseModule/Tests/Feature/ListInputContractTest.php) exercise the supported aliases, array shapes and workspace boundaries.

The [resource list request](Modules/BaseModule/App/Http/Requests/ResourceIndexRequest.php) validates the keys declared by each controller in `INDEX_FILTERS`. Admin, store, seller and buyer requests separate query filters from trusted identifiers. Each controller still applies workspace access, branch restrictions and its sortable columns. The [list contract checks](Modules/BaseModule/Tests/Feature/ResourceIndexInputTest.php) walk the registered routes. The store staff list and export both accept `deletedByUser` with 0 or 1.

Spreadsheet exports for administrators, store teams and vendor staff use [validated filters](Modules/BaseModule/App/Http/Requests/ExportFilterRequest.php) before counting rows, creating a job or writing the file. The request accepts query parameters and POST bodies. Supported names can use either casing. Conflicting values for the same key return HTTP 422. Pagination, unrelated fields and client-supplied ownership outside the guard's scope are discarded. [Export regressions](Modules/BaseModule/Tests/Feature/ExportInputContractTest.php) cover the field sets. [Seller staff exports](Modules/VendorAdmin/README.md) also verify the requester on download.

- [Variant generation](Modules/Product/App/Http/Requests/Tenant/Product/GenerateVariantsRequest.php) accepts one row per attribute. Select distinct values from that store. A batch can contain up to 500 selected values and produce up to 500 combinations. Both creation and edits return translated attributes. The dashboard follows the paginated attribute list.
- Store roles can grant `currencies.show` for reference data. Currency maintenance stays with platform administrators. Seller price changes require a variant in the current store and the seller’s own catalogue.
- [Vendor order changes](Modules/Order/App/Services/OrderService.php) check the owner after locking the order and reload the same scoped lines as the detail page. Invoice cancellation checks the buyer and store on the child order as well as the invoice.
- [Saved addresses](Modules/User/App/Services/UserAddressService.php) include delivery geography. The [address list](Modules/User/App/Http/Requests/User/UserAddress/ListUserAddressesRequest.php) accepts text search, an address type and positive page numbers or sizes. Invalid filters return 422. Selecting a default and deleting an address both lock the owned address. Deleting an address clears only defaults that still point to it. The storefront clears its quote when an area becomes unavailable. The cart response includes only current cart-level wallet and loyalty reservations. A full cart rejects a move from the wishlist with 422 and keeps the saved item.
- A return may have a mix of eligible and ineligible lines. An order-wide reason blocks the entire request. The server checks quantities again at preview and submission. The order deadline is the latest one across deliveries.
- Only payment reviewers can request replay at `payment-reconciliation/unmatched-events/{event}/replay`. The normal verification and tenant checks still apply. A 202 response alone does not confirm a payment. A subscription payment return resolves its invoice within the authenticated store and sends a private, non-cacheable response.

## Storefront SEO

Publish the SEO and Product module migrations before releasing the matching
storefront and dashboards. Existing redirect rows keep their currently stored
destinations. The resolver checks those rules against the same URL and cycle
rules as new redirects, and the Tenant Dashboard can test and repair legacy
paths. Existing metadata remains the shared fallback for Arabic and English.

Serve storefront HTML through its renderer and send `/robots.txt` and
`/sitemap*.xml` to Laravel. Set `SEO_STOREFRONT_BASE_URL` to the storefront
base used when a tenant has no verified primary domain. The API and
`maintenance` queue workers must use the same durable private storage for
sitemaps. Configure `SEO_SITEMAP_DISK` if the default local disk is not shared.
Sitemap shards are versioned and the public index switches after a complete
generation. The Tenant Dashboard shows the last successful publish time.

## Repository layout

```text
Modules/<Name>/
  App/Http/Controllers/{Admin,Tenant,Vendor}/   # one controller set per guard
  App/Http/Requests/…                           # validation, per surface
  App/{Models,Services,Repositories,Enums}/     # domain core
  routes/{admin-api,tenant-api,vendor-api,user-api}.php
  config/{acl,tenant_acl,vendor_acl}.php        # RBAC catalogues
  tests/{Feature,Unit}/
```

Every service is interface-bound in the module's service provider. Controllers never touch repositories directly.

## Running locally

> [!WARNING]
> The ordered fresh command wipes all tables in the configured database. Use a dedicated local demo database. Module migrations run first, followed by framework tables and the application seeder.

Use PHP 8.4 with BCMath and PDO MySQL, Composer, and a dedicated MySQL 8 database. Copy `.env.example` to `.env`, set `APP_ENV=local` and `DB_CONNECTION=mysql`, and configure the MySQL host and credentials. Point `DB_DATABASE` at your empty demo database.

```bash
composer install
php artisan key:generate
php artisan jwt:secret
php artisan module:migrate-fresh-ordered
php artisan migrate --path=database/migrations
php artisan db:seed
php artisan serve
```

The API runs on `http://localhost:8000`. Each frontend README shows how to point the development app at this API.

Send `Accept-Language: en` or `Accept-Language: ar` to select translated content and messages. The API also resolves regional tags such as `ar-EG` and weighted preference lists, with English as the default. `Content-Language` reports the selected language, and `Vary: Accept-Language` keeps cached representations separate.

Approved product reviews include their photos. Review photo responses provide a nullable `url` for browser display and retain `path` as the storage reference.

## Local demo data

Use an isolated local instance with synthetic records and sandbox integrations. The account seeder is restricted to local and test environments and creates privileged roles. Keep those accounts off public deployments. The [client guides](https://github.com/mahmoudkhairy159/CartJoin-Client-Docs) show the checkout and dashboard flows without signing in.

## Customer verification delivery

Platform signup and both customer recovery surfaces use expiring, single-use proofs processed on the `critical` queue. Admin and tenant operators with `users.create` can send an account setup code to a pending customer's saved phone. Tenant operators can invite eligible accounts created in their own store.

Outside `local` and `testing`, enable SMS with `AUTH_CUSTOMER_VERIFICATION_LIVE_SMS=true` once the `SMSMISR_*` provider credentials, sender and OTP template are configured. To enable email recovery, set `AUTH_CUSTOMER_VERIFICATION_SMTP_MAILER` to a configured SMTP mailer such as `smtp`. Both settings are opt-in. Use shared cache storage for request limits and run workers consuming `critical`. Local/test delivery still uses the private outboxes.

Before enabling delivery, check legacy identities with `php artisan users:audit-central-identity --json`. The command reports aggregate counts. Reconcile ambiguous contacts through verified ownership and review any clearly identified legacy accounts that still need setup. Customers with a code issued before the storefront recovery cutover should request a new one.

## CMS live preview

Set `STOREFRONT_PREVIEW_ORIGINS` in the Backend environment to a JSON object that maps tenant IDs to storefront origins, for example `{"42":"https://store.example.com"}`. Use an HTTPS origin without a path, query, or fragment. Local and test environments also accept HTTP loopback origins. A tenant with no valid preview origin has no embedded storefront preview.

Forward `/preview/cms-editor` to the Storefront renderer and preserve its framing and cache headers. For custom dashboard domains, set the storefront runtime's `STOREFRONT_CMS_EDITOR_ORIGINS` to a JSON array of the exact dashboard origins and configure the same origins in the Storefront's `environment.cmsEditorPreviewOrigins` before building it.

The tenant dashboard can open this preview while authoring CMS content. The platform dashboard can inspect it for resources the signed-in moderator can already view under the existing CMS and cross-tenant permissions. The preview context endpoint returns the storefront origin and tenant key.

## Related repositories

| Client | Source |
| --- | --- |
| Merchant onboarding and product discovery | [CartJoin Platform](https://github.com/mahmoudkhairy159/CartJoin-Platform-Frontend) |
| Customer shopping and checkout | [Storefront](https://github.com/mahmoudkhairy159/CartJoin-Storefront-Frontend) |
| Platform administration | [Admin dashboard](https://github.com/mahmoudkhairy159/CartJoin-Admin-Dashboard-Frontend) |
| Store operations | [Tenant dashboard](https://github.com/mahmoudkhairy159/CartJoin-Tenant-Dashboard-Frontend) |
| Vendor orders and reports | [Vendor dashboard](https://github.com/mahmoudkhairy159/CartJoin-Vendor-Dashboard-Frontend) |
| English and Arabic guides | [Client documentation](https://github.com/mahmoudkhairy159/CartJoin-Client-Docs) |

## Queue workers and export storage

The scheduler can start separate fallback workers for `critical`, `default`,
`exports`, `imports`, `webhooks`, `maintenance`, and `search-telemetry`.
Set `QUEUE_SCHEDULED_WORKERS=false` only when supervised workers cover those
queues. Run the scheduler in both modes. Use a shared cache for scheduler and
job locks, and shared private storage for web and worker processes that serve
or generate the same exports.

A configured reservation window or SQS visibility timeout must exceed the
longest job timeout on that connection. Spreadsheet jobs can run for up to
900 seconds. Check existing environment overrides during deployment. The
default database and Redis reservation is 960 seconds.

Monitor the `queue:scheduler:last-seen` cache key externally. Queue depth
warnings and terminal failure records are sent to the application log
without job arguments. Set the secret deployment variable `QUEUE_ALERT_SLACK_URL`
to deliver those records to the operations channel, with one alert per queue
and event type every five minutes. Schedule and worker changes apply after the server reloads its
configuration and restarts its workers.

## Merchant application corrections

Admin reviewers should send the displayed positive integer `revision` when approving or rejecting a merchant application. Older clients may omit it. If the application changes or another reviewer claims it, the API returns 422 and the reviewer must refresh. Rejection is available for submitted, under-review or approved applications. A repeated rejection preserves the first decision, its notes and history. A closed duplicate or an application awaiting corrections cannot be rejected.

Approval notes require 10–1,400 characters. Rejection and correction notes require 10–2,000. If a duplicate override is supplied, explain it in 10–500 characters. Only the assigned reviewer can request documents during review or while waiting for changes.

When an application needs changes, the applicant requests a verification code and reviews the requested documents and proposed plan. The document and resubmission endpoints share the [same identity check](Modules/Subscription/App/Services/ApplicationCorrectionService.php). Each incorrect code counts toward the five-attempt limit.

Resubmission locks the application, checks for outstanding uploads and validates acceptance of any proposed plan. Missing uploads return HTTP 422 with `errors.documents`. The applicant can upload the requested files and retry with the same unexpired code. A successful revision consumes the challenge. See the [correction tests](Modules/Subscription/Tests/Feature/ApplicationCorrectionTest.php) for isolation and replay coverage.

## Audit history

The Admin audit list and synchronous export accept either `tenantId` or `tenant_id`. If both are present they must agree. Tenant requests always read the authenticated workspace. Send `dateRange[0]` and `dateRange[1]` as ordered dates or timestamps. A date-only end includes the entire day. Explicit timestamps retain their time, including fractional seconds.

Lists use up to 100 records per page. Synchronous exports stop at 10,000 records. Queued exports require both audit and report export permissions. The [audit read tests](Modules/AuditLog/Tests/Feature/AuditReadTest.php) cover scope, pagination and date boundaries.

## Merchant subscription rollout

Apply the Subscription migrations before deploying updated dashboard and Platform bundles. Restart the queue workers before enabling new collection. The critical queue processes payment evidence. The maintenance queue advances service terms independently of billing notices. Monitor subscriptions:cycles:last-seen and the Admin Finance queue for delayed renewal work and unapplied captures.

Set the approved SUBSCRIPTION_TAX_POLICY_VERSION, SUBSCRIPTION_TAX_MODE, and SUBSCRIPTION_TAX_RATE before enabling positive live collection. Configure an HTTPS SUBSCRIPTION_DASHBOARD_URL for payment returns. Verify intention expiry, merchant-reference inquiry, callback timestamps, and refund evidence in the Paymob sandbox. Turning off SUBSCRIPTION_PAYMOB_ENABLED stops new collection while callbacks and reconciliation continue.

Automatic renewal and capacity-pack sales have separate disabled-by-default flags. Use a certified Paymob MIT integration for the automatic renewal pilot. Configure the merchant document policy, private durable storage, scanner, and retention before accepting uploads. Assign the finance and document permissions explicitly.

---

Built and maintained by [Mahmoud Khairy](https://github.com/mahmoudkhairy159).
