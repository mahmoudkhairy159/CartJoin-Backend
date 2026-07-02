# AI Context

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

Use this file to understand the project before generating code, migrations,
tests, or documentation.

## What This Project Is

A **Laravel 12 modular monolith** for a **multitenant e-commerce SaaS platform**
using a single shared database. Multiple tenant businesses run independent
storefronts on shared infrastructure.

## Active Modules (Existing)

| Module | Namespace | Key Classes |
|---|---|---|
| Admin | `Modules\Admin` | `Admin`, `Role`, `AdminService`, `RoleService`, `PermissionService` |
| Area | `Modules\Area` | `Country`, `State`, `City` (all with translations) |
| ContactMessage | `Modules\ContactMessage` | `ContactMessage`, `ContactMessageReply`, `ContactMessageService` (int-backed `ContactMessageStatus` enum; admin + tenant + user surfaces) |
| Core | `Modules\Core` | `CoreConfig`, `Tag`, `Color`, `WorkingHour` (shared infrastructure; contact/support extracted to their own modules) |
| Currency | `Modules\Currency` | `Currency`, `CurrencyTranslation`, `CurrencyService` (global ISO 4217 catalog; Admin CRUD + read-only tenant/vendor/user) |
| Notification | `Modules\Notification` | `NotificationTopic`, `NotificationSubscription`, notification channels |
| SupportTicket | `Modules\SupportTicket` | `SupportTicket`, `SupportTicketMessage`, `SupportTicketAttachment`, `SupportTicketLink`, `SupportTicketService` (int-backed status/priority/visibility enums; admin + tenant + user surfaces) |
| Tenant | `Modules\Tenant` | `Tenant`, `TenantAdmin`, `TenantBranch`, `TenantRole` |
| User | `Modules\User` | `User`, `UserAuthProvider` |

## Commerce Modules (To Build)

Full phase-by-phase build order (canonical source: [`ecommerce-roadmap.md`](ecommerce-roadmap.md)):

```
Phase 1 (Catalog):      Category, Brand, Product, ProductVariant, Pricing, Address
Phase 2 (Vendor/Content): Vendor, VendorAdmin, Banner, FlashSale, FAQs, ContactMessage ✅ (implemented — see Active Modules)
Phase 3 (Shopping):     Wishlist, Cart, Coupon, Promotion
Phase 4 (Commerce):     Inventory, Order
Phase 5 (Finance):      Payment, Tax, Refund, Commission, SettlementPayout
Phase 6 (Fulfillment):  Shipping, ShippingProvider
Phase 7 (Storefront):   SEO, Storefront, Search
Phase 8 (Analytics):    CommerceReport, Dashboard
Phase 9 (Post-order):   Review, Return
Phase 10 (Rewards):     GiftCard, Loyalty, StoreCreditWallet
Phase 11 (Advanced):    PriceList + Product extensions
Phase 12 (i18n):        Currency ✅ (implemented — see Active Modules)
Phase 13 (Platform):    AuditLog, Webhook, MediaUpload, ImportExport,
                        MarketplaceOperations, Subscription
Phase 14 (Hardening):   RecommendationEngine, SupportTicket ✅ (implemented — see Active Modules), rate limits, CDN
```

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
| Notifications | `Modules\Notification\*` | Dispatch via existing notification infrastructure |
| Permission check | `$admin->hasPermission('key')` | Use in controller `authorize()` or FormRequest |
| ACL config | `config/acl.php` in each module | Defines permission keys for the permission seeder |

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

| Guard | Model | Table | Used on |
|---|---|---|---|
| `admin` | `Admin` | `admins` | Platform admin API routes |
| `tenant-admin` | `TenantAdmin` | `tenant_admins` | Tenant admin API routes |
| `vendor` | `VendorAdmin` | `vendor_admins` | Vendor admin API routes |
| `api` | `User` | `users` | User API routes |

## Route File Mapping

| File | Guard | Prefix |
|---|---|---|
| `admin-api.php` | `auth:admin-api` | `/api/admin/` |
| `tenant-api.php` | `auth:tenant-api` | `/api/tenant/` |
| `vendor-api.php` | `auth:vendor-api` | `/api/vendor/` |
| `user-api.php` | `auth:user-api` | `/api/user/` |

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
