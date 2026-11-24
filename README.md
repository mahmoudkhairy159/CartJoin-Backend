<div align="center">

<img src="public/cartjoin-mark.svg" width="64" height="64" alt="" />

# CartJoin — Platform Core

**A multi-tenant, multi-vendor e-commerce platform on one Laravel 12 modular monolith.**

[![Laravel](https://img.shields.io/badge/Laravel-12-FF2F23?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![Modules](https://img.shields.io/badge/domain%20modules-50-1F6FEB?style=flat-square)](Modules/)
[![License](https://img.shields.io/badge/license-MIT-2EA043?style=flat-square)](LICENSE)
[![Live API](https://img.shields.io/badge/%E2%9A%A1-live%20API-app--cart--join.mahmoud--khairy.com-1F6FEB?style=flat-square)](https://app-cart-join.mahmoud-khairy.com)

*This repository is the core of [CartJoin](https://cart-join.mahmoud-khairy.com) — a live marketplace running four Angular 22 apps against this single API.*

[Storefront](https://cart-join.mahmoud-khairy.com) · [API](https://app-cart-join.mahmoud-khairy.com) · [Admin](https://admin-cart-join.mahmoud-khairy.com) · [Tenant](https://tenant-cart-join.mahmoud-khairy.com) · [Vendor](https://vendor-cart-join.mahmoud-khairy.com)

</div>

---

## What this is

One Laravel application serving an entire marketplace: independent businesses (tenants) run isolated storefronts, vendors sell across tenants, and three separate back-office clients consume the same API from one codebase and one database with tenant-scoped access.

The architecture is a strict modular monolith: 50 domain modules under `Modules/`, each owning its models, controllers, services, repositories and routes. Module contracts define how controllers, services, and repositories interact.

```text
Angular 22 apps ──┐
  Storefront      │        ┌──────────────────────────────────┐
  Admin dashboard ├───▶ 50 domain modules (Laravel 12) ── MySQL
  Tenant back office       │ 4 JWT guards · per-guard RBAC    │
  Vendor portal   ─┘        └──────────────────────────────────┘
```

## Feature surface

| Domain | What's inside |
|---|---|
| **Catalog** | Products, variants, categories & tree, brands, price lists, pricing pipeline, taxes |
| **Commerce** | Carts, orders, invoices, refunds, returns, coupons, gift cards, flash sales, promotions |
| **Money** | Wallets (holds + settlement), loyalty points, commissions, payouts & settlements |
| **Fulfillment** | Inventory (multi-location), shipments, shipping zones, vendors & vendor products |
| **People** | Tenants, vendor admins, tenant admins, users & groups, support tickets |
| **Platform** | CMS pages & content blocks, navigation menus, banners, FAQs, SEO meta, notifications (FCM), audit log, imports/exports, recommendations |

## Multitenancy model

Single shared database — isolation is enforced in three layers:

1. **Eloquent scope** — tenant-classified models use `BelongsToCurrentTenant`
2. **Repository predicates** — explicit `tenant_id` conditions as defence in depth
3. **Tenant resolution** — context resolved from the authenticated token, storefront host, or validated tenant header, *never* trusted from the request body; cross-tenant reads return **404**, not 403

Auth runs on four JWT guards (`admin-api`, `tenant-api`, `vendor-api`, `user-api`), each with its own config-driven RBAC catalogue.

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

Use PHP 8.2+ with BCMath and PDO MySQL, Composer, and a dedicated MySQL 8 database. Copy `.env.example` to `.env`, set `APP_ENV=local` and `DB_CONNECTION=mysql`, and configure the MySQL host and credentials. Point `DB_DATABASE` at your empty demo database.

```bash
composer install
php artisan key:generate
php artisan jwt:secret
php artisan module:migrate-fresh-ordered
php artisan migrate --path=database/migrations
php artisan db:seed
php artisan serve
```

> [!WARNING]
> The ordered fresh command wipes all tables in the configured database. Use a dedicated local demo database. Module migrations run first, followed by framework tables and the application seeder.

The API runs on `http://localhost:8000`. Each frontend README shows how to point the development app at this API.

Send `Accept-Language: en` or `Accept-Language: ar` to select translated content and messages. The API also resolves regional tags such as `ar-EG` and weighted preference lists, with English as the default. `Content-Language` reports the selected language, and `Vary: Accept-Language` keeps cached representations separate.

Approved product reviews include their photos. Review photo responses provide a nullable `url` for browser display and retain `path` as the storage reference.

## Try it with seeded demo accounts

Use the email and password for your app. These accounts and their sample data are seeded in `local` and `testing` environments.

| App | Email | Password | Workspace |
| --- | --- | --- | --- |
| Platform admin | `demo.admin@cartjoin.test` | `Cartjoin@12345` | Platform administration |
| Tenant dashboard | `demo.tenant@cartjoin.test` | `Cartjoin@12345` | Northstar Marketplace (`TEN001`, ID `1` on a fresh database) |
| Vendor portal | `demo.vendor@cartjoin.test` | `Cartjoin@12345` | Nile Supplies in Northstar Marketplace |
| Customer storefront | `demo.user@cartjoin.test` | `Cartjoin@12345` | Northstar Marketplace |

For direct API sign-in, send the email as `identity` along with `password` to `POST /api/{admin,tenant,vendor,user}/v1/auth/login` with `Accept: application/json`. For local tenant and customer login, send `X-Tenant-ID: 1`. The vendor selects its approved workspace after sign-in.

The [demo seeder](Modules/Core/Database/Seeders/DemoAccountsSeeder.php) assigns staff roles and creates the demo customer before the commerce seeders populate the tenant's catalog and customer activity.

## Customer verification delivery

Platform signup and both customer recovery surfaces use expiring, single-use proofs processed on the `critical` queue. Admin and tenant operators with `users.create` can send an account setup code to a pending customer's saved phone. Tenant operators can invite eligible accounts created in their own store.

Outside `local` and `testing`, enable SMS with `AUTH_CUSTOMER_VERIFICATION_LIVE_SMS=true` once the `SMSMISR_*` provider credentials, sender and OTP template are configured. To enable email recovery, set `AUTH_CUSTOMER_VERIFICATION_SMTP_MAILER` to a configured SMTP mailer such as `smtp`. Both settings are opt-in. Use shared cache storage for request limits and run workers consuming `critical`. Local/test delivery still uses the private outboxes.

Before enabling delivery, check legacy identities with `php artisan users:audit-central-identity --json`. The command reports aggregate counts. Reconcile ambiguous contacts through verified ownership and review any clearly identified legacy accounts that still need setup. Customers with a code issued before the storefront recovery cutover should request a new one.

## CMS live preview

Set `STOREFRONT_PREVIEW_ORIGINS` in the Backend environment to a JSON object that maps tenant IDs to storefront origins, for example `{"42":"https://store.example.com"}`. Use an HTTPS origin without a path, query, or fragment. Local and test environments also accept HTTP loopback origins. A tenant with no valid preview origin has no embedded storefront preview.

Forward `/preview/cms-editor` to the Storefront renderer and preserve its framing and cache headers. For custom dashboard domains, set the storefront runtime's `STOREFRONT_CMS_EDITOR_ORIGINS` to a JSON array of the exact dashboard origins and configure the same origins in the Storefront's `environment.cmsEditorPreviewOrigins` before building it.

The tenant dashboard can open this preview while authoring CMS content. The platform dashboard can inspect it for resources the signed-in moderator can already view under the existing CMS and cross-tenant permissions. The preview context endpoint returns the storefront origin and tenant key.

## The sibling apps

| App | Stack | Repository |
|---|---|---|
| Customer storefront | Angular 22 | [Angular-Multitenancy-Ecommerce-Storefront-Frontend](https://github.com/mahmoudkhairy159/CartJoin-Storefront-Frontend) |
| Platform admin | Angular 22 | [Angular-Multitenancy-Ecommerce-Admin-Dashboard-Frontend](https://github.com/mahmoudkhairy159/CartJoin-Admin-Dashboard-Frontend) |
| Tenant back office | Angular 22 | [Angular-Multitenancy-Ecommerce-Tenant-Dashboard-Frontend](https://github.com/mahmoudkhairy159/CartJoin-Tenant-Dashboard-Frontend) |
| Vendor portal | Angular 22 | [Angular-Multitenancy-Ecommerce-Vendor-Dashboard-Frontend](https://github.com/mahmoudkhairy159/CartJoin-Vendor-Dashboard-Frontend) |

A slimmed-down, public-friendly extract of the modular API patterns also lives at [Laravel-Ecommerce-Modular-API](https://github.com/mahmoudkhairy159/Laravel-Ecommerce-Modular-API).

---

<div align="center">

Built and maintained by [Mahmoud Khairy](https://github.com/mahmoudkhairy159) — running in production since 2025.

</div>

### Queue workers and export storage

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

## Merchant subscription rollout

Apply the Subscription migrations before deploying updated dashboard and Platform bundles. Restart the queue workers before enabling new collection. The critical queue processes payment evidence. The maintenance queue advances service terms independently of billing notices. Monitor subscriptions:cycles:last-seen and the Admin Finance queue for delayed renewal work and unapplied captures.

Set the approved SUBSCRIPTION_TAX_POLICY_VERSION, SUBSCRIPTION_TAX_MODE, and SUBSCRIPTION_TAX_RATE before enabling positive live collection. Configure an HTTPS SUBSCRIPTION_DASHBOARD_URL for payment returns. Verify intention expiry, merchant-reference inquiry, callback timestamps, and refund evidence in the Paymob sandbox. Turning off SUBSCRIPTION_PAYMOB_ENABLED stops new collection while callbacks and reconciliation continue.

Automatic renewal and capacity-pack sales have separate disabled-by-default flags. Use a certified Paymob MIT integration for the automatic renewal pilot. Configure the merchant document policy, private durable storage, scanner, and retention before accepting uploads. Assign the finance and document permissions explicitly.
