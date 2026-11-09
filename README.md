<div align="center">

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

One Laravel application serving an entire marketplace: independent businesses (tenants) run isolated storefronts, vendors sell across tenants, and three separate back-office clients consume the same API — all from **one codebase, one database, zero cross-tenant leakage**.

The architecture is a strict modular monolith: 50 domain modules under `Modules/`, each owning its models, controllers, services, repositories and routes. Modules talk to each other only through public contracts — delete a module folder and the rest of the platform compiles.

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

1. **Eloquent scope** — tenant-classified models extend `BelongsToCurrentTenant`
2. **Repository predicates** — explicit `tenant_id` conditions as defence in depth
3. **Tenant resolution** — context resolved from the authenticated token or subdomain, *never* trusted from the request body; cross-tenant reads return **404**, not 403

Auth runs on four JWT guards (`admin-api`, `tenant-api`, `vendor-api`, `user-api`), each with its own config-driven RBAC catalogue.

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

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Requires PHP 8.2+, MySQL 8, Redis (queues/cache), and a Firebase project for push notifications.

## Try it — seeded demo accounts

After `php artisan migrate --seed`, these accounts exist (all seeded by `database/seeders`, tenant **TEN001 — "Northstar Marketplace"**):

| Guard | Login (field `identity`) | Password | What you can do |
|---|---|---|---|
| Admin API | `super.admin` | `Mky@123456` | Platform back office — tenants, vendors, settlements |
| Admin API | `mahmoudkhairy159@gmail.com` | `Mky@123456` | Same admin surface, mailbox-style login |
| Tenant API | `mahmoudkhairy159@gmail.com` + header `X-Tenant-ID: 1` | `Mky@123456` | Store-operator dashboard for the seeded tenant |
| Vendor API | `mahmoudkhairy159@gmail.com` | `Mky@123456` | Vendor owner portal (vendor `nile-supplies`) |
| Vendor API | `vendor.staff@example.com` | `Vendor@12345` | Vendor staff — reduced role |
| User API | `amina.hassan@northstar-seed.test` | `Mky@123456` | Seeded customer with order history |
| User API | `omar.salah@northstar-seed.test` | `Mky@123456` | Seeded customer |

Login endpoints issue JWTs per guard; send `Accept: application/json`. Tenant/vendor/user data (catalog, orders, currencies) is seeded by `VendorShowcase` seeders — 26 products, live orders, wallets and loyalty balances included.

## The sibling apps

| App | Stack | Repository |
|---|---|---|
| Customer storefront | Angular 22 | [Angular-Multitenancy-Ecommerce-Storefront-Frontend](https://github.com/mahmoudkhairy159/Angular-Multitenancy-Ecommerce-Storefront-Frontend) |
| Platform admin | Angular 22 | [Angular-Multitenancy-Ecommerce-Admin-Dashboard-Frontend](https://github.com/mahmoudkhairy159/Angular-Multitenancy-Ecommerce-Admin-Dashboard-Frontend) |
| Tenant back office | Angular 22 | [Angular-Multitenancy-Ecommerce-Tenant-Dashboard-Frontend](https://github.com/mahmoudkhairy159/Angular-Multitenancy-Ecommerce-Tenant-Dashboard-Frontend) |
| Vendor portal | Angular 22 | [Angular-Multitenancy-Ecommerce-Vendor-Dashboard-Frontend](https://github.com/mahmoudkhairy159/Angular-Multitenancy-Ecommerce-Vendor-Dashboard-Frontend) |

A slimmed-down, public-friendly extract of the modular API patterns also lives at [Laravel-Ecommerce-Modular-API](https://github.com/mahmoudkhairy159/Laravel-Ecommerce-Modular-API).

---

<div align="center">

Built and maintained by [Mahmoud Khairy](https://github.com/mahmoudkhairy159) — running in production since 2025.

</div>
