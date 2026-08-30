# AI Context

## Tenancy implementation guardrails

- Resolve tenant identity only through `TenantContextInterface`; never from
  request input and never through a second module-specific resolver.
- Use `BelongsToCurrentTenant` only on classified non-null tenant-owned models;
  retain the centralized repository predicate as defence in depth.
- `Stancl\Tenancy\*` imports are restricted to the tenancy infrastructure,
  `Modules/Tenant/App/Models/Tenant.php`, configuration, and tenancy tests.
- Tenant jobs carry a non-null integer `tenantId` and use `TenantAwareJob`;
  central jobs implement `RunsWithoutTenancy`; global schedules fan out.
- Cross-tenant failure is the uniform 404 envelope. Vendor access additionally
  requires the approved `vendor_id` + tenant workspace relation.

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

Use this file to understand the project before generating code, migrations,
tests, or documentation.

## What This Project Is

A **Laravel 12 modular monolith** for a **multitenant e-commerce SaaS platform**
using a single shared database. Multiple tenant businesses run independent
storefronts on shared infrastructure.

## Active Modules (Existing)

> Canonical status source: [README.md → Module Status Matrix](README.md#module-status-matrix).
> 16 active modules + Notification (infra). Everything else is Scaffolded or Planned.

| Module | Namespace | Key Classes |
|---|---|---|
| Auth | `Modules\Auth` | Cross-cutting JWT login/refresh/password flows for all 4 guards (admin/tenant/vendor/user surfaces) |
| Admin | `Modules\Admin` | `Admin`, `Role`, `AdminService`, `RoleService`, `PermissionService` |
| User | `Modules\User` | `User`, `UserAuthProvider` (admin + tenant + user surfaces) |
| Tenant | `Modules\Tenant` | `Tenant`, `TenantBranch`, `TenantRole` |
| TenantAdmin | `Modules\TenantAdmin` | `TenantAdmin`, tenant-scoped roles/permissions (documented in `modules/tenant.md`) |
| Vendor | `Modules\Vendor` | `Vendor`, `TenantVendor` pivot (approval state machine), vendor documents, payout accounts, addresses (admin + tenant + vendor + user surfaces) |
| VendorAdmin | `Modules\VendorAdmin` | `VendorAdmin` (`auth:vendor-api` guard), vendor roles/permissions, tenant workspace switching |
| Area | `Modules\Area` | `Country` (optional `currency_id` → Currency), `State`, `City` (all with translations; admin CRUD + read-only on all surfaces) |
| Currency | `Modules\Currency` | `Currency`, `CurrencyTranslation`, `CurrencyService` (global ISO 4217 catalog; Admin CRUD + read-only tenant/vendor/user) |
| Tax | `Modules\Tax` | `Tax`, `TaxTranslation` (tenant-scoped rates; admin + tenant CRUD, vendor/user read-only) |
| Core | `Modules\Core` | `CoreConfig`, `Tag`, `Color`, `WorkingHour` (shared infrastructure; contact/support extracted to their own modules) |
| Brand | `Modules\Brand` | `Brand`, `BrandTranslation` (tenant-scoped; admin + tenant CRUD, vendor/user read-only; ships `vendor_acl.php`) |
| Category | `Modules\Category` | `Category`, `CategoryTranslation` (tenant-scoped trees, SEO; admin + tenant CRUD, vendor/user read-only) |
| FAQs | `Modules\Faqs` | `FaqCategory`, `Faq` with translations (admin + tenant + vendor + user surfaces) |
| ContactMessage | `Modules\ContactMessage` | `ContactMessage`, `ContactMessageReply`, `ContactMessageService` (int-backed `ContactMessageStatus` enum; admin + tenant + user surfaces) |
| SupportTicket | `Modules\SupportTicket` | `SupportTicket`, `SupportTicketMessage`, `SupportTicketAttachment`, `SupportTicketLink`, `SupportTicketService` (int-backed status/priority/visibility enums; admin + tenant + user surfaces) |
| Notification | `Modules\Notification` | `NotificationTopic`, `NotificationSubscription`, notification channels (infra — consumed by other modules) |

## Commerce Modules (To Build)

Full phase-by-phase build order (canonical source: [`ecommerce-roadmap.md`](ecommerce-roadmap.md)):

```
Phase 0 (Foundation):   ✅ done — conventions, guards, module skeletons
Phase 1 (Catalog):      Category ✅, Brand ✅, Product (incl. variants), Pricing
Phase 2 (Vendor/Content): Vendor ✅, VendorAdmin ✅, FAQs ✅, ContactMessage ✅, Banner, FlashSale
Phase 3 (Shopping):     Wishlist, Cart, Coupon, Promotion
Phase 4 (Commerce):     Inventory, Order
Phase 5 (Finance):      Payment, Tax ✅, Refund, Commission, SettlementPayout
Phase 6 (Fulfillment):  Shipping, ShippingProvider
Phase 7 (Storefront):   SEO, Storefront, Search
Phase 8 (Analytics):    Reports, Dashboard
Phase 9 (Post-order):   Review, Return (OrderReturn)
Phase 10 (Rewards):     GiftCard, Loyalty, Wallet
Phase 11 (Advanced):    PriceList + Product extensions
Phase 12 (i18n):        Currency ✅ (implemented — see Active Modules)
Phase 13 (Platform):    AuditLog, Webhook, Core import/export,
                        Subscription
Phase 14 (Hardening):   RecommendationEngine (deferred), SupportTicket ✅, rate limits, CDN
```

> Note: `project-overview.md` summarizes progress in a condensed 0–8 scheme;
> this 0–14 scheme in `ecommerce-roadmap.md` / `planning/00-index.md` is canonical.
> ✅ modules above are Active — see the Module Status Matrix.

## Reusable Patterns (Already Implemented)

| Pattern | Location | How to reuse |
|---|---|---|
| API response envelope | `app/Traits/ApiResponseTrait` | `use ApiResponseTrait` in controllers |
| File uploads | `app/Traits/UploadFileTrait` | `use UploadFileTrait` on models |
| EloquentFilter | `App\Filters\*Filter` per module | Apply `Filterable` trait on model |
| Translatable | `astrotomic/laravel-translatable` | Apply `Translatable` trait, define `$translatedAttributes` |
| Active scope | `app/Traits/HasActiveScope` | Apply `HasActiveScope` trait on models with `is_active` |
| Track user actions | `Modules\Core\App\Traits\TracksUserActionsTrait` | Apply on models with `created_by_id/type`, `updated_by_id/type` |
| Import preview | `app/Support/ImportPreviewService` | Use in import controllers before dispatching job |
| Typed config registry | `Modules\Core\App\Support\ConfigRegistry` + `Modules\Core\App\Enums\ConfigValueType` | Any key/value registry declared in a config file (`core_config`, `settings_registry.*`). Never call `config('...')` for a registry directly — go through `ConfigRegistry` so the unknown-key rule stays in one place |
| Registry-backed Form Request | `Modules\Core\App\Http\Requests\Concerns\ValidatesRegistryPayload` | `use` it, implement `registryPath()` + `registryUnknownKeyMessage()`, call `registryRules()` from `rules()` and `validateRegistryPayload()` from `withValidator()`. Gives per-key rules from the registry and a 422 (never a silent drop) on an unregistered key |
| Notifications | `Modules\Notification\*` | Dispatch via existing notification infrastructure |
| Permission check | `$admin->hasPermission('key')` | Use in controller `authorize()` or FormRequest |
| ACL config | `Modules/<Name>/config/acl.php` (admin keys), `tenant_acl.php` (tenant keys), `vendor_acl.php` (vendor keys — Brand, VendorAdmin so far) | Defines permission keys for the permission seeders; there is **no global** `config/acl.php` |

## Vendor Architecture Rules

- `vendors` table has **no `tenant_id`** — vendors are global organizations
- `vendor_admins` use the `auth:vendor-api` guard — a completely separate model/table from `User` and `TenantAdmin`
- A vendor can be approved on many tenants via `tenant_vendors` pivot
- Every `auth:vendor-api` request validates: `tenant_vendors WHERE vendor_id = auth.vendor_id AND tenant_id = X-Tenant-ID AND status = approved`
- Vendor queries are dual-scoped: `WHERE vendor_id = auth.vendor_id AND tenant_id = tenant('id')`
- Vendor login requires `tenant_id` parameter to establish workspace context
- Vendor admin can hold multiple active tokens for different tenants simultaneously

## Architecture Rules

1. `tenant_id` is NEVER read from the request body — always from `tenant()`
2. Every tenant-owned table has `tenant_id` with index
3. Controllers are thin: FormRequest → one service call → return resource
4. Business logic lives in Services; DB queries live in Repositories
5. Unique + exists validation rules always include `->where('tenant_id', tenant('id'))`
6. Orders are immutable after placement — totals, items, addresses are snapshots
7. Payment state arrives via signed webhooks only, never redirect callbacks
8. Inventory reservation uses atomic DB UPDATE to prevent oversell race conditions
9. Coupon eligibility is re-validated at checkout, not just at cart application
10. Flash sale price is resolved server-side in priority order: flash sale → tier → regular

## Guards

All four guards use JWT (`php-open-source-saver/jwt-auth`), defined in `config/auth.php`:

| Guard | Model | Table | Used on |
|---|---|---|---|
| `admin-api` | `Admin` | `admins` | Platform admin API routes |
| `tenant-api` | `TenantAdmin` | `tenant_admins` | Tenant admin API routes |
| `vendor-api` | `VendorAdmin` | `vendor_admins` | Vendor admin API routes |
| `user-api` | `User` | `users` | User API routes |

## Route File Mapping

| File | Guard | Prefix |
|---|---|---|
| `admin-api.php` | `auth:admin-api` | `/api/admin/v1/` |
| `tenant-api.php` | `auth:tenant-api` | `/api/tenant/v1/` |
| `vendor-api.php` | `auth:vendor-api` | `/api/vendor/v1/` |
| `user-api.php` | `auth:user-api` | `/api/user/v1/` |

The module `RouteServiceProvider` sets `api/{surface}`; each route file adds the
`v1` prefix and the `{surface}-api.` route-name namespace.

Controllers are organized by surface subfolder: `Http/Controllers/{Admin,Tenant,Vendor,User}/`.
The user surface folder is `User/` (renamed from the earlier `Api/` convention), so
user controllers live at `App/Http/Controllers/User/XController.php`. There is **no separate
`public-api.php`** surface — unauthenticated storefront routes live in `user-api.php` without
the `auth:user-api` middleware.

## Key Enum Values

| Enum | Values |
|---|---|
| Product type | `simple`, `variable` |
| Product status | `draft`, `active`, `inactive`, `archived` |
| Order status | `pending`, `confirmed`, `processing`, `shipped`, `delivered`, `cancelled`, `refund_requested`, `refunded` |
| Payment status | `pending`, `paid`, `failed`, `refunded`, `partial_refund` |
| Coupon type | `percentage`, `fixed`, `free_shipping` |
| Shipment status | `pending`, `picked`, `packed`, `dispatched`, `in_transit`, `delivered`, `returned` |
| Vendor status | `pending`, `approved`, `suspended`, `rejected` |
| Contact message status | int-backed tinyInteger: `1=new`, `2=in_review`, `3=replied`, `4=closed` (`ContactMessageStatus`) |
| Support ticket status | int-backed tinyInteger: `1=submitted`, `2=reviewing`, `3=resolved`, `4=rejected` (`SupportTicketStatus`) |
| Support ticket priority | int-backed tinyInteger: `1=low`, `2=normal`, `3=high`, `4=urgent` (`SupportTicketPriority`) |
| Support ticket visibility | int-backed tinyInteger: `1=public`, `2=internal` (`SupportTicketVisibility`) |
| Config value type | string-backed: `string`, `boolean`, `number`, `file` (`Modules\Core\App\Enums\ConfigValueType`). String-backed by exception — the value is persisted in the `type` VARCHAR of `core_configs`/`platform_settings` and echoed on published API responses. Shared by Core's `core_config` and Settings' `settings_registry`; `CoreConfig::TYPE_*` are aliases of it |

## Queue Names

`critical` (inventory, payment), `default` (notifications, email),
`exports` (CSV/Excel), `imports` (CSV/Excel), `maintenance` (snapshots, cleanup)

## Money Handling

- Store as `DECIMAL(10,2)` — never `float`
- PHP calculations use `bcmath` functions
- All totals calculated server-side — never trust client values

## Guardrails

- Never expose `tenant_id` in user-facing API resources
- Never store raw payment credentials — only encrypted references
- Return 404 (not 403) when a resource from another tenant is requested
- Use queued jobs for all imports, exports, notifications, payment processing
- All webhook endpoints must verify provider signatures before processing
- Re-validate coupon, stock, and prices at checkout, not just at cart
