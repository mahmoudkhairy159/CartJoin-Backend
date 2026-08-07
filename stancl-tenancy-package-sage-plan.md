# Stancl/Tenancy — Single-Database Migration Plan

> **Status:** Planning only. Do not install/configure or change application code until this document is approved and an explicit implement request is made.  
> **Scope:** Adopt `stancl/tenancy` for single shared-database tenancy on the existing Laravel modular-monolith marketplace.  
> **Date:** 2026-08-07  
> **Package docs:** [Tenancy for Laravel](https://tenancyforlaravel.com/) · [Single-database tenancy](https://tenancyforlaravel.com/docs/v3/single-database-tenancy) · [Configuration](https://tenancyforlaravel.com/docs/v3/configuration) · [Tenant identification](https://tenancyforlaravel.com/docs/v3/tenant-identification)

---

## 1. Executive summary

This project already implements **manual single-database multitenancy**: shared MySQL/SQLite schema, `tenant_id` on primary commerce tables, four JWT guards, vendor workspace via `X-Tenant-ID` + `tenant_vendors`, and repository-level filtering. There is **no Eloquent global tenant scope** today.

`stancl/tenancy` is **already present** in Composer (`composer.json` `"stancl/tenancy": "*"`, locked **v3.10.1**) and auto-discovered, but **not integrated**: no published `config/tenancy.php`, Tenant is a plain Eloquent model, no `InitializeTenancy*` middleware, no `BelongsToTenant`.

### Recommendation

**Adopt stancl/tenancy as a standardization layer — not a rewrite, and never multi-database.**

| Adopt from the package | Keep as custom app logic |
|---|---|
| Tenant contract + lifecycle events | Four JWT guards + config ACL |
| Identification middleware plumbing (adapted) | `ResolveVendorTenantMiddleware` + `tenant_vendors` dual-scope |
| `BelongsToTenant` / `BelongsToPrimaryModel` (fail-closed wrapper) | Repository layering (`Controller → Service → Repository`) |
| `QueueTenancyBootstrapper` (later phase) | Platform-admin explicit cross-tenant services |
| Optional Cache / Filesystem / Redis bootstrappers (later) | `ActiveScope` (status, not tenancy) |
| `HasScopedValidationRules` helpers | Manual filters until each module is migrated |

| Do not adopt |
|---|
| `DatabaseTenancyBootstrapper` / DB switching |
| `CreateDatabase`, `MigrateDatabase`, `SeedDatabase`, `DeleteDatabase` |
| Package `tenants` / `domains` migrations |
| UUID `id_generator` (preserve bigint `tenants.id`) |
| `HasDomains` as a Phase-1 requirement |
| Blind `BelongsToTenant` on Vendor, VendorAdmin, or nullable hybrid tables |
| Treating “tenancy not initialized” as open platform access |

**Safest first implementation milestone:** Phases 0–3 (baseline tests + publish config with DB features off + Tenant contract adapter + `TenantContext` + init middleware behind flag with **zero behavior change**) → Phase 4 pilot module **Faqs**.

**Confirmed product decisions for this plan:**

- Deliver planning in this file only (implement later).
- Pilot module: **Faqs**.
- Users remain **single-tenant** via `users.tenant_id` (no user↔tenant pivot).

---

## 2. Package version and compatibility

| Component | Declared | Locked |
|---|---|---|
| PHP | `^8.2` | platform `^8.2` |
| Laravel | `^12.0` | **v12.58.0** |
| nwidart/laravel-modules | `^12.0` | **v12.0.5** |
| php-open-source-saver/jwt-auth | `^2.8` | **2.9.2** |
| **stancl/tenancy** | `*` (unbounded) | **v3.10.1** |
| stancl/jobpipeline (transitive) | — | v1.9.0 |
| stancl/virtualcolumn (transitive) | — | v1.5.0 |

Locked package requires `illuminate/support: ^10\|^11\|^12\|^13` and `php: ^8.0` — compatible with this stack.

**Decision:** Pin Composer to `"stancl/tenancy": "^3.10"` on implement (stop unbounded `*`). Do **not** jump to Tenancy v4 without a separate spike.

**Official single-DB requirements** ([docs](https://tenancyforlaravel.com/docs/v3/single-database-tenancy)):

1. Disable `DatabaseTenancyBootstrapper`.
2. Disable database creation/migration/seed jobs on `TenantCreated`.
3. Scope primary models with `BelongsToTenant`; secondary via parents or `BelongsToPrimaryModel`.
4. Manually scope `unique` / `exists` validation and all `DB::` / raw SQL.
5. Other bootstrappers (cache, filesystem, queue, redis) may still be used independently.

**Critical package behavior to override:** When there is **no current tenant**, `BelongsToTenant` does **not** scope queries (intended for central admin panels). This project must **fail closed** on tenant/vendor/user/storefront surfaces — missing context → **404**, not unscoped data.

---

## 3. Current-state findings (evidence)

### 3.1 What exists today

| Concern | Finding | Evidence |
|---|---|---|
| Package installed | Yes, unused at runtime | `composer.json` L30, `composer.lock` v3.10.1, `bootstrap/cache/packages.php` |
| Config published | No | No `config/tenancy.php` |
| Tenant model | Plain Eloquent + Translatable + ActiveScope | `Modules/Tenant/App/Models/Tenant.php` |
| Tenant PK | Bigint autoincrement | `Modules/Tenant/Database/migrations/2024_04_24_120538_create_tenants_table.php` |
| Domains table | None | No `HasDomains`; subdomain mapped to `tenants.code` in resolvers only |
| Global tenant scope | **None** | Isolation = manual `where('tenant_id')` |
| Status scope | `ActiveScope` (`is_active=1`) | `app/Scopes/ActiveScope.php` — not tenancy |
| Current-tenant helper | Trait only; no `tenancy()` / `currentTenant()` | `app/Traits/ResolvesTenantContext.php` |
| Vendor workspace | Header + approved pivot | `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php` |
| Spec Feature 001 | Referenced, folder missing | Constitution / AGENTS; no `specs/001-*` |
| Docs drift | `multitenancy.md` says package absent; roadmap still says install | Post-027 rewrite outdated vs Composer |

### 3.2 How each guard resolves tenant today

```
admin-api     → no tenant context (optional filters); cross-tenant by design
tenant-api    → Auth::guard('tenant-api')->user()->tenant_id
user-api      → user.tenant_id AND/OR X-Tenant-Id / subdomain (inconsistent)
vendor-api    → JWT vendor_id + X-Tenant-ID validated against tenant_vendors.approved
storefront    → StorefrontTenantResolver / SeoTenantResolver (auth → subdomain=code → header)
Eloquent      → NO TenantScope
```

Key files:

- `app/Traits/ResolvesTenantContext.php`
- `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php`
- `Modules/Cms/App/Support/StorefrontTenantResolver.php`
- `Modules/Seo/App/Support/SeoTenantResolver.php`
- `Modules/Cms/App/Traits/StampsTenantContext.php`
- `bootstrap/app.php` aliases: `permission`, `tenantPermission`, `vendorPermission`, `vendorWorkspace`
- Wallet / GiftCard / Loyalty: `TenantScopedRepository` concerns

### 3.3 Known defects to fix during migration (not package-caused)

1. Vendor route groups **missing** `ResolveVendorTenantMiddleware` on some modules (e.g. Category, Tax) — controllers may read `VendorAdmin->tenant_id` which **does not exist** → broken scoping.
2. Header casing / validation drift: `X-Tenant-ID` vs `X-Tenant-Id`; Wishlist allows query `tenant_id`; Cart sometimes weak validation.
3. Duplicated storefront resolvers (Cms vs Seo vs per-controller).
4. Observers generally **do not** stamp `tenant_id` — services/controllers must remain the write authority until a deliberate observer phase.
5. Some FormRequests use global `unique:` / `exists:` without `tenant_id` (Tax, User, Wishlist variants, Faqs reorder, RecEng exclusions, etc.).

### 3.4 Infra defaults (config files; live `.env` may differ)

| Config | Default | Tenancy note |
|---|---|---|
| Queue | `database` | Queue bootstrapper still useful; Horizon absent |
| Cache | `database` | Cache tags bootstrapper needs Redis — **defer** |
| Redis client | `phpredis` | Required if Redis bootstrapper enabled later |
| Filesystem | `local` + `s3` | Path inventory required before Filesystem bootstrapper |
| Session | `database` | JWT-primary APIs; low priority |
| Octane | present (v2.17.3) | Must `end()` tenancy every request to avoid leakage |
| CI | No GitHub Actions workflows found | Isolation suite must be run manually / added later |

---

## 4. Target architecture

```
HTTP / Job / CLI
    → Surface middleware (auth + membership)
    → InitializeCurrentTenant (app)
    → TenantContext (app interface)
    → stancl tenancy()->initialize($tenant)
    → Fail-closed BelongsToTenant wrapper on primary models
    → Repositories still apply dual-scope (vendor) and raw-SQL tenant predicates
    → Platform admin uses CentralTenantService::forTenant() / withoutTenancy() + ACL + audit
```

### 4.1 Canonical context (app-owned)

Introduce an application abstraction so domain modules are not coupled to package globals:

- Interface: e.g. `App\Contracts\Tenancy\TenantContextInterface` (or under `Modules/Tenant` / `Modules/Core`)
- Methods: `id(): ?int`, `tenant(): ?Tenant`, `check(): bool`, `initialize(Tenant|int $tenant): void`, `end(): void`, `run(Tenant|int $tenant, callable $callback): mixed`
- Implementation delegates to stancl when flag enabled; during transition may bridge `ResolvesTenantContext`
- Legacy `resolvedTenantId()` temporarily **delegates** to TenantContext (single source of truth)

### 4.2 Component placement

| Component | Location |
|---|---|
| Package TenancyServiceProvider override / event wiring | `app/Providers/TenancyServiceProvider.php` |
| Config | `config/tenancy.php` |
| Feature flag | `TENANCY_PACKAGE_ENABLED`, optional per-surface flags |
| TenantContext | `app/Services/Tenancy/` or `Modules/Tenant/App/Services/Tenancy/` |
| Init + membership middleware | `app/Http/Middleware/` or `Modules/Tenant/App/Http/Middleware/` |
| Fail-closed BelongsToTenant wrapper | `app/Models/Concerns/BelongsToCurrentTenant.php` |
| Vendor workspace | Keep `Modules/Vendor/.../ResolveVendorTenantMiddleware` (call TenantContext after approval) |
| Queue job trait / middleware | `app/Jobs/Middleware/InitializeTenancyForJob.php` (if needed beyond package bootstrapper) |
| Test helpers | `tests/Support/Tenancy/` + module TestCase trait |
| CLI | `--tenant=` option helper trait for tenant-scoped commands |

Modules **opt in** by using the wrapper trait and mounting surface middleware — they should not import `Stancl\*` except in the thin infrastructure layer.

### 4.3 Fail-closed vs package default

Official package: unscoped when no tenant.  
**This project:**

| Surface | No tenant after middleware |
|---|---|
| tenant-api / vendor-api / user-api (tenant routes) / storefront | **404** |
| admin-api | Allowed; queries must use explicit filters / `forTenant` / `withoutTenancy` |
| Central scheduled sweeps | Explicit fan-out or `withoutTenancy` + `where('tenant_id', …)` — never accidental full table on scoped models |

Wrong-tenant resource access remains **404** (anti-enumeration), per constitution.

---

## 5. Package configuration (implement-time target)

Publish config; **do not** run package migrations that recreate `tenants` / `domains`.

| Key | Target value |
|---|---|
| `tenant_model` | `Modules\Tenant\App\Models\Tenant` |
| `id_generator` | `null` (bigint autoincrement) |
| `domain_model` / domains | Unused in early phases |
| `central_domains` | Set from env for future subdomain helpers; not primary ID strategy |
| Bootstrappers — Database | **Removed / disabled** |
| Bootstrappers — Queue | Enable in Phase 7 after job audit |
| Bootstrappers — Cache | **Off** until Redis-tagged store is production default |
| Bootstrappers — Filesystem | **Off** until path inventory |
| Bootstrappers — Redis | **Off** until key-prefix plan |
| Features | None that assume multi-DB |
| `TenantCreated` listeners | **Empty** of Create/Migrate/Seed Database |
| `TenantDeleted` listeners | **No** DeleteDatabase |

---

## 6. Tenant model integration

**Do not** replace or UUID-migrate `tenants`.

**Approach:** Keep `Modules\Tenant\App\Models\Tenant` and make it implement `Stancl\Tenancy\Contracts\Tenant` via **selective package concerns**. Prefer composition of concerns over extending `Stancl\Tenancy\Database\Models\Tenant` (avoids UUID / `data` JSON column / unexpected ForcedCentralConnection interactions with Translatable).

Preserve: table name, bigint PK, fillable, translations, ActiveScope, Filterable, factories, repositories, services, API resources, observers (`TenantObserver` code generation), relationships (`tenantAdmins`, `users`, `tenantBranches`, etc.).

| Concern | Use? |
|---|---|
| `GeneratesIds` | **No** (`id_generator` null) |
| `HasDataColumn` | **No** unless a later ADR requires JSON attrs |
| `HasDomains` | **Defer** (no domains table; optional later product phase) |
| `HasScopedValidationRules` | **Yes** (when validation migration starts) |
| Internal keys / TenantRun / etc. | Only as needed for Contract compliance — verify against package source at implement time |

---

## 7. Tenant identification strategy

Primary strategy: **request-data / auth claim hybrid + manual initialization**, not domain-first. Aligns with JWT API marketplace and existing `X-Tenant-ID` vendor UX. (Package supports domain, subdomain, path, request data, and manual init — [docs](https://tenancyforlaravel.com/docs/v3/tenant-identification).)

| Surface | Identify from | Membership / validation | Initialize stancl? |
|---|---|---|---|
| `tenant-api` | JWT `tenant_admins.tenant_id` | Auth + active tenant | Yes |
| `vendor-api` | `X-Tenant-ID` after `auth:vendor-api` | `tenant_vendors` status = approved for `(vendor_id, tenant_id)` | Yes (after vendor middleware) |
| `user-api` (authenticated) | JWT `users.tenant_id` | If header present, must equal claim or **404** | Yes |
| Storefront / guest public | Unified resolver: validated `X-Tenant-ID` → subdomain = `tenants.code` | Tenant exists + active | Yes |
| `admin-api` | None by default | ACL permission | **No** |
| Admin acting on one tenant | Explicit route/service `forTenant($id)` | Platform permission + audit | Manual init inside service only |
| Payment / webhook jobs | Trusted mapping on `payment_events` / provider refs | Quarantine null `tenant_id` | Manual init in job |
| Queued tenant jobs | Payload tenant id (QueueTenancyBootstrapper) | Fail if tenant missing/inactive when required | Yes + `end()` after |
| Scheduled global work | Iterate active tenants (preferred) or central unscoped with explicit predicates | — | Per-tenant `run()` |
| Artisan | `--tenant=` required for tenant commands | — | Manual |

**Header standard:** `X-Tenant-ID` (match `ResolveVendorTenantMiddleware`). Disable query-parameter tenant selection on mutating APIs.

**Never** accept `tenant_id` from JSON body as authority. Constitution Principle I.

---

## 8. Model classification matrix

### 8.1 Ownership legend

| Code | Meaning | Proposed stancl integration |
|---|---|---|
| ROOT | The tenant master row | Implement Tenant Contract |
| T | Direct primary, `tenant_id` NOT NULL | Fail-closed `BelongsToCurrentTenant` when module migrates |
| T? | Nullable `tenant_id` (platform OR tenant) | **Custom** scope — do **not** use package BelongsToTenant blindly |
| P→T | Secondary / child; no column; via parent | Prefer parent relations; selective `BelongsToPrimaryModel` |
| V | Vendor-global org (multi-tenant via pivot) | No BelongsToTenant; membership middleware |
| PIVOT | Link involving tenants/vendors | Membership / authz checks |
| G | Platform/global reference | Never tenant-scoped |
| FIN | Financial / audit immutability | T + forbid `tenant_id` mutation + hard tests |

### 8.2 Risk legend

| Risk | Meaning |
|---|---|
| Low | Clear NOT NULL primary; good BelongsToTenant fit |
| Med | Secondary / translation / pivot path |
| High | Dual-scope, nullable hybrid, global jobs, financial |
| Ambiguous | Needs product confirmation before backfill |

### 8.3 Complete table inventory (migration-derived)

Source: `modules_statuses.json` (50 modules) + all `Schema::create` under `Modules/*/Database/migrations` and root `database/migrations`. Notes reflect final column state after same-module alters.

| Module | Table | tenant_id | Ownership | Risk | BelongsToTenant? | Notes |
|---|---|---|---|---|---|---|
| Admin | admins | no | G | Low | No | Platform |
| Admin | roles | no | G | Low | No | |
| Admin | role_translations | no | P→T(G) | Low | No | Parent = roles |
| Admin | admin_o_t_ps | no | P→T(G) | Low | No | |
| Core | core_configs | no | G | Low | No | |
| Core | tags | no | G | Low | No | |
| Core | colors | no | G | Low | No | |
| Core | color_translations | no | P→T(G) | Low | No | |
| Core | working_hours | no | G | Med | No | Polymorphic workable |
| Core | working_hour_slots | no | P→T(G) | Low | No | |
| Core | upload_sessions | nullable | T? | High | No | Platform or tenant |
| Core | import_jobs | NOT NULL | T | Med | Yes | |
| Core | import_row_errors | NOT NULL | T | Med | Yes | |
| Core | export_jobs | NOT NULL | T | Med | Yes | |
| User | users | NOT NULL | T | Med | Yes | Single home tenant (confirmed) |
| User | o_t_ps | no | P→T | Med | No | Via user |
| User | fcm_tokens | no | P→T | Med | No | |
| User | user_auth_providers | no | P→T | Med | No | |
| User | user_addresses | NOT NULL | T | Low | Yes | |
| Tenant | tenants | n/a | ROOT | High | No | Stancl Tenant Contract |
| Tenant | tenant_translations | NOT NULL* | P→T / T | Med | Review | Tied to tenant root; treat carefully |
| Tenant | tenant_settings | NOT NULL | T | Low | Yes | |
| Tenant | tenant_branches | NOT NULL | T | Low | Yes | |
| Tenant | tenant_branch_translations | no | P→T | Med | No | |
| Tenant | branch_addresses | NOT NULL | T | Low | Yes | |
| Tenant | branch_vendor_access | NOT NULL | PIVOT | High | No | Dual vendor+tenant |
| Area | countries (+ translations) | no | G | Low | No | |
| Area | states (+ translations) | no | G | Low | No | |
| Area | cities (+ translations) | no | G | Low | No | |
| Notification | notification_topics | no | G | Low | No | |
| Notification | system_notifications (+ tr) | no | G | Med | No | |
| Notification | notification_subscriptions | no | G | Med | No | |
| Notification | system_notification_users | no | PIVOT | Med | No | |
| Notification | admin_fcm_tokens | no | G | Low | No | |
| Auth | — | — | — | — | — | No models/tables |
| AuditLog | audit_logs | nullable | T? | High | No | Platform actors may be null |
| Banner | banners | NOT NULL | T | Low | Yes | Pilot-adjacent |
| Banner | banner_translations | no | P→T | Med | No | |
| Brand | brands | NOT NULL | T | Low | Yes | |
| Brand | brand_translations | no | P→T | Med | No | |
| Cart | carts | NOT NULL | T | Med | Yes | Global ExpireCartsJob risk |
| Cart | cart_items | NOT NULL | T | Med | Yes | |
| Category | categories | NOT NULL | T | Med | Yes | Vendor MW gap |
| Category | category_translations | no | P→T | Med | No | |
| Commission | commission_rules | NOT NULL | T+FIN | High | Yes | |
| Commission | order_item_commissions | NOT NULL | T+FIN | High | Yes | |
| Commission | commission_adjustments | NOT NULL | T+FIN | High | Yes | |
| ContactMessage | contact_messages | NOT NULL | T | Low | Yes | |
| ContactMessage | contact_message_replies | no | P→T | Med | No | |
| Coupon | coupons | NOT NULL | T | Med | Yes | Raw DB pivot updates |
| Coupon | coupon_translations | no | P→T | Med | No | |
| Coupon | coupon_products | no | PIVOT | Med | No | Via coupon |
| Coupon | coupon_categories | no | PIVOT | Med | No | |
| Coupon | coupon_redemptions | NOT NULL | T | Med | Yes | |
| Dashboard | dashboard_widget_snapshots | nullable | T? | High | No | Multi-actor matrix |
| Faqs | faq_categories | NOT NULL | T | Low | Yes | **PILOT** |
| Faqs | faq_category_translations | no | P→T | Med | No | |
| Faqs | faqs | NOT NULL | T | Low | Yes | **PILOT** |
| Faqs | faq_translations | no | P→T | Med | No | |
| FlashSale | flash_sales | NOT NULL | T | High | Yes | Global activate/end jobs |
| FlashSale | flash_sale_translations | no | P→T | Med | No | |
| FlashSale | flash_sale_products | NOT NULL | T | Med | Yes | |
| GiftCard | gift_cards | NOT NULL | T+FIN | High | Yes | |
| GiftCard | gift_card_transactions | NOT NULL | T+FIN | High | Yes | |
| GiftCard | order_gift_card_redemptions | nullable | T? | Ambiguous | After backfill Yes | Prefer backfill → NOT NULL |
| GiftCard | gift_card_reservations | NOT NULL | T+FIN | High | Yes | |
| GiftCard | gift_card_policies | NOT NULL | T | Med | Yes | |
| GiftCard | cart_gift_card_applications | NOT NULL | T | Med | Yes | |
| Inventory | inventory_locations | NOT NULL | T | Med | Yes | |
| Inventory | inventory_location_translations | no | P→T | Med | No | |
| Inventory | inventory_balances | NOT NULL | T | High | Yes | |
| Inventory | inventory_reservations | NOT NULL | T | High | Yes | Global release job |
| Inventory | inventory_movements | NOT NULL | T | High | Yes | |
| Inventory | inventory_adjustments | NOT NULL | T | Med | Yes | |
| Inventory | inventory_adjustment_items | no | P→T | Med | No | |
| Loyalty | loyalty_programs (+ most child tables) | NOT NULL | T+FIN | High | Yes | See inventory for full list |
| Loyalty | loyalty_program_translations | no | P→T | Med | No | |
| Loyalty | loyalty_tiers | nullable | T? | Ambiguous | Review | Added nullable later |
| Order | orders | NOT NULL | T+FIN | High | Yes | |
| Order | order_items | NOT NULL | T+FIN | High | Yes | |
| Order | order_addresses | NOT NULL | T | Med | Yes | |
| Order | order_status_history | NOT NULL | T | Med | Yes | |
| Order | order_notes | NOT NULL | T | Med | Yes | |
| OrderReturn | return_requests | NOT NULL | T+FIN | High | Yes | |
| OrderReturn | return_items | no | P→T | Med | No | |
| OrderReturn | return_shipments | no | P→T | Med | No | |
| OrderReturn | return_status_history | NOT NULL | T | Med | Yes | |
| Payment | payment_gateways | NOT NULL | T | Med | Yes | |
| Payment | payment_intents | NOT NULL | T+FIN | High | Yes | |
| Payment | payments | NOT NULL | T+FIN | High | Yes | |
| Payment | payment_events | nullable | T? | High | No | Orphan quarantine |
| Pricing | product_prices | NOT NULL | T | Med | Yes | |
| PriceList | user_groups | NOT NULL | T | Med | Yes | |
| PriceList | user_group_members | no | PIVOT | Med | No | |
| PriceList | price_lists | NOT NULL | T | Med | Yes | |
| PriceList | price_list_items | no | P→T | Med | No | |
| Product | attribute_groups / attributes | NOT NULL | T | Med | Yes | |
| Product | products / product_variants | NOT NULL | T | High | Yes | |
| Product | *_translations / images / pivots | no | P→T / PIVOT | Med | No | |
| Promotion | promotions, rules, rewards, redemptions | NOT NULL | T | Med | Yes | |
| RecommendationEngine | relations, exclusions, rankings, metrics | NOT NULL | T | High | Yes | Heavy `DB::table` jobs |
| Refund | refunds, events, history | NOT NULL | T+FIN | High | Yes | |
| Refund | refund_items | no | P→T | Med | No | |
| Review | reviews, responses, questions, summaries | NOT NULL | T | Med | Yes | |
| Review | images, votes, answers | no | P→T | Med | No | |
| Search | search_query_logs | NOT NULL | T | Low | Yes | |
| Seo | seo_redirects, seo_meta_overrides | NOT NULL | T | Low | Yes | |
| Settings | platform_settings | no | G | Low | No | |
| Settings | feature_flags | nullable | T? | Critical | No | NULL = platform default |
| Shipping | zones, methods, rates, shipments, events | NOT NULL (primaries) | T | Med–High | Yes on primaries | Regions/translations P→T |
| ShippingProvider | shipping_providers | no | G | Low | No | Global catalog |
| ShippingProvider | tenant_shipping_providers, quotes, labels | NOT NULL | T | Med | Yes | |
| SettlementPayout | settlements, lines, payouts, events, settings | NOT NULL | T+FIN / PIVOT | High | Yes on money tables | Settings = pivot-ish |
| Storefront | storefront_settings | NOT NULL | T | Low | Yes | |
| SupportTicket | tickets, messages, attachments, links | nullable | T? | High | No | Platform vs tenant |
| Tax | taxes | NOT NULL | T | Med | Yes | Vendor MW gap; unique validation |
| Tax | tax_translations | no | P→T | Med | No | |
| Vendor | vendors | no | V | High | No | Global org |
| Vendor | vendor_translations / documents | no | V | Med | No | |
| Vendor | tenant_vendors | NOT NULL | PIVOT | High | No | Approval gate |
| Vendor | vendor_payout_accounts | NOT NULL | T / V | High | Custom | Dual semantics |
| Vendor | vendor_addresses | nullable | T? | Ambiguous | Custom | HQ vs tenant address |
| VendorAdmin | vendor_admins, roles, invites, profiles, otps, fcm, addresses | no | V | High | No | Vendor-scoped actors |
| Wallet | all wallet_* / order_wallet_* tables | NOT NULL | T+FIN | High | Yes | Optional-null jobs |
| Webhook | tenant_webhooks, deliveries, attempts | NOT NULL | T | High | Yes | Cross-tenant retry job |
| Wishlist | wishlists, wishlist_items | NOT NULL | T | Med | Yes | Header/query drift |
| Cms | cms_pages, navigation_menus, content_blocks | NOT NULL | T | Med | Yes | StampsTenantContext |
| Cms | translations / media / menu_items | no | P→T | Med | No | |
| Currency | currencies (+ translations) | no | G | Low | No | |
| BaseModule | — | — | — | — | — | No models/tables |
| TenantAdmin | tenant_admins, tenant_roles, tenant_admin_addresses | NOT NULL | T | Med | Yes | Roles: final NOT NULL |
| TenantAdmin | profiles, otps, fcm, role_translations | no | P→T | Med | No | |
| Reports | commerce_report_snapshots | nullable | T? | Med | Custom | |
| (root) | cache, cache_locks, jobs, job_batches, failed_jobs, sessions, notifications | no | G | Med | No | Framework |

\*Verify `tenant_translations.tenant_id` column vs FK-to-tenants-only naming during implement — treat as tenant-root related data, never package-scoped as “current tenant owns another tenant.”

### 8.4 Loyalty primary tables (all T / FIN unless noted)

`loyalty_programs`, `loyalty_program_versions`, `loyalty_tier_translations`, `loyalty_accounts`, `loyalty_transactions`, `loyalty_point_lots`, `loyalty_redemption_reservations`, `loyalty_reservation_allocations`, `order_loyalty_redemptions`, `order_loyalty_redemption_allocations`, `loyalty_tier_histories`, `loyalty_adjustment_requests`, `loyalty_exports`, `loyalty_risk_alerts`, `loyalty_audit_events`, `loyalty_notification_deliveries` — **tenant_id NOT NULL**, BelongsToTenant yes when module migrates. `loyalty_tiers` nullable — remediation before trait.

---

## 9. Route / guard / middleware matrix

### 9.1 Surface prefixes (module RouteServiceProviders)

| Method | Prefix | Typical file |
|---|---|---|
| Admin | `api/admin` | `routes/admin-api.php` |
| Tenant | `api/tenant` | `routes/tenant-api.php` |
| Vendor | `api/vendor` | `routes/vendor-api.php` |
| User | `api/user` | `routes/user-api.php` / `routes/api.php` |
| Web | (seo/sitemap etc.) | `routes/web.php` |

### 9.2 Middleware order (tenant/vendor/user/storefront)

1. `api` group (`SetApiLanguage`, `SetTimezone`)
2. `auth:{guard}` (omit for public storefront)
3. Membership / workspace (`ResolveVendorTenantMiddleware` for vendor; claim/header reconciliation for user)
4. **`InitializeCurrentTenant`** → TenantContext → stancl initialize
5. Permission: `permission` / `tenantPermission` / `vendorPermission`
6. Controller / FormRequest / scoped route-model binding

If step 4 fails → **404**. Tenancy init must run **before** bindings and tenant-keyed rate limits.

### 9.3 Per-guard matrix

| Guard | Identify MW | Auth | Membership | Tenancy init | Central domain | RMB | Missing tenant |
|---|---|---|---|---|---|---|---|
| admin-api | none | `auth:admin-api` | `permission:*` | **No** (default) | Yes | Unscoped / explicit | N/A — use admin services |
| tenant-api | claim | `auth:tenant-api` | `tenantPermission:*` + claim tenant | Yes | No for tenant data | Scoped → 404 cross-tenant | 401/404 fail closed |
| vendor-api | `X-Tenant-ID` | `auth:vendor-api` | approved `tenant_vendors` + `vendorPermission:*` | Yes after vendor MW | No | Dual-scoped | 404 |
| user-api | claim (+ optional header match) | `auth:user-api` (when required) | home tenant only | Yes | Partial storefront | Scoped | 404 |
| Public storefront | unified resolver | optional | active tenant | Yes | Depends on host | Scoped | 404 |
| Webhooks (HTTP) | provider signature + mapping | n/a or shared secret | trusted mapping | Manual in handler | Usually central URL | Via payment/event tenant | Quarantine |

### 9.4 Authz notes

- Authentication ≠ tenant authorization.
- Vendor: always `vendor_id` **and** current tenant workspace.
- Permission cache keys (if any) must include tenant (and vendor when relevant).
- Token reuse under another tenant: user claim mismatch / vendor unapproved → 404; do not silently re-scope.
- Impersonation: if introduced later, must initialize TenantContext explicitly and audit.

---

## 10. Many-to-many and dual-scope design

Do **not** invent a polymorphic tenant pivot as a universal pattern.

| Relationship | Storage | Isolation approach |
|---|---|---|
| Tenant ↔ Vendor | `tenant_vendors` | Membership middleware + status enum; not BelongsToTenant on Vendor |
| Vendor ↔ VendorAdmin | `vendor_admins.vendor_id` | Vendor scope from JWT |
| Tenant ↔ VendorAdmin | via vendor + pivot | `ResolveVendorTenantMiddleware` |
| Tenant ↔ User | `users.tenant_id` FK | Primary BelongsToTenant on User; **no M2M** |
| Branch ↔ Vendor | `branch_vendor_access` | Pivot checks + tenant_id on row |

Four questions every request must answer:

1. **Ownership** — Which tenant owns the row?
2. **Actor membership** — May this actor operate in current tenant?
3. **Vendor scope** — May this actor operate for this vendor in that tenant?
4. **Shared/global** — Is the row intentionally unscoped?

---

## 11. Query and validation strategy

### 11.1 Scope migration

| Existing mechanism | Action |
|---|---|
| Manual `where('tenant_id')` in repositories | Keep until BelongsToTenant proven per module; then remove redundancy carefully |
| `TenantScopedRepository` (Wallet/GiftCard/Loyalty) | Keep as dual-path; eventually wrap TenantContext |
| `ResolvesTenantContext` | Delegate to TenantContext |
| `ActiveScope` | Unrelated — keep |
| Two tenant scopes at once | **Forbidden** — one canonical context |

### 11.2 Bypass paths to audit (samples found)

- RecommendationEngine jobs: heavy `DB::table` (must keep captured `$tenantId` predicates)
- CouponRepository / CouponPriceResolver raw updates
- CommissionRuleService on `tenant_vendors`
- Cms slug validation traits
- PriceListResolver on `user_group_members`
- ReviewRepository purchase proof via `order_items`
- Inventory Vendor controllers counting variants
- Wallet liability snapshot aggregations

### 11.3 Validation

Prefer `$tenant->unique('table', 'column')` / `$tenant->exists(...)` via `HasScopedValidationRules` once TenantContext active.

Known offenders to fix when modules migrate: Tax code unique; User email/phone/username unique; Wishlist/Pricing/Inventory `exists:product_variants`; RecEng product exists; Faqs reorder exists; unscoped Admin Tax unique.

---

## 12. Queues, events, scheduler, CLI

### 12.1 Standard patterns

| Pattern | Rule |
|---|---|
| One-tenant job | Capture tenant id at dispatch; QueueTenancyBootstrapper restores; `end()` after; include tenant in unique/lock keys |
| Central platform job | Never initializes tenancy; only global tables |
| Fan-out job | Scheduler loads active tenant ids; dispatches one job per tenant (preferred over null-means-all) |
| Webhook job | Resolve tenant from trusted DB mapping; skip/quarantine null |
| Import/export | Always require tenant_id in constructor |
| afterCommit | Use when dispatching from DB transactions writing tenant data |

Prevent worker leakage: sequential-job tests with tenant A then B; Octane request teardown.

### 12.2 Complete job classification (50)

| Class | Module | tenantId ctor | Pattern |
|---|---|---|---|
| ImportAdminsJob | Admin | no | platform |
| PersistAuditLogJob | AuditLog | no | platform |
| PurgeAuditLogsJob | AuditLog | no | global-sweep |
| SendOtpCodeJob | Auth | no | platform |
| ExpireCartsJob | Cart | no | global-sweep → rewrite fan-out |
| ExportVendorStatementJob | Commission | yes | per-tenant |
| ActivateScheduledFlashSalesJob | FlashSale | no | global-sweep → rewrite |
| EndExpiredFlashSalesJob | FlashSale | no | global-sweep → rewrite |
| DeliverGiftCardJob | GiftCard | yes | per-tenant |
| ExpireGiftCardReservationsJob | GiftCard | optional | optional-all → prefer fan-out |
| ExpireGiftCardsJob | GiftCard | optional | optional-all |
| ExportGiftCardsJob | GiftCard | yes | per-tenant |
| ReconcileGiftCardsJob | GiftCard | yes | per-tenant (good) |
| ReleaseExpiredReservationsJob | Inventory | no | global-sweep → rewrite |
| ExpireLoyaltyPointsJob | Loyalty | optional | optional-all |
| ExpireLoyaltyReservationsJob | Loyalty | optional | optional-all |
| GenerateLoyaltyExportJob | Loyalty | yes | per-tenant |
| NotifyExpiringPointsJob | Loyalty | optional | optional-all |
| RecalculateLoyaltyTiersJob | Loyalty | optional | optional-all |
| ReconcileLoyaltyBalancesJob | Loyalty | optional | optional-all (often loops) |
| SendNotificationJob | Notification | no | platform |
| ProcessPaymentWebhookJob | Payment | no | webhook |
| RetryFailedPaymentWebhooksJob | Payment | no | webhook |
| ImportProductsJob | Product | yes | per-tenant |
| BestsellersJob | RecommendationEngine | yes | per-tenant |
| FrequentlyBoughtTogetherJob | RecommendationEngine | yes | per-tenant |
| RecordRecommendationImpressionJob | RecommendationEngine | yes | per-tenant |
| RelatedProductsJob | RecommendationEngine | yes | per-tenant |
| TrendingJob | RecommendationEngine | yes | per-tenant |
| CleanOldReportSnapshotsJob | Reports | no | global-sweep |
| ExportReportJob | Reports | optional | optional-all |
| GenerateReportsSnapshotsJob | Reports | no | fan-out inside (good) |
| SendReviewRequestJob | Review | no | per-tenant via order |
| LogSearchQueryJob | Search | yes | per-tenant |
| GenerateSitemapJob | Seo | optional | optional-all / fan-out (good) |
| DiscoverDueSettlementPeriodsJob | SettlementPayout | no | global-sweep fan-out |
| ExportSettlementStatementJob | SettlementPayout | yes | per-tenant |
| GenerateSettlementJob | SettlementPayout | yes | per-tenant |
| ImportTenantBranchesJob | Tenant | no | platform |
| ImportTenantsJob | Tenant | no | platform |
| ImportTenantAdminsJob | TenantAdmin | optional | optional-all |
| ImportUsersJob | User | optional | optional-all |
| ImportVendorsJob | Vendor | no | platform |
| ImportVendorAdminsJob | VendorAdmin | no | platform |
| ExpireWalletHoldsJob | Wallet | optional | optional-all |
| GenerateWalletExportJob | Wallet | yes | per-tenant |
| GenerateWalletLiabilitySnapshotJob | Wallet | optional | optional-all / loop |
| ReconcileWalletAccountsJob | Wallet | optional | optional-all / loop |
| DeliverWebhookJob | Webhook | no | webhook |
| RetryFailedWebhookDeliveriesJob | Webhook | no | webhook / global-sweep |

No tenancy queue middleware exists today (`DeliverWebhookJob` only uses `WithoutOverlapping`).

### 12.3 Schedulers registered in module ServiceProviders

FlashSale, Inventory, Cart, Loyalty, Wallet, GiftCard, Webhook, Seo, Reports, AuditLog, Payment retry — see providers. Prefer converting null/global schedules to **per-tenant dispatch**.

---

## 13. Cache, Redis, filesystem, sessions

| Bootstrapper | Phase | Enable? | Prerequisite |
|---|---|---|---|
| DatabaseTenancyBootstrapper | — | **Never** | Single shared DB |
| QueueTenancyBootstrapper | 7 | Yes | Job classification + fan-out rewrites |
| CacheTenancyBootstrapper | 7+ | Only with Redis tags | Move `CACHE_STORE` off `database` |
| FilesystemTenancyBootstrapper | 7+ | After inventory | Map `UploadFileTrait`, S3 disks, export temp paths |
| RedisTenancyBootstrapper | 7+ | Optional | Prefix plan; phpredis present |

Until bootstrappers enable: keep existing key conventions; ensure new keys include `tenant:{id}:` where hand-built.

Sessions: JWT-dominant; do not switch to domain/subdomain session tenancy in Phase 1–4.

---

## 14. Database / data integrity plan

### 14.1 Principles

- No destructive cleanup automation.
- No package tenant DB migrations.
- Prefer: inventory → dry-run backfill → apply chunked → verify → tighten constraints.
- Production: advisory locks / maintenance windows for unique index changes.

### 14.2 Priority remediation candidates

| Item | Action |
|---|---|
| `order_gift_card_redemptions.tenant_id` nullable | Backfill from order → NOT NULL |
| `loyalty_tiers.tenant_id` nullable | Confirm intent → backfill or keep T? |
| `payment_events.tenant_id` nullable | Keep quarantine semantics |
| `feature_flags` NULL = platform | Keep; never BelongsToTenant |
| Support tickets / audit logs nullable | Keep hybrid |
| Tax / User / slug uniques without tenant | Add `(tenant_id, …)` where product requires |
| Composite indexes `(tenant_id, …)` | Add for hot filters missing them |
| Cross-tenant FK inconsistencies | Report-only first |

### 14.3 Backfill command requirements

- `--dry-run`, `--report`, chunk size, resume cursor, checksum/count comparison, no delete.
- Rollback = restore from backup / reverse migration of constraint only (data backfill compensation documented).

### 14.4 Unique indexes (package guidance)

Primary models: `unique(['tenant_id', 'slug'])` (or code/sku). Secondary: unique among parent keys, not global slug alone.

---

## 15. Platform admin / central context

**Never** treat uninitialized tenancy as authorization.

Patterns:

- List/filter across tenants: `withoutTenancy()` / unscoped models that are intentionally central, with `permission:*` and optional `tenantId` filter.
- Act as one tenant: `CentralTenantService::forTenant($id, fn () => …)` initializes and ends context; writes audit log.
- Support / reconciliation: same, plus reason field where appropriate.
- Impersonation: out of scope unless already present; if added, must set TenantContext explicitly.

---

## 16. Testing strategy

### 16.1 Minimum isolation matrix

1. Tenant A cannot read/update/delete tenant B records  
2. Route-model binding returns 404 cross-tenant  
3. Tenant-scoped `unique` / `exists` validation  
4. Vendor belongs to vendor but not requested tenant → 404  
5. Vendor belongs to tenant but wrong vendor resource → 404  
6. User token + mismatched `X-Tenant-ID` → 404  
7. Missing tenant context on tenant routes → fail closed  
8. Admin explicit cross-tenant access works with permission  
9. Job restores and clears tenant context  
10. Sequential queue jobs for tenants A then B do not leak  
11. Cache/Redis/filesystem isolation (when enabled)  
12. Imports/exports remain tenant-scoped  
13. Raw-query paths contain tenant predicates  
14. `tenant_vendors` membership enforced  
15. Services stamp `tenant_id` only when valid  
16. Factories/seeders create correct relationships  
17. Commands require `--tenant` or are documented central  
18. Webhooks resolve from trusted mappings  
19. Financial modules cannot cross tenants  
20. Faqs pilot covers all four guards where routes exist  

### 16.2 Factories

Always create **≥2 tenants**, overlapping names/codes where unique is per-tenant, and a vendor approved on both tenants plus one pending/rejected for negative cases.

### 16.3 Suite registration

New tests under `Modules/{Module}/Tests` must be listed in `phpunit.xml` if a new suite is added (existing pattern). Do not run the suite during planning.

---

## 17. Rollout and rollback (Phases 0–10)

| Phase | Goal | Schema/data | Flag | Rollback | Exit criteria |
|---|---|---|---|---|---|
| **0** | Baseline isolation tests + read-only data audit report | None | — | N/A | Documented gaps; critical tests exist even if red |
| **1** | Pin `^3.10`; publish `config/tenancy.php`; disable DB bootstrapper + DB jobs; no runtime change | None | `TENANCY_PACKAGE_ENABLED=false` | Revert config | App boots; existing tests green |
| **2** | Tenant implements Contract; `id_generator=null`; no UUID/domains migration | None | false | Revert model | Tenant CRUD/API unchanged |
| **3** | TenantContext + init middleware in shadow mode; ResolvesTenantContext delegates | None | shadow | Disable MW | Parity: resolved ids identical |
| **4** | **Faqs pilot:** BelongsToCurrentTenant + scoped validation + isolation tests | Only if Faqs indexes missing | enable for Faqs | Remove trait / disable flag | Faqs isolation green all guards |
| **5** | Core commerce modules (Category, Brand, Product, Cart, Order, …) module-by-module | Indexes/uniques as needed | per-module | Revert module trait | Per-module checklist |
| **6** | Vendor dual-scope: mount missing MW; harden Category/Tax; VendorAdmin flows | None destructive | — | Revert MW mounts | Vendor matrix green |
| **7** | QueueTenancyBootstrapper; rewrite global-sweep jobs; start cache/fs only if ready | None | queue on | Disable bootstrapper | No job leakage tests |
| **8** | Wallet, Payment, Refund, Settlement, Commission | Backfills for FIN nullables | — | Revert traits | Financial suite green |
| **9** | Remove obsolete manual filters where scopes proven; keep dual-scope helpers | None | — | Restore filters from git | Dead-code audit |
| **10** | Production enable + monitoring | — | true | Set false; prior release | SLOs + no isolation incidents |

### 17.1 Observability

- Structured logs: `tenant_id`, `guard`, `vendor_id` (never secrets / other tenants’ PII in user errors)
- Horizon/queue tags = tenant id when Horizon added
- Alert on isolation violations (cross-tenant 200s in synthetic tests)
- Backfill report artifacts stored centrally

### 17.2 Deployment order (each phase)

1. Deploy code with flag off  
2. Run migrations if any (forward-only, reversible `down()`)  
3. Enable flag in staging → run isolation suite  
4. Enable production gradually  
5. Monitor  

---

## 18. Risks and mitigations

| Risk | Level | Mitigation |
|---|---|---|
| Package unscoped when no tenant | High | Fail-closed middleware + wrapper trait |
| Double source of tenant context | High | Single TenantContext; legacy delegates |
| Admin accidentally scoped | High | Never auto-init on admin-api |
| Vendor MW gaps | High | Phase 6 before those modules get BelongsToTenant |
| Cache bootstrapper + database driver | High | Keep off until Redis tags |
| Global jobs under scopes | High | Fan-out rewrite before enabling scopes on those models |
| Octane / worker leakage | High | `end()` always; sequential job tests |
| Nullable hybrid tables | Med | Exclude from BelongsToTenant |
| Doc/roadmap claiming HasDomains + migrate:fresh | Med | This plan supersedes for stancl work |
| Unbounded composer `*` | Med | Pin `^3.10` |

---

## 19. Acceptance criteria (planning complete when…)

- [x] Package version/compatibility decided from lock + official docs  
- [x] Single-DB: Database bootstrapper + lifecycle jobs disabled in design  
- [x] Tenant bigint preserved; no UUID migration  
- [x] All modules/tables classified (Section 8)  
- [x] All guards/surfaces in middleware matrix (Section 9)  
- [x] Vendor/user M2M treated correctly (vendors M2M; users single FK)  
- [x] All ~50 jobs classified (Section 12)  
- [x] Raw SQL / validation / cache / schedules addressed  
- [x] Incremental rollout + rollback defined  
- [x] Uncertainties listed (Section 20)  
- [ ] *(Implement later)* Runtime config + pilot Faqs green  

---

## 20. Unresolved decisions / uncertainties

1. Production `.env` values for cache/queue/redis may differ from config defaults — verify before enabling Cache/Redis bootstrappers.  
2. Whether `"stancl/tenancy": "*"` was intentional prep — pin regardless.  
3. Exact S3/CDN key layout for FilesystemTenancyBootstrapper.  
4. Final product intent for `loyalty_tiers` and `order_gift_card_redemptions` nullability.  
5. Whether future storefront custom domains warrant `HasDomains` (separate ADR).  
6. Spec-kit `specs/001-platform-multitenancy` folder still missing — optional after this plan.  
7. `tenant_translations` column shape vs FK-only — verify at Phase 2.  

---

## 21. Final recommendation

**Yes — adopt `stancl/tenancy` v3.10.x for this existing single-DB marketplace**, primarily for:

1. Canonical tenant initialization and lifecycle events  
2. Fail-closed Eloquent scoping on **primary** tenant-owned models  
3. Queue (then optionally cache/filesystem) bootstrapping  
4. Validation helpers  

**Retain** custom vendor dual-scoping, JWT/RBAC, repository discipline, and explicit platform-admin central services. **Never** enable multi-database features.

**First implementation milestone (when you choose to implement):**  

1. Pin dependency + publish single-DB config (flag off)  
2. Adapt Tenant model to Contract without schema change  
3. Ship `TenantContext` + middleware shadow mode  
4. Migrate **Faqs** end-to-end with full isolation tests  

Do not big-bang BelongsToTenant across commerce/financial modules.

---

## 22. Research evidence index

**Inspected paths (non-exhaustive):**  
`composer.json`, `composer.lock`, `bootstrap/providers.php`, `bootstrap/app.php`, `config/auth.php`, `config/cache.php`, `config/queue.php`, `config/filesystems.php`, `config/database.php`, `phpunit.xml`, `modules_statuses.json`, `Modules/Tenant/App/Models/Tenant.php`, tenants migration, `app/Traits/ResolvesTenantContext.php`, `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php`, module RouteServiceProviders, `Modules/*/App/Jobs`, `documentation/multitenancy.md`, `documentation/ecommerce-roadmap.md`, `.specify/memory/*`, `specs/SPEC-KIT-BACKLOG.md`.

**Official docs cited:**  
https://tenancyforlaravel.com/ · https://tenancyforlaravel.com/docs/v3/single-database-tenancy · https://tenancyforlaravel.com/docs/v3/configuration · https://tenancyforlaravel.com/docs/v3/tenant-identification

**Out of scope for this file’s creation:** installing/configuring the package, editing PHP, running migrations/tests, writing separate `documentation/planning/*` files.
