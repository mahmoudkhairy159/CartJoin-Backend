# API Reference

> **Tenancy failure contract:** tenant resolution occurs after authentication
> and before route binding. Missing, malformed, unknown, suspended,
> non-member, unapproved-vendor, and claim-mismatch contexts all return the same
> 404 response envelope. Vendor module route groups are workspace-scoped except
> the explicitly global Area, Currency, and Auth surfaces.

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and planning must respect these relationships and enforce strict tenant isolation.

This document describes the **implemented** API surface. Run
`php artisan route:list` after local database setup for a complete runtime
route inventory. The Postman collections in [`postman/`](postman/) are the
authoritative, importable copy of every implemented endpoint — the per-surface
listings below are generated from those collections
(`node documentation/postman/_gen_apiref.cjs`), so endpoint, body, filter, and
enum documentation here mirrors the verified collections 1:1.

> **Implementation status (2026-08-22).** All **49** route-bearing modules are
> documented below — identity/RBAC, geo, core, notification, user management, the
> vendor portal, the full catalog, and the complete commerce spine (Cart, Order,
> Payment, Refund, OrderReturn, Shipping, ShippingProvider, Coupon, Promotion,
> Pricing, PriceList, Commission, SettlementPayout, Wallet, Loyalty, GiftCard,
> Webhook, Cms, Seo, Storefront, Review, RecommendationEngine, Search, Reports,
> Dashboard, AuditLog). Only **Invoice** and **Subscription** remain planned (no
> module folder). The per-request folder notes carry the validation rules,
> enum value tables, permission keys, and scoping contracts.

## Related record labels on the tenant API

Tenant dashboard responses include display fields alongside existing relation IDs.
Use IDs to address records and labels for display. Labels can be null or absent
when the related record is unavailable or the endpoint did not load it.

| Area | Display fields |
|---|---|
| Reviews, product questions, recommendations | `product_name` and, for reviews and questions, `user_name` |
| Coupon redemptions, returns, refunds and commissions | `order_number`, customer names where applicable, and purchase snapshot `product_name` and `sku` on related item rows |
| Invoices and credit notes | `user_name` on invoice details and `invoice_number` on credit note lists |
| Refunds and payouts | `payment_reference` and `settlement_number` where the related record has one |
| Gift cards and loyalty | `owner_name` on gift card details and compact `user` and `tier` summaries on loyalty account details |
| Inventory, flash sales and pricing | Location and branch names, variant SKUs or names, and the parent `product_id` where available |
| Price lists | `currency_code`, `user_group_name` and display fields on variant lines |
| Shipping rate quotes | `shipment_tracking_number` when a shipment has a tracking number |
| Commission rules, vendor addresses and payout accounts | Related labels and the current tenant's `tenant_vendor_id` for vendor navigation |

## How to read endpoints

- Paths are shown **after** the guard prefix. The full URL is `<base>/<path>`.
- Each guard has its own base prefix:
  - admin-api  → `/api/admin/v1/...`
  - tenant-api → `/api/tenant/v1/...`
  - user-api   → `/api/user/v1/...`
  - vendor-api → `/api/vendor/v1/...`
- Routes outside a guard prefix are shown with their full path (the inbound
  webhook receivers under `/api/webhooks/...`).
- `{id}`, `{tenantId}`, `{provider}` are URL path parameters.
- List endpoints show their supported **query filters** as `?key=` (camelCase
  keys where the module uses eloquentfilter, snake_case where the controller
  reads the query directly — the key spelling is exactly what the API reads).
- Write endpoints show their **body keys** in `{ ... }` — the exact FormRequest
  rule keys. `(file)` marks multipart file fields. `{locale}.field` expands to
  `en.field` / `ar.field` per supported locale.
- Common field conventions: login accepts **`identity`** (email or
  username/phone); password-reset/verify use **`code`** (not `otp`);
  change-password uses **`old_password`**; FCM uses **`token`** + **`device_id`**.
- **Enum convention:** most closed sets are int-backed with `1` as the first
  value — every listing states the real values inline. Recorded **string-enum
  exceptions**: OrderStatus/PaymentStatus/ShippingStatus (Order, Payment),
  PaymentGatewayProvider, CouponType, CouponRedemptionStatus,
  CommissionRuleType/Status, CommissionResolutionSource, and the Seo redirect
  `type` (HTTP codes 301/302).

## API Surfaces

| Surface | Route File | Auth | Base Prefix | # Endpoints |
|---|---|---|---|---|
| Platform Admin API | `admin-api.php` | `auth:admin-api` (JWT) | `/api/admin/v1/` | 375 |
| Tenant Admin API | `tenant-api.php` | `auth:tenant-api` (JWT) | `/api/tenant/v1/` | 459 |
| User API | `user-api.php` | `auth:user-api` (JWT) | `/api/user/v1/` | 160 |
| Vendor Admin API | `vendor-api.php` | `auth:vendor-api` (JWT) | `/api/vendor/v1/` | 128 |

> Counts from `php artisan route:list --json` on 2026-08-22 (1,122 surface
> routes + 10 unguarded platform routes such as `/`, `sitemap.xml`,
> `storage/{path}`, and the two inbound webhook receivers). Every surface route
> below is cross-checked against the live route list by
> `documentation/postman/_verify_routes.cjs` (no stale URLs) and
> `documentation/postman/_reverse_check.cjs` (no missing routes).

All four guards are JWT guards defined in `config/auth.php`. There is **no
separate public surface**: unauthenticated storefront routes (configs, geo
lookups, storefront BFF, CMS pages, search) live in `user-api.php`
without the `auth:user-api` middleware and resolve the tenant from the
authenticated claim, a validated `X-Tenant-ID` header, or the storefront domain.

## Response Envelope

All responses use `ApiResponseTrait`:

```json
// Success
{ "success": true, "statusCode": 200, "data": {...}, "message": "optional" }

// Paginated list  (the collection's own array key is "data" — see note below)
{ "success": true, "statusCode": 200, "data": { "data": [...], "pagination": { "total": 100, "per_page": 15, "current_page": 1, "last_page": 7, "from": 1, "to": 15 } } }

// Error
{ "success": false, "statusCode": 422, "message": "Validation failed", "errors": { "field": ["message"] } }
```

> **Pagination key (corrected 2026-08-15).** `ResourceCollection::toArray()` nests the rows under
> **`data`**, not `items` — verified across all 204 `*Collection.php` classes: **197 use `data`**,
> and only **two** use `items`:
> `Modules/Notification/App/resources/Shared/Notification/NotificationCollection.php` and
> `Modules/Loyalty/App/Http/Resources/User/LoyaltyTransactionCollection.php`. So the full path to
> a row array is `response.data.data[]` for almost every list endpoint, and
> `response.data.items[]` for those two. The `pagination` block also carries **`from`** and
> **`to`** (nullable when the page is empty), which this document previously omitted.
>
> API clients should normalize both shapes (`data.data ?? data.items`) rather than branching per
> endpoint. The two outliers are inconsistencies in the collections, not in the trait — unifying
> them on `data` would be a breaking change for existing consumers and is deliberately not done
> here.

---

## Exports and Imports

There are **several export contracts** in the codebase. Check the module's route listing before
integrating — the shape is not uniform.

### A. Asynchronous job (`POST` → 202)

Used by **Admins, Users, Tenants, Tenant Branches, Tenant Admins, Vendors, Vendor Admins**
(the queued Excel import/export resources, PERF-001) and by the finance/commerce
exports: **Loyalty** (`POST /loyalty/exports`), **Wallet**
(`POST /wallet/exports`), and **Reports** (`POST /reports/{type}/export`).

```
POST   /{resource}/export                     → 202 Accepted  { job_id, ... }
GET    /{resource}/export/{job}/status
GET    /{resource}/export/{job}/download      → streams the workbook
POST   /{resource}/import                     (multipart)
POST   /{resource}/import/validate            → 202 Accepted  { job_id, ... }   (queued dry run)
GET    /{resource}/import/validate/{job}/status
```

Commission and Settlement CSVs use `POST /{commissions|settlements}/export`,
`GET /{commissions|settlements}/exports/{id}` and the matching `/download` route.
They return a job ID on 202 and a private, authenticated CSV when ready.
[Finance statement API contract](modules/settlement-payout.md#private-finance-statement-downloads)

Dispatch returns **202**, not 200 — the workbook is never generated inside the request. Status
payload (`AdminService::showExportJob()`):

```json
{
  "job_id": "<public_id>",
  "status": "QUEUED|PROCESSING|COMPLETED|FAILED|EXPIRED",
  "requested_at": "...",
  "completed_at": "...",
  "expires_at": "...",
  "row_count": 1234,
  "preview": { },
  "error": "..."
}
```

- `status` is the **enum name string**, not the int backing value
  (`AdminExportJobStatus`: 1 QUEUED, 2 PROCESSING, 3 COMPLETED, 4 FAILED, 5 EXPIRED).
- `expires_at` and `row_count` (export jobs) / `preview` (import-validate jobs) appear only when
  `COMPLETED`. `error` appears only when `FAILED`.
- **Completed jobs expire.** Tenant Admin status polling reports `EXPIRED` and omits result data;
  download then returns a not-found envelope. Clients must offer a re-run rather than a dead link.
- Jobs are owner-scoped: another requester's job id resolves to a 404-style not-found envelope.
- Polling routes exist for admins, users, tenants, tenant-branches, tenant-admins, and vendors (see the
  `Export/Import Job Polling` section under Admin and the `Users / Import-Export Jobs` section
  under Tenant). **Vendor Admins still dispatch export jobs without polling routes on their own
  surfaces.**
- Loyalty/Wallet/Settlement exports are polled through their own `GET /{module}/exports/{id}`
  endpoints (UUID public ids), not the generic `{job}` shape.

### B. Synchronous download (`GET`)

Used by **Area (countries/states/cities), AuditLog (JSON, capped 10k rows), Brand, Category,
Coupon, Faqs, SupportTicket, Tax, Products (tenant), Orders (tenant)**.

```
GET    /{resource}/export                     → streams the file directly (or JSON for audit-logs)
```

No job, no polling — except **tenant Orders**, whose `GET /orders/export` applies the list filters
but returns `{ job_id }` for a queued workbook (a GET-to-job hybrid). Several exports are
rate-limited — `coupons` is `throttle:10,1`, so clients
should surface **429** as a cooldown rather than a failure.

### C. Reports

A third variant with its own path shape:

```
POST   /reports/{type}/export                 → job  ({type} ∈ revenue|orders|inventory|coupons|payments|shipping|products|users|refunds|profit)
GET    /reports/exports/{jobId}
GET    /reports/exports/{jobId}/download      → private JSON attachment (actor-bound, exact 24h expiry)
```

> Downloads are authenticated API streams served with `Cache-Control: private,
> no-store` — no unsigned storage URL is published.

Coupon snapshots add `data.campaigns` with reserved and confirmed uses,
confirmed discount costs and settled refunds by code and currency.
Store and platform snapshots also include `data.campaign_vendors`.
Generated codes carry `batch_id` and `batch_name`. `data.batches` groups
their activity by batch and currency. Store and platform snapshots include
`data.batch_vendors` for the seller breakdown.
Coupon exports regenerate the requested snapshot in the queue, with the
same guard and scope as the export. See the [coupon report definitions](modules/reports.md#registered-report-types).

---

## Admin API  `/api/admin/v1/`

> Actor: platform admin. Auth via `{{adminToken}}` (guard `admin-api`) plus the
> `permission:<key>` middleware stated per section. The admin is **global**: for
> tenant-scoped resources, `tenantId` is a query filter (lists) or an explicit body
> field (writes where noted) — the sanctioned Principle-I exception for this surface.

### Auth

```
POST   /auth/login  { identity, password }
POST   /auth/logout
POST   /auth/refresh-token
GET    /auth/get-info
POST   /auth/update-info  { name, username, email, phone }
POST   /me/update-fcm-token  { token, device_id }
GET    /me/get-fcm-token
POST   /me/change-password  { old_password, password, password_confirmation }
DELETE /me/account
POST   /forgot-password  { email }
POST   /resend-otp-code  { email }
POST   /verify-otp-code  { email, code }
POST   /reset-password  { email, code, password, password_confirmation }
```

### Permissions & Roles

```
GET    /permissions
GET    /roles  ?search=&per_page=&sortBy=&sortDirection=
GET    /roles/list-dropdown
GET    /roles/list
GET    /roles/{id}
POST   /roles  { {locale}.name, {locale}.description, permission_type, permissions[] }
PUT    /roles/{id}  { {locale}.name, permission_type, permissions[] }
DELETE /roles/{id}
```

> **`permission_type` is asymmetric.** On **write** the `RolePermissionTypeCast` accepts either
> the string (`all` / `custom`) or the int. On **read** the cast always returns the
> `RolePermissionType` enum, which serializes to its **int** backing value: **`1 = ALL`,
> `2 = CUSTOM`**. So `POST` may send `"all"`, but the role in the response — including the
> `role` embedded in every login/`get-info` payload — carries `"permission_type": 1`. Clients
> must compare against the int, not the string.
>
> `permissions` is an `array` cast: a flat list of permission-key strings, or `null`. When
> `permission_type` is `ALL`, `Admin::hasPermission()` returns true for every key regardless of
> the array's contents.
>
> List sort: `sortBy` / `sortDirection` (`asc`|`desc`; aliases `sort_by` / `sort_direction`).
> Roles allow `id`, `name` (current locale), `permission_type`, `admins_count`, `created_at`,
> `updated_at`. Default `created_at desc`. Unknown columns are ignored.

### Admins

```
GET    /admins  ?search=&isActive=&roleId=&blocked=&per_page=&sortBy=&sortDirection=
GET    /admins/list-dropdown
GET    /admins/{id}
POST   /admins  { name, username, email, phone, birth_date, is_active, blocked, role_id, password, password_confirmation }
PUT    /admins/{id}  { name, email, phone, is_active, blocked, role_id }
DELETE /admins/{id}
POST   /admins/{id}/deactivate
POST   /admins/{id}/reactivate
POST   /admins/{id}/toggle-status
POST   /admins/export
POST   /admins/import  { file (file) }  (multipart)
POST   /admins/import/validate  { file (file) }  (multipart)
```

> StoreAdminRequest: name, username, email, phone (+), birth_date, is_active, blocked, role_id, password, password_confirmation, image (multipart). Update is multipart when uploading image.
>
> List sort: `sortBy` / `sortDirection` (`asc`|`desc`; aliases `sort_by` / `sort_direction`).
> Admins allow `id`, `name`, `username`, `email`, `phone`, `is_active`, `blocked`, `role_id`,
> `last_login_at`, `created_at`, `updated_at`. Default `created_at desc`. Unknown columns are ignored.

### Users

```
GET    /users  ?search=&isActive=
GET    /users/list-dropdown
GET    /users/tenant/{tenantId}
GET    /users/{id}
POST   /users  { name, username, email, phone, password, password_confirmation, is_active, blocked, tenant_id }
PUT    /users/{id}  { name, email, phone, password, password_confirmation, is_active, blocked }
DELETE /users/{id}
POST   /users/{id}/toggle-is-active
POST   /users/{id}/restore-account
POST   /users/export
POST   /users/import  { file (file) }  (multipart)
POST   /users/import/validate  { file (file) }  (multipart)
```

> StoreUserRequest requires tenant_id. Password is strong-regex (min 8, upper/lower/digit/symbol).

### Tenants

```
GET    /tenants  ?search=&isActive=
GET    /tenants/list-dropdown
GET    /tenants/{id}
POST   /tenants  { {locale}.name, code, type, is_active, email, phone }
PUT    /tenants/{id}  { {locale}.name, type, is_active, email, phone }
DELETE /tenants/{id}
PUT    /tenants/{id}/toggle-is-active
PUT    /tenants/update-working-hours/{id}  { working_days[{ day, is_open, slots }] }
PUT    /tenants/update-owners/{id}  { owner_ids[] }
POST   /tenants/export
POST   /tenants/import  { file (file) }  (multipart)
POST   /tenants/import/validate  { file (file) }  (multipart)
```

> StoreTenantRequest: {locale}.name (required), code, type (TenantTypeEnum), is_active, email, phone (+), image. type is integer per TenantTypeEnum.

### Tenant Admins

```
GET    /tenant-admins  ?search=&tenantId=&roleId=&isActive=&blocked=&deletedByUser=&per_page=&sortBy=&sortDirection=
GET    /tenant-admins/list-dropdown
GET    /tenant-admins/tenant/{tenantId}
GET    /tenant-admins/{id}
POST   /tenant-admins  { tenant_id, role_id, name, username, email, phone, password, password_confirmation, is_active, blocked }
PUT    /tenant-admins/{id}  { role_id, name, email, phone, is_active, blocked }
DELETE /tenant-admins/{id}
POST   /tenant-admins/{id}/deactivate
POST   /tenant-admins/{id}/restore-account
POST   /tenant-admins/export
GET    /tenant-admins/export/{job}/status
GET    /tenant-admins/export/{job}/download
POST   /tenant-admins/import  { file (file) }  (multipart)
POST   /tenant-admins/import/validate  { file (file) }  (multipart)
GET    /tenant-admins/import/validate/{job}/status
```

> Admin list rows contain `id`, `tenant_id`, `role_id`, `name`, `email`, `image_url`,
> `is_active`, `blocked`, `is_owner`, `deleted_by_user_at`, `created_at`, `updated_at`, and the
> loaded `role`/`tenant` summaries. `username`, `phone`, and `birth_date` are detail-only and are
> absent from list rows. `deletedByUser=1|0` filters the same `deleted_by_user_at` field used by
> the Restore action. Sorting accepts `sortBy` / `sortDirection` and the snake_case aliases
> `sort_by` / `sort_direction`; this controller allowlists `id`, `created_at`, and `updated_at`.
>
> Export dispatch returns **202 Accepted** with `{ job_id, status: "QUEUED", estimated_count }`.
> Poll the export status route until `COMPLETED`, then download the XLSX. Import validation queues
> a dry-run preview; poll its status route and read `preview` from the completed payload. Status
> values are enum names (`QUEUED`, `PROCESSING`, `COMPLETED`, `FAILED`, `EXPIRED`). Jobs are scoped
> to the platform admin that dispatched them; another admin receives no job data. A completed job
> whose `expires_at` has passed reports `EXPIRED`, removes its stored artifact, and cannot download.

### Tenant Permissions & Roles

```
GET    /tenant-permissions
GET    /tenant-roles
GET    /tenant-roles/all  ?search=&tenantId=
GET    /tenant-roles/{id}
POST   /tenant-roles  { {locale}.name, {locale}.description, permission_type, permissions[] }
PUT    /tenant-roles/{id}  { {locale}.name, permission_type, permissions[] }
DELETE /tenant-roles/{id}
```

> `/tenant-roles/all` applies `tenantId` through `TenantRoleFilter::tenantId()` and returns the
> lean `BaseTenantRoleResource` collection (`id`, `name`, `description`, `permission_type`, and
> conditional `admins_count`). It omits timestamps and translations and remains gated by
> `tenant-roles.show`.

### Tenant Branches

```
GET    /tenant-branches
GET    /tenant-branches/list-dropdown
GET    /tenant-branches/tenant/{tenantId}
GET    /tenant-branches/{id}
POST   /tenant-branches  { {locale}.name, tenant_id, address{ {locale}.address, type, phone, latitude, longitude, city_id, state_id, country_id, postal_code }, phone, email }
PUT    /tenant-branches/{id}  { {locale}.name, address{ {locale}.address, type, phone, latitude, longitude, city_id, state_id, country_id, postal_code }, phone, email }
DELETE /tenant-branches/{id}
POST   /tenant-branches/export
POST   /tenant-branches/import  { file (file) }  (multipart)
POST   /tenant-branches/import/validate  { file (file) }  (multipart)
```

> **Branch address.** `BranchAddress.address` is translatable
> (`branch_address_translations`). Writes nest it per locale under `address`
> (`address.en.address`). Non-translatable write fields on the same object:
> `type` (`BranchAddressType` 1–4), `phone`, `latitude`, `longitude`, `city_id`,
> `state_id`, `country_id`, `postal_code`. The former `label` field was
> removed. Reads return the current-locale `address`, a locale-keyed
> `address.translations` map, and when loaded nested `city` / `state` /
> `country`. `tenant_id` is create-only — `UpdateTenantBranchRequest` has no
> rule for it and ignores it. `translations` on a branch (and on its address)
> is a **locale-keyed object**, `{"en": {...}, "ar": {...}}`, not a list.

### Currencies

```
GET    /currencies  ?search=&code=&isActive=&createdBy=&updatedBy=
GET    /currencies/list-dropdown
GET    /currencies/{id}
POST   /currencies  { {locale}.name, code, symbol, exchange_rate, is_active }
PUT    /currencies/{id}  { {locale}.name, code, symbol, exchange_rate, is_active }
DELETE /currencies/{id}
POST   /currencies/{id}/activate
POST   /currencies/{id}/deactivate
```

> Platform-level ISO 4217 reference data (not tenant-scoped). StoreCurrencyRequest: {locale}.name (required per supported locale), code (regex /^[A-Z]{3}$/, unique), symbol?, exchange_rate? (decimal:0,6, relative to USD), is_active?. created_by/updated_by stamped from auth (never sent). Currency is never hard-deleted in practice — deactivate via is_active=0; DELETE permitted for cleanup of an unreferenced row.

### Geo / Areas

```
GET    /area/countries  ?search=&isActive=&currencyId=&per_page=
GET    /area/countries/list-dropdown  ?search=&isActive=&currencyId=
GET    /area/countries/{country}
POST   /area/countries  { en{ name }, ar{ name }, code, phone_code, currency_id, longitude, latitude, is_active }
PUT    /area/countries/{country}  { en{ name }, ar{ name }, code, phone_code, currency_id, longitude, latitude, is_active }
PATCH  /area/countries/{id}/toggle-is-active
GET    /area/countries/export  ?search=&isActive=&currencyId=
DELETE /area/countries/{country}
GET    /area/states  ?search=&isActive=&code=&countryId=&per_page=
GET    /area/states/list-dropdown  ?search=&isActive=&countryId=
GET    /area/states/country/{country_id}
GET    /area/states/{state}
POST   /area/states  { en{ name }, ar{ name }, country_id, longitude, latitude, code, is_active }
PUT    /area/states/{state}  { en{ name }, ar{ name }, country_id, longitude, latitude, code, is_active }
PATCH  /area/states/{id}/toggle-is-active
GET    /area/states/export  ?search=&isActive=&countryId=
DELETE /area/states/{state}
GET    /area/cities  ?search=&isActive=&countryId=&stateId=&per_page=
GET    /area/cities/list-dropdown  ?search=&isActive=&countryId=&stateId=
GET    /area/cities/country/{country_id}
GET    /area/cities/state/{state_id}
GET    /area/cities/{city}
POST   /area/cities  { en{ name }, ar{ name }, country_id, state_id, longitude, latitude, is_active }
PUT    /area/cities/{city}  { en{ name }, ar{ name }, country_id, state_id, longitude, latitude, is_active }
PATCH  /area/cities/{id}/toggle-is-active
GET    /area/cities/export  ?search=&isActive=&countryId=&stateId=
DELETE /area/cities/{city}
```

> Platform-wide geography reference data — global, NOT tenant-scoped (no tenant_id column, by design). Full CRUD on the admin surface.
> 
> Permissions (config/acl.php): {countries,states,cities}.{show,create,update,destroy,export}.
> show also gates list-dropdown; update also gates toggle-is-active. countries.export was missing
> from the catalog until 023-area-audit — the route always carried the middleware, so it denied
> every admin unconditionally.
> 
> Store/Update bodies are nested per supported locale ({"en":{"name":""},"ar":{"name":""}}) —
> name is required for EVERY locale returned by core()->getSupportedLanguagesKeys(). countries.code
> is unique; states.code is nullable; longitude/latitude are required strings; is_active is in:0,1.
> countries.currency_id is optional (nullable|exists:currencies,id). List/show eager-load
> currency and return currency_id plus nested currency (BaseCurrencyResource) or null.
> country_id/state_id must exist. Update requests carry the same rule set as store.
> 
> Admin reads bypass App\Scopes\ActiveScope, so inactive rows ARE visible here (unlike the
> tenant/vendor/user surfaces). Country filters: search (translated name LIKE), isActive,
> currencyId. State/city filters: search, isActive, code (states), countryId, stateId.
> Export streams an xlsx via BaseExportFile and accepts the same filters; it returns a 400
> JSON envelope when the filtered set is empty. Countries export includes a Currency Code column.

### Core (Dashboard, Config, Tags, Colors)

```
GET    /configs
PUT    /configs
GET    /configs/tenant-terms
GET    /configs/client-terms
GET    /tags
GET    /tags/list-dropdown
GET    /tags/{id}
POST   /tags  { name, is_active }
PUT    /tags/{id}  { name, is_active }
DELETE /tags/{id}
GET    /colors
GET    /colors/list-dropdown
GET    /colors/{id}
POST   /colors  { code, {locale}.title }
PUT    /colors/{id}  { code, {locale}.title }
DELETE /colors/{id}
```

> Core is platform-wide reference data — Colors, Tags and CoreConfig are NOT tenant-scoped.
> Configs: UpdateCoreConfigRequest validates keys dynamically against config(core_config) —
> send only the keys you want to change. Permissions: configs.show (index), configs.update (PUT).
> tenant-terms / client-terms are unauthenticated (no guard) and return the localized
> privacy_policy / terms_of_services / cancellation_policy trio for the current locale.
> 
> Tags: NOT translatable — StoreTagRequest takes a plain `name` (unique on tags.name) plus
> is_active (in:1,0). created_by/updated_by are stamped from auth. Permissions: tags.{show,create,update,destroy}.
> 
> Colors: translatable via {locale}.title (required per supported locale: en, ar) plus `code`
> (the swatch value, e.g. #000000). Permissions: colors.{show,create,update,destroy}.

### Support Tickets

```
GET    /support-tickets  ?search=&status=&priority=&tenantId=&creatorType=&creatorId=&assignedType=&assignedId=&reviewedBy=
GET    /support-tickets/export
GET    /support-tickets/{id}
PUT    /support-tickets/{id}  { response, status, priority, assigned_id, assigned_type }
PATCH  /support-tickets/{id}  { response, status, priority, assigned_id, assigned_type }
```

> status/priority are int-backed tinyInteger enums. SupportTicketStatus: 1=submitted, 2=reviewing, 3=resolved, 4=rejected. SupportTicketPriority: 1=low, 2=normal, 3=high, 4=urgent. reviewed_by/reviewed_at stamped when response or status is supplied. PATCH is a verb alias of the same PUT update (identical UpdateSupportTicketRequest).

### FAQs

```
GET    /faqs  ?search=&isActive=&tenantId=&faqCategoryId=
GET    /faq-categories/list-dropdown
PUT    /faqs/reorder  { ids[] }
GET    /faqs/export
GET    /faqs/{id}
POST   /faqs  { {locale}.question, {locale}.answer, tenant_id, faq_category_id, sort_order, is_active }
PUT    /faqs/{id}  { {locale}.question, {locale}.answer, faq_category_id, sort_order, is_active }
PATCH  /faqs/{id}/toggle-is-active
DELETE /faqs/{id}
GET    /faq-categories  ?search=&isActive=&tenantId=
GET    /faq-categories/{id}
POST   /faq-categories  { {locale}.name, tenant_id, sort_order, is_active }
PUT    /faq-categories/{id}  { {locale}.name, sort_order, is_active }
PATCH  /faq-categories/{id}/toggle-is-active
GET    /faq-categories/export
DELETE /faq-categories/{id}
```

> FAQs are tenant-scoped. Admin is global — tenant_id must be supplied on create (StoreFaqRequest/StoreFaqCategoryRequest). {locale}.question + {locale}.answer required per supported locale (en, ar). is_active is tinyInteger (0/1). reorder accepts an ordered ids array and rewrites sort_order. toggleIsActive flips is_active. faq_category_id is nullable.

### Brands

```
GET    /brands  ?search=&isActive=&tenantId=&websiteUrl=
GET    /brands/list-dropdown  ?search=&isActive=&tenantId=
GET    /brands/export
GET    /brands/{id}
POST   /brands  { en.name, ar.name, en.description, ar.description, tenant_id, website_url, sort_order, is_active, image (file) }  (multipart)
PUT    /brands/{id}  { en.name, ar.name, en.description, ar.description, website_url, sort_order, is_active, image (file) }  (multipart)
PATCH  /brands/{id}/toggle-is-active
DELETE /brands/{id}
```

> Brands are tenant-scoped. Admin is global — tenant_id must be supplied on create (StoreBrandRequest). {locale}.name required per supported locale (en, ar); {locale}.description optional. slug auto-generated by eloquent-sluggable. image is a multipart file upload (logo). website_url nullable URL. is_active is tinyInteger (0/1). toggleIsActive flips is_active.

### Categories

```
GET    /category/categories  ?search=&isActive=&tenantId=&parentId=&dateRange=
GET    /category/categories/list-dropdown  ?search=&isActive=&tenantId=&parentId=
GET    /category/categories/tree  ?tenant_id=
GET    /category/categories/export
GET    /category/categories/{id}
POST   /category/categories  { en.name, ar.name, en.slug, ar.slug, en.meta_title, ar.meta_title, en.meta_description, ar.meta_description, en.description, ar.description, tenant_id, parent_id, sort_order, is_active, image (file), icon (file) }  (multipart)
PUT    /category/categories/{id}  { en.name, ar.name, en.slug, ar.slug, en.meta_title, ar.meta_title, en.meta_description, ar.meta_description, en.description, ar.description, parent_id, sort_order, is_active, image (file), icon (file) }  (multipart)
PATCH  /category/categories/{id}/toggle-is-active
DELETE /category/categories/{id}
```

> Categories are tenant-scoped and self-referencing (parent_id, adjacency list). Admin is global — tenant_id must be supplied on create (StoreCategoryRequest). {locale}.name + {locale}.slug required per supported locale (en, ar), unique per (tenant, locale, slug); {locale}.meta_title/meta_description/description optional. parent_id nullable, must reference an existing category (and not itself on update). image/icon are multipart file uploads. is_active is tinyInteger (0/1). toggleIsActive flips is_active. tree returns the nested subtree (any depth) for ?tenant_id=...

### Taxes

```
GET    /taxes  ?search=&isActive=&tenantId=&countryId=
GET    /taxes/list-dropdown
GET    /taxes/export
GET    /taxes/{tax}
POST   /taxes  { {locale}.name, tenant_id, code, rate, country_id, is_active }
PUT    /taxes/{tax}  { {locale}.name, tenant_id, code, rate, country_id, is_active }
PATCH  /taxes/{id}/toggle-is-active
DELETE /taxes/{tax}
```

> Taxes are tenant-scoped. Admin is global — tenant_id must be supplied on create (StoreTaxRequest). {locale}.name required per supported locale (en, ar). code is unique (max 50, e.g. VAT, GST, SALES_US). rate is decimal(8,4) percentage (0-100). country_id is nullable FK to countries. is_active is tinyInteger (0/1). toggleIsActive flips is_active. Export streams an xlsx via the TaxesExport (BaseExportFile).

### Products (cross-tenant moderation)

Publication review now has a dedicated contract on both Admin and Tenant surfaces.
`GET /product/products/{id}/review` returns revision, content fingerprint, safe
current/submitted snapshots, advisory publication requirements and immutable
receipts. `GET /product/products/{id}/review/events?before_id=...` reads older
receipts (maximum100). `POST /product/products/{id}/publish` and `/reject` require
`catalog.products.publish` and a body containing `idempotency_key` (UUID),
`expected_revision`, `content_fingerprint` and `message` (10–4000 trimmed
characters). `/unpublish` requires the same publisher permission and an empty
body. Reject only applies while Under review; it returns Draft with a reason.
Identical interrupted retries reuse their original receipt; changed-body or
stale revision/content returns409. Scope and actor keys are rejected422.
Generic external-offer edits and imports cannot approve publication. Reviewed
product removal archives its offer. See [Product review rules](modules/product.md#product-publication-review).

```
GET    /product/products  ?search=&status=&type=&tenantId=&vendorId=&brandId=&categoryId=&isFeatured=&dateRange=
GET    /product/products/{id}
POST   /product/products  { tenant_id, {locale}.name, type, status, sku, slug, weight_unit }
PUT    /product/products/{id}  { tenant_id, {locale}.name, type, status, sku, slug, weight_unit }
DELETE /product/products/{id}
```

> Cross-tenant catalog moderation. Admin is global — tenant_id MUST be supplied on create/update (StoreProductRequest admin variant). type ∈ ProductType (1=simple, 2=variable). status ∈ ProductStatus (1=draft, 2=active, 3=inactive, 4=archived, 5=under_review). weight_unit ∈ WeightUnit (1=g, 2=kg, 3=lb). Permissions: catalog.products.show (index/show), catalog.products.destroy (delete). Variants, images, attributes and pricing have NO admin surface — they live under tenant-api / vendor-api / user-api.

### Flash Sales (cross-tenant moderation)

```
GET    /flash-sales  ?search=&tenantId=&status=&dateRange=
GET    /flash-sales/{id}
PUT    /flash-sales/{id}  { en{ name, slug, description }, ar{…}, starts_at, ends_at }
POST   /flash-sales/{id}/moderate  { action: end|cancel, reason }
```

Cross-tenant inspection and metadata edits use `flash-sales.show` and `flash-sales.update`. The audited moderation action uses `flash-sales.moderate` and stops new claims while the existing allocations remain eligible to settle.

### Banners (cross-tenant moderation)

```
GET    /banners  ?search=&isActive=&tenantId=&placement=&dateRange=
GET    /banners/{id}
POST   /banners  (include tenant_id)
PUT    /banners/{id}  (JSON)
POST   /banners/{id}  (multipart with _method=PUT)
PATCH  /banners/{id}/toggle-is-active
DELETE /banners/{id}
```

Platform admins supply a validated `tenant_id` on create. The tenant stays fixed
on update. Content, placement, schedule, and file fields follow the [Tenant Banner
contract](#banners-tenant). Permissions are `banners.show`, `banners.create`,
`banners.update`, and `banners.destroy`.

### Coupons

```
GET    /coupons  ?search=&tenantId=&type=&isActive=&active=&firstOrderOnly=&valueRange=&dateRange=&per_page=
POST   /coupons  { {locale}.name, {locale}.description, tenant_id, code, type, value, min_order_amount, max_discount_amount, usage_limit_global, usage_limit_per_user, is_active, is_stackable, first_order_only, starts_at, ends_at, product_ids[], category_ids[] }
GET    /coupons/{id}
PUT    /coupons/{id}  { {locale}.name, currency_id, code, type, value, is_active, is_stackable, first_order_only, starts_at, ends_at, product_ids[], category_ids[] }
DELETE /coupons/{id}
GET    /coupons/{id}/redemptions  ?search=&userId=&orderId=&status=&amountRange=&dateRange=&per_page=
GET    /coupons/export  ?search=&tenantId=&type=&isActive=&active=&expired=&firstOrderOnly=&valueRange=&dateRange=
```

> Platform administrators select the tenant during coupon creation. The coupon
> retains that tenant for its lifetime, including product and category restrictions.
> 
> Guard admin-api. Permissions: coupons.show (index/show), coupons.create, coupons.update,
> coupons.destroy, coupons.redemptions.show, coupons.export.
> 
> type is a STRING enum (CouponType): percentage | fixed | free_shipping — documented exception to
> the int-backed convention, matching the coupons.type column. value: required numeric min 0, and
> <= 100 when type=percentage (422 otherwise). code: max 64, regex ^[A-Za-z0-9_-]+$, uppercased
> server-side, unique per tenant. {locale}.name required per supported locale (en, ar).
> is_active (required) / is_stackable / first_order_only: in:0,1. starts_at/ends_at nullable dates
> (ends after starts). usage_limit_global/usage_limit_per_user: integer min 1.
> min_order_amount/max_discount_amount: nullable numeric min 0.
> 
> List filters (camelCase, whitelisted in CouponController): search (code/name/slug), tenantId,
> type, isActive, active (is_active=1 AND window live now), firstOrderOnly, valueRange[min,max],
> dateRange[from,to]; per_page default 10. Export accepts the same set PLUS expired (window closed)
> and streams an xlsx (throttled 10/min), returning a 400 JSON envelope when the set is empty.
> 
> DELETE is refused 422 when the coupon has any redemptions (financial history). Redemption status:
> pending | confirmed | released (string enum; released does not count against usage caps).

### Reviews (cross-tenant oversight)

```
GET    /reviews  ?search=&status=&tenantId=&productId=&userId=&rating=&isVerifiedPurchase=&dateRange=&per_page=
GET    /reviews/{review}
DELETE /reviews/{review}
```

> Cross-tenant abuse-pattern oversight over product reviews — read-mostly by design: moderation
> decisions belong to the tenant; the platform only takes content down marketplace-wide.
> 
> Guard admin-api. Permissions: reviews.show (index/show), reviews.reject (destroy — the takedown).
> 
> status is an int-backed tinyInteger enum (ReviewStatus): 1 = Pending, 2 = Approved,
> 3 = Rejected, 4 = Hidden. DELETE is a platform-level takedown: it hides the review from every
> storefront (status -> hidden) without deleting the underlying data.
> 
> List filters (camelCase, via ReviewFilter): search (title/body/author name/email), status,
> tenantId, productId, userId, rating (1-5), isVerifiedPurchase (bool), dateRange[from,to];
> per_page default 15. Show loads images + responses.

### SEO Oversight

```
GET    /seo/redirects  ?search=&tenantId=&type=&isActive=&dateRange=&per_page=
GET    /seo/redirects/{redirect}
GET    /seo/meta  ?search=&tenantId=&entityType=&entityId=&noindex=&dateRange=&per_page=
```

> Read-only cross-tenant oversight of tenant SEO data — mutations are the tenant's responsibility
> and live on the tenant surface; the admin surface only reads.
> 
> Guard admin-api. Permissions: seo.redirects.show (redirect index/show), seo.meta.show (meta index).
> 
> Redirect type is int-backed but carries real HTTP codes (recorded convention exception):
> 301 = Moved Permanently, 302 = Found. Meta entityType (SeoEntityType): 1 = Product,
> 2 = Category, 3 = Page, 4 = Brand. noindex is boolean.
> 
> Filters (camelCase): redirects — search (from_path/to_path), tenantId, type, isActive,
> dateRange[from,to]; meta — search (title/canonical_url), tenantId, entityType, entityId,
> noindex, dateRange[from,to]. per_page default 15 on both lists.

### Storefront Settings

```
GET    /storefront/settings  ?tenant_id=
```

> Read-only platform-admin oversight of any tenant's storefront settings (REQ-073-001). The tenant
> is selected via the required ?tenant_id= query param — a sanctioned Principle-I exception for the
> platform-admin surface (matching Banner / Settings). Missing or non-positive tenant_id returns 422.
> 
> Guard admin-api. Permission: storefront.settings.show. No write routes exist on this surface.
> 
> Response carries announcement bar (enabled/text/url), maintenance mode + message, cookie consent,
> footer copyright, social_links, custom_css, favicon/logo/og-default image URLs and the home_config
> section block.

### Search Query Log

```
GET    /search/query-log  ?tenantId=&zeroResultsOnly=&dateRange=&per_page=
```

> Cross-tenant search analytics: what customers searched across every tenant's storefront,
> optionally narrowed to one tenant (REQ-037-005). Useful for spotting dead-end queries worth
> improving indexing or merchandising for.
> 
> Guard admin-api. Permission: search-query-log.show.
> 
> Filters (camelCase, whitelisted in SearchController): tenantId, zeroResultsOnly (bool — filters
> to result_count = 0), dateRange[from,to] (must be an array); per_page default 15.

### Audit Logs

```
GET    /audit-logs  ?search=&tenantId=&event=&subjectType=&subjectId=&causerType=&causerId=&dateRange=&per_page=
GET    /audit-logs/{id}
GET    /audit-logs/export  ?search=&tenantId=&event=&subjectType=&subjectId=&causerType=&causerId=&dateRange=
```

> Cross-tenant activity/audit trail (spatie-activitylog-style table with nullable tenant_id —
> platform events carry NULL, so the table is never auto-scoped; admin is global).
> 
> Guard admin-api. Permissions: audit-logs.show (index/show), audit-logs.export.
> 
> Filters (camelCase, via AuditLogFilter): search (description/log_name/event/subject_type),
> tenantId, event, subjectType + subjectId (what was acted on), causerType + causerId (who acted),
> dateRange[from,to]. A snake_case tenant_id query param is explicitly stripped by the controller —
> use camelCase tenantId. per_page default 15; rows come back with subject + causer preloaded.
> 
> Export is a JSON collection (NOT an xlsx), capped at 10000 rows and sharing the list filters.
> The show route constrains {id} to numeric ids.

### Reports

```
GET    /reports/{type}  ?period=&from=&to=
POST   /reports/{type}/export  ?period=&from=&to=
GET    /reports/exports/{jobId}
GET    /reports/exports/{jobId}/download
```

> Platform-wide commerce report snapshots. The admin surface passes no tenant/vendor scope, so every
> report aggregates all tenants.
> 
> Guard admin-api. Permissions: reports.show (run), reports.export (queue export + download); export-status is
> auth-only (no separate permission key).
> 
> Registered {type} values (ReportsServiceProvider generators): revenue, orders, inventory,
> coupons, payments, shipping, products, users, refunds, profit (the last two added
> 2026-09-04 with the checkout → invoice → payment → refund fix; see
> documentation/modules/reports.md for field definitions).
> 
> revenue now returns {paid_total, refunded_total, net_revenue, payment_count} — gross
> captured minus succeeded-and-settled refunds — and every products row gains `refunded`.
> refunds: {refund_count, by_status{pending|manual_pending|succeeded|failed}, by_destination
> {original_payment|wallet}, refunded_total, pending_total, credit_note_count,
> credit_note_total} — refunds CREATED in the period, money measured on settlement.
> Profit v3 returns financial figures in data.currency_rows and includes row-level currency, fee evidence and generation metadata. Platform scope groups each currency across tenants. See [Profit fields](modules/reports.md#profit).
> 
> period = granularity: daily | weekly | monthly (default daily; anything else is 422). from/to:
> YYYY-MM-DD dates (default from = today, to = from; from > to is 422).
> 
> Other report reads return the stored exact snapshot for that (type, granularity, window). If there is no match,
> the response is {available: false, reason: "not_yet_available"} instead of computing live. Export
> enqueues ExportReportJob on the `exports` queue and returns {job_id}; poll exports/{jobId} —
> status is bound to the requesting actor for 24h, and an unknown jobId or another actor's job
> is a 404. GET exports/{jobId}/download (permission reports.export) streams the private JSON
> attachment to the owning actor only: durable ownership, current identity/permission/scope
> re-checks, exact 24h expiry and profit definition-v2 gating are enforced server-side. The
> stored `?tenantId=` export filter stays authoritative on status/download — a deleted scope
> tenant closes access (never silently widened to platform-global). No unsigned download_url
> is returned; clients call the download endpoint with the admin token.

### Dashboard Widgets

```
GET    /dashboard/widgets/{key}  ?period=
```

> Cached platform dashboard widgets (Modules/Dashboard). Guard admin-api; permission dashboard.show.
> 
> Admin widget keys (DashboardService KEYS[admin-api]): overview, payment_health,
> vendor_approvals, support — any other {key} is a 404. period (WidgetRequest): today | 7d | 30d,
> default today.
> 
> overview carries platform-wide revenue, orders, tenants, vendors, failed_payments,
> pending_vendor_approvals and open_support_tickets for the period; the other keys slice their
> matching metric. Responses are cached (config dashboard.cache_ttl_seconds, default 300s) and
> include key/period/available/data/generated_at/cache_ttl_seconds.

### CMS Moderation (cross-tenant)

```
GET    /cms/pages  ?search=&status=&tenantId=&dateRange=&per_page=
GET    /cms/pages/{id}
POST   /cms/pages/{id}/moderate
GET    /cms/navigation-menus  ?search=&location=&isActive=&tenantId=&dateRange=&per_page=
GET    /cms/navigation-menus/{id}
POST   /cms/navigation-menus/{id}/moderate
GET    /cms/content-blocks  ?search=&type=&isActive=&tenantId=&dateRange=&per_page=
GET    /cms/content-blocks/{id}
POST   /cms/content-blocks/{id}/moderate
```

> Platform moderation surface for tenant-owned CMS content (REQ-043-005): cross-tenant reads plus
> one moderate action per entity. There is deliberately NO create/update/delete here — the platform
> never authors a tenant's pages, menus, or blocks; it can only take policy-violating content off
> the public surface. Guard admin-api; permissions cms-pages.{show,moderate},
> content-blocks.{show,moderate}, navigation-menus.{show,moderate}.
> 
> moderate takes NO request body. On pages it forces status to archived regardless of the current
> state, bypassing tenant transition rules (the tenant can restore archived → draft to revise);
> CmsPageStatus: 1=draft, 2=published, 3=archived. On content blocks and navigation menus it
> flips is_active to 0 — idempotent, moderating an already-inactive record is a no-op.
> ContentBlockType (list filter): 1=html, 2=text, 3=markdown.
> 
> Filters per entity (camelCase, tenantId is a filter — admin is global): pages search/status/
> tenantId/dateRange; menus search/location/isActive/tenantId/dateRange; blocks search/type/
> isActive/tenantId/dateRange. per_page defaults to 10.

### Commissions (cross-tenant)

```
GET    /commissions  ?tenantId=&vendorId=&orderId=&orderItemId=&currencyId=&status=&resolutionSource=&amountRange=&dateRange=&per_page=
GET    /commissions/{commission}
GET    /commissions/reports  ?tenant_id=&from=&to=
GET    /commission-adjustments  ?search=&tenantId=&vendorId=&orderId=&orderItemId=&refundId=&orderItemCommissionId=&currencyId=&type=&actorType=&actorId=&amountRange=&dateRange=&per_page=
POST   /commission-adjustments  { tenant_id, vendor_id, currency_id, amount, type, reason, order_id, order_item_id, order_item_commission_id, idempotency_key, metadata{  } }
```

The Commission report requires an existing `tenant_id` and accepts both
inclusive UTC calendar dates or neither. It returns a `currency_rows` list.
Each row holds that currency's vendor and historical category breakdowns,
recognized fee and take rate, proven clawbacks, signed manual vendor effects,
and an evidence completeness flag. Missing refund-line proof or pending publication of a succeeded refund makes the net
fee and clawback ratio unavailable. The older flat section fields appear
only if there is exactly one currency.

> Platform view over per-order-item commission records plus permissioned cross-tenant adjustments
> (Modules/Commission). Every adjustment is audit-logged via the actor morph (actor stamped from
> auth — never sent). Guard admin-api; permissions commission.show (commissions + adjustments
> lists/show), commission.report (reports), commission.adjust (create adjustment).
> A request key up to 64 characters is required. Existing Admin clients may send
> `metadata.idempotency_key`. Identical replay by the original actor returns HTTP 200
> and the same entry. Reuse with different details returns HTTP 409.
> 
> Commission status filter (CommissionStatus): 1=pending, 2=available, 3=settled, 4=reversed;
> resolutionSource is a short STRING (product_rule, category_rule, vendor_rule, tenant_rule,
> vendor_contract, platform_default, config_default). amountRange/dateRange take [from, to] arrays.
> 
> reports REQUIRES tenant_id in v1 — omitting it returns only a message (cross-tenant aggregation
> is not supported); from/to are optional dates. Response: by_vendor, by_category, take_rate,
> clawback_ratio.
> 
> StoreCommissionAdjustmentRequest: tenant_id/vendor_id/currency_id required. Currency must reference an existing currency. Amount is a decimal
> STRING (max 2dp, non-zero); type int limited to manual types — 3=correction, 4=goodwill,
> 5=manual (1=refund and 2=return are system-only and rejected); reason is REQUIRED for those
> three types (max 2000); order/order_item/order_item_commission ids and metadata optional.

### Loyalty (admin oversight)

```
GET    /loyalty/overview
GET    /loyalty/reconciliation  ?tenant_id=
GET    /loyalty/risk-alerts  ?tenant_id=&status=&per_page=
```

> Read-only platform oversight of tenant loyalty programs (Modules/Loyalty) — liabilities,
> reconciliation, and fraud/abuse risk alerts. No writes exist on the admin surface. Guard
> admin-api; per-route permissions: loyalty.programs.show-all (overview), loyalty.reconcile
> (reconciliation), loyalty.risk-monitor (risk-alerts).
> 
> overview returns per-tenant point liability (outstanding/reserved/available/negative) for every
> tenant that has a loyalty program — it reads no filter params. reconciliation re-checks each
> tenant's ledger and returns {tenants_checked, mismatches, results}; optional tenant_id (note:
> snake_case) narrows it. risk-alerts pages loyalty_risk_alerts with tenant_id, status
> (LoyaltyRiskAlertStatus: 1=open, 2=investigating, 3=resolved, 4=dismissed) and per_page
> (default 15).

### Wallet (admin oversight)

```
GET    /wallet/overview  ?tenant_id=&currency_id=
GET    /wallet/reconciliation-cases  ?status=&severity=&per_page=
GET    /wallet/reconciliation-cases/{case}
POST   /wallet/accounts/{account}/freeze  { tenant_id, reason_code, note }
POST   /wallet/accounts/{account}/unfreeze  { tenant_id, reason_code, note }
```

> Platform-admin store-credit wallet surface (Modules/Wallet, T056/T057): aggregate liability
> oversight plus compliance freeze/unfreeze. Nothing else is exposed here — credits/debits/
> adjustments live on the tenant surface. Guard admin-api; permissions wallet.overview.show,
> wallet.reconciliation.show, wallet.accounts.compliance-freeze, wallet.accounts.compliance-unfreeze.
> 
> overview aggregates wallet_accounts (optionally narrowed by tenant_id / currency_id):
> total_posted_liability, total_held, total_available, account counts, open reconciliation cases.
> Case filters: status (1=open, 2=investigating, 3=resolved, 4=dismissed), severity (1=low,
> 2=medium, 3=high, 4=critical), per_page clamped 1-100. {case} and {account} are UUID public ids,
> NOT integer primary keys (whereUuid on the routes).
> 
> freeze/unfreeze take tenant_id (required — the platform admin names the owning tenant),
> reason_code (required, max 64) and note (max 2000); the acting admin is recorded as the actor.
> Freeze is only valid from ACTIVE, unfreeze only from FROZEN (422 state conflict otherwise).

### Webhooks (admin oversight)

```
GET    /webhooks  ?search=&tenantId=&isActive=&event=&blocked=&disabled=&dateRange=&per_page=
GET    /webhooks/deliveries  ?search=&status=&tenantId=&tenantWebhookId=&eventType=&deliveryId=&dateRange=&per_page=
GET    /webhooks/{webhook}/deliveries/{delivery}
POST   /webhooks/{webhook}/block  { reason }
POST   /webhooks/{webhook}/unblock
```

> Cross-tenant oversight of tenant webhook subscriptions and their delivery history
> (Modules/Webhook). Subscription CRUD/rotation stays on the tenant surface — the platform can
> only inspect and block. Guard admin-api; permissions webhook-deliveries.show (all three GETs),
> webhooks.block, webhooks.unblock.
> 
> Webhook filters: search (url LIKE), tenantId, isActive, event (JSON-contains one subscribed
> event key), blocked=1 (blocked_at set), disabled=1 (disabled_at set), dateRange. Delivery
> filters: search (event_type LIKE), status — int 1=pending, 2=delivered, 3=failed, 4=exhausted,
> 5=cancelled, or an uppercase name like FAILED — tenantId, tenantWebhookId, eventType, deliveryId
> (public UUID). {delivery} in the detail route may be the numeric id OR the UUID public_id.
> 
> block takes a required reason (max 500) and PROHIBITS tenant_id in the body; it sets is_active=0
> plus blocked_at/blocked_by_admin_id/block_reason. unblock takes no body and clears the block
> stampers only — it does NOT re-activate the subscription; the tenant flips is_active back itself.

### Orders (cross-tenant oversight)

```
GET    /orders  ?search=&status=&paymentStatus=&shippingStatus=&tenantId=&userId=&currencyId=&couponId=&vendor_id=&amountRange=&dateRange=
GET    /orders/{id}
GET    /orders/{id}/confirmation
```

> Read-only cross-tenant order book oversight (Modules/Order). Admin is global — tenantId is a
> filter, not a fixed scope. Guard admin-api + permission orders.show (route group).
>
> The confirmation is a private printable HTML attachment with the current operational order state and UTC snapshot time.
> 
> List eager-loads user, vendor, items, statusHistory; show additionally loads addresses and notes.
> Filters (OrderFilter, camelCase keys): search (order_number, coupon_code, buyer name/email/phone,
> tenant name/code), status, paymentStatus, shippingStatus, tenantId, userId, currencyId, couponId,
> vendor_id (2026-09-05 — orders owned by that vendor, matched on `orders.vendor_id`; `vendorId`
> is accepted as the camelCase alias), amountRange + dateRange (two-element arrays:
> amountRange[0]=10.00&amountRange[1]=500.00, dateRange[0]=2026-01-01&dateRange[1]=2026-12-31).
> 
> Response (list + show) carries `vendor_id` (nullable — null = tenant/platform-owned products)
> and an embedded `vendor` object `{id, name, slug}` (null when `vendor_id` is null). Checkout
> creates one order per vendor group, so every order belongs to at most one vendor.
> 
> NOTE: these enums are STRING-backed, not integers — status: pending | confirmed | processing |
> shipped | delivered | cancelled | refund_requested | refunded; paymentStatus: pending |
> awaiting_confirmation | pending_approval | paid | failed | refunded | partial_refund;
> shippingStatus: pending | processing | shipped | delivered | returned.
> 
> per_page is NOT read on this surface — the admin index always paginates at the service default
> (15); only the standard ?page= works. All writes (status transitions, cancel) live on the
> tenant-api / user-api surfaces.

### Payments (cross-tenant oversight)

```
GET    /payments  ?search=&status=&tenantId=&orderId=&invoiceId=&userId=&paymentIntentId=&provider=&currencyId=&amountRange=&dateRange=&per_page=
GET    /payments/{payment}
```

> Read-only cross-tenant payment transaction oversight (Modules/Payment). Guard admin-api +
> permission payments.transactions.show. Admin is genuinely global here — narrowing uses the
> tenantId filter, never a header.
> 
> Filters (PaymentFilter): search (provider, provider_transaction_id), status, tenantId, orderId,
> invoiceId (checkout payments target the umbrella invoice; their order_id is NULL), userId
> (resolved through the order OR the invoice — payment rows carry no user_id), paymentIntentId,
> provider, currencyId, amountRange, dateRange (two-element arrays). per_page read (default 15).
>
> A positive `orderId` matches direct payments, frozen invoice allocations for that order, or historical shared invoice payments without allocations. Each row has one `order_payment` object with `scope`, `invoice_total`, `invoice_amount`, and `order_amount`. The Tenant list uses the same shape. See [payments linked to a seller order](modules/payment.md#payments-linked-to-a-seller-order).
> 
> status is STRING-backed: pending | awaiting_confirmation | pending_approval | paid | failed |
> refunded | partial_refund. provider values are gateway codes (cod, bank_transfer, paymob,
> system_credit). Gateways, intents and webhook handling have NO admin surface.

### Invoices (cross-tenant oversight)

```
GET    /invoices  ?status=&invoiceableType=&issuedAtRange=&per_page=
GET    /invoices/{invoice}
GET    /invoice-sequences/integrity  ?tenant_id=
GET    /invoice-sequences/exceptions  ?tenant_id=&series=&period=&kind=&page=&per_page=
GET    /invoice-sequences/documents/{documentType}/{document}
```

> Read-only cross-tenant invoice oversight (Modules/Invoice). Guard admin-api + permission
> invoices.show; the integrity report requires invoices.export and accepts an optional
> ?tenant_id=. One umbrella invoice covers every vendor-split order of a checkout
> (orders.invoice_id); show nests items and the per-vendor orders.
> 
> status is an INT enum (InvoiceStatus): 1=draft, 2=issued, 3=paid, 4=partially_paid,
> 5=cancelled, 6=credited, 7=partially_credited. Invoices are issued at checkout (before
> payment) and become paid when the invoice-level payment succeeds. Filters (InvoiceFilter):
> status, invoiceableType, issuedAtRange[from,to]. per_page read (default 15).
>
> Invoice reads include `document_status` for display. It can reflect a recorded same-tenant capture while the queued invoice status update is still pending. The stored lifecycle remains in `status`.
> 
> The audit routes use `invoices.export`. Integrity keeps the original array of cohort rows with `last_number`, `expected_count` and `gap` and adds snapshot evidence. Exceptions are paginated and carry the finding kind, ordinal range and an exact document reference when applicable. Document detail reads the recorded audit evidence for that document type and ID.

### Refunds (cross-tenant oversight)

```
GET    /refunds  ?status=&orderId=&paymentId=&tenantId=&per_page=
GET    /refunds/{refund}
```

> Read-only, cross-tenant refund visibility (Modules/Refund). Guard admin-api + permission
> refunds.show. Admin is global — tenantId is a filter, not a fixed scope. Refund execution
> (approve/reject, gateway calls) lives on the tenant surface.
> 
> Filters (RefundFilter — deliberately narrow, no search/dateRange): status (int: 1 = Pending,
> 2 = Manual Pending, 3 = Succeeded, 4 = Failed), orderId, paymentId, tenantId. per_page read
> (default 15). Show eager-loads items + statusHistory; unknown id returns 404.
> 
> RefundDestination exists on the model (1 = original payment method, 2 = wallet store credit)
> but is not a list filter.

### Payment and refund reconciliation (cross-tenant oversight)

```
GET /payment-reconciliation?tenant_id=&state=&kind=&per_page=
GET /payment-reconciliation/{case}
GET /refund-reconciliation?tenant_id=&state=&kind=&per_page=
GET /refund-reconciliation/{case}
```

Each queue requires its `payment-reconciliation.show` or `refund-reconciliation.show` permission. The optional `tenant_id` filter also applies on detail routes. Detail includes redacted case history. Marketplace Operations requires `marketplace-operations.show` in addition to the finance read permission.

### Returns (cross-tenant oversight)

```
GET    /returns  ?search=&status=&tenantId=&orderId=&userId=&refundMethod=&dateRange=&per_page=
GET    /returns/{return}
```

> Read-only, cross-tenant RMA oversight (Modules/OrderReturn). Guard admin-api + permission
> returns.show. A return is a tenant commercial decision — the platform observes; every write
> path (approve, reject, receive, restock) lives on the tenant surface. Admin is global —
> tenantId is a filter, not a fixed scope.
> 
> Filters (ReturnRequestFilter): search (return_number, reason, notes), status, tenantId, orderId,
> userId, refundMethod, dateRange (two-element array). per_page read (default 15).
> 
> status is int-backed (ReturnStatus): 1 = Pending, 2 = Approved, 3 = Rejected, 4 = Received,
> 5 = Restocked, 6 = Refunded, 7 = Exchanged. refundMethod (ReturnRefundMethod): 1 = original
> payment, 2 = store credit, 3 = exchange. Show eager-loads items, shipments, statusHistory.

### Shipments (cross-tenant oversight)

```
GET    /shipments  ?search=&status=&tenantId=&orderId=&vendorId=&dateRange=&per_page=
GET    /shipments/{shipment}
```

> Read-only cross-tenant shipment oversight (Modules/Shipping). Guard admin-api; intended
> permission key shipments.show (Modules/Shipping config/acl.php) — note the controller applies
> it via an adminPermission: alias that is not registered in bootstrap/app.php (flagged in the
> module audit; route-level guard may need fixing before relying on the permission check).
> 
> Filters (ShipmentFilter): search (carrier, tracking_number), status, tenantId, orderId,
> vendorId, dateRange (two-element array). per_page read (default 10 via the shared
> BaseController::handleIndex). List eager-loads tenant, shippingMethod, vendor, events.
> 
> status is int-backed (ShipmentStatus): 1 = Pending, 2 = Picked, 3 = Packed, 4 = Dispatched,
> 5 = In Transit, 6 = Delivered, 7 = Returned. Labels, rates and zones are tenant/vendor-managed
> with no admin surface.

### Shipping Providers

```
GET    /shipping-providers  ?search=&supportsLabels=&supportsTracking=&dateRange=&per_page=
GET    /shipping-providers/{id}
POST   /shipping-providers  { code, name, status, supports_labels, supports_tracking }
PUT    /shipping-providers/{id}  { name, status, supports_labels }
DELETE /shipping-providers/{id}
```

> Platform-level carrier catalog (Modules/ShippingProvider) — global, NOT tenant-scoped (tenants
> link to providers through tenant_shipping_providers, managed on the tenant surface). Full CRUD
> on the admin surface. Guard admin-api + permissions shipping-providers.{show,create,update,destroy}.

`GET /shipping-providers/bosta/statement-exceptions?tenant_id={id}&page=1&per_page=15`
lists saved version 2 carrier COD exceptions for the selected store. Requires
`shipping-providers.show-cod-statements`. Response items include the statement,
tracking, reason, decimal comparison amounts and any linked source IDs.
> 
> StoreShippingProviderRequest: code (required, string, max 64, globally unique), name (required,
> string, max 255), status (sometimes, int in:0,1), supports_labels / supports_tracking (sometimes,
> boolean). Update carries the same rules with every field optional and code unique-ignore-self.
> Create returns 201, update/delete return message envelopes.
> 
> List filters are whitelisted by the controller to search (code, name), supportsLabels,
> supportsTracking, dateRange. per_page read (default 10). NOTE: the filter class also defines a
> status method, but the controller whitelist does not forward it — status filtering is dead on
> this index. Provider credentials, rate quotes and labels have NO admin surface.

### Settlements & Payouts

```
GET    /settlements  ?search=&status=&tenantId=&vendorId=&currencyId=&settlementNumber=&periodFrom=&periodTo=&dateRange=&per_page=
GET    /payouts  ?search=&status=&tenantId=&vendorId=&settlementId=&currencyId=&payoutNumber=&transferReference=&staleProcessing=&paidMissingEvidence=&amountRange=&dateRange=&per_page=
POST   /payouts/{payout}/hold  { reason }
POST   /payouts/{payout}/release
```

> Vendor money reconciliation on the admin surface (Modules/SettlementPayout). Guard admin-api;
> permissions: settlements.show-all (list/detail/lines), payouts.reconcile (list payouts),
> payouts.hold (hold AND release). No settlement generation or approval is exposed here — those
> live on the tenant surface. Admin is global — tenantId/vendorId are filters, not scopes.
> 
> Settlement filters (SettlementFilter): search (tenant name/code), status, tenantId, vendorId,
> currencyId, settlementNumber, periodFrom, periodTo, dateRange. Ordered by period_end desc;
> eager-loads lines. status (SettlementStatus): 1 = Generating, 2 = Closed, 3 = Approved,
> 4 = Payout Pending, 5 = Paid, 6 = Disputed, 7 = Failed.
> 
> Payout filters (PayoutFilter): search (provider, provider_reference), status, tenantId,
> vendorId, settlementId, currencyId, payoutNumber, transferReference, plus two reconciliation
> helpers — staleProcessing (hours: payouts stuck in PROCESSING longer than N hours) and
> paidMissingEvidence (flag: pass 1 — paid payouts with no transfer_reference), amountRange,
> dateRange. Ordered by created_at desc; eager-loads settlement. status (PayoutStatus):
> 1 = Pending, 2 = Processing, 3 = Held, 4 = Paid, 5 = Failed, 6 = Cancelled. per_page read on
> both lists (default 15).
> 
> Hold: reason is required (string, 3-2000). Allowed only from PENDING or PROCESSING — anything
> else returns 422 invalid-transition; writes hold_reason/held_at/held_by (morph to the admin)
> and records a HELD payout_event. Release takes no body and is allowed only from HELD, moving
> the payout back to PENDING. Unknown payout id returns 404.


### Platform admin statement detail and lines

Both endpoints require `auth:admin-api` and `permission:settlements.show-all`.
They are central, cross-tenant, read-only endpoints; `{settlement}` is numeric.
Unknown parents return the standard 404 response (including the lines endpoint).
Missing authentication returns 401; missing permission returns 403.

| Method | Path | Route name | Query |
|---|---|---|---|
| GET | `/api/admin/v1/settlements/{settlement}` | `admin-api.settlements.show` | None |
| GET | `/api/admin/v1/settlements/{settlement}/lines` | `admin-api.settlements.lines.index` | `lineType`, `search`, `per_page`, `page` |

Show returns `{data: Settlement, success: true, statusCode: 200, message: string}`.
Settlement fields: `id`, `tenant_id`, `vendor_id`, `vendor_name`, `currency_id`,
`currency_code`, `settlement_number`, `period_start`, `period_end`, `gross_amount`,
`commission_amount`, `net_amount`, `carry_forward_amount`, `status`, `status_label`,
`lines_count`, `lines_summary`, `calculation_hash`, `closed_at`, `approved_at`,
`disputed_at`, `paid_at`, `approval_note`, `dispute_reason`, `failure_reason`,
`created_at`, `updated_at`.

`lines_summary` is an array of `{line_type: integer, line_type_label: string, amount: string}`,
with all eight enum values in order: 1 sale, 2 commission, 3 refund, 4 return,
5 chargeback, 6 fee, 7 manual adjustment, 8 carry forward. Missing types total
`"0.00"`. These are signed line sums, computed using bcmath, independent of pagination.
All money fields are decimal strings. Show does not embed the line rows.

Lines return `{data: {data: Line[], pagination: {total, per_page, current_page,
last_page, from, to}}, success: true, statusCode: 200, message: string}`.
Line fields: `id`, `settlement_id`, `currency_id`, `currency: {id, code, symbol}`
(or null if missing), `source_type`, `source_id`, `source_label`, `amount`,
`line_type`, `line_type_label`, `description`, `effective_at`, `created_at`.
Currency is eager-loaded; `source_label` uses the morph type's short readable name
and source ID (e.g. `Order #123`), or null without a source type. Raw `source_type`
is preserved. Timestamps use the standard model date serialization.

Rows sort by `effective_at ASC, id ASC`. `per_page` defaults to 15 and is clamped
to 1?100; `page` uses Laravel pagination. `lineType` filters the integer enum;
`search` retains SettlementLineFilter semantics: description, settlement number,
or tenant name/code. Other line filters are not accepted by this endpoint.
An empty statement returns `data: []`, total 0, and null `from`/`to`.

### Price Lists & User Groups (cross-tenant oversight)

```
GET    /price-lists  ?search=&tenantId=&userGroupId=&currencyId=&isActive=&dateRange=&per_page=
GET    /price-lists/{id}  ?include_items=0
GET    /price-lists/{id}/items  ?page=&per_page=
GET    /user-groups  ?search=&tenantId=&isDefault=&dateRange=&per_page=
GET    /user-groups/{id}
```

> Cross-tenant read-only oversight of tenant pricing structures (Modules/PriceList). All
> create/update/delete lives on the tenant surface; the platform admin only inspects. Guard
> admin-api + permissions price_lists.show / user_groups.show (applied in the controller
> constructors). Admin is global — tenantId is a filter the admin may pass, not a stamp from auth.
> 
> PriceList filters (PriceListFilter): search (list name or tenant name/code), tenantId,
> userGroupId, currencyId, isActive (0/1), dateRange. List and detail include readable tenant, currency,
> and group labels, `effective_state`, `priority`, `priority_selection_enabled`, `revision`, and `items_count`. Detail embeds the complete
> items relation by default for existing clients. Pass `include_items=0` and use the read-only items endpoint
> for server pagination. Items are ordered by ID and `per_page` is capped at 100.
> 
> UserGroup filters (UserGroupFilter): search (name, description, tenant name/code), tenantId,
> isDefault (0/1), dateRange. List/show eager-load tenant with a users count.

### Export/Import Job Polling

```
GET    /admins/export/{job}/status
GET    /admins/export/{job}/download
GET    /admins/import/validate/{job}/status
GET    /users/export/{job}/status
GET    /users/export/{job}/download
GET    /users/import/validate/{job}/status
GET    /tenants/export/{job}/status
GET    /tenants/export/{job}/download
GET    /tenants/import/validate/{job}/status
GET    /tenant-branches/export/{job}/status
GET    /tenant-branches/export/{job}/download
GET    /tenant-branches/import/validate/{job}/status
GET    /vendors/export/{job}/status
GET    /vendors/export/{job}/download
GET    /vendors/import/validate/{job}/status
```

> Async export/import job polling (PERF-001) for admins, users, tenants, tenant-branches and
> vendors. Long-running work never executes in-request: the POST endpoint dispatches a queued
> job on the exports queue and returns 202 Accepted with { job_id, status: "QUEUED",
> estimated_count }; you then poll .../export/{job}/status and, once COMPLETED, stream the xlsx
> from .../export/{job}/download. Replace :job with the job_id (a UUID public id).
> 
> Feeding POST endpoints (already in the Admins / Users / Tenants / Tenant Branches / Tenant Admins / Vendors
> folders): POST admins/export + admins/import/validate; POST users/export +
> users/import/validate; POST tenants/export + tenants/import/validate; POST
> tenant-branches/export + tenant-branches/import/validate; POST tenant-admins/export +
> tenant-admins/import/validate; POST vendors/export + vendors/import/validate.
> Import-validate (preview) jobs poll the import validate status route;
> they have no download — the completed status carries the preview payload instead.
> 
> Status payload: { job_id, status, requested_at, completed_at } plus expires_at + row_count
> (export) or preview (import validation) once COMPLETED, or error once FAILED. status is one of
> QUEUED, PROCESSING, COMPLETED, FAILED, EXPIRED. Jobs are requester-scoped — an admin can only
> read jobs they dispatched — and missing/unowned/unfinished/expired jobs return a 404 JSON
> envelope, never a file leak. Completed workbooks expire; the download 404s after expiry.
> 
> Permissions (guard admin-api): admins.export / admins.import, users.export / users.import,
> tenants.export / tenants.import, tenant-branches.export / tenant-branches.import,
> tenant-admins.export / tenant-admins.import, vendors.export / vendors.import. NOTE:
> vendor-admins POST /export still dispatches a queued job without polling routes on the admin surface.

### Inventory Balances (cross-tenant)

```
GET    /inventory/balances  ?tenantId=&variantId=&locationId=&lowStock=
```

> Cross-tenant read-only balance oversight. Admin sees across tenants — tenantId is a filter, not a fixed scope. lowStock filters to balances at/below their threshold. Permission: inventory.balances.show. Locations, adjustments, and movements have NO admin surface — they are tenant/vendor-managed.

### Import Templates

```
GET    /import-templates
GET    /import-templates/{key}
```

### Notifications

```
GET    /notifications  ?user_type=&status=&type=&search=&isBroadcast=&per_page=
GET    /notifications/{id}
PUT    /notifications/{id}  { status, topic_id, translations{ en, ar } }
DELETE /notifications/{id}
POST   /notifications/{id}/mark-as-read
POST   /notifications/mark-all-as-read  { user_id, user_type }
GET    /notifications/statistics/overview
POST   /notifications/send-notification  { user_type, user_ids[], channels[], type, translations{ en, ar } }
POST   /notifications/{id}/resend  { locale }
GET    /me/notifications  ?per_page=
POST   /me/notifications/{id}/mark-as-read
POST   /me/notifications/mark-all-as-read
```

> Multi-channel messaging (database/email/sms/fcm). Permissions: notifications.show (index/show/statistics), notifications.update (update/mark-as-read/mark-all-as-read), notifications.destroy (delete), notifications.send, notifications.resend. The `/me/notifications/*` routes are the admin's OWN inbox — recipient-scoped by (user_id, user_type) and auth-only, no permission key. List is pinned to channel=database (email/sms/fcm rows are delivery artefacts of the same message, not separate list entries). send-notification: user_type is a NotificationUserType int (1=customer, 2=tenant_admin, 3=admin, 4=vendor_admin); omit user_ids to broadcast to every user of that type. translations is a locale-keyed map ({en:{title,message}}), and title/message fall back to the request locale's translation. statistics/overview returns {total,sent,pending,failed,read,unread} from ONE aggregate query. Resend only accepts notifications with status failed|pending — anything else returns 422. The debug-only POST /notifications/test endpoint has been removed.

### Vendors

```
GET    /vendors  ?search=&isActive=
GET    /vendors/list-dropdown
GET    /vendors/{id}
POST   /vendors  { {locale}.name, {locale}.description, slug, email, phone, website, is_active }
PUT    /vendors/{id}  { {locale}.name, email, phone, website, is_active }
DELETE /vendors/{id}
PUT    /vendors/{id}/toggle-is-active
POST   /vendors/export
POST   /vendors/import  { file (file) }  (multipart)
POST   /vendors/import/validate  { file (file) }  (multipart)
```

> StoreVendorRequest: {locale}.name (required), slug/email unique, phone (+), logo (multipart). Slug auto-generated from name when omitted.

### Vendor Admins

```
GET    /vendor-admins  ?search=&vendorId=&roleId=&isActive=&isOwner=&per_page=
GET    /vendor-admins/vendor/{vendorId}  ?search=&roleId=&isActive=&isOwner=&per_page=
GET    /vendor-admins/{id}
POST   /vendor-admins  { vendor_id, role_id, name, email, password, password_confirmation, is_active, is_owner, profile{ preferred_locale, bio, preferences, additional_information, date_of_birth, gender, nationality, national_id }, address{ type, label, phone, address, latitude, longitude, city_id, state_id, country_id, postal_code } }
PUT    /vendor-admins/{id}  { vendor_id, role_id, name, email, password, password_confirmation, is_active, is_owner, profile{ preferred_locale, bio, date_of_birth, gender, nationality, national_id }, address{ type, label, phone, address, city_id, country_id } }
DELETE /vendor-admins/{id}
PUT    /vendor-admins/{id}/toggle-is-active
POST   /vendor-admins/{id}/restore-account
POST   /vendor-admins/export  ?search=&vendorId=&roleId=&isActive=&isOwner=
POST   /vendor-admins/import  { file (file), chunk_size, override }  (multipart)
POST   /vendor-admins/import/validate  { file (file), chunk_size, override }  (multipart)
```

> Platform management of vendor staff accounts (Modules/VendorAdmin) — the admin is cross-vendor
> by design, so vendor_id is taken from the request body on writes here (unlike the vendor portal,
> which resolves it from the JWT). Guard admin-api; permissions vendor-admins.{show,create,update,
> destroy,export,import} (restore-account + toggle-is-active ride the update key).
> 
> StoreVendorAdminRequest/UpdateVendorAdminRequest: vendor_id (required, exists) — role_id must
> belong to the SAME vendor (TENANCY-002); name min 3; email unique on vendor_admins; password
> strong regex (min 8, upper/lower/digit/symbol) + password_confirmation (required on store,
> optional on update); is_active/is_owner tinyInteger 0/1. Nested profile.* (gender int:
> 1=Male, 2=Female) and address.* (type: 1=Home, 2=Work, 3=Office, 4=Other; address.address is
> required whenever an address object is sent). No username/birth_date/blocked columns exist.
> 
> List filters map to VendorAdminFilter: search (name/email/vendor name), vendorId, roleId,
> isActive, isOwner (+per_page, default 10). Export (POST) accepts the same filters. Import is
> multipart: file (xlsx/xls/csv, max 10MB) + chunk_size (10-1000, default 500) + override
> ('true'/'false', default true) — the import pipeline enforces the same password policy.

### Vendor Roles & Permissions

```
GET    /vendor-roles  ?search=&permissionType=&vendorId=&per_page=
GET    /vendor-roles/all  ?search=&permissionType=&vendorId=
GET    /vendor-roles/{id}
POST   /vendor-roles  { vendor_id, en.name, ar.name, en.description?, ar.description?, permission_type, permissions[] }
PUT    /vendor-roles/{id}  { en.name, ar.name, en.description?, ar.description?, permission_type, permissions[] }
DELETE /vendor-roles/{id}
GET    /vendor-permissions
```

> Cross-vendor role definitions for the vendor portal ACL (Modules/VendorAdmin). VendorRole is
> Astrotomic-translatable (mirrors TenantRole): `name` + `description` live in
> `vendor_role_translations` (en/ar). Responses expose localized `name`/`description` plus
> `translations` when eager-loaded. `permission_type` + `permissions` JSON still define the grant.
> Guard admin-api; permissions vendor-roles.{show,create,update,destroy}; GET vendor-permissions is
> auth-only (no permission key) and returns the flattened vendor ACL catalog the permissions array
> is validated against.
>
> StoreVendorRoleRequest: vendor_id (required — platform admin creates a role for a specific vendor,
> REQ-031-002), `{locale}.name` required per supported locale and unique per vendor+locale,
> `{locale}.description` nullable (3..5000), permission_type 'all'|'custom' (stored as int: 1=all,
> 2=custom), permissions required when custom and every entry must be a key from
> VendorAclPermissionKeys (e.g. vendor-staff.show). Update takes translations +
> permission_type/permissions — the role stays on its vendor. Index/all filters: search (translated
> name/description), permissionType, vendorId.
### Tenant-Vendors

```
GET    /tenant-vendors  ?search=&status=&tenantId=&vendorId=
POST   /tenant-vendors  { tenant_id, vendor_id, commission_percentage, notes }
GET    /tenant-vendors/{id}
POST   /tenant-vendors/{id}/approve  { status, notes }
POST   /tenant-vendors/{id}/suspend  { status, notes }
POST   /tenant-vendors/{id}/reject  { status, notes }
POST   /tenant-vendors/{id}/pending  { status, notes }
POST   /tenant-vendors/{id}/commission  { commission_percentage }
```

> status is an int enum: 1=pending, 2=approved, 3=suspended, 4=rejected. Transitions are state-machine-guarded (422 invalid-transition). Onboarding defaults to pending; duplicate (tenant_id, vendor_id) → 422.

### Vendor Documents

```
GET    /vendor-documents  ?search=&vendorId=&type=&status=
POST   /vendor-documents  { vendor_id, type, status, path (file) }  (multipart)
GET    /vendor-documents/{id}
PUT    /vendor-documents/{id}  { type, status }
DELETE /vendor-documents/{id}
POST   /vendor-documents/{id}/approve  { status }
POST   /vendor-documents/{id}/reject  { status }
```

> StoreVendorDocumentRequest: vendor_id, type (VendorDocumentType enum: trade_license|tax_certificate|bank_statement|identity_document|other), path (file: pdf/jpg/jpeg/png/webp, max 15MB), status? (pending|approved|rejected). File upload handled in service.

### Vendor Payout Accounts

```
GET    /vendor-payout-accounts  ?search=&vendorId=&tenantId=&provider=&isVerified=
POST   /vendor-payout-accounts  { vendor_id, tenant_id, provider, external_account_reference, is_verified }
GET    /vendor-payout-accounts/{id}
PUT    /vendor-payout-accounts/{id}  { provider, external_account_reference, is_verified }
DELETE /vendor-payout-accounts/{id}
POST   /vendor-payout-accounts/{id}/verify
POST   /vendor-payout-accounts/{id}/unverify
```

> StoreVendorPayoutAccountRequest: vendor_id, tenant_id, provider, external_account_reference, is_verified?. UNIQUE(vendor_id, tenant_id) → 422 duplicate-account (incl. race). external_account_reference masked in lists, full on single show.

### Vendor Addresses

```
GET    /vendor-addresses  ?search=&vendorId=&tenantId=&type=&countryId=
POST   /vendor-addresses  { vendor_id, tenant_id, type, country_id, state_id, city_id, line1, line2, postal_code, phone }
PUT    /vendor-addresses/{id}  { vendor_id, tenant_id, type, line1, postal_code }
DELETE /vendor-addresses/{id}
GET    /vendor-addresses/{id}
```

> StoreVendorAddressRequest: vendor_id, tenant_id?, type (VendorAddressType int: 1=legal|2=warehouse|3=office|4=returns), area refs, address lines, phone.

### Presigned Upload

```
POST   /presigned-upload  { upload_group_uuid, model, file_name, file_type }
```

> Mints presigned S3 PUT URLs. Guard auth:admin-api AND permission:uploads.generate (REQ-022-005)
> — a caller without the grant gets the standard ApiResponseTrait 403 shape.
> 
> upload_group_uuid: required, must be a valid UUID (groups the files of one logical upload).
> model: required, must be one of ModelRegistry::getSupportedModels() — Admin, User, Tenant,
> TenantAdmin, TenantOwner, SupportTicket, CoreConfig. An unsupported model returns 400.
> file_name/file_type are required_without:files; files[] is required_without:file_name
> (max PresignedUploadConstants::MAX_BATCH_SIZE). file_type must be an allowed image MIME type.
> 
> Response: upload_url, s3_key, expires_at, file_name, file_type (single) or
> {files[], expires_at, count} (batch). A batch shares ONE expiry across every URL, and
> expires_at is exactly the deadline the URL is signed for. PUT the raw bytes to upload_url
> with the same Content-Type, then persist the returned s3_key on your entity.

### Platform Settings

```
GET    /settings/platform
PUT    /settings/platform  { default_currency_id, default_return_window_days, default_allow_guest_checkout }
```

> Typed platform-wide registry (Modules/Settings, REQ-032-001). The set of valid keys lives in
> Modules/Settings/config/settings_registry.php — an UNREGISTERED key is rejected 422, not
> silently dropped (which is how Core's /configs endpoint used to behave).
> 
> Keys: default_currency_id, default_allow_guest_checkout,
> default_vendor_marketplace_enabled, default_return_window_days,
> default_vendor_product_auto_publish, payment_providers_enabled,
> payment_provider_shared_secret, max_vendors_per_tenant, max_products_per_vendor,
> default_commission_percentage.
> 
> There is no default_timezone / default_tax_rate: both tenant columns are DERIVED (from the
> tenant's shipping-origin country and its active tax row), so a provisioning default would be
> overwritten by the first observer run.
> 
> The default_* keys are the values a NEW tenant's settings row is seeded from (REQ-032-003).
> Booleans accept true/false or 1/0 and are always stored as 1/0.
> payment_provider_shared_secret is encrypted at rest and returned MASKED (********) on every
> surface including this one — you can write it, you can never read it back.
> 
> This registry is separate from Core's /configs (core_configs): Core stays the public-read
> layer for platform branding, terms, customer authentication and mobile release metadata.
> Keep Core-owned keys out of the Settings registry.
> 
> Permissions: settings.platform.show / settings.platform.manage.

### Tenant Settings

```
GET    /settings/tenants/{id}
PUT    /settings/tenants/{id}  { currency_id, shipping_origin_country_id, shipping_origin_state_id, shipping_origin_city_id, return_window_days, allow_guest_checkout, vendor_marketplace_enabled, vendor_product_auto_publish }
GET    /settings/tenants/{id}/export
POST   /settings/tenants/{id}/import  { version, settings{ return_window_days, allow_guest_checkout } }
```

> Any tenant's settings, addressed by the route {id} (REQ-032-002). This is the ONE surface
> where a tenant id is not resolved from the acting principal — a platform admin is cross-tenant
> by design and has no tenant of their own. A tenant with no settings row returns 404.
> 
> Writable keys (admin may write ALL of them): currency_id, shipping_origin_country_id,
> shipping_origin_state_id, shipping_origin_city_id, allow_guest_checkout,
> vendor_marketplace_enabled, return_window_days, and the admin-only vendor_product_auto_publish
> (a TENANT admin gets 422 on that one).
> 
> READ-ONLY (derived; 422 "unknown key" if you try to write them, present in every GET):
> timezone follows countries.timezone of shipping_origin_country_id; tax_rate mirrors the
> tenant's active taxes.rate.
> 
> SHIPPING ORIGIN is validated as a UNIT: send all three of shipping_origin_country_id /
> _state_id / _city_id together or none of them. The state must belong to the country and the
> city must belong to the state and the country, else 422. Send all three as null to clear.
> 
> EXPORT/IMPORT (REQ-032-009) — tenant onboarding. Export returns
> {version, exported_at, source_tenant_id, settings} built from the REGISTRY, not the row, so it
> carries no id/tenant_id/audit/file columns and is safe to replay against another tenant. The
> export response's `settings` block is exactly the import body's `settings` block — an export
> round-trips verbatim.
> 
> Import takes EITHER `settings` (inline) OR `source_tenant_id` (clone a template tenant), never
> both (422). Every key is validated exactly as a direct PUT would validate it, so an import can
> never smuggle in a value a PUT would refuse. A `version` newer than the supported one is
> rejected 422 rather than partially applied. Import is Admin-only: it writes keys the
> tenant_writable whitelist forbids a tenant admin from setting individually.
> 
> Permissions: settings.tenant.show / .manage / .export / .import.

### Gift Cards

```
GET    /gift-card-overview
GET    /gift-card-reconciliation
GET    /gift-card-security-alerts
```

> Platform-wide aggregate and masked oversight; no bearer-code access.

### Inbound Webhook Receivers (platform)

```
POST   /api/webhooks/payments/{provider}  { type, obj{ id, amount_cents, success } }
POST   /api/webhooks/shipping-providers/{provider}  { event, tracking_number, status }
```

> UNAUTHENTICATED inbound receivers (Modules/Payment/routes/webhook.php and
> Modules/ShippingProvider/routes/webhook.php) — the driver-verified HMAC signature is the
> trust boundary, NOT a JWT, so these do NOT use the collection bearer token. The platform
> calls them; they are documented here for ops/debugging and firewall configuration.
> 
> {provider} is the provider `code` that resolves the driver through its named container
> binding (payment-gateway.{code} / carrier.{code}). Payment providers match [a-z0-9_]+ and
> are rate-limited (throttle:500,1) because signature verification costs a DB read per call;
> shipping carriers match [a-z0-9-]+. Body shape is gateway-specific — the example is
> illustrative only. Only ONLINE gateways receive webhooks (manual gateways like COD/bank
> transfer are confirmed via the authenticated tenant payments approve/reject endpoints).

### Feature Flags

```
GET    /settings/feature-flags
PUT    /settings/feature-flags/{key}  { is_enabled }
```

> Boolean feature flags (REQ-032-005). Registered keys: vendor_self_onboarding, guest_wishlist,
> product_reviews, loyalty_program — an unregistered key is 422, and evaluates as OFF internally
> (a typo must never enable a gated feature).
> 
> Evaluation order in FeatureFlagService::isEnabled(key, tenantId): tenant override row →
> platform-wide row (tenant_id NULL) → the registry default. Omit tenant_id in the body to set
> the platform-wide default; include it to set one tenant's override.
> 
> Exactly one platform-wide row can exist per key. The unique(tenant_id, key) index cannot
> enforce that (SQL treats NULLs as distinct), so the repository does.
> 
> Boolean only in v1 — no percentage rollouts. Admin-only surface: flags are a platform rollout
> control, not something a tenant flips for itself.
> 
> Permissions: settings.feature-flags.show / settings.feature-flags.manage.

---

## Tenant API  `/api/tenant/v1/`

> Actor: tenant-admin. Auth via `{{tenantToken}}` (guard `tenant-api`) plus
> `tenantPermission:<key>` middleware. `tenant_id` is **always** injected from the
> authenticated tenant context — never send it in a request body. Cross-tenant
> resource access returns 404, never 403.

### Auth

```
POST   /auth/login  { identity, password }
POST   /auth/logout
POST   /auth/refresh-token
GET    /auth/get-info
POST   /auth/update-info  { name, username, email, phone, birth_date }
POST   /auth/update-fcm-token  { token, device_id }
DELETE /auth/account
POST   /change-password  { old_password, password, password_confirmation }
POST   /forgot-password  { email }
POST   /resend-otp-code  { email }
POST   /verify-otp-code  { email, code }
POST   /reset-password  { email, code, password, password_confirmation }
```

### My Store (self-service)

```
GET    /me
PUT    /me  { {locale}.name, email, phone }
POST   /me/update-working-hours  { working_days[{ day, is_open, slots }] }
POST   /me/update-owners  { owner_ids[] }
```

> UpdateTenantRequest: {locale}.name, email, phone (+), image (multipart when uploading).

### Tenant Branches

```
GET    /tenant-branches
GET    /tenant-branches/{id}
POST   /tenant-branches  { {locale}.name, tenant_id, address{ {locale}.address, type, phone, latitude, longitude, city_id, state_id, country_id, postal_code }, phone, email }
PUT    /tenant-branches/{id}  { {locale}.name, address{ {locale}.address, type, phone, latitude, longitude, city_id, state_id, country_id, postal_code }, phone, email }
DELETE /tenant-branches/{id}
```

> StoreTenantBranchRequest: {locale}.name (unique per tenant), tenant_id,
> address{ {locale}.address, type, phone, latitude, longitude, city_id,
> state_id, country_id, postal_code }, phone, email.
> **Branch address.** `BranchAddress.address` is translatable
> (`branch_address_translations`). Writes nest it per locale under `address`.
> Non-translatable write fields: `type`, `phone`, coordinates, area IDs,
> `postal_code`. The former `label` field was removed. Reads return the
> current-locale `address`, a locale-keyed `address.translations` map, and when
> loaded nested `city` / `state` / `country`. `tenant_id` is create-only —
> `UpdateTenantBranchRequest` has no rule for it and ignores it.
> `translations` on a branch (and on its address) is a **locale-keyed object**,
> `{"en": {...}, "ar": {...}}`, not a list.

### Tenant Admins (staff)

```
GET    /tenant-admins  ?search=&isActive=
GET    /tenant-admins/{id}
POST   /tenant-admins  { tenant_id, role_id, name, username, email, phone, password, password_confirmation, is_active, blocked }
PUT    /tenant-admins/{id}  { role_id, name, email, phone, is_active, blocked }
DELETE /tenant-admins/{id}
POST   /tenant-admins/{id}/deactivate
POST   /tenant-admins/export
POST   /tenant-admins/import  { file (file) }  (multipart)
POST   /tenant-admins/import/validate  { file (file) }  (multipart)
```

### Tenant Roles & Permissions

```
GET    /permissions
GET    /tenant-roles
GET    /tenant-roles/list-dropdown
GET    /tenant-roles/all
GET    /tenant-roles/{id}
POST   /tenant-roles  { {locale}.name, {locale}.description, permission_type, permissions[] }
PUT    /tenant-roles/{id}  { {locale}.name, {locale}.description, permission_type, permissions[] }
DELETE /tenant-roles/{id}
```

> GAP-001 additions (Modules/TenantAdmin): tenant owners/admins create and manage their own roles. Guard auth:tenant-api; permissions tenant-roles.{show,create,update,destroy}. {locale}.name required per locale (en, ar) and unique per locale; {locale}.description nullable (3..5000 chars). permission_type: all | custom; permissions[] is required when custom, every key must exist in the merged tenant ACL catalog, and the grant-ceiling policy refuses with 403 if the acting admin grants a permission it does not itself hold. Delete returns 400 when the role is still assigned to tenant admins. tenant_id is never accepted from the body. Cross-tenant resource access returns 404, not 403.

### Users (tenant-scoped)

```
GET    /users  ?search=&isActive=
GET    /users/list-dropdown
GET    /users/tenant/{tenantId}
GET    /users/{id}
POST   /users  { name, username, email, phone, password, password_confirmation, is_active, blocked }
PUT    /users/{id}  { name, email, phone, is_active, blocked }
DELETE /users/{id}
POST   /users/{id}/toggle-is-active
POST   /users/export
POST   /users/import  { file (file) }  (multipart)
POST   /users/import/validate  { file (file) }  (multipart)
```

> tenant_id is injected from the authenticated tenant context; do NOT send it in the body.

### Core

```
GET    /configs
GET    /configs/web
GET    /configs/mobile
GET    /configs/terms
GET    /configs/client-terms
GET    /colors
GET    /tags
GET    /import-templates
GET    /import-templates/{key}
POST   /presigned-upload  { upload_group_uuid, model, file_name, file_type }
```

> Core is platform-wide reference data — Colors, Tags and CoreConfig are NOT tenant-scoped,
> so these reads return the same platform set every surface sees (no tenant filtering).
> Reads are unauthenticated storefront routes; the upload route is guarded.
> 
> Configs: index returns general + mobile sections; /web returns general;
> /mobile adds the mobile section; /terms and /client-terms return the localized
> privacy_policy / terms_of_services / cancellation_policy trio for the current locale.
> 
> Colors: read-only list (translatable title per locale + code swatch). Tags: read-only list.
> Import templates: GET / lists available keys; GET /{key} streams the xlsx
> (tenant keys: users, tenant-admins).
> 
> Presigned Upload: auth:tenant-api AND tenantPermission:uploads.generate (REQ-022-005).
> upload_group_uuid must be a valid UUID; model must be in ModelRegistry::getSupportedModels().
> Single via file_name/file_type, batch via files[] — a batch shares ONE expiry across every URL,
> and expires_at is exactly the deadline the URL is signed for. PUT the bytes to upload_url with
> the same Content-Type, then persist the returned s3_key.

### Geo / Areas (read)

```
GET    /area/countries  ?currencyId=&per_page=
GET    /area/countries/{id}
GET    /area/states  ?country_id=&per_page=
GET    /area/states/country/{country_id}
GET    /area/states/{id}
GET    /area/cities  ?country_id=&state_id=&per_page=
GET    /area/cities/country/{country_id}
GET    /area/cities/state/{state_id}
GET    /area/cities/{id}
```

> Platform-wide geography reference data — global, NOT tenant-scoped, so the usual cross-tenant 404 rule does not apply. Read-only: the tenant surface exposes no writes. All list endpoints are pinned to active records only and return the shared {data, pagination} envelope; show returns 404 for an inactive or missing record (enforced explicitly, because the tenant guard bypasses App\Scopes\ActiveScope). Countries eager-load currency and nest it on the resource (no currency_id on this surface). Optional filters: ?currencyId on countries, ?country_id on states and cities, ?state_id on cities, ?per_page on every list. Names are translated via Astrotomic. config/tenant_acl.php registers {countries,states,cities}.show for future use, but no permission middleware is wired to these routes today — auth:tenant-api is the only gate.

### Currencies (read-only)

```
GET    /currencies  ?search=&code=
GET    /currencies/list-dropdown
GET    /currencies/{id}
```

> Platform-level ISO 4217 reference data (global, not tenant-scoped). Read-only here; tenants browse ACTIVE currencies to pick their store currency via tenant_settings.currency_id. Non-admin surfaces force isActive=1.

### Tenant-Vendors (marketplace association)

```
GET    /tenant-vendors  ?search=&status=&vendorId=
GET    /tenant-vendors/{id}
POST   /tenant-vendors/{id}/approve  { status, notes }
POST   /tenant-vendors/{id}/suspend  { status, notes }
POST   /tenant-vendors/{id}/reject  { status, notes }
POST   /tenant-vendors/{id}/pending  { status, notes }
POST   /tenant-vendors/{id}/commission  { commission_percentage }
```

> Force-scoped to the authenticated tenant (404 on cross-tenant). status int enum: 1=pending, 2=approved, 3=suspended, 4=rejected; state-machine-guarded (422 invalid-transition). No tenant store — onboarding is admin-owned.

### Vendor Addresses (read-only)

```
GET    /vendor-addresses  ?search=&vendorId=&type=&countryId=
GET    /vendor-addresses/{id}
```

> Tenant-scoped read-only. An address is visible if its tenant_id matches OR its vendor is approved on the tenant via tenant_vendors.

### Vendor Payout Accounts (read-only)

```
GET    /vendor-payout-accounts  ?search=&vendorId=&provider=&isVerified=
GET    /vendor-payout-accounts/{id}
```

> Tenant-scoped read-only (404 on cross-tenant). external_account_reference is ALWAYS masked on the tenant surface (settlement reference only).

### Notifications

```
GET    /notifications  ?read=&channel=&status=&search=&per_page=
GET    /notifications/{id}
POST   /notifications/{id}/mark-as-read
POST   /notifications/mark-all-as-read
GET    /notifications/topics  ?type=&search=
GET    /notifications/subscriptions
POST   /notifications/topics/subscribe  { topic_key, channels[] }
POST   /notifications/topics/unsubscribe  { topic_key }
```

> The tenant admin's OWN notification inbox — every read is recipient-scoped by (user_id, user_type) from the auth context, so auth:tenant-api is the complete authorization story (no tenant_acl permission key). A TenantAdmin record is itself tenant-bound, so cross-tenant leakage is structurally impossible; another recipient's id returns 404, never 403. Listing covers both direct notifications and broadcast pivot rows on the `database` channel. Filters: read (bool), channel, status (pending|sent|failed), search, per_page (1..100). Topics are the active, subscribable catalog; subscribe accepts an optional channels[] override, and both subscribe/unsubscribe are idempotent (the response reports was_already_subscribed / was_subscribed).

### Support Tickets (tenant-scoped)

```
GET    /support-tickets  ?search=&status=&priority=&creatorType=&creatorId=
GET    /support-tickets/{id}
PUT    /support-tickets/{id}  { response, status, priority }
PATCH  /support-tickets/{id}  { response, status, priority }
```

> Force-scoped to the authenticated tenant (404, never 403 cross-tenant). status int enum: 1=submitted, 2=reviewing, 3=resolved, 4=rejected. priority int enum: 1=low, 2=normal, 3=high, 4=urgent. reviewed_by/reviewed_at stamped when response/status supplied. PATCH is a verb alias of the same PUT update (identical UpdateSupportTicketRequest).

### FAQs (tenant-scoped)

```
GET    /faqs  ?search=&isActive=&faqCategoryId=
PUT    /faqs/reorder  { ids[] }
GET    /faqs/{id}
POST   /faqs  { {locale}.question, {locale}.answer, faq_category_id, sort_order, is_active }
PUT    /faqs/{id}  { {locale}.question, {locale}.answer, faq_category_id, sort_order, is_active }
PATCH  /faqs/{id}/toggle-is-active
DELETE /faqs/{id}
GET    /faq-categories  ?search=&isActive=
GET    /faq-categories/{id}
POST   /faq-categories  { {locale}.name, sort_order, is_active }
PUT    /faq-categories/{id}  { {locale}.name, sort_order, is_active }
PATCH  /faq-categories/{id}/toggle-is-active
DELETE /faq-categories/{id}
```

> Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. {locale}.question + {locale}.answer required per supported locale (en, ar). reorder rewrites sort_order for the given ids; all ids must belong to the tenant. faq_category_id is nullable.

### Brands (tenant-scoped)

```
GET    /brands  ?search=&isActive=&websiteUrl=
GET    /brands/{id}
POST   /brands  { en.name, ar.name, en.description, ar.description, website_url, sort_order, is_active, image (file) }  (multipart)
PUT    /brands/{id}  { en.name, ar.name, en.description, ar.description, website_url, sort_order, is_active, image (file) }  (multipart)
PATCH  /brands/{id}/toggle-is-active
DELETE /brands/{id}
```

> Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. {locale}.name required per supported locale (en, ar); {locale}.description optional. slug auto-generated by eloquent-sluggable. image is a multipart file upload (logo). website_url nullable URL. is_active is tinyInteger (0/1).

### Categories (tenant-scoped)

```
GET    /category/categories  ?search=&isActive=&parentId=&dateRange=
GET    /category/categories/list-dropdown  ?search=&isActive=&parentId=
GET    /category/categories/tree
GET    /category/categories/{id}
POST   /category/categories  { en.name, ar.name, en.slug, ar.slug, en.meta_title, ar.meta_title, en.meta_description, ar.meta_description, en.description, ar.description, parent_id, sort_order, is_active, image (file), icon (file) }  (multipart)
PUT    /category/categories/{id}  { en.name, ar.name, en.slug, ar.slug, en.meta_title, ar.meta_title, en.meta_description, ar.meta_description, en.description, ar.description, parent_id, sort_order, is_active, image (file), icon (file) }  (multipart)
PATCH  /category/categories/{id}/toggle-is-active
DELETE /category/categories/{id}
```

> Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. Self-referencing via parent_id (adjacency list); parent must belong to the same tenant and cannot be the category itself. {locale}.name + {locale}.slug required per supported locale (en, ar), unique per (tenant, locale, slug). image/icon are multipart file uploads. is_active is tinyInteger (0/1). tree returns the nested subtree (any depth) for the authenticated tenant.

### Taxes (tenant-scoped)

```
GET    /taxes  ?search=&isActive=&countryId=
GET    /taxes/list-dropdown
GET    /taxes/{tax}
POST   /taxes  { {locale}.name, code, rate, country_id, is_active }
PUT    /taxes/{tax}  { {locale}.name, code, rate, country_id, is_active }
PATCH  /taxes/{id}/toggle-is-active
DELETE /taxes/{tax}
```

> Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. {locale}.name required per supported locale (en, ar). code is unique (max 50, e.g. VAT, GST, SALES_US). rate is decimal(8,4) percentage (0-100). country_id is nullable FK to countries. is_active is tinyInteger (0/1). toggleIsActive flips is_active. No export endpoint on the tenant surface.

### Products (tenant catalog)

```
GET    /product/products  ?search=&status=&type=&vendorId=&brandId=&categoryId=&isFeatured=&dateRange=
GET    /product/products/list-dropdown
GET    /product/products/export  ?search=&status=&type=&vendorId=&brandId=
POST   /product/products/import  { file (file) }  (multipart)
GET    /product/products/imports/{id}  → scoped progress / first100 row corrections
GET    /product/products/{id}
POST   /product/products  { {locale}.name, type, status, sku, slug, brand_id, categories[], weight, weight_unit, sort_order, is_featured, published_at }
PUT    /product/products/{id}  { {locale}.name, type, status, sku, slug, brand_id, categories[], sort_order, is_featured, published_at }
GET    /product/products/{id}/review
GET    /product/products/{id}/review/events  ?before_id=
POST   /product/products/{id}/publish  { idempotency_key, expected_revision, content_fingerprint, message }
POST   /product/products/{id}/reject  { idempotency_key, expected_revision, content_fingerprint, message }
POST   /product/products/{id}/unpublish
DELETE /product/products/{id}
```

> Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id is auto-merged from auth context — do NOT send it in the body. StoreProductRequest: {locale}.name required per supported locale (en, ar); {locale}.slug/description/short_description/meta_* optional. type ∈ ProductType (1=simple, 2=variable). status ∈ ProductStatus (1=draft, 2=active, 3=inactive, 4=archived, 5=under_review). brand_id/categories must belong to the same tenant. weight_unit ∈ WeightUnit (1=g, 2=kg, 3=lb). image is multipart (nullable). publish/unpublish flip published_at. Permissions: catalog.products.{show,create,update,destroy,export,import}.

### Product Variants

```
GET    /product/products/{productId}/variants
POST   /product/products/{productId}/variants/generate  { matrix{ 1, 2 } }
PUT    /product/products/{productId}/variants/{variantId}  { {locale}.name, sku, price, compare_at_price, cost_price, weight, is_active, sort_order, attributeValues[] }
DELETE /product/products/{productId}/variants/{variantId}
```

> Nested under a tenant-owned product (productId). GenerateVariantsRequest.matrix is a map of attribute_id => [attribute_value_id, ...] — all values must belong to attributes in the current tenant. UpdateVariantRequest: {locale}.name optional, sku nullable, price/compare_at_price/cost_price numeric, attributeValues integer array (existing attribute_values ids). Wrong-tenant product → 404.

### Product Images

```
POST   /product/products/{productId}/images  { file (file), alt_text }  (multipart)
PUT    /product/products/{productId}/images/reorder  { ids[] }
DELETE /product/products/{productId}/images/{imageId}
```

> Nested under a tenant-owned product (productId). upload: multipart `file` (image) + optional `alt_text`. reorder: ordered `ids` array rewrites sort order. delete: removes a single image by imageId. Wrong-tenant product → 404. Permission: catalog.products.update.

### Attributes (tenant catalog)

```
GET    /product/attributes
GET    /product/attributes/{id}
POST   /product/attributes  { {locale}.name, type, attribute_group_id, is_filterable, is_required, sort_order, values[{ en.label, en.value, color_hex, sort_order }] }
PUT    /product/attributes/{id}  { {locale}.name, type, attribute_group_id, is_filterable, is_required, sort_order }
DELETE /product/attributes/{id}
```

> Force-scoped to the authenticated tenant. tenant_id auto-merged from auth. {locale}.name required per supported locale (en, ar). type ∈ AttributeType (1=select, 2=text, 3=color, 4=boolean). attribute_group_id nullable FK to attribute_groups in the same tenant. values[] optional inline creation (translatable label/value per locale, color_hex for color type).

### Attribute Groups

```
GET    /product/attribute-groups
GET    /product/attribute-groups/{id}
POST   /product/attribute-groups  { {locale}.name, sort_order }
PUT    /product/attribute-groups/{id}  { {locale}.name, sort_order }
DELETE /product/attribute-groups/{id}
```

> Force-scoped to the authenticated tenant. tenant_id auto-merged from auth. {locale}.name required per supported locale (en, ar). sort_order nullable integer.

### Attribute Values

```
GET    /product/attribute-values
GET    /product/attribute-values/{id}
POST   /product/attribute-values  { attribute_id, {locale}.label, {locale}.value, color_hex, sort_order }
PUT    /product/attribute-values/{id}  { attribute_id, {locale}.label, {locale}.value, color_hex, sort_order }
DELETE /product/attribute-values/{id}
```

> Force-scoped to the authenticated tenant. attribute_id must exist in the current tenant. {locale}.label + {locale}.value required per supported locale (en, ar). color_hex nullable (max 7, for color-type attributes). sort_order nullable integer.

### Flash Sales (tenant)

```
GET    /flash-sales  ?search=&status=&dateRange=
GET    /flash-sales/schedule-options
GET    /flash-sales/{id}
POST   /flash-sales  { en{ name, slug, description }, ar{…}, starts_at, ends_at, publish, allows_stacking, accepts_vendor_proposals }
PUT    /flash-sales/{id}  { en{ name, slug, description }, ar{…}, starts_at, ends_at, allows_stacking, accepts_vendor_proposals }
POST   /flash-sales/{id}/activate
POST   /flash-sales/{id}/end
POST   /flash-sales/{id}/cancel
DELETE /flash-sales/{id}
GET    /flash-sales/{id}/proposals
POST   /flash-sales/{id}/proposals/{proposalId}/approve  { revision, reason? }
POST   /flash-sales/{id}/proposals/{proposalId}/reject   { revision, reason }
GET    /flash-sales/{id}/report
```

Tenant scope comes from the authenticated context. Use `publish: false` to create an explicit draft. Activate publishes a complete schedule and returns the derived campaign phase. Vendor approval uses `flash-sales.approve-proposals`. Reports use `reports.show`.

### Flash Sale Products

```
GET    /flash-sales/{flashSaleId}/products
POST   /flash-sales/{flashSaleId}/products  { variant_id, sale_price, stock_limit, per_buyer_limit, is_active }
POST   /flash-sales/{flashSaleId}/products/bulk  { products[], preview? }
PATCH  /flash-sales/{flashSaleId}/products/{variantId}
DELETE /flash-sales/{flashSaleId}/products/{variantId}
```

> Nested under a tenant-owned flash sale (flashSaleId). StoreFlashSaleProductRequest: variant_id (exists in product_variants), sale_price numeric >= 0, stock_limit nullable integer >= 1, is_active ∈ 0|1. Wrong-tenant flash sale → 404.

### Banners (tenant)

```
GET    /banners  ?search=&isActive=&placement=&dateRange=
GET    /banners/destinations  ?type=&search=&id=
GET    /banners/{id}
POST   /banners  (JSON or multipart)
PUT    /banners/{id}  (JSON)
POST   /banners/{id}  (multipart with _method=PUT)
PATCH  /banners/{id}/toggle-is-active
DELETE /banners/{id}
```

Tenant writes use the authenticated workspace, and requests for a foreign
banner return 404. The titles are required in `en` and `ar`. `subtitle` and
`description` are optional. Send nested language objects in JSON, or bracketed
keys such as `en[title]` in multipart. Upload artwork using `image` and
`mobile_image`. `placement` takes an integer from the [Banner placement
table](modules/banner.md#placement-identifiers). A blank `sort_order` uses `1`.
`link_url` accepts an HTTP(S) URL or a store-relative path such as `/shop`.
Use `_self` for the current tab and `_blank` for a new tab. `is_active`
accepts `0` or `1`. `starts_at` and `ends_at` are optional and stored in
UTC. Permissions are `banners.show`, `banners.create`,
`banners.update`, and `banners.destroy`.

The tenant dashboard sends `draft: 1` on save. Staff with Banner CRUD
permissions and without `storefront.settings.manage` always save drafts.
Publish through the tenant [Storefront Design](#storefront-design-tenant)
revision endpoint. Removing or toggling a **published** banner immediately
requires `storefront.settings.manage` in addition to the Banner action
permission. Management records include `schedule_state` and
`has_unpublished_changes`. `published_is_active` is null for a draft-only
record and otherwise reports the published activation flag.

Use `destination_type` and `destination_id` for a typed link. Use null for
both and supply `link_url` for a manual link. Picker types are `product`,
`category`, `page`, and `flash_sale`. The picker requires `banners.show` and
returns up to 25 `{id, label, url}` entries from the current tenant. An
unavailable selected `id` returns 404.
Changing a typed destination requires a selectable ID. Publishing an enabled
draft that still points to an unavailable destination returns 422.

**Banner performance** requires `reports.show`.

```
GET /reports/banner-performance?from=YYYY-MM-DD&to=YYYY-MM-DD&page=1
```

`from` and `to` are inclusive UTC impression dates, supplied together for
up to 180 calendar days through today. The default is the last 30 calendar
days including today. The response includes `from`, `to`, `retained_from`,
`collection_enabled`, `totals`, `placements`, and `banners`. Totals and
rows contain `impressions`, `clicks`, and a `ctr` ratio between 0 and 1
(`null` when impressions are zero). Placement rows include the placement
key. `banners` contains `items`, `page`, and `has_more`, with up to 25
rows per page. Each item adds `banner_id` and its latest published `title`
when available. The authenticated workspace supplies tenant scope.

### CMS Pages (tenant)

```
GET    /cms/pages  ?search=&status=&dateRange=&per_page=
GET    /cms/pages/{id}
POST   /cms/pages  { slug, sort_order, {locale}.title, {locale}.slug, {locale}.content, {locale}.meta_title, {locale}.meta_description }
PUT    /cms/pages/{id}  { {locale}.title, sort_order }
PATCH  /cms/pages/{id}/status  { status }
POST   /cms/pages/{id}/publish
POST   /cms/pages/{id}/archive
DELETE /cms/pages/{id}
```

> The tenant's own CMS pages (Modules/Cms, REQ-043-001): full CRUD plus the
> draft/published/archived lifecycle. Guard tenant-api; permissions
> cms-pages.{show,create,update,publish} (publish covers publish + archive + the generic
> status transition); destroy needs cms-pages.destroy. status int enum (CmsPageStatus):
> 1=draft, 2=published, 3=archived.
> Allowed transitions: draft->published|archived, published->archived, archived->draft
> (restore); an illegal transition returns 422, a missing page 404.
> Writes: slug required kebab-case max 255 unique per tenant; {locale}.title +
> {locale}.slug required per supported locale (en, ar) - an omitted slug is derived from
> the title; {locale}.content/meta_title (max 255)/meta_description (max 1000) optional.
> status is NEVER accepted in the body - pages start as draft and move via the lifecycle
> endpoints. List filters (camelCase): search (slug/title), status, dateRange[2] on
> created_at, per_page (default 10).
> Tenant-scoped endpoint. Resources are resolved only within the current tenant context.
> Cross-tenant resource access returns 404.

### CMS Navigation Menus (tenant)

```
GET    /cms/navigation-menus  ?search=&location=&isActive=&dateRange=&per_page=
GET    /cms/navigation-menus/{id}
POST   /cms/navigation-menus  { location, is_active, {locale}.name, {locale}.slug, items[{ label, url, target, is_active, sort_order }] }
PUT    /cms/navigation-menus/{id}  { {locale}.name, items[{ label, url, sort_order }] }
PATCH  /cms/navigation-menus/{id}/toggle-is-active
DELETE /cms/navigation-menus/{id}
```

> Tenant's navigation menus with nested, ordered items (REQ-043-003). Guard tenant-api;
> permissions navigation-menus.{show,create,update,destroy}; toggle-is-active needs
> navigation-menus.update. location: required snake_case machine key unique per tenant
> (e.g. header, footer). {locale}.name + {locale}.slug required per locale (en, ar), slug
> derived from name when omitted. is_active 0|1. items[] is optional and sending it
> REPLACES the whole item set: each item has label (required, max 255), url (nullable
> URL, max 255), entity_type in the storable NavigationMenuItemLinkType set
> (1=cms_page, 2=category) with entity_id required_with entity_type - the linked record
> must exist in the SAME tenant (a foreign id is reported as unknown, never forbidden),
> nullable parent_id/sort_order, target in _self|_blank|_parent|_top, is_active 0|1.
> show resolves each item's link target for the management UI. List filters:
> search (location/name), location, isActive, dateRange, per_page (default 10).
> Tenant-scoped endpoint. Resources are resolved only within the current tenant context.
> Cross-tenant resource access returns 404.

### CMS Content Blocks (tenant)

```
GET    /cms/content-blocks  ?search=&type=&isActive=&dateRange=&per_page=
GET    /cms/content-blocks/{id}
POST   /cms/content-blocks  { key, type, is_active, {locale}.content }
PUT    /cms/content-blocks/{id}  { {locale}.content, type }
PATCH  /cms/content-blocks/{id}/toggle-is-active
DELETE /cms/content-blocks/{id}
```

> Tenant's reusable content blocks (REQ-043-002): key-addressed translatable fragments
> rendered by the storefront. Guard tenant-api; permissions
> content-blocks.{show,create,update,destroy}; toggle-is-active needs
> content-blocks.update. key: required snake_case machine identifier (max 255, e.g.
> footer_text), unique per tenant not globally. type in ContentBlockType (1=html, 2=text,
> 3=markdown). {locale}.content optional per locale (en, ar). is_active 0|1. List
> filters: search (key/content), type, isActive, dateRange, per_page (default 10).
> Tenant-scoped endpoint. Resources are resolved only within the current tenant context.
> Cross-tenant resource access returns 404.

### Loyalty Program (tenant)

```
GET    /loyalty/program
PUT    /loyalty/program  { code, currency_id, timezone }
POST   /loyalty/program/pause
POST   /loyalty/program/resume
POST   /loyalty/program/deactivate
POST   /loyalty/program/wind-down  { outstanding_points_disposition, wind_down_ends_at }
GET    /loyalty/program/versions  ?per_page=
POST   /loyalty/program/versions  { earn_numerator, earn_denominator, value_numerator, value_denominator, minimum_redemption_points, redemption_increment, percentage_cap, reservation_ttl_minutes, expiry_days, minimum_grace_days, qualification_metric, negative_floor, adjustment_threshold_points, fund_discount, fund_tax, fund_shipping, fund_fees, fund_gift_card, fund_loyalty, redeem_discount, redeem_tax, redeem_shipping, redeem_fees, stacking_allowed, first_order_bonus_enabled, maker_checker_required, tenant_funded }
GET    /loyalty/program/versions/{version}
POST   /loyalty/program/versions/{version}/activate
```

> Points program configuration and lifecycle (Modules/Loyalty): each tenant has ONE
> program mutated through immutable versions. Guard tenant-api; permissions
> loyalty.program.{show,manage,activate} - manage covers update + version creation,
> activate covers pause/resume/deactivate/wind-down/version activation. Program status
> (LoyaltyProgramStatus): 1=draft, 2=scheduled, 3=active, 4=paused, 5=winding_down,
> 6=inactive. PUT /loyalty/program accepts only code (max 64), currency_id
> (exists:currencies,id), timezone. wind-down body: outstanding_points_disposition in
> LoyaltyOutstandingPointsDisposition (1=redeem_during_wind_down,
> 2=expire_at_published_deadline, 3=migrate_to_replacement_program); wind_down_ends_at
> (future date) required for 1|2; replacement_program (uuid) required for 3.
> pause/resume/deactivate carry no body. Version creation: earn_numerator/
> earn_denominator/value_numerator/value_denominator required ints >= 1; all fund_*/
> redeem_*/stacking_allowed/first_order_bonus_enabled/maker_checker_required/
> tenant_funded are 0|1 ints; qualification_metric (1=rolling_points, 2=rolling_spend).
> Version status (LoyaltyProgramVersionStatus): 1=draft, 2=pending_approval, 3=scheduled,
> 4=active, 5=retired. Versions list supports per_page (default 15); version ids in URLs
> are UUIDs. Tenant-scoped endpoint. Resources are resolved only within the current
> tenant context. Cross-tenant resource access returns 404.

### Loyalty Tiers (tenant)

```
GET    /loyalty/tiers  ?per_page=
POST   /loyalty/tiers  { code, qualification_metric, threshold_value, earn_multiplier_numerator, earn_multiplier_denominator, evaluation_window_days, grace_period_days, benefit_codes[], sort_order, translations[{ locale, name, description }] }
GET    /loyalty/tiers/{tier}
PUT    /loyalty/tiers/{tier}  { threshold_value, translations[{ locale, name, description }] }
POST   /loyalty/tiers/{tier}/deactivate
```

> Membership tiers of the tenant's loyalty program. Guard tenant-api; permissions
> loyalty.tiers.{show,manage}. qualification_metric in LoyaltyQualificationMetric
> (1=rolling_points, 2=rolling_spend); tier status (LoyaltyTierStatus): 1=active,
> 2=inactive. Create: code required (max 64), qualification_metric, threshold_value
> (int >= 0), earn_multiplier_numerator/denominator (int >= 1), and translations[]
> required - each {locale in en|ar (distinct), name required max 255, description
> optional max 5000}; optional evaluation_window_days, grace_period_days,
> benefit_codes[] (max 64 each, distinct), sort_order, effective_from/effective_to
> (end after start). Update: same fields, all sometimes. deactivate is the removal path
> (no body). Tier ids in URLs are UUIDs; listing is ordered by sort_order and paginated
> via per_page (default 15). Tenant-scoped endpoint. Resources are resolved only within
> the current tenant context. Cross-tenant resource access returns 404.

### Loyalty Accounts (tenant)

```
GET    /loyalty/accounts  ?status=&tier_id=&per_page=
GET    /loyalty/accounts/{account}
POST   /loyalty/accounts/{account}/suspend  { reason }
POST   /loyalty/accounts/{account}/resume
POST   /loyalty/accounts/{account}/adjustments  { points, reason_code, explanation, credit_expiry_policy, credit_expires_at, idempotency_key }
```

> Customer loyalty accounts (points balances) under the tenant's program. Guard
> tenant-api; permissions loyalty.accounts.{view,manage-status,adjust}. status int enum
> (LoyaltyAccountStatus): 1=active, 2=suspended, 3=closed. suspend takes reason
> (required, max 1000); resume takes no body. Adjustment submit is the maker step:
> points required integer NOT 0 (positive=credit, negative=debit), reason_code int >= 1,
> explanation required max 2000, credit_expiry_policy (1=follow program expiry window,
> 2=explicit credit_expires_at, 3=never expires), credit_expires_at nullable future
> date, idempotency_key required max 128 (replays are deduplicated). Adjustments at or
> above the version threshold stay pending for checker approval (see Adjustments
> folder). List filters are read directly by the service in snake_case: status, tier_id
> (internal int tier id), plus per_page (default 15). Account ids in URLs are UUIDs.
> Tenant-scoped endpoint. Resources are resolved only within the current tenant
> context. Cross-tenant resource access returns 404.

### Loyalty Adjustments (tenant)

```
GET    /loyalty/adjustments  ?status=&per_page=
POST   /loyalty/adjustments/{adjustment}/approve  { decision_note, password }
POST   /loyalty/adjustments/{adjustment}/reject  { decision_note, password }
```

> Maker-checker queue for manual point adjustments. Guard tenant-api; listing needs
> loyalty.accounts.adjust; approve/reject need loyalty.accounts.approve-large-adjustment.
> status int enum (LoyaltyAdjustmentStatus): 1=pending, 2=approved, 3=rejected, 4=posted,
> 5=cancelled. Both decisions REQUIRE step-up authentication: decision_note (required,
> max 2000) AND password (must match the authenticated tenant admin's current password
> - current_password:tenant-api). List filter: status (snake_case, applied directly),
> plus per_page (default 15). Adjustment ids in URLs are UUIDs. Tenant-scoped endpoint.
> Resources are resolved only within the current tenant context. Cross-tenant resource
> access returns 404.

### Loyalty Reports & Exports (tenant)

```
GET    /loyalty/liability
GET    /loyalty/reconciliation
GET    /loyalty/reports/aging
GET    /loyalty/reports/engagement
POST   /loyalty/exports  { report_type, filters{ status } }
GET    /loyalty/exports/{export}
GET    /loyalty/exports/{export}/download
```

> Liability, aging, engagement, reconciliation and queued CSV exports. Guard tenant-api;
> permissions loyalty.liability.view (liability + aging), loyalty.reports.view
> (engagement), loyalty.reconcile, loyalty.export. liability/aging/reconciliation take
> no filters (aging buckets are fixed 7/30/60/90 days). Exports run on the exports
> queue: POST returns 202 with a public_id. report_type int: 1=ledger transactions,
> 2=accounts, 3=point lots, 4=adjustment requests (anything else fails the job); the
> optional filters array is stored with the request. Export status
> (LoyaltyExportStatus): 1=queued, 2=processing, 3=completed, 4=failed, 5=expired.
> Download streams the CSV from tenant-isolated storage (formula-neutralized) only
> while the export is completed and un-expired. Export ids in URLs are UUIDs.
> Tenant-scoped endpoint. Resources are resolved only within the current tenant
> context. Cross-tenant resource access returns 404.

### Reviews (tenant moderation)

```
GET    /reviews  ?search=&status=&productId=&userId=&rating=&isVerifiedPurchase=&dateRange=&per_page=
GET    /reviews/{review}
PUT    /reviews/{review}/approve
PUT    /reviews/{review}/reject  { reason }
POST   /reviews/{review}/respond  { body }
```

> The tenant moderation surface for product reviews (Modules/Review) - the only
> authority that moves a review status after submission. Guard tenant-api; permissions
> reviews.{show,approve,reject,respond}. status int enum (ReviewStatus): 1=pending,
> 2=approved, 3=rejected, 4=hidden. approve (PUT, no body) and reject (PUT, reason
> required max 1000) are the moderation actions; respond posts a public store reply
> (body required max 3000, 201). List filters (ReviewFilter, camelCase): search
> (title/body/author name+email), status, productId, userId, rating (1-5),
> isVerifiedPurchase, dateRange, per_page (default 15). Review ids are plain ints.
> Tenant-scoped endpoint. Resources are resolved only within the current tenant
> context. Cross-tenant resource access returns 404.

### Review Settings (tenant)

```
GET    /review-settings
PUT    /review-settings  { review_auto_approve }
```

> The per-tenant review_auto_approve flag (Modules/Review): when true, newly submitted
> reviews are approved immediately with no moderation step. Guard tenant-api;
> permission review_settings.manage covers both GET and PUT. PUT body:
> review_auto_approve required boolean (true/false); the response always echoes the
> effective value as a boolean. There is no id segment - the tenant is the JWT one.
> Tenant-scoped endpoint. Resources are resolved only within the current tenant
> context. Cross-tenant resource access returns 404.

### Product Questions (tenant moderation)

```
GET    /questions  ?search=&status=&productId=&userId=&dateRange=&per_page=
GET    /questions/{question}
PUT    /questions/{question}/publish
POST   /questions/{question}/answer  { answer }
```

> Q&A moderation (Modules/Review): customer product questions and the tenant's official
> answers. Guard tenant-api; permissions reviews.show (list/get), reviews.approve
> (publish), reviews.respond (answer). status int enum (ProductQuestionStatus):
> 1=pending, 2=published, 3=hidden; publish (PUT, no body) makes a pending question
> public. answer: answer required string max 3000 (201) - the tenant answers as the
> store. List filters (ProductQuestionFilter, camelCase): search (question text),
> status, productId, userId, dateRange, per_page (default 15). Question ids are plain
> ints. Tenant-scoped endpoint. Resources are resolved only within the current tenant
> context. Cross-tenant resource access returns 404.

### Return Policy (tenant)

```
GET    /return-policy
```

> The tenant's active return window (Modules/OrderReturn, REQ-053-006). Guard
> tenant-api; permission return_policy.manage. Read-only today: returns
> return_window_days resolved for the current tenant (module config now; becomes a
> per-tenant Settings (032) lookup behind this same endpoint without a contract
> change). No query params, no body. Tenant-scoped endpoint. Resources are resolved
> only within the current tenant context. Cross-tenant resource access returns 404.

### Dashboard Widgets (tenant)

```
GET    /dashboard/widgets/{key}  ?period=
```

> Single-widget dashboard reads for the tenant surface (Modules/Dashboard). Guard
> tenant-api; permission dashboard.show. {key} in overview, revenue, orders, low_stock,
> products, support - an unknown key is 404. period in today|7d|30d (default today).
> Responses carry {key, period, available, data, generated_at, cache_ttl_seconds} and
> are cached per actor/tenant/widget/period (default TTL 300s). Tenant-scoped
> endpoint. Resources are resolved only within the current tenant context.
> Cross-tenant resource access returns 404.

### Gift Card Policies (tenant)

```
GET    /gift-card-policies/{type}
PUT    /gift-card-policies/{type}  { denominations[], minimum_amount, maximum_amount, expiry_days, purchase_refundable, stacking_enabled, notify_on_issue, notify_on_redemption, notify_before_expiry, maximum_cards_per_order, reservation_ttl_minutes, status }
```

> Per-tenant issue policy for one gift card type (Modules/GiftCard). Guard tenant-api;
> permissions gift-card-policies.{show,update}. {type} in purchased|compensatory
> (GiftCardType 1|2) - anything else 404s at the route constraint. PUT body (all
> sometimes): denominations[] (max 20, each decimal gt 0), minimum_amount /
> maximum_amount (decimal, max >= min), expiry_days (int >= 1), purchase_refundable,
> stacking_enabled, notify_on_issue, notify_on_redemption, notify_before_expiry (0|1
> ints), maximum_cards_per_order (1-20), reservation_ttl_minutes (5-1440), status
> ('1'|'2'|active|inactive). GET returns 404 until a policy row exists for the type.
> Tenant-scoped endpoint. Resources are resolved only within the current tenant
> context. Cross-tenant resource access returns 404.

### Tenant Suspension State

```
GET    /me/suspension-state
```

> Self-check of the authenticated tenant's platform standing (Modules/Tenant). Guard
> tenant-api; permission my-tenant-management.show. GET only, no params: returns
> {status: 'active'|'suspended', reason, remediation} - reason/remediation are null
> while active. The tenant comes from the authenticated context; there is no id
> segment to get wrong, and a missing tenant context is 404.

### Search Query Log (tenant)

```
GET    /search/query-log  ?zeroResultsOnly=&dateRange=&per_page=
```

> The tenant's own storefront search log (Modules/Search, REQ-037-005). Guard
> tenant-api; permission search-query-log.show. Filters (camelCase): zeroResultsOnly
> (bool - only queries that returned 0 hits), dateRange[2] on created_at, per_page
> (default 15). A ?tenantId= that names another tenant is answered 404, never a
> filtered-empty 200 and never 403 (anti-enumeration). Tenant-scoped endpoint.
> Resources are resolved only within the current tenant context. Cross-tenant resource
> access returns 404.

### Inventory Locations (tenant)

```
GET    /inventory/locations  ?search=&type=&isActive=
GET    /inventory/locations/{id}
POST   /inventory/locations  { code, name{ en, ar }, type, tenant_branch_id, is_active }
PUT    /inventory/locations/{id}  { code, name{ en }, type, tenant_branch_id, is_active }
DELETE /inventory/locations/{id}
```

> Force-scoped to the authenticated tenant (404, never 403 cross-tenant). tenant_id auto-merged from auth. StoreInventoryLocationRequest: code (required, max 50, unique per tenant), name (translatable array; name.en required, name.ar nullable), type ∈ InventoryLocationType (1=warehouse, 2=store, 3=virtual), tenant_branch_id nullable FK, is_active nullable boolean. Permissions: inventory.locations.{show,create,update,destroy}.

### Inventory Balances (tenant)

```
GET    /inventory/balances  ?variantId=&locationId=&lowStock=
GET    /inventory/balances/{variantId}
```

> Force-scoped to the authenticated tenant. show returns the balance aggregate for a single variant (across the tenant's locations). lowStock filters to balances at/below their threshold. Permission: inventory.balances.show.

### Inventory Adjustments (tenant)

```
GET    /inventory/adjustments  ?search=&status=&locationId=&dateRange=
POST   /inventory/adjustments  { reason, notes, items[{ variant_id, quantity_change }] }
GET    /inventory/adjustments/{id}
```

> Force-scoped to the authenticated tenant. StoreInventoryAdjustmentRequest: reason (required, max 255), notes nullable, items[] required (min 1) — each item has variant_id (must belong to this tenant) and quantity_change (integer, NOT 0; positive = stock in, negative = stock out). status ∈ InventoryAdjustmentStatus (1=pending, 2=applied). Permissions: inventory.adjustments.{show,create}.

### Inventory Movements (tenant)

```
GET    /inventory/movements  ?type=&variantId=&locationId=&dateRange=&search=
```

> Read-only audit trail of every stock movement (in/out/transfer/adjustment/return). Force-scoped to the authenticated tenant. type ∈ InventoryMovementType (1=in, 2=out, 3=transfer, 4=adjustment, 5=return, 6=transfer_in, 7=transfer_out, 8=adjustment_in, 9=adjustment_out). Permission: inventory.movements.show.

### Coupons

```
GET    /coupons  ?search=&type=&isActive=&active=&firstOrderOnly=&valueRange[]&valueRange[]&dateRange[]&dateRange[]&per_page=
POST   /coupons  { {locale}.name, {locale}.description, code, type, value, min_order_amount, max_discount_amount, usage_limit_global, usage_limit_per_user, is_active, is_stackable, first_order_only, starts_at, ends_at, product_ids[], category_ids[] }
GET    /coupons/{id}
PUT    /coupons/{id}  { {locale}.name, {locale}.description, code, type, value, min_order_amount, max_discount_amount, usage_limit_global, usage_limit_per_user, is_active, is_stackable, first_order_only, starts_at, ends_at, product_ids[], category_ids[] }
DELETE /coupons/{id}
GET    /coupons/{id}/redemptions  ?search=&userId=&orderId=&status=&amountRange[]&amountRange[]&dateRange[]&dateRange[]&per_page=
GET    /coupons/export  ?search=&type=&isActive=&active=&expired=&firstOrderOnly=&valueRange[]&valueRange[]&dateRange[]&dateRange[]
GET    /coupons/batches  ?page=&per_page=
POST   /coupons/batches  { batch_name, quantity, request_id, prefix?, en, ar, type, value, is_active, ...shared_rules }
GET    /coupons/batches/{id}/export
```

Batch create accepts 1–100 codes and the ordinary coupon eligibility fields.
The server assigns both usage limits to one. Send the same UUID and payload
to recover a successful request without creating more codes. The create
response contains `id`, `name`, `quantity`, and `created_at`. The download
returns a private CSV with one `code` column.

> Discount coupons (Modules/Coupon, REQ-042). Guard auth:tenant-api; permissions coupons.{show,create,update,destroy,redemptions.show,export}. type is a STRING enum: percentage | fixed | free_shipping — value is a percent <= 100 for percentage, a money amount for fixed, ignored for free_shipping. code: max 64, [A-Za-z0-9_-], uppercased before save, unique PER TENANT (422 when taken). {locale}.name required per locale (en, ar). product_ids[]/category_ids[] must belong to the same tenant (cross-tenant linkage rejected at validation). Redemptions status STRING enum: pending (reserved), confirmed (permanent), released (reverted); deleting a coupon that has redemptions is a 422 business-rule refusal. Export is a GET xlsx stream (throttle 10/min) honoring the index filters plus expired. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. Coupon codes are unique per tenant.

### Promotions

```
GET    /promotions  ?search=&status=&type=&dateRange[]&dateRange[]&per_page=
POST   /promotions  { name, type, status, priority, is_stackable, starts_at, ends_at, rules[{ condition_type, payload_json }], rewards[{ reward_type, payload_json }] }
GET    /promotions/{promotion}
PUT    /promotions/{promotion}  { name, type, status, priority, is_stackable, starts_at, ends_at, rules[{ condition_type, payload_json }], rewards[{ reward_type, payload_json }] }
DELETE /promotions/{promotion}
POST   /promotions/{id}/activate
```

> Rule/reward cart promotions (Modules/Promotion, REQ-046). Guard auth:tenant-api; permissions promotions.{show,create,update,destroy} — activate rides promotions.update. status int enum: 1=draft, 2=active, 3=ended, 4=cancelled. type is a free-form string (max 100), NOT an enum. A promotion is born a draft: create accepts status 1 only, and going live MUST run POST /promotions/{id}/activate, which rejects overlaps with non-stackable active promotions at the same priority (422 with a conflicting_promotion field); update accepts status 1/3/4 only. rules[].condition_type and rewards[].reward_type are strings (max 100) each with a payload_json object. Filters: search (matches name, type, tenant), status, type, dateRange[2] on created_at, per_page. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Price Lists

```
GET    /price-lists  ?search=&userGroupId=&currencyId=&isActive=&dateRange[]&dateRange[]&per_page=
POST   /price-lists  { name, currency_id, audience_type, user_group_id?, priority?, is_active?, valid_from?, valid_to? }
GET    /price-lists/{id}  ?include_items=0
PUT    /price-lists/{id}  { expected_revision?, name?, currency_id?, audience_type?, user_group_id?, priority?, is_active?, valid_from?, valid_to? }
DELETE /price-lists/{id}  ?expected_revision=
GET    /price-lists/{id}/items  ?page=&per_page=&include_revision=1
POST   /price-lists/{id}/items  { expected_revision?, items[{ variant_id, price, min_quantity?, create_only? }] }
DELETE /price-lists/{id}/items/{item}  ?expected_revision=
```

> Guard `auth:tenant-api` with `price_lists.{show,create,update,destroy,manage_items}`. Tenant context determines ownership. Cross-tenant resources return `404`.
>
> `audience_type` is `1` for store-wide pricing and `2` for a specific store customer group. Group pricing requires a same-tenant `user_group_id`. Legacy unclassified lists have `effective_state: review_required` and cannot affect buyer prices. Other effective states are `disabled`, `scheduled`, `live`, and `expired`. Date boundaries are inclusive in the store timezone. A populated list keeps its currency. The `priority_selection_enabled` response reports whether the tenant uses the new list precedence.
>
> Item POST **upserts** up to 200 rows. Omitted variants remain in the list. Changing a price can preserve the existing minimum quantity by omitting `min_quantity`. Send `create_only: true` for a new row to catch an existing variant on another page. Invalid rows return indexed `422` errors and the whole batch is rejected. Remove a saved row through DELETE. Item GET is ordered by ID and `per_page` is capped at 100. The optional `include_revision=1` wraps the paginator as `data.page` with `data.revision` alongside it.
>
> Use the most recently loaded revision as `expected_revision` when changing or deleting the header or its items. Successful updates and item mutations return `data.revision`. A stale mutation returns `409` with `data.current_revision`. Older clients may omit the revision during rollout.

### Price List Drafts and Publishing

```
POST   /price-lists/drafts  { name, currency_id, audience_type, user_group_id?, priority?, is_active?, valid_from?, valid_to?, percentage_adjustment? }
GET    /price-lists/{id}/versions
POST   /price-lists/{id}/draft  { expected_revision? }
PUT    /price-lists/{id}/draft  { expected_revision, ...changed_fields }
GET    /price-lists/{id}/draft/items  ?page=&per_page=
POST   /price-lists/{id}/draft/items  { expected_revision, items[{ variant_id, min_quantity, price }] }
DELETE /price-lists/{id}/draft/items/{item}  ?expected_revision=
POST   /price-lists/{id}/draft/publish  { expected_revision, activates_at? }
POST   /price-lists/{id}/versions/{version}/rollback  { expected_revision }
POST   /price-lists/{id}/versions/{version}/cancel  { expected_revision }
POST   /price-lists/{id}/preview  { customer_id, variant_id, currency_id, quantity, evaluated_at?, version_id? }
```

All routes use `auth:tenant-api`. History, tier reads, and buyer preview
require `price_lists.show`. Creation requires `price_lists.create`.
Opening and editing a draft header require `price_lists.update`. Tier
writes require `price_lists.manage_items`. Publish, cancel, and rollback
require `price_lists.publish`. Cross-tenant records return `404`.

History returns `list_revision`, `tenant_timezone`, `active_version_id`,
`draft` and `versions`. For draft mutations and publishing, send the
draft’s `revision`. Use `list_revision` to open a draft or to cancel or
roll back a version. A stale revision returns `409` with
`data.current_revision`. Allowable tier thresholds are 1 to 1,000. Upsert
tiers by variant and threshold and send a decimal-string amount or a null
price for a quantity-one percentage inclusion row.

Omit `activates_at` to publish now, or send a future ISO 8601 timestamp with
an explicit offset. A version replaces the previously effective version
from that instant. Use cancellation to withdraw a scheduled version before
its activation time.

Preview returns `live_unit_amount`, `preview_unit_amount`, `currency`,
`quantity`, `evaluated_at`, `eligible`, `reason`, `matched_min_quantity`,
`price_list_id` and `version_id`. Select a draft or published version through
`version_id`. Omit it to evaluate the list effective at the requested time.
Send an ISO 8601 evaluation timestamp with an offset to control the simulated
time. A preview can show that the customer is outside the audience, the
currency differs, a quantity threshold has yet to be met, or another price
wins through normal pricing precedence.

### Price List Draft CSV

```
POST   /price-lists/{id}/draft/imports  multipart(file, expected_revision)
GET    /price-lists/{id}/draft/imports/{import}
POST   /price-lists/{id}/draft/imports/{import}/apply  { expected_revision }
POST   /price-lists/{id}/draft/exports  { expected_revision }
GET    /price-lists/{id}/draft/exports/{export}
GET    /price-lists/{id}/draft/exports/{export}/download
```

Import uses `price_lists.manage_items`. Export uses `price_lists.show`.
The issuing staff member can poll each run in the same tenant. The queued
start routes return `202` with the run ID and status. Status responses
include `draft_id`, `draft_revision`, `row_count`, `error_count`,
`errors`, `applied_revision`, and `expires_at`. Apply only a `ready`
import against its reviewed draft revision. A repeated successful apply
returns the original result. Download a `ready` export within 24 hours.
See [CSV file format and limits](modules/price-list.md#csv-import-and-export).

### Pricing Contracts and Vendor Approvals

```
GET    /pricing-contracts
POST   /pricing-contracts/companies  { name }
POST   /pricing-contracts/locations  { company_id, name }
POST   /pricing-contracts/channels  { name, host }
POST   /pricing-contracts/memberships  { user_id, location_id }
DELETE /pricing-contracts/memberships/{user}
POST   /pricing-contracts/assortment  { product_id, company_id?, location_id?, channel_id? }
DELETE /pricing-contracts/assortment/{product}
GET    /price-lists/{id}/vendor-agreements
POST   /price-lists/{id}/vendor-agreements  { expected_revision, variant_id, unit_floor, allow_stacking, funding_owner?, tenant_funding_per_unit? }
```

Tenant reads require `price_lists.show`. Tenant configuration and approval
requests require `price_lists.manage_contracts`. Draft creation and updates
can set nullable `company_id`, `location_id`, and `channel_id` with the
contract permission. The preview route accepts `channel_id` and returns the
resolved buyer company and location. Stock outside the buyer's assortment
returns null quote amounts in staff preview.

The vendor routes below require `X-Tenant-ID` for the approved workspace and
are scoped to the authenticated vendor.

```
GET  /api/vendor/v1/price-list-agreements
POST /api/vendor/v1/price-list-agreements/{id}/approve
POST /api/vendor/v1/price-list-agreements/{id}/decline
```

Read requires `price-list-agreements.show`. Approve and decline require
`price-list-agreements.decide`. An agreement whose terms changed returns
`409`. Funding owner `1` is vendor funding. Owner `2` requires a positive
tenant contribution per unit. See [contract pricing and rollout](modules/price-list.md#contract-pricing-and-assortment).

### User Groups

```
GET    /user-groups  ?search=&isDefault=&dateRange[]&dateRange[]&per_page=
POST   /user-groups  { name, description, is_default }
GET    /user-groups/{id}
PUT    /user-groups/{id}  { name, description, is_default }
DELETE /user-groups/{id}
GET    /user-groups/{id}/members  ?per_page=
POST   /user-groups/{id}/members  { user_ids[] }
DELETE /user-groups/{id}/members/{user}
```

> Guard `auth:tenant-api` with `user_groups.{show,create,update,destroy,manage_members}`. Membership is explicit. The legacy `is_default` flag does not add buyers to a group. Each member must belong to the same tenant. Deleting a group referenced by a price list or retained version returns `409`. Cross-tenant resources return `404`.

### Product Prices

```
GET    /product-prices  ?variantId=&type=&minQty=&active=&priceRange[]&priceRange[]&dateRange[]&dateRange[]&per_page=
POST   /product-prices  { variant_id, type, price, min_quantity, start_at, end_at }
GET    /product-prices/{product_price}
PUT    /product-prices/{product_price}  { variant_id, type, price, min_quantity, start_at, end_at }
DELETE /product-prices/{product_price}
```

> Per-variant price tiers (Modules/Pricing). The tenant surface lists ONLY tenant-owned rows: vendor_id IS NULL is forced from auth context, never from the request. Guard auth:tenant-api; permissions pricing.product-prices.{show,create,update,destroy}. type int enum: 1=regular, 2=wholesale, 3=member. price is decimal(10,2) >= 0; min_quantity >= 1 is the tier threshold. start_at/end_at form a validity window (both nullable = always valid) — the `active` list filter tests that window, there is no is_active column; minQty matches rows whose min_quantity <= value. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Orders

```
GET    /orders  ?search=&status=&paymentStatus=&shippingStatus=&userId=&currencyId=&couponId=&vendor_id=&amountRange=&dateRange=
GET    /orders/{id}
GET    /orders/{id}/confirmation
GET    /orders/{order}/buyer-change-requests  ?page=
POST   /orders/{order}/buyer-change-requests/{request}/review  {decision, revision, reason?}
PUT    /orders/{id}/status  { status, comment }
POST   /orders/{id}/cancel  { reason }
POST   /orders/{id}/notes  { body, is_internal }
GET    /orders/export  ?search=&status=&paymentStatus=&shippingStatus=&userId=&currencyId=&couponId=&vendor_id=&amountRange=&dateRange=
```

> The tenant storefront order book (Modules/Order). Guard: tenant-api; permissions
> orders.show (list/show), orders.update_status, orders.cancel, orders.add_note, orders.export.
>
> Order confirmation uses `orders.show` and the resolved tenant. It downloads a printable snapshot of the order, independent of numbered invoice documents.
>
> Buyer change requests require `orders.amend`. Approve or decline a saved
> request using its current revision. Read the linked amendment and refund
> states for the result. An approval rechecks the current order before changing
> it. See the [buyer line change workflow](modules/order.md#buyer-line-change-requests).
> 
> vendor_id (2026-09-05) narrows the list to orders owned by that vendor, matched on
> `orders.vendor_id` (`vendorId` camelCase alias accepted). List and show eager-load `vendor`
> and the response carries `vendor_id` (nullable — null = tenant/platform-owned products) plus
> an embedded `vendor` object `{id, name, slug}`.
> 
> status / paymentStatus / shippingStatus are STRING enums (not ints): status ∈ pending,
> confirmed, processing, shipped, delivered, cancelled, refund_requested, refunded;
> paymentStatus ∈ pending, awaiting_confirmation, pending_approval, paid, failed, refunded,
> partial_refund; shippingStatus ∈ pending, processing, shipped, delivered, returned.
> 
> Writes: PUT status takes a string enum value + optional comment (max 1000); the transition
> is state-machine-guarded (invalid transition → 422) and writes an order_status_history row.
> cancel moves the order to cancelled (any pre-delivered status) and releases reserved
> inventory/loyalty/wallet tenders; reason is read without a FormRequest. notes takes body
> (required, max 5000) + is_internal (boolean, defaults true) and returns 201.
> 
> Filters (OrderFilter): search (order number, coupon code, customer name/email/phone),
> status, paymentStatus, shippingStatus, userId, currencyId, couponId, vendorId,
> amountRange[min,max], dateRange[from,to] — array-style pairs for the two ranges.
> Pagination is FIXED at 15/page: the controller does not read per_page on this surface.
> Export accepts the same filters and returns { job_id } for the queued export job.
> 
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. tenant_id is
> auto-merged from the authenticated tenant context — do NOT send it in the body.

### Payments

```
GET    /payments  ?search=&status=&paymentId=&orderId=&invoiceId=&userId=&paymentIntentId=&provider=&currencyId=&amountRange=&dateRange=&per_page=
GET    /payments/{payment}
GET    /payments/{payment}/proof
POST   /payments/{payment}/approve
POST   /payments/{payment}/reject  { reason }
```

> The tenant payment ledger (Modules/Payment). Guard: tenant-api; permissions payments.show
> (list/show) and payments.capture.confirm (approve/reject/proof), enforced in the controller
> constructor (no route-level permission middleware on these routes).
> 
> status is a STRING enum: pending, awaiting_confirmation, pending_approval, paid, failed,
> refunded, partial_refund. provider is a STRING: cod, bank_transfer, paymob, system_credit.
> A checkout-originated payment targets the umbrella invoice (order_id NULL, invoice_id set)
> and its approve/reject/webhook transitions mirror payment_status onto EVERY child order.
> 
> approve/reject are MANUAL-CAPTURE actions: they apply only to manual gateways (bank
> transfer / COD) whose status is awaiting_confirmation or pending_approval — an online
> gateway payment or any other status is refused. Approving an already-paid payment is an
> idempotent no-op; rejecting returns the payment to awaiting_confirmation, clears the
> uploaded proof, and records the required reason (max 1000) in metadata. approve takes NO
> body (empty rules). proof streams the bank-transfer proof file from the private disk —
> bytes only, never a public URL.
> 
> Filters (PaymentFilter): search (provider, provider_transaction_id), status, exact paymentId, orderId,
> invoiceId, userId (through the order or the invoice), paymentIntentId, provider, currencyId,
> amountRange[min,max], dateRange[from,to], per_page (default 15).
> 
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. The tenant is
> resolved from the authenticated admin record — never from a body field or header.

### Payment Gateways

```
GET    /payment-gateways  ?search=&provider=&isActive=&per_page=
GET    /payment-gateways/{payment_gateway}
POST   /payment-gateways  { provider, label, is_active, config{ account_name, account_number, iban }, sort_order }
PUT    /payment-gateways/{payment_gateway}  { label, is_active, config{ account_name, account_number, iban }, sort_order }
DELETE /payment-gateways/{payment_gateway}
```

> The tenant checkout configuration (Modules/Payment): which payment methods this store
> offers. Guard: tenant-api; permissions payment-gateways.show / .create / .update /
> .destroy, enforced in the controller constructor (the apiResource routes carry no
> permission middleware of their own).
> 
> provider is a STRING enum and immutable after create (sending provider on update → 422):
> cod, bank_transfer, paymob. system_credit exists in the enum but is NOT selectable and
> fails validation. One gateway per provider per tenant — a duplicate provider → 422. An
> ACTIVE paymob gateway must carry config.api_key, config.integration_id and
> config.hmac_secret (422 otherwise); config is a flat map of string values, stored
> encrypted and returned masked. label is required (max 255); is_active boolean;
> sort_order nullable integer >= 0.
> 
> List filters: search (label, provider), provider, isActive (true/false/1/0), per_page
> (default 15) — the controller only forwards those three filter keys to the filter class.
> 
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. tenant_id is
> stamped by the service from resolved context — a body tenant_id is ignored, never honoured.

### Invoices & Credit Notes

```
GET    /invoices  ?status=&invoiceableType=&issuedAtRange=&per_page=
GET    /invoices/{invoice}
POST   /invoices/{invoice}/cancel  { reason }
GET    /invoices/{invoice}/pdf
GET    /invoices/export  ?status=&issuedAtRange=
GET    /credit-notes  ?orderId=&refundId=&per_page=
GET    /credit-notes/{creditNote}
GET    /credit-notes/{creditNote}/pdf
GET    /invoice-sequences/integrity
GET    /invoice-sequences/exceptions  ?series=&period=&kind=&page=&per_page=
GET    /invoice-sequences/documents/{documentType}/{document}
GET    /invoice-settings
PUT    /invoice-settings  { is_enabled, numbering_reset, due_days, legal_name, tax_registration_number, billing_address, footer_terms, logo_path }
```

> The tenant's legal document surface (Modules/Invoice). Guard: tenant-api; permissions
> invoices.show / invoices.cancel / invoices.export, credit-notes.show,
> invoice-settings.manage — enforced in the controller constructor.
>
> Audit routes require `invoice-sequences.show` and derive scope from the tenant session. Invoice settings return the requested reset alongside `active_numbering_reset`, `active_numbering_policy_version` and `numbering_reset_effective_on`. The legacy `is_enabled` setting remains accepted for compatible clients.
>
> One umbrella invoice covers every vendor-split order of a checkout (orders.invoice_id);
> show nests items and the per-vendor order breakdown. status is an INT enum (InvoiceStatus):
> 1=draft, 2=issued, 3=paid, 4=partially_paid, 5=cancelled, 6=credited, 7=partially_credited.
> cancel is allowed only while draft/issued (paid invoices are corrected by credit notes);
> a cancelled number is never reused. An issued invoice is auto-cancelled when its last
> non-cancelled child order is cancelled.
>
> Invoice numbers are gapless per (tenant, series, period) — e.g. INV-202609-000001;
> credit notes use the CN prefix and are issued automatically, one per settled refund,
> flipping the invoice to partially_credited/credited.
>
> PDF endpoints stream the file once rendered (200) or answer 202 {status: "pending"} while
> pdf_path is empty. export queues a streamed CSV and returns { tracking_id }.
>
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Assisted order drafts

```
GET    /order-drafts  ?page=
POST   /order-drafts  {user_id, request_key, items, remind_buyer?}
POST   /order-drafts/{draft}/revoke
```

> Requires `order-drafts.manage`. `remind_buyer` opts this draft into one
> private inbox reminder. Merchant responses include the reminder state and
> the draft creation cohort summary in `last_30_days`. See
> [assisted draft scope and reminder rules](modules/invoice.md#assisted-order-drafts).

### Refunds

```
GET    /refunds  ?status=&orderId=&paymentId=&per_page=
GET    /refunds/{refund}
POST   /orders/{order}/refunds/preview  { lines[{ order_item_id, quantity }], amount }
POST   /orders/{order}/refunds  { lines[{ order_item_id, quantity }], amount, method, reason, idempotency_key }
POST   /refunds/{refund}/settle  { comment }
POST   /refunds/{refund}/withdraw  { reason }
```

> Tenant-initiated refunds (Modules/Refund): preview, create, and manually settle or
> withdraw refunds for orders owned by the authenticated tenant. Guard: tenant-api;
> permissions refunds.show (list/show/preview), refunds.create (store), refunds.settle,
> refunds.withdraw — enforced in the controller constructor.
> 
> status is an INT enum: 1=pending, 2=manual_pending, 3=succeeded, 4=failed (destination:
> 1=original payment, 2=wallet/store credit).
> 
> Writes: amount is a decimal STRING greater than zero, max 2 decimal places (regex
> validated). lines[] is required (min 1): each line has order_item_id (required, distinct)
> and optional quantity (int >= 1). method ∈ gateway (original payment) | wallet (store
> credit — settled internally via the Wallet module, no gateway call).
> idempotency_key (max 191) deduplicates retries: the same tenant-scoped key returns the
> original refund legs instead of allocating again. Create returns 201 with the collection
> of refund legs (a multi-payment order — e.g. one order of a shared invoice payment —
> splits into one leg per payment). settle and withdraw
> act ONLY on manual_pending refunds under a row lock (settle → succeeded; withdraw →
> failed with failure_reason); any other status is an invalid transition.
> 
> Filters (RefundFilter): status, orderId, paymentId, per_page (default 15) — there is NO
> search filter on refunds.
> 
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. The order is
> resolved from the nested route param and tenant context — order_id/tenant_id never come
> from the body.

### Payment and refund reconciliation

```
GET  /payment-reconciliation?payment_id=&state=&kind=&per_page=
GET  /refund-reconciliation?refund_id=&state=&kind=&per_page=
GET  /{area}-reconciliation/{case}
POST /{area}-reconciliation/{case}/assign
POST /{area}-reconciliation/{case}/request-check
POST /{area}-reconciliation/{case}/submit-evidence
POST /refund-reconciliation/{case}/replace-failed-leg
```

`area` is `payment` or `refund`. The authenticated tenant determines the scope. The `.show` permission is required for each queue and its actions. Assigning a case to yourself, requesting a check and submitting evidence also require `.review`. Refund replacement requires the separate `refund-reconciliation.retry` permission and verified final non-execution of the original leg.

Commands require a UUID `request_key` and the current integer `revision`. Evidence submission also requires a same-tenant `event_id` or a provider `reference` for verification. Assign returns 200 and queues return 202. Replaying the same command returns its original receipt. Changed inputs under the same key or a stale revision return 409. See the [Payment](modules/payment.md#finance-reconciliation) and [Refund](modules/refund.md#finance-reconciliation) rules for how evidence is applied.

Exact source lists include `matched_source_id`. For a hosted payment case opened before a payment row was published, the matching row must be the sole payment on the same tenant’s retained intent. Refund links require the exact refund leg.

### Returns (RMA)

```
GET    /returns  ?search=&status=&orderId=&userId=&refundMethod=&dateRange=&per_page=
GET    /returns/{return}
PUT    /returns/{return}  { notes }
POST   /returns/{return}/approve  { comment }
POST   /returns/{return}/reject  { reason }
POST   /returns/{return}/mark-received  { items[{ return_item_id, quantity_received, condition, restock }] }
POST   /returns/{return}/restock
POST   /returns/{return}/refund  { method }
```

> The tenant admin owns the return lifecycle (Modules/OrderReturn, REQ-053-002) — a vendor
> inspection is advice; this surface decides. Guard: tenant-api; permissions returns.show,
> returns.update, returns.approve, returns.reject, returns.mark_received, returns.restock,
> returns.refund (declared on both the routes and the controller constructor).
> 
> status is an INT enum with a fixed transition table: 1=pending → 2=approved | 3=rejected;
> 2=approved → 4=received; 4=received → 5=restocked | 6=refunded | 7=exchanged;
> 5=restocked → 6=refunded; 3/6/7 are terminal.
> 
> Writes: PUT returns/{return} updates internal notes ONLY (max 2000) — sending status is
> prohibited (422); the lifecycle moves only through the action endpoints. reject requires
> reason (max 1000, persisted separately as rejection_reason). mark-received records the
> per-line inspection: items[] with return_item_id (required, distinct), quantity_received
> (int >= 0 — zero is a legal result and keeps that line out of the refund), condition INT
> enum 1=new, 2=good, 3=damaged, 4=unusable, and optional restock boolean (only new/good
> condition may restock). restock is idempotent — repeats are no-ops. refund takes method
> INT enum 1=original payment, 2=store credit, 3=exchange; amount is prohibited (422) —
> the figure always comes from Refund refundable-balance computation; store credit (2)
> returns 503 while Wallet is unbuilt.
> 
> Filters (ReturnRequestFilter): search (return_number, reason, notes), status, orderId,
> userId, refundMethod (1=original_payment, 2=store_credit, 3=exchange),
> dateRange[from,to], per_page (default 15).
> 
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. tenant_id
> comes from the authenticated claim — never the body.

### Commissions

```
GET    /commissions  ?orderId=&orderItemId=&vendorId=&currencyId=&status=&resolutionSource=&amountRange=&dateRange=&per_page=
GET    /commissions/{commission}
GET    /commissions/preview  ?vendor_id=&product_id=&category_id=&amount=&tax_amount=&quantity=&currency_id=&shipping_share=&as_of=
POST   /commissions/capture  { order_id }
POST   /commissions/export  { vendor_id, currency_id, from, to }
GET    /commissions/exports/{id}
GET    /commissions/exports/{id}/download
```

> Tenant commission ledger (Modules/Commission). Guard tenant-api; permissions: commission.show (list/show/preview/export), commission.manage (capture). List filters read by OrderItemCommissionFilter (camelCase): orderId, orderItemId, vendorId, currencyId, status, resolutionSource, amountRange[], dateRange[] + per_page. Preview validates vendor_id + amount (2-dp string) as required, product_id/category_id/tax_amount/quantity/currency_id/shipping_share optional. Capture requires an already-confirmed, non-replacement order and safely reuses existing snapshots. Ineligible orders return 422. Capture alone does not establish funding. Export returns 202 with `data.job_id` for the private Commission CSV. Status and download use the same permission. status int enum (CommissionStatus): 1=pending, 2=available, 3=settled, 4=reversed; resolutionSource string enum: product_rule|category_rule|vendor_rule|tenant_rule|vendor_contract|platform_default|config_default. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.
>
> Preview accepts optional `as_of` as an RFC 3339 timestamp with seconds and an explicit offset or `Z`. It defaults to the current time. A preview that omits `currency_id` uses unscoped rules. The `resolution` object returns the selected `currency_id`, `fixed_amount`, `minimum_amount`, `effective_from`, `effective_until`, and `as_of` alongside rule type and value. The preview remains non-binding. Commission reads include those terms as `rate_snapshot` for new captures and return null for older rows without them.

### Commission Rules

```
GET    /commission-rules  ?search=&status=&vendorId=&categoryId=&productId=&currencyId=&type=&priority=&scope=&amountRange=&dateRange=&per_page=
POST   /commission-rules  { type, value, ..., replaces_rule_id? }
POST   /commission-rules/bulk  { rules: [{ type, value, ..., replaces_rule_id? }] }
GET    /commission-rules/{commission_rule}
PUT    /commission-rules/{commission_rule}  { type?, value?, ... }
DELETE /commission-rules/{commission_rule}
POST   /commission-rules/{rule}/activate
POST   /commission-rules/{rule}/deactivate
```

> Guard `tenant-api` and permission `commission.manage` apply to all rule routes. Send `type` as `percentage` or `fixed`, `status` as `active` or `inactive`, `priority` as a nonnegative integer, and `value` as a decimal string with up to two fractional digits. Use at most one of `vendor_id`, `product_id` or `category_id`. The server resolves tenant identity.
>
> Rule writes also accept nullable `currency_id`, `fixed_amount`, `minimum_amount`, `effective_from` and `effective_until`. A new fixed fee or an extra monetary component requires a currency. Windows are half-open UTC. A create can set `replaces_rule_id` to end a matching active predecessor at the supplied future start. Bulk creates accept 1–100 rules and return 201 with the created resources in request order. A bad row rolls back the entire batch and returns a validation error indexed by its position. A foreign predecessor returns 404. Responses include `window_status` (`inactive`, `scheduled`, `effective`, `ended`), `replaces_rule_id` and `has_successor`. See the [rule lifecycle](modules/commission.md#scheduled-and-bulk-rates) for edit and retirement behavior.

### Commission Adjustments

```
GET    /commission-adjustments  ?search=&vendorId=&orderId=&orderItemId=&refundId=&orderItemCommissionId=&currencyId=&type=&actorType=&actorId=&amountRange=&dateRange=&per_page=
POST   /commission-adjustments  { vendor_id, currency_id, amount, type, reason, order_id, order_item_id, order_item_commission_id, idempotency_key, metadata{  } }
```

> Manual adjustments against a vendor commission balance. Guard tenant-api; permissions: commission.show (list), commission.adjust (create). StoreCommissionAdjustmentRequest: vendor_id, currency_id, amount (signed 2-dp string, non-zero), type required; type int enum (CommissionAdjustmentType): 1=refund, 2=return — both SYSTEM-ONLY, a manual request with them gets 422 — 3=correction, 4=goodwill, 5=manual; reason is REQUIRED for types 3/4/5; order_id, order_item_id, order_item_commission_id, metadata (array) optional. An unknown currency_id returns 422. Filters (CommissionAdjustmentFilter, camelCase): search, vendorId, orderId, orderItemId, refundId, orderItemCommissionId, currencyId, type, actorType, actorId, amountRange[], dateRange[] + per_page. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.
> Supply a tenant-scoped `idempotency_key` of up to 64 characters. Identical replay by
> the original actor returns the saved entry with HTTP 200. Reuse with different
> details returns HTTP 409.

### Wallet / Accounts

```
GET    /wallet/accounts  ?currency_id=&status=&search=&page=&per_page=
GET    /wallet/accounts/{account}
GET    /wallet/accounts/{account}/ledger  ?entry_type=&date_from=&date_to=&page=&per_page=
POST   /wallet/accounts/{account}/freeze  { reason_code, note }
POST   /wallet/accounts/{account}/unfreeze  { reason_code, note }
POST   /wallet/accounts/{account}/begin-closing  { reason_code, note }
POST   /wallet/accounts/{account}/close  { reason_code, note }
```

> Customer store-credit accounts for this tenant (Modules/Wallet, T055). Guard tenant-api; each route carries one exact tenantPermission key: wallet.accounts.show (list/show), wallet.ledger.show (ledger), wallet.accounts.freeze / .unfreeze, wallet.accounts.close (begin-closing AND close). {account} is the UUID public_id — define {{walletAccountId}} in the environment. Lists do NOT use eloquentfilter: controllers read snake_case query keys directly — accounts: currency_id, status, search, page, per_page (1..100); ledger: entry_type, date_from, date_to, page, per_page. status int enum (WalletAccountStatus): 1=active, 2=frozen, 3=closing, 4=closed; entry_type int enum (WalletLedgerEntryType): 1=refund_credit, 2=refund_restoration_credit, 3=goodwill_credit, 4=manual_credit, 5=manual_debit, 6=checkout_debit, 7=reversal_credit, 8=reversal_debit, 9=correction_credit, 10=correction_debit, 11=migration_credit, 12=migration_debit, 13=recovery_offset_debit. Lifecycle writes take WalletAccountStatusRequest: reason_code (required, max 64) + note (nullable, max 2000); begin-closing must precede close and close requires a zero balance. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Wallet / Adjustments

```
POST   /wallet/accounts/{account}/adjustments  { direction, amount, reason_code, note }
GET    /wallet/adjustments  ?status=&direction=&page=&per_page=
POST   /wallet/adjustments/{adjustment}/approve  { decision_note }
POST   /wallet/adjustments/{adjustment}/reject  { decision_note }
```

> Maker-checker wallet adjustments (T104 / US4). Guard tenant-api; permissions: wallet.adjustments.request (create), wallet.adjustments.approve (list + approve), wallet.adjustments.reject (reject). StoreWalletAdjustmentRequest: direction int enum (WalletAdjustmentDirection): 1=credit, 2=debit; amount is a POSITIVE 2-dp money string; reason_code (max 64); note is REQUIRED here (max 2000). The create request REQUIRES an Idempotency-Key request header — it 422s without one (pre-filled above). Approve/reject take decision_note (required, max 2000) and 422 if the decider is also the requester (self-approval forbidden). status int enum (WalletAdjustmentStatus): 1=pending, 2=approved, 3=posted, 4=rejected, 5=expired, 6=failed; the list endpoint reads snake_case keys directly: status, direction, page, per_page. {account} and {adjustment} are UUID public_ids. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Wallet / Reconciliation

```
GET    /wallet/liability
GET    /wallet/reconciliation-cases  ?status=&severity=&case_type=&page=&per_page=
GET    /wallet/reconciliation-cases/{case}
POST   /wallet/reconciliation-cases/{case}/resolve  { resolution_note }
```

> Liability snapshot and reconciliation cases (T127 / US6). Guard tenant-api; permissions: wallet.liability.show, wallet.reconciliation.show (list/show), wallet.reconciliation.resolve (resolve). Liability takes no filters — it returns live per-currency rows (posted, held, available, active accounts, open cases, as_of). Cases list reads snake_case query keys directly: status, severity, case_type, page, per_page — status int enum (WalletReconciliationStatus): 1=open, 2=investigating, 3=resolved, 4=dismissed; severity: 1=low, 2=medium, 3=high, 4=critical; case_type (WalletReconciliationCaseType): 1=balance_drift, 2=held_balance_drift, 3=stale_hold, 4=capture_mismatch, 5=order_allocation_mismatch, 6=refund_restoration_mismatch, 7=tenant_currency_mismatch, 8=idempotency_conflict, 9=negative_recovery, 10=integration_failure. resolve takes resolution_note (required string); {case} is a UUID public_id. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Wallet / Exports

```
POST   /wallet/exports  { export_type, filters{  } }
GET    /wallet/exports/{export}
GET    /wallet/exports/{export}/download
```

> Async CSV exports of wallet data (T132). Guard tenant-api; permission wallet.exports.create on all three routes. POST /wallet/exports takes export_type in: ledger|accounts plus an optional filters array (stored verbatim — the generator currently exports the full tenant set, bounded by wallet.export_row_limit) and returns 202 with the queued export. GET /wallet/exports/{export} polls status (WalletExportStatus): 1=queued, 2=processing, 3=completed, 4=failed, 5=expired; GET .../download streams the CSV once completed, with download rights re-checked server-side and a checksum recorded on the export row. {export} is a UUID public_id; CSV cells are spreadsheet-formula-injection neutralized. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Webhooks

```
GET    /webhooks  ?search=&isActive=&event=&blocked=&disabled=&dateRange=&per_page=
POST   /webhooks  { url, events[], is_active }
GET    /webhooks/{webhook}
PUT    /webhooks/{webhook}  { url, events[], is_active }
DELETE /webhooks/{webhook}
POST   /webhooks/{webhook}/rotate-secret
POST   /webhooks/{webhook}/test
```

> Outbound webhook subscriptions owned by this tenant (Modules/Webhook). Guard tenant-api; permissions: webhooks.show, webhooks.create, webhooks.update (update + rotate-secret), webhooks.destroy, webhooks.test. StoreWebhookRequest: url (required, https only, max 2048, additionally SSRF-validated — loopback/private/reserved targets are rejected with 422), events (array, min 1, distinct, values from the subscribable catalog), is_active (0|1). tenant_id, secret, blocked_at and failure_started_at are PROHIBITED in the body (422 if sent) — tenant identity comes from the JWT and the signing secret is server-generated. The plaintext secret is returned exactly once, by create and by rotate-secret (plain 200). Subscribable events: order.placed, order.confirmed, order.status_changed, order.cancelled, order.delivered, payment.succeeded, payment.failed, payment.refunded, shipment.dispatched, shipment.delivered, shipment.status_changed, inventory.low_stock, review.published, return.approved, return.refunded, user.registered. Payment payloads (payment.succeeded / payment.failed, since 2026-09-04): {payment_id, order_id (nullable — NULL for a checkout payment, which charges the umbrella invoice), invoice_id (nullable), order_ids[] (every order the payment settles; `[order_id]` for a legacy single-order payment), provider, amount, currency_id, status, paid_at} — consumers must key on order_ids[]/invoice_id, never on order_id alone. List filters (TenantWebhookFilter, camelCase): search (url), isActive, event (JSON-contains), blocked, disabled, dateRange[] + per_page. Test queues a webhook.test delivery (202). Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Webhook Deliveries

```
GET    /webhooks/{webhook}/deliveries  ?search=&status=&eventType=&deliveryId=&dateRange=&per_page=
GET    /webhooks/{webhook}/deliveries/{delivery}
POST   /webhooks/{webhook}/deliveries/{delivery}/retry
```

> Delivery audit trail nested under a tenant-owned webhook. Guard tenant-api; permissions: webhook-deliveries.show (list/show), webhook-deliveries.retry. {webhook} is the numeric id; {delivery} is the UUID public_id (define {{webhookDeliveryId}} in the environment); a wrong-tenant webhook id 404s before the delivery is even looked up. status int enum (TenantWebhookDeliveryStatus): 1=pending, 2=delivered, 3=failed, 4=exhausted, 5=cancelled — the filter also accepts the uppercase name (e.g. FAILED) and maps it to the int. List filters (TenantWebhookDeliveryFilter, camelCase): search (event_type), status, eventType, deliveryId, dateRange[] + per_page. Retry re-queues the delivery (202) only when its status is FAILED, EXHAUSTED or DELIVERED and the parent webhook is still deliverable (active, not blocked/disabled); otherwise 404. Automatic retries back off over 60s/5m/30m/2h/12h (max 6 attempts). Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Settlements (tenant finance)

```
GET    /settlements  ?search=&status=&vendorId=&currencyId=&settlementNumber=&periodFrom=&periodTo=&dateRange=&per_page=
GET    /settlements/{settlement}
GET    /settlements/{settlement}/lines  ?lineType=&search=&per_page=&page=
POST   /settlements/generate  { vendor_id, currency_id, from, to }
POST   /settlements/{settlement}/approve  { vendor_payout_account_id, note }
POST   /settlements/{settlement}/adjust  { amount, reason, idempotency_key }
POST   /settlements/{settlement}/dispute  { reason }
POST   /settlements/{settlement}/resolve-dispute
POST   /settlements/export  { vendor_id, currency_id, from, to }
GET    /settlements/exports/{id}
GET    /settlements/exports/{id}/download
```

> Vendor settlement statements for the authenticated tenant (Modules/SettlementPayout).
> Guard tenant-api. Permissions: settlements.{show,create,approve,dispute,resolve-dispute,adjust,export}.
> 
> status int enum (SettlementStatus): 1=generating, 2=closed, 3=approved, 4=payout_pending,
> 5=paid, 6=disputed, 7=failed. closed/approved/payout_pending/paid statements have immutable
> lines; a dispute resolves back to closed. Lists order by period_end desc, eager-load lines;
> show also loads payouts.
> 
> generate: vendor_id + currency_id + from/to dates (to strictly after from, else 422). The window
> is explicit. For a new close, currency_id must match the current relationship setting when present.
> An exact existing statement can be retrieved after a currency change. A manual period with no activity
> returns a 200 message. approve: vendor_payout_account_id (the vendor's account paid out to) is
> required — approving creates a manual Payout (201, PayoutResource). adjust: a late correction
> NEVER rewrites a closed statement — it lands as an adjustment line in a future period
> for the source statement's seller and currency. Older clients may include `vendor_id`
> and `currency_id` when they match the statement. The adjustment stores
> `source_settlement_id`. Use the same key to replay an identical correction (200).
> (BR-SP-005); amount is a signed 2-dp money string that must not be 0.00. dispute/resolve-dispute:
> reason (min 3 chars) required to dispute. Resolve takes no body. Export returns 202
> with `data.job_id` for the queued private CSV in the selected vendor, currency and window.
> 
> Filters (SettlementFilter): search (tenant name/code), status, vendorId, currencyId,
> settlementNumber, periodFrom / periodTo (period bounds), dateRange[2] (created_at), per_page.
> 
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. tenant_id comes
> from the authenticated tenant context — never send it in the body.

### Payouts (tenant finance)

```
GET    /payouts  ?search=&status=&vendorId=&settlementId=&currencyId=&payoutNumber=&transferReference=&staleProcessing=&paidMissingEvidence=&amountRange=&dateRange=&per_page=
GET    /payouts/{payout}
POST   /payouts/{payout}/process
POST   /payouts/{payout}/paid  { provider, transfer_reference, transferred_at, proof_reference, note }
POST   /payouts/{payout}/hold  { reason }
POST   /payouts/{payout}/release
POST   /payouts/{payout}/cancel  { reason }
POST   /payouts/{payout}/retry
POST   /payouts/{payout}/recover  { vendor_payout_account_id, reason, transfer_confirmed_absent, idempotency_key }
POST   /payouts/{payout}/fail  { failure_code, failure_reason }
```

> Manual vendor payout lifecycle driven by tenant finance admins (Modules/SettlementPayout).
> Guard tenant-api. Permissions: payouts.show, payouts.update (process/paid/fail/hold/release/
> cancel), payouts.retry (retry and recover).
> 
> status int enum (PayoutStatus): 1=pending, 2=processing, 3=held, 4=paid, 5=failed, 6=cancelled.
> Allowed transitions: pending -> processing|held|cancelled; processing -> paid|failed;
> held -> pending (release)|cancelled; failed -> pending (retry). paid and cancelled are terminal;
> invalid transitions are rejected (422). Every transition appends an append-only PayoutEvent
> (eager-loaded as events; settlement is loaded alongside).
> 
> paid requires transfer evidence: provider (free string, max 64, e.g. manual_bank_transfer),
> transfer_reference (unique per payout), transferred_at date; proof_reference/note optional.
> hold REQUIRES reason (min 3). cancel/fail bodies are optional: reason / failure_code +
> failure_reason. process, release, retry take no body. All lifecycle posts return the updated
> PayoutResource. For a scheduled payout delay, `available_at` is the earliest eligible UTC transfer
> time. Processing and transfer evidence before this time return 409.
>
> To recover a cancelled payout, confirm the predecessor transfer never occurred (`transfer_confirmed_absent: true`)
> and record the reason and verified payout account. A successful request returns a new pending PayoutResource.
> The replacement carries `replaces_payout_id`, and the cancelled payout exposes `replacement_payout_id`.
> Replay the same body and key to retrieve the same payout. A conflicting attempt returns 409.
> 
> Filters (PayoutFilter): search (provider/provider_reference), status, vendorId, settlementId,
> currencyId, payoutNumber, transferReference, staleProcessing (hours; payouts stuck in
> processing longer than N hours — surfaced for human reconciliation, REQ-058-018),
> paidMissingEvidence=1 (paid payouts missing transfer_reference), amountRange[2], dateRange[2],
> per_page.
> 
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Settlement Finance Exceptions (tenant finance)

```
GET    /settlement-exceptions  ?vendor_id=&currency_id=&status=&page=&per_page=
GET    /settlement-exceptions/{exception}
POST   /settlement-exceptions/{exception}/review  { action, note }
```

The tenant guard requires `settlement-exceptions.show` for reads and
`settlement-exceptions.review` for the review action. Exceptions are visible in
their owning tenant. Cross-tenant lookups return 404. List results use
`data.data` and `data.meta` pagination with a page size of 1 to 100.

Case status is `open`, `acknowledged`, or `resolved`. Reasons are
`funded_capture`, `zero_buyer_paid_subsidy`, `unproven_refund_ownership`,
`unproven_refund_timing`, `invalid_refund_line`, and `unproven_fee_reversal`.
Responses include source references, the original source window when available,
and the latest review. Detail and review responses include the 50 most recent
reviews with their actor, note, action, result and date.

The actions are `acknowledge` and `recheck`. A note of up to 1,000 characters is
required. Recheck resolves a case only when the original financial evidence
passes the applicable check. The result is returned as the new case status.

### Settlement Settings (tenant finance)

```
GET    /settlement-settings  ?vendorId=&currencyId=&cadence=&isEnabled=&per_page=
GET    /settlement-settings/{vendorId}
PUT    /settlement-settings  { vendor_id, currency_id, cadence, timezone, closing_day, payout_delay_days, minimum_payout_amount, is_enabled }
```

> Per tenant-vendor settlement schedule configuration (Modules/SettlementPayout): how often a
> statement closes and when payouts are released. Guard tenant-api. Permissions:
> settlement-settings.show / settlement-settings.update.
> 
> cadence int enum (SettlementCadence): 1=weekly and 2=biweekly use weekday 1=Mon..7=Sun,
> 3=monthly uses month day 1..28, and 4=manual closes on demand. Biweekly uses a fixed local two-week
> calendar anchored to the ISO week of `1970-01-05`.
> 
> PUT requires vendor_id, an existing currency_id, cadence, and an IANA timezone. Automatic cadences
> require the corresponding closing_day. Optional fields are payout_delay_days (0-365),
> minimum_payout_amount (unsigned 2-dp money string), and is_enabled (0 or 1). The vendor must be
> approved in this tenant. The response includes the read-only UTC `schedule_closed_through` cursor.
> GET / lists the tenant's settings ordered by updated_at descending. GET /{vendorId} returns the workspace's row or 404.
> 
> Filters (TenantVendorSettlementSettingFilter): vendorId, currencyId, cadence, isEnabled,
> per_page.
> 
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403. tenant_id comes
> from the authenticated tenant context — never send it in the body.

### Reports (tenant)

```
GET    /reports/{type}  ?period=&from=&to=
POST   /reports/{type}/export  { period, from, to }
GET    /reports/exports/{jobId}
GET    /reports/exports/{jobId}/download
```

> Snapshot-based commerce reporting for the authenticated tenant (Modules/Reports).
> Guard tenant-api. Permissions: reports.show (run), reports.export (export + download). The status
> endpoint needs only auth:tenant-api — no permission key.
> 
> {type} path segment is one of: revenue, orders, inventory, coupons, payments, shipping,
> products, users, refunds, profit (refunds + profit added 2026-09-04 — field definitions
> in documentation/modules/reports.md).
> 
> revenue payload (tenant scope, payments are the source of truth): {paid_total,
> refunded_total, net_revenue, payment_count}; products rows now also carry `refunded`.
> refunds payload: {refund_count, by_status, by_destination, refunded_total, pending_total,
> credit_note_count, credit_note_total} — population is refunds CREATED in the window;
> refunded_total is succeeded refunds SETTLED in the window so it reconciles with revenue
> and Profit. Profit v3 returns each currency separately in data.currency_rows. It separates recorded sales, recognized fees, signed manual vendor adjustments, closed statement movement and actual recorded transfers. See [Profit fields](modules/reports.md#profit).
> 
> Missing Profit v3 periods queue generation and return refresh_queued. Authorized Profit exports generate the requested range.
> Period params (read on both run and export): period daily|weekly|monthly (default daily),
> from / to as YYYY-MM-DD (to defaults to from; from must be <= to, else 422).
> 
> GET /{type} serves stored snapshots (commerce_report_snapshots). For report types other than Profit,
> when no snapshot exists for the exact window the response is still 200 with
> available:false, reason:not_yet_available. POST /{type}/export queues ExportTenantReportJob
> (queue: exports) and returns {job_id} (uuid). Poll GET /reports/exports/{jobId}: status
> queued -> processing -> ready (with expires_at; ready profit adds definition_version: 2) or
> failed (with reason). Status is durable and bound to the requesting actor — another admin's
> job id returns 404; no unsigned download_url is returned. GET
> /reports/exports/{jobId}/download (permission reports.export) streams the private JSON
> attachment ({type}.json) to the owning actor only, with current identity/permission and
> tenant workspace re-checked, exact 24h expiry, profit definition-v2 gating and a revoked
> approval/permission failing closed (403 on the route, 404 inside the auth-only status
> endpoint; deactivated actors 401).
> 
> Tenant-scoped endpoint: the tenant id is taken from the authenticated context for every
> read/export. Cross-tenant resource access returns 404, not 403.

### Audit Logs (tenant)

```
GET    /audit-logs  ?search=&event=&subjectType=&subjectId=&causerType=&causerId=&dateRange=&per_page=
GET    /audit-logs/{id}
GET    /audit-logs/export  ?search=&event=&subjectType=&subjectId=&causerType=&causerId=&dateRange=
```

> Read-only audit trail of activity performed inside the tenant (Modules/AuditLog, backed by
> spatie/laravel-activity). Records carry subject/causer relations and are ordered by
> created_at desc. Guard tenant-api. Permissions: audit-logs.show, audit-logs.export.
> 
> event is a free-text string (created / updated / deleted plus domain events such as
> settlement.approved) — not an int enum. subjectType / causerType are morph class names
> (e.g. Modules\Product\App\Models\Product, Modules\TenantAdmin\App\Models\TenantAdmin).
> 
> Export is a synchronous GET that applies the same filters and returns up to 10,000 rows as
> JSON (no queued job, no file).
> 
> Filters (AuditLogFilter): search (description/log_name/event/subject_type), event,
> subjectType, subjectId, causerType, causerId, dateRange[2] (created_at), per_page. A
> tenant_id query param is stripped and never honoured — scoping always uses the
> authenticated tenant context.
> 
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Users / Import-Export Jobs (tenant)

```
GET    /users/export/{job}/status
GET    /users/export/{job}/download
GET    /users/import/validate/{job}/status
```

> Polling endpoints for the tenant's queued user export/import jobs (Modules/User, PERF-001).
> :job is the job public id returned by POST users/export or POST users/import/validate.
> Guard tenant-api. Permissions: users.export (export status/download), users.import
> (import validation status).
> 
> Status payload: job_id, status, requested_at, completed_at. status is the enum NAME string:
> QUEUED / PROCESSING / COMPLETED / FAILED / EXPIRED. A completed export adds expires_at +
> row_count; a completed import dry-run adds a preview stats snapshot; FAILED adds the error
> message.
> 
> Download streams the generated xlsx from storage — only when the job is COMPLETED and not
> yet expired; otherwise an error payload (404) comes back.
> 
> Jobs are owner-bound (guard + auth id) and exports are force-scoped to the authenticated
> tenant: another admin's job id returns not-found, never its data. Tenant-scoped endpoint.
> Cross-tenant resource access returns 404, not 403.

### Shipping / Zones

```
GET    /shipping/zones  ?search=&isActive=&dateRange=
POST   /shipping/zones  { name, is_active, sort_order, regions[{ regionable_type, regionable_id }] }
GET    /shipping/zones/{zone}
PUT    /shipping/zones/{zone}  { name, is_active, sort_order, regions[{ regionable_type, regionable_id }] }
DELETE /shipping/zones/{zone}
```

> Geographic delivery zones for the tenant storefront (Modules/Shipping): a zone groups
> countries/states/cities and shipping methods hang off it.
> Guard: tenant-api. Permissions: shipping-zones.{show,create,update,destroy}.
> StoreShippingZoneRequest: name (required, max 255), is_active (bool), sort_order (int >= 0),
> regions[] optional polymorphic list {regionable_type in country|state|city, regionable_id} —
> each referenced Area entity must exist (422 invalid-regionable otherwise). Update makes name
> optional and only rewrites regions when the regions key is actually sent.
> Filters (ShippingZoneFilter): search (zone name OR owning tenant name/code), isActive,
> dateRange [from, to] on created_at. Paginated 15/page, hard-coded (no per_page input).
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Shipping / Methods

```
GET    /shipping/methods  ?search=&type=&shippingZoneId=&isActive=&dateRange=
GET    /shipping/zones/{zone}/methods
POST   /shipping/zones/{zone}/methods  { name, description, type, is_active, sort_order, estimated_days, carrier }
GET    /shipping/methods/{method}
PUT    /shipping/methods/{method}  { name, type, is_active, sort_order, estimated_days, carrier }
DELETE /shipping/methods/{method}
```

> Delivery methods (flat rate, weight-based, free, pickup) attached to zones (Modules/Shipping).
> Guard: tenant-api. Permissions: shipping-methods.{show,create,update,destroy}.
> Create is nested under a zone (POST shipping/zones/{zone}/methods); the rest are flat by id.
> StoreShippingMethodRequest: name (required, max 255 — astrotomic translatable, scalar accepted),
> description, type in ShippingMethodType int (1=flat_rate, 2=weight_based, 3=free, 4=pickup),
> is_active, sort_order (int >= 0), estimated_days (nullable int >= 0), carrier (max 255).
> Update is all-sometimes.
> Filters (ShippingMethodFilter): search (method name), type, shippingZoneId, isActive, dateRange.
> Flat list paginates 15/page; the zone-nested list returns an unpaginated collection.
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Shipping / Rates

```
GET    /shipping/rates  ?shippingMethodId=&isFree=&amountRange=&dateRange=
GET    /shipping/methods/{method}/rates
POST   /shipping/methods/{method}/rates  { min_order_amount, max_order_amount, min_weight, max_weight, rate, is_free }
GET    /shipping/rates/{rate}
PUT    /shipping/rates/{rate}  { min_order_amount, max_order_amount, min_weight, max_weight, rate, is_free }
DELETE /shipping/rates/{rate}
```

> Price rules per shipping method (Modules/Shipping): a rate row holds an order-amount / weight
> window plus the charged amount. Guard: tenant-api. Permissions: shipping-rates.{show,create,update,destroy}.
> Create is nested under a method (POST shipping/methods/{method}/rates).
> StoreShippingRateRequest: rate (required, numeric >= 0), min_order_amount / max_order_amount /
> min_weight / max_weight (nullable numeric >= 0), is_free (bool). Update makes rate optional.
> Money is DECIMAL(10,2) — send strings, never floats.
> Filters (ShippingRateFilter): shippingMethodId, isFree, amountRange [min, max] on rate,
> dateRange — note there is NO text search on rates. Flat list paginates 15/page;
> the method-nested list returns an unpaginated collection.
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Shipments

```
GET    /shipments  ?search=&status=&orderId=&dateRange=
GET    /shipments/{shipment}
PUT    /shipments/{shipment}  { status, carrier, tracking_number, tracking_url }
POST   /shipments/{shipment}/tracking  { carrier, tracking_number, tracking_url }
POST   /shipments/{shipment}/events  { status, description, location, occurred_at }
```

> Fulfillment pipeline for tenant orders (Modules/Shipping): browse shipments, correct
> carrier/tracking data, append tracking or manual lifecycle events. Shipments are created by
> the order/vendor surfaces — the tenant surface exposes no create.
> Guard: tenant-api. Permissions: shipments.show (index/show), shipments.update,
> shipments.tracking (addTracking), shipments.events (addEvent).
> status in ShipmentStatus int: 1=pending, 2=picked, 3=packed, 4=dispatched, 5=in_transit,
> 6=delivered, 7=returned.
> UpdateShipmentRequest: status / carrier / tracking_number / tracking_url (all sometimes,
> strings max 255). AddTrackingRequest fills the same three fields and stamps dispatched.
> AddShipmentEventRequest: status (required, ShipmentStatus), description, location (max 255),
> occurred_at (date) — the event also syncs the shipment status and fires ShipmentStatusChanged.
> Filters (ShipmentFilter): search (carrier OR tracking_number LIKE), status, orderId, dateRange.
> Paginated 15/page. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Shipment Labels

```
GET    /shipments/{shipmentId}/labels
POST   /shipments/{shipmentId}/labels  { label (file), provider_id, tracking_number }  (multipart)
DELETE /shipments/{shipmentId}/labels/{id}
```

> Shipping label records for a shipment (Modules/ShippingProvider). store first tries the
> tenant enabled carrier adapter, then falls back to the request-supplied manual upload
> (REQ-048-002) — with only ManualCarrier configured the manual path always runs.
> Guard: tenant-api. Permissions: shipping-labels.{show,create,destroy}.
> Nested under a tenant-owned shipment (shipmentId). Delete addresses the label id but
> re-verifies tenant scope before removing.
> StoreShipmentLabelRequest is multipart: label file (required, pdf/zpl/png/jpg/jpeg, max 10MB),
> provider_id (required, exists in shipping_providers), tracking_number (optional, max 255).
> The list takes no filters — it returns every label of the shipment, unpaginated.
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Shipping Providers

```
GET    /shipping-providers  ?isActive=&dateRange=
GET    /shipping-providers/available  ?search=&page=&per_page=
POST   /shipping-providers/{providerId}/enable  { is_active? }
POST   /shipping-providers/{providerId}/activate
POST   /shipping-providers/{providerId}/deactivate
PUT    /shipping-providers/{providerId}/credentials  { credentials{ api_key, api_secret, account_number } }
DELETE /shipping-providers/{providerId}
```

> Per-tenant enablement of platform shipping carriers (Modules/ShippingProvider): enable a
> platform-registered provider for this tenant, store credentials, then activate/deactivate
> the binding. The list returns the tenant provider bindings with the provider relation.
> Guard: tenant-api. Permissions: shipping-providers.show (index), .enable (enable/activate/
> deactivate), .credentials, .destroy.
> enable always creates the binding ACTIVE — EnableShippingProviderRequest declares an optional
> is_active but the controller never reads it; enabling twice returns 422 (already-enabled),
> unknown provider id 404. activate/deactivate flip is_active; destroy detaches the provider.
> UpdateCredentialsRequest: credentials — a required map of non-empty strings (api_key,
> api_secret, account_number, ...). Stored encrypted (Crypt) and never surfaced in responses
> (only a has_credentials flag is returned).
> List filters honored: isActive, dateRange (the controller forwards search but
> TenantShippingProviderFilter has no search handler, so it is silently ignored).
> Paginated 15/page. Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

Tenant finance with `shipping-providers.reconcile-cod` can preview a synthetic
version 2 COD statement with `POST /shipping-providers/bosta/statements/preview`
and record it with `POST /shipping-providers/bosta/statements`. Use
`POST /shipping-providers/bosta/statements/{batch}/recheck` when saved rows are
waiting for verified booking, collection, or payment evidence. The
[statement format and reconciliation rules](modules/shipping-provider.md#version-2-synthetic-cod-statements)
describe the typed entries, replay behavior and review amounts.

`POST /returns/{return}/bosta-pickup/recover` takes `{tracking_number, revision}`
with the current revision from `GET /returns/{return}/bosta-pickup`. Requires
`returns.update` and `shipping-labels.create`. See
[carrier pickup eligibility and recovery](modules/shipping-provider.md#bosta-customer-return-pickup).

### Shipping Rate Quotes

```
GET    /shipping-rate-quotes  ?providerId=&dateRange=
POST   /shipping-rate-quotes  { provider_id, currency_id, shipment_id, amount, expires_at, metadata{ service, zone } }
GET    /shipping-rate-quotes/{id}
DELETE /shipping-rate-quotes/{id}
```

> Manual carrier rate quotes recorded for the tenant (Modules/ShippingProvider): a snapshot
> of an amount a provider quoted, optionally tied to a shipment. There is no update —
> delete and re-create instead.
> Guard: tenant-api. Permissions: shipping-rate-quotes.{show,create,destroy}.
> StoreProviderRateQuoteRequest: provider_id (required, exists in shipping_providers),
> currency_id (required, exists in currencies), amount (required, numeric >= 0),
> shipment_id (nullable int), expires_at (date after now), metadata (array).
> List filters honored: providerId, dateRange — the controller also forwards search/isActive
> but ProviderRateQuoteFilter has no handlers for them (silently ignored) and the table has no
> is_active column. Paginated 15/page.
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Gift Cards

```
GET    /gift-cards
POST   /gift-cards  { amount, currency_id, reason, idempotency_key }
GET    /gift-cards/{publicId}
POST   /gift-cards/{publicId}/suspend
POST   /gift-cards/{publicId}/cancel
POST   /gift-cards/{publicId}/adjustments  { amount, reason, idempotency_key }
GET    /gift-card-liability
POST   /gift-card-exports
```

> Tenant-scoped financial administration. Identifiers and exports remain masked. Policies are addressed by {type} ∈ purchased|compensatory (route whereIn constraint — anything else 404s).

### SEO (tenant)

```
GET    /seo/redirects  ?search=&type=&isActive=&dateRange=&per_page=
POST   /seo/redirects  { from_path, to_path, type, is_active }
PUT    /seo/redirects/{redirect}  { from_path, to_path, type, is_active }
DELETE /seo/redirects/{redirect}
GET    /seo/meta/entities/{entityType}  ?search=&page=&per_page=
GET    /seo/meta/{entityType}/{entityId}
PUT    /seo/meta/{entityType}/{entityId}  { title, description, keywords, og_image, canonical_url, noindex }
GET    /seo/settings
PUT    /seo/settings  { seo_google_analytics_id, seo_google_tag_manager_id, seo_facebook_pixel_id, seo_robots_custom, seo_noindex_out_of_stock, seo_sitemap_change_frequency }
POST   /seo/sitemap/regenerate
```

> Full tenant SEO management surface (Modules/Seo). Guard tenant-api; permissions applied in
> the controller constructors: seo.redirects.manage, seo.meta.manage, seo.settings.manage,
> seo.sitemap.regenerate. tenant_id is always resolved from the auth claim, never the body.
> 
> Redirects: type int carries real HTTP codes (recorded convention exception): 301 = Moved
> Permanently, 302 = Found. Store requires from_path + to_path (max 500 each) + type; update
> is all-sometimes. Filters: search (paths), type, isActive, dateRange, per_page (default 15).
> 
> Meta uses the entity type slugs product, category, page, and brand. The
> entity picker returns paginated id and name pairs scoped to the authenticated
> tenant. Search matches translated names or page titles. GET and PUT return
> 404 for missing records and records outside the tenant. PUT upserts title
> (max 200), description (max 5000), keywords (max 2000), og_image and
> canonical_url (max 500 each), and noindex (boolean).
> 
> Settings: analytics/tag-manager/pixel ids (max 50), seo_robots_custom (max 5000),
> seo_noindex_out_of_stock (boolean), seo_sitemap_change_frequency ∈ daily|weekly|monthly.
> Sitemap regenerate queues the sitemap rebuild job.
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Recommendations (tenant curation)

```
GET    /recommendations/exclusions
POST   /recommendations/exclusions  { product_id, scope }
DELETE /recommendations/exclusions  { product_id, scope }
POST   /recommendations/pins  { product_id, related_product_id, placement, sort_order }
DELETE /recommendations/pins  { product_id, related_product_id, placement }
GET    /recommendations/performance
```

> Tenant curation of the storefront recommendation rails (Modules/RecommendationEngine):
> exclude products from rails, hand-pin products into related/frequently-bought rails, and
> read rail performance counters. Guard tenant-api; permissions recommendations.show
> (exclusions list + performance) and recommendations.manage (writes).
> 
> StoreExclusionRequest: product_id (required, exists in products) + scope (required int:
> RecommendationExclusionScope 1=ALL rails, 2=similar, 3=fbt, 4=personalized, 5=trending).
> DELETE exclusions/pins are body-addressed (same keys, no {id} path param). StorePinRequest:
> product_id + related_product_id (both required, must differ) + optional placement
> (RecommendationPlacement 1=product_page, 2=cart_page, 3=homepage, 4=checkout_page) and
> sort_order (>= 0). tenant_id is stamped from the guard, never the body.
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Storefront Settings (tenant)

```
GET    /storefront/settings
PUT    /storefront/settings  { announcement_bar_enabled, announcement_bar_text, announcement_bar_url, maintenance_mode, maintenance_message, cookie_consent_enabled, footer_copyright_text, social_links{ facebook, instagram }, favicon, logo }
GET    /storefront/home-config
PUT    /storefront/home-config  { home_config{ sections } }
GET    /storefront/home-config/categories  ?search=&per_page=
```

> The acting tenant's storefront presentation settings and home-page layout (Modules/Storefront,
> REQ-073). Guard tenant-api; permissions storefront.settings.manage (settings) and
> storefront.home.manage (home-config) — the tenant is the JWT one, no id segment.
> 
> UpdateStorefrontSettingsRequest (all sometimes): announcement_bar_enabled/text/url,
> maintenance_mode + maintenance_message (max 1000 — flipping maintenance ON immediately 503s
> the public storefront group), cookie_consent_enabled, footer_copyright_text (max 255),
> social_links (map of platform names to HTTP or HTTPS URLs), favicon and logo
> (nullable HTTPS image URLs, max 255), and home_config (same shape as the
> dedicated endpoint). Announcement URLs accept storefront paths or HTTP(S)
> URLs. Responses include the saved branding values and their resolved
> `favicon_url` and `logo_url` previews.
> `announcement_bar_pages` accepts `home`, `shop`, `product`, `flash`,
> `content`, `cart`, and `checkout` in an array. Empty or null targets all
> storefront pages with an announcement strip. Set optional
> `announcement_bar_expires_at` to an ISO 8601 instant or null.
>
> The home-config category dropdown returns active tenant categories and uses
> `storefront.home.manage`.
> 
> UpdateHomeConfigRequest: home_config.sections[] where type ∈ banner_placement |
> featured_category | featured_products, with placement (max 100) for banner_placement,
> category_id for featured_category, optional label (max 100) and limit (1..48) for all.
> Tenant-scoped endpoint. Cross-tenant resource access returns 404, not 403.

### Storefront design (tenant)

All four routes use the `tenant-api` guard and `storefront.settings.manage` permission.

| Method and path | JSON body |
|---|---|
| GET `/api/tenant/v1/storefront/design` | — |
| PUT `/api/tenant/v1/storefront/design` | `{revision, design}` replaces the draft overrides |
| POST `/api/tenant/v1/storefront/design/publish` | `{revision}` publishes the saved appearance and pending banner changes |
| POST `/api/tenant/v1/storefront/design/reset` | `{revision}` clears appearance overrides in the draft |

Editor data contains `draft`, `published`, `revision`, `preview_url` and `preview_tenant_key`. The design object accepts `site_name`, `logo_url`, `hero.en` and `hero.ar` (each with `heading`, `description`, `primary_label` and `secondary_label`), and `colors.noir` and `colors.ivory` (each with `background`, `text`, `accent` and `accent_text` as six-digit hex). Optional `templates` maps registered template keys to localized heading and description pairs. `sections` maps registered homepage keys to show or hide booleans. `chrome` accepts `favicon_url` and `share_image_url` as HTTPS URLs. Missing and null values inherit. A stale revision returns 409. Invalid values and insufficient publish contrast return 422. Tenant scope comes from the authenticated context.

The public `GET /api/user/v1/storefront/design` returns the published `design` and an opaque `preview_tenant_key` for browser scope verification, including during storefront maintenance. Normal storefront reads also carry published design fields. `GET /api/user/v1/storefront/settings` carries `design` and the preview key, and `GET /api/user/v1/storefront/home` exposes the published design under `settings.design`.

The authenticated editor response includes `has_banner_changes` and
`preview_banners`. A saved banner draft increments the Design revision.
The editor sends the preview banner projection through the same private
preview-tab handshake as the appearance draft.

### Settings (own tenant)

```
GET    /settings
PUT    /settings  { currency_id, shipping_origin_country_id, shipping_origin_state_id, shipping_origin_city_id, return_window_days, allow_guest_checkout, vendor_marketplace_enabled }
GET    /settings/export
```

> The acting tenant's OWN settings (Modules/Settings, REQ-032-002). There is deliberately no
> {id} segment and no tenant_id body field: the tenant comes from the JWT every time, so
> cross-tenant access is not "rejected", it is unrepresentable. A tenant_id sent in the body is
> stripped, never honoured.
> 
> WRITABLE here: currency_id, shipping_origin_country_id, shipping_origin_state_id,
> shipping_origin_city_id, allow_guest_checkout, vendor_marketplace_enabled, return_window_days.
> NOT writable here (platform-admin only, returns 422 — an explicit refusal, not a silent drop):
> vendor_product_auto_publish.
> NOT writable anywhere (derived, read-only): timezone, tax_rate.
> An unregistered key is also 422. Booleans accept true/false or 1/0.
> The shipping_origin_* trio is validated as a unit — see the Admin surface above.
> 
> GET responses carry a `writable` flag per field, so a UI can render admin-only terms read-only
> instead of offering an edit that will come back 422.
> 
> EXPORT is offered; IMPORT is NOT (REQ-032-009). An import writes the two admin-only keys above,
> so exposing it here would be a way around the whitelist — POST /settings/import does not exist
> on this surface (404). Take a snapshot here, have a platform admin apply it via
> POST {{adminUrl}}/v1/settings/tenants/{id}/import.
> 
> Changes take effect on the very next read — the cache entry is invalidated synchronously after
> the write commits, not left to TTL expiry.
> 
> Permissions: settings.show / settings.manage / settings.export.

---

## User API  `/api/user/v1/`

> Actor: end-customer (shopper). Auth via `{{userToken}}` (guard `user-api`) on
> protected routes; public endpoints need no token and resolve the tenant from the
> authenticated claim, a validated `X-Tenant-ID` header, or the storefront domain.
> Buyer-scoped reads resolve ownership from the guard — a foreign id returns 404,
> never 403.

### Auth

```
POST   /auth/login  { identity, password }
POST   /auth/token/refresh
DELETE /auth/logout
POST   /auth/verification/verify  { code }
POST   /auth/verification/resend
POST   /auth/forgot-password  { identity }
POST   /auth/forgot-password/resend-code  { identity }
POST   /auth/reset-password/verify-code  { identity, code }
POST   /auth/reset-password  { identity, code, password, password_confirmation }
POST   /auth/change-password  { old_password, password, password_confirmation }
POST   /auth/phone/change/request  { phone }
POST   /auth/phone/change/confirm  { code }
POST   /auth/social-login  { provider, provider_token, phone }
GET    /auth/social/{provider}/redirect
GET    /auth/social/{provider}/callback
POST   /me/update-fcm-token  { token, device_id }
DELETE /me/account
```

> Disabled stubs (registered, return 404): `POST /auth/verification/verify`,
> `POST /auth/verification/resend`, `POST /auth/phone/change/request`,
> `POST /auth/phone/change/confirm`.

### My Profile (Me)

```
GET    /me/get
POST   /me/update  { name, phone }
POST   /me/update-image  { image (file) }  (multipart)
POST   /me/update-language  { language }
```

> auth:user-api protected. Fields: UpdateUserRequest{name,phone}, UpdateUserImageRequest{image}, UpdateUserLanguageRequest{language}.

### My Addresses

```
GET    /me/addresses  ?type=&per_page=
POST   /me/addresses  { type, label, phone, address, city_id, state_id, country_id, postal_code, latitude, longitude }
GET    /me/addresses/{id}
PUT    /me/addresses/{id}  { type, label, phone, address, city_id, state_id, country_id, postal_code }
DELETE /me/addresses/{id}
POST   /me/addresses/{id}/set-default-billing
POST   /me/addresses/{id}/set-default-shipping
POST   /me/update-preferences  { dark_mode }
```

> Authenticated (auth:user-api). The customer's self-service address book (REQ-029-001/002). Buyer-scoped endpoint: a customer only ever sees their own addresses — another customer's id returns 404, never 403. user_id and tenant_id are resolved from the guard context and are never accepted from the body. type int enum: 1=Home, 2=Work, 3=Other (List filter `type` takes the same int). Writes use Store/UpdateUserAddressRequest {type (enum int), label (max 100), phone (10-15 digits, optional leading +, auto-normalized), address (required on store, max 500), latitude (-90..90), longitude (-180..180), postal_code (max 20), country_id/state_id/city_id — each nullable but must form an ACTIVE Area chain country -> state -> city; a partial or mismatched chain is rejected 422}. Deleting an address clears any default pointer that referenced it; set-default-billing / set-default-shipping demote the previous default of that kind. update-preferences: UpdateUserPreferencesRequest {dark_mode (required, boolean)}.

### Notifications

```
GET    /notifications  ?read=&channel=&status=&search=&per_page=
GET    /notifications/{id}
POST   /notifications/{id}/mark-as-read
POST   /notifications/mark-all-as-read
GET    /notifications/topics  ?type=&search=
GET    /notifications/subscriptions
POST   /notifications/topics/subscribe  { topic_key, channels[] }
POST   /notifications/topics/unsubscribe  { topic_key }
```

> The customer's OWN notification inbox — every read is recipient-scoped by (user_id, user_type) from the auth context, so auth:user-api is the complete authorization story. Another recipient's notification id returns 404, never 403. Listing covers both direct notifications and broadcast pivot rows on the `database` channel. Filters: read (bool), channel, status (pending|sent|failed), search, per_page (1..100). Topics are the active, subscribable catalog; subscribe accepts an optional channels[] override, and both subscribe/unsubscribe are idempotent (the response reports was_already_subscribed / was_subscribed).

### Support

```
GET    /support-tickets
POST   /support-tickets  { subject, description, priority }
GET    /support-tickets/{id}
POST   /presigned-upload  { upload_group_uuid, model, file_name, file_type }
```

> Authenticated (auth:user-api). Users can only see their own support tickets
> (cross-owner access returns 404, never 403). SupportTicket priority int enum: 1=low, 2=normal,
> 3=high, 4=urgent. Support ticket image is multipart — switch Content-Type to multipart/form-data
> and add an `image` file field when uploading.
> 
> Presigned Upload REQUIRES auth:user-api — guest access was REMOVED (REQ-022-005), because a
> presigned URL grants real S3 write access and incurs storage cost. An unauthenticated call
> returns 401. Unlike the admin/tenant/vendor surfaces there is no extra permission key: any
> authenticated customer may generate URLs.
> 
> upload_group_uuid must be a valid UUID; model must be in ModelRegistry::getSupportedModels().
> Single via file_name/file_type, batch via files[] — a batch shares ONE expiry across every URL,
> and expires_at is exactly the deadline the URL is signed for. PUT the bytes to upload_url with
> the same Content-Type, then persist the returned s3_key.

### FAQs (storefront)

```
GET    /faqs
GET    /faq-categories
GET    /faqs/{id}
GET    /faq-categories/{id}
```

> Authenticated (auth:user-api). Storefront read access to FAQs scoped to the authenticated user's tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Results ordered by sort_order ascending.

### Taxes (storefront)

```
GET    /taxes
GET    /taxes/{id}
```

> Authenticated (auth:user-api). Storefront read access to tax rates scoped to the authenticated user's tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Used to display applicable tax (e.g. VAT) on product and checkout screens.

### Brands (storefront)

```
GET    /brands
GET    /brands/{id}
```

> Authenticated (auth:user-api). Storefront read access to brands scoped to the authenticated user's tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Results ordered by sort_order ascending. Exposes id, name, slug, description, image_url, website_url, sort_order.

### Categories (storefront)

```
GET    /category/categories  ?search=&parentId=
GET    /category/categories/tree
GET    /category/categories/{id}
```

> Authenticated (auth:user-api). Storefront read access to categories scoped to the authenticated user's tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Self-referencing via parent_id. tree returns the nested subtree (any depth) for the authenticated tenant's active categories.

### Products (storefront)

```
GET    /product/products  ?search=&categoryId=&brandId=&vendorId=&minPrice=&maxPrice=&inStock=&sort=&per_page=
GET    /product/products/{slug}
```

> Storefront read-only product browsing scoped to the authenticated user's tenant_id and PUBLISHED products only (active + published + has active priced variant). Cross-tenant, inactive, or unpublished access returns 404, never 403. show resolves by slug (not id). Loaded relations: translations, brand, categories, images, variants (with attributeValues.attribute). sort ∈ relevance|price_asc|price_desc|newest|popular.

### Pricing (price-quote preview)

```
GET    /products/{variant}/price-quote  ?mode=display&quantity=&currency_id=
POST   /price-quotes/display  { variant_ids[], quantity?, currency_id? }
GET    /products/{variant}/price-quote  ?quantity=&coupon_code=  (legacy mode)
```

Tenant and buyer come from the resolved storefront and optional buyer session. Display mode uses the same merchandise price selection as the cart for the same buyer, variant, and quantity, including an eligible lower flash-sale price. The active cart determines payable currency. Otherwise the store uses the configured cart default. `currency_id` requests a display conversion and leaves the payable amount in cart currency.

Each display quote returns `variant_id`, `quantity`, `payable_unit_amount`, `payable_currency`, `display_unit_amount`, `display_currency`, `evaluated_at`, `flash_applied`, and `flash_ends_at`. Amounts are decimal strings and timestamps use ISO 8601. Optional conversion fields are null when no estimate is available. The batch accepts up to 50 variant IDs, defaults to quantity one, and returns `data.quotes`. Unavailable variants are omitted from batches and return `404` from the single-variant endpoint. Display responses send `Cache-Control: private, no-store`. Cart-only discounts, tax, and shipping are calculated by cart and checkout.

Single-variant display quotes include up to eight upcoming `quantity_breaks`
from eligible published versions. Each has `min_quantity`,
`payable_unit_amount`, and optional `display_unit_amount`. The batch
returns an empty array for this field.

Omitting `mode=display` preserves the original quote shape. The legacy route returns a display calculation for guests and a full pricing calculation for authenticated buyers. Source metadata in that response is limited to public fields.

### Flash Sales (storefront)

```
GET    /flash-sales/active
GET    /flash-sales/upcoming
GET    /flash-sales/{slug}
GET    /flash-sales/{id}/reminder
PUT    /flash-sales/{id}/reminder
DELETE /flash-sales/{id}/reminder
```

Campaign reads use the resolved storefront tenant and return the enrolled variant, pricing currency, available allocation, and campaign phase. Reminder actions require an authenticated customer. See the [FlashSale module guide](modules/flash-sale.md) for payment holds, vendor routes, and counter reconciliation.

### Banners (storefront)

```
GET    /banners/{placement}
POST   /storefront/measurement/banner-events/{banner}
```

`GET /banners/{placement}` requires a signed-in shopper and accepts any [Banner placement
key](modules/banner.md#placement-identifiers). It returns active banners in the
current schedule window for the resolved tenant. Guests receive the supported
placements on the [Storefront endpoints](#storefront).

Guests and signed-in shoppers use the optional shopping measurement grant for
`POST /storefront/measurement/banner-events/{banner}`. Supply
`X-Shopping-Journey` and JSON with `view_id` (UUID), `placement` (machine key),
and `event` (`impression` or `click`). Use the same `view_id` for both events
from one rendered display. A valid event returns 202 with `recorded` and
`duplicate`. Missing consent, an ineligible banner, or an exhausted journey
budget returns 202 with `recorded: false`. Reusing a view ID for another
banner or placement returns 409 `event_conflict`. Responses are private and
non-cacheable. [Measurement policy and lifecycle](modules/storefront.md#optional-retained-shopping-measurement--19-november-2026)

### Wishlist (buyer)

```
GET    /wishlist  ?tenant_id=
POST   /wishlist/items  { variant_id }
DELETE /wishlist/items/{variantId}
POST   /wishlist/items/{variantId}/move-to-cart
```

> Authenticated (auth:user-api). Per-buyer wishlist saved for the tenant resolved from the X-Tenant-Id header (or ?tenant_id query param), NEVER the body — set the X-Tenant-Id header on every request. index returns the wishlist with items and an availability badge per item (422 when tenant unresolved). store is idempotent: returns 201 when newly added, 200 when already saved. StoreWishlistItemRequest: variant_id (required, exists in product_variants). destroy removes by variantId (404 when not in wishlist). move-to-cart moves a single item (qty=1) to the buyer's cart — 404 when not in wishlist, 422 when the variant is unavailable or the cart call fails.

### Cart (buyer)

```
GET    /cart  ?tenant_id=
POST   /cart/items  { variant_id, quantity }
PUT    /cart/items/{itemId}  { quantity }
DELETE /cart/items/{itemId}
POST   /cart/coupon  { code }
DELETE /cart/coupon
POST   /cart/gift-cards  { code, requested_amount }
DELETE /cart/gift-cards/{applicationId}
POST   /cart/shipping-estimate  { address{ country, region, city, postal_code } }
```

> Authenticated (auth:user-api). Server-priced cart for the tenant resolved from the X-Tenant-Id header (or ?tenant_id query), NEVER the body — set the X-Tenant-Id header on every request (422 tenant-missing when unresolved). index returns the active cart with server-computed totals. Add: StoreCartItemRequest{variant_id (exists), quantity (int >= 1)}; returns 201 when newly added or 200 when the variant was already in the cart (quantity merged; a meta.adjustment block is returned when stock capped the requested quantity). Update: UpdateCartItemRequest{quantity (int >= 0)} — quantity=0 is the explicit remove-via-update path (returns removed message, null item). destroy removes a line by itemId (404 when not owned by the buyer / wrong tenant — never 403). applyCoupon/removeCoupon: ApplyCouponRequest{code (string, max 64)} — returns 422 coupon-unavailable when the Coupons module is not wired. shippingEstimate: ShippingEstimateRequest{address{country (max 4), region (max 120), city?, postal_code?}} — returns available shipping methods or 422 shipping-unavailable.

### Cart / Wallet & Loyalty

```
POST   /cart/wallet/preview  { currency_id, requested_amount, use_maximum }
PUT    /cart/wallet  { currency_id, requested_amount, use_maximum, policy_checksum }
DELETE /cart/wallet
POST   /cart/loyalty-redemption/preview  { points_requested }
PUT    /cart/loyalty-redemption  { points_requested, idempotency_key, policy_checksum }
DELETE /cart/loyalty-redemption
```

> Authenticated (auth:user-api). Store-credit (Wallet, Modules/Wallet) and loyalty-point
> (Modules/Cart + Loyalty) redemptions applied to the buyer's ACTIVE cart. Tenant is resolved
> from authenticated context only — tenant_id never appears in any body. All six endpoints
> operate on the caller's own cart; there is no cross-customer surface to leak.
> 
> Wallet preview is side-effect-free: WalletPreviewRequest {currency_id (required int),
> requested_amount (money string, validated positive when use_maximum is not 1), use_maximum
> (0|1)}. Apply ALSO requires an Idempotency-Key request header (422 without it — pre-filled
> above) plus the policy_checksum echoed from the preview response; apply idempotently REPLACES
> any previous wallet hold. remove releases the hold idempotently (also safe when nothing is held).
> 
> Loyalty: PreviewLoyaltyRedemptionRequest {points_requested (required int, min 1)}. Apply adds
> idempotency_key (body string, max 128) and policy_checksum (from preview) and returns 201;
> remove releases the reservation. preview/apply are rate-limited via the loyalty-preview /
> loyalty-apply throttles. Rejections surface as 422 with a machine-readable reason.

### Coupons

```
POST   /coupons/apply  { code }
```

> Authenticated and throttled to 20 per minute. This read-only endpoint evaluates the code against the signed-in buyer's store cart and returns `eligible` and `reason_code`. Use `POST /cart/coupon` to attach an eligible code. Rejection from that mutation returns 422 with `errors.reason_code` and preserves the existing cart.

### Orders

```
(no routes — see Checkout and Invoices below)
```

> Authenticated (auth:user-api). **The buyer has no direct Order surface** —
> `GET /orders`, `GET /orders/{id}`, and `POST /orders/{id}/cancel` were removed by
> spec `079-multi-vendor-checkout` (REQ-079-008), and `Modules/Order/routes/user-api.php`
> has since been deleted entirely: Modules/Order now exposes NO buyer-facing routes at
> all (only admin/tenant/vendor surfaces). `POST /checkout` is served by Modules/Invoice
> (see Checkout below). The buyer's purchase history is the
> invoice surface (`GET /invoices`, `GET /invoices/{invoice}` — its `orders[]` nesting is
> the per-vendor order breakdown), cancellation moved to
> `POST /invoices/{invoice}/orders/{order}/cancel` (Invoice section below), and payment
> retries to `POST /orders/{order}/pay` (Payments section below). Order enums are
> STRING-backed — status: pending|confirmed|processing|shipped|delivered|cancelled|
> refund_requested|refunded; paymentStatus: pending|awaiting_confirmation|pending_approval|
> paid|failed|refunded|partial_refund; shippingStatus: pending|processing|shipped|delivered|
> returned.

### Checkout

```
POST   /checkout  { shipping_method_id, quoted_shipping_cost?, quote_revision?, payment_method?, shipping_address{ first_name, last_name, phone, address_line_1, address_line_2?, city, state?, country, postal_code? }, billing_address{...optional, same shape} }
```

> Authenticated (auth:user-api). Served by **Modules/Invoice** —
> `Modules\Invoice\App\Http\Controllers\User\CheckoutController`, registered in
> `Modules/Invoice/routes/api.php` under the route name `user-api.checkout`.
> Converts the buyer's ACTIVE cart into **one order per
> vendor group, all under one umbrella invoice** (spec `079-multi-vendor-checkout`): cart
> validation → address and shipping selection → shared cart quote → exact line totals
> by seller → order, inventory, and invoice creation → invoice coupon reservation →
> cart clear, all in one transaction. Checkout initiates payment after commit.
>
> REQUIRES an Idempotency-Key request header — without it the call is rejected 422 before
> any work happens; replaying the same key returns the ORIGINAL invoice with 200 instead of
> 201 and never re-calls the gateway.
>
> Responses: 201/200 with `data = {invoice: <InvoiceResource>, payment: {status,
> redirect_url, gateway_reference}|null}`; 422 `errors.invoice_id` when payment initiation
> failed AFTER the invoice was committed (retry via POST orders/{order}/pay); 503
> `errors.invoice_id` when the Payment module is unavailable (invoice + orders persist in
> pending). A zero-due invoice (fully covered by tenders) settles instantly via
> system_credit and the payment payload reports status "paid".
>
> CheckoutRequest: shipping_method_id (required int), payment_method (nullable string <= 50
> — gateway provider key, e.g. cod), shipping_address (required object:
> first_name, last_name, phone?, address_line_1, address_line_2?, city, state?, country
> (ISO-2), postal_code?), billing_address (optional; identical shape, its fields
> required_with it — omit it to reuse the shipping address). Shipping estimate methods carry the
> raw `cost` and a `quote` containing the net shipping total, goods and shipping coupon
> amounts, pre-tender payable and `revision`. Send that revision as `quote_revision` to
> receive 422 with `errors.quote_revision` when the quoted amounts change.

Each delivery option from `POST /cart/shipping-estimate` provides a server quote. Send its revision as `quote_revision` after the buyer reviews the total.
If the promotional allocation or price changes before placement, checkout returns `422` with `errors.quote_revision`, affected flash-sale variants when available, and the refreshed quote when computed. Refresh the basket and delivery quote before the buyer confirms again.

Tenants enabled in `CHECKOUT_REQUIRE_QUOTE_REVISION_TENANTS` also receive `422` with `errors.quote_revision` when the revision is missing. Newly placed items can record the list decision for authorized tenant and platform staff. Buyer and vendor order payloads exclude that internal record.

### Invoices (buyer)

```
GET    /invoices  ?status=&per_page=
GET    /invoices/{invoice}
GET    /invoices/{invoice}/pdf
POST   /invoices/{invoice}/orders/{order}/cancel  { reason? }
GET    /invoices/{invoice}/orders/{order}/change-requests  ?page=
POST   /invoices/{invoice}/orders/{order}/change-requests  {version, request_key, order_item_id, quantity, reason}
GET    /order-change-requests  ?page=
GET    /credit-notes  ?invoiceId=&page=&per_page=
GET    /credit-notes/{creditNote}
```

> Authenticated (auth:user-api). The buyer's purchase history (Modules/Invoice) — since
> `079-multi-vendor-checkout` this is the ONLY order-detail surface on the user guard.
> show nests `items` (PII-safe: no product/vendor ids) and `orders` (the per-vendor
> breakdown: order_number, status, shipping_status, totals).
>
> Credit note list and detail require an invoice owned by the current buyer in the current store. The same summary fields appear on both routes. Missing or foreign details return 404.
>
> Cancellation verifies the order belongs to the
> invoice and only succeeds while the order is pending/confirmed (the Order status machine
> rejects later states with 422); cancelling the LAST live order auto-cancels the invoice.
> Change requests record an owned buyer's intent to remove an eligible quantity.
> The nested read includes `eligible_items` with each maximum quantity. Submit
> version `1` with a stable UUID and a reason. The paginated account history is scoped
> to the same buyer and store. Submitting a request leaves the order unchanged.
> status INT enum (InvoiceStatus): 1=draft, 2=issued, 3=paid, 4=partially_paid, 5=cancelled,
> 6=credited, 7=partially_credited. PDF streams when rendered, else 202 {status: "pending"}.
> Ownership is scoped by invoice.user_id + tenant — another buyer's id returns 404, never 403.

### Payments

```
GET    /payment/methods
GET    /payments  ?search=&status=&orderId=&provider=&per_page=
GET    /payments/{payment}
POST   /orders/{order}/pay  { payment_gateway }
POST   /payments/{payment}/simulate  { event_id: UUID, outcome: succeeded|failed }  (local/testing only)
POST   /payments/{payment}/refunds/{refund}/refund-simulate  { event_id: UUID, outcome: succeeded|failed }  (local/testing only)
POST   /payments/{payment}/proof  { proof (file) }  (multipart)
```

> Simulations require the enabled local test adapter and an owned authentic test attempt; refund confirmation also requires an existing dispatched owned test leg. Same-event replay is idempotent; conflicting outcomes return409. Production, disabled, real or foreign records return404. No provider HTTP or live money is involved.
>
> Authenticated (auth:user-api). Customer payments: which methods the storefront accepts,
> starting (or restarting) payment for one of the caller's own orders, and uploading bank-
> transfer proof. A checkout-originated payment targets the umbrella invoice (order_id NULL,
> invoice_id set) — `pay` resolves the order's invoice and charges it once for all vendor
> splits. Payments carry no user_id — ownership is derived through the order OR the invoice
> (`order.user_id` OR `invoice.user_id`, since an invoice-level payment has `order_id` NULL),
> so a buyer only ever sees their own payments: another customer's payment id returns 404,
> never 403. A customer never creates/edits/deletes payment rows directly (no apiResource).
> 
> methods returns the tenant's enabled gateways as {provider, label, sort_order}; the tenant
> comes from resolved storefront context (trusted domain or validated X-Tenant-ID).
> Customer users.tenant_id records first registration only and never selects commerce ownership.
> pay: InitiateOrderPaymentRequest {payment_gateway (nullable; one of cod|bank_transfer|paymob
> — omit to fall back to the tenant's lowest-sort_order default; system_credit is excluded from
> selectable values)}; responds {status, redirect_url, gateway_reference}. Retrying one
> order's payment retries the whole umbrella invoice; a paid/credited/cancelled invoice is
> refused.
> 
> payment status enum (STRING): pending|awaiting_confirmation|pending_approval|paid|failed|
> refunded|partial_refund. Filters (PaymentFilter): search, status, orderId, provider;
> userId/tenantId are force-applied; per_page is read.
> 
> proof: multipart/form-data with a `proof` file field (jpg,jpeg,png,webp,pdf; max 5MB).
> Bank-transfer payments only; moves the payment to awaiting_confirmation / pending_approval.
> A rejected proof notifies the buyer (database channel) with the invoice number and reason.

### Refunds

```
GET    /refunds  ?status=&orderId=&paymentId=&per_page=
GET    /refunds/{refund}
```

> Authenticated (auth:user-api), read-only. Refunds derived through order ownership — refunds carry no user_id of their own, so a customer only ever sees refunds on their own orders: another customer's refund id returns 404, never 403. Tenant comes from the authenticated claim, never the body. RefundStatus int enum: 1=pending, 2=manual_pending, 3=succeeded, 4=failed. Filters (RefundFilter): status (int), orderId, paymentId; tenantId is force-applied. per_page is read. show includes the refund's items.
>
> Refund rows include the order and owned invoice reference, currency code, destination, original funding rail where recorded, safe source category, and same-order refund-leg lineage. An independently issued credit note adds `credit_note_id` and `credit_note_number` to its refund. Earlier rows can have a null credit note while the refund is visible.

### Returns (RMA)

```
GET    /orders/{order}/return-eligibility
POST   /orders/{order}/returns/preview  { lines[{ order_item_id, quantity }] }
POST   /orders/{order}/returns  { lines[{ order_item_id, quantity }], reason, notes }
GET    /returns  ?search=&status=&orderId=&refundMethod=&per_page=
GET    /returns/{return}
POST   /returns/{return}/shipment  { carrier, tracking_number, tracking_url, shipped_at }
```

> Authenticated (auth:user-api). The customer's RMA flow: whole-order eligibility verdict,
> refund preview, opening a return, and attaching reverse-logistics tracking. Every write is
> double-gated (own order via findOneForUser AND own return via findForUser): a cross-customer
> or cross-tenant id returns 404, never 403. tenant_id/user_id come from the JWT claim only.
> 
> eligibility returns {eligible, delivered_at, window_days, expires_at, reasons[], lines[]} with
> stable machine reason codes per line (window_expired, product_not_returnable, ...) that the
> storefront phrases/translates. preview is side-effect-free (REQ-053-007): PreviewReturnRequest
> {lines (OPTIONAL — omit or send [] to ask about the whole order), lines.*.order_item_id,
> lines.*.quantity (nullable)}. store: StoreReturnRequest {lines (required, min 1),
> lines.*.order_item_id (distinct — duplicates 422), lines.*.quantity (required, min 1),
> reason (max 1000), notes (max 2000)}; an ineligible payload raises 422 carrying the per-line
> verdict. attachShipment (only while the return is approved, else 422):
> StoreReturnShipmentRequest {carrier, tracking_number, tracking_url?, shipped_at?} —
> received_at is deliberately absent so a customer cannot close their own return.
> 
> ReturnStatus int enum: 1=pending, 2=approved, 3=rejected, 4=received, 5=restocked, 6=refunded,
> 7=exchanged. refundMethod int enum: 1=original_payment, 2=store_credit, 3=exchange.
> Filters (ReturnRequestFilter): search, status, orderId, refundMethod, dateRange; userId/
> tenantId are force-applied. per_page is read.

### Shipments / Tracking

```
GET    /shipments/orders/{order}
GET    /shipments/{shipment}/tracking
GET    /shipments/{id}/track
```

> Authenticated (auth:user-api). Shipment listing and tracking resolved through the user's own
> order — a wrong-user or wrong-tenant id resolves to 404, never 403. listForOrder returns every
> shipment (with tracking events) for one of the caller's own orders; tracking resolves a single
> shipment by id for the caller (Modules/Shipping). No query parameters, no writes.
> 
> Carrier Tracking Lookup (GET shipments/{id}/track) is the Modules/ShippingProvider surface:
> a read-only carrier tracking snapshot for one shipment id, tenant-scoped from the resolved
> user context. Unknown shipment → 404.
> Tenant-scoped storefront data; cross-tenant access returns 404, never 403.

### Storefront

```
GET    /storefront/home  ?locale=&currency_id=
GET    /storefront/products  ?search=&categoryId=&brandId=&vendorId=&minPrice=&maxPrice=&inStock=&sort=&per_page=&locale=&currency_id=
GET    /storefront/products/{slug}  ?locale=&currency_id=
GET    /storefront/settings
GET    /storefront/purchase-availability
```

> PUBLIC guest-accessible storefront BFF — no token needed. The tenant is resolved via
> StorefrontTenantResolver (auth claim when a token is present, else host subdomain or a
> validated X-Tenant-ID header); an unresolvable/invalid tenant returns 404, never 403.
> When the resolved tenant is in maintenance mode the whole group short-circuits 503 before
> the controller. products lists PUBLISHED products only (active + published + active priced
> variant), per_page clamped 1..48 (default 12), sort ∈ relevance|price_asc|price_desc|newest|popular.
> {slug} resolves by slug; unpublished, suspended-vendor, or wrong-tenant products return 404.
> home composes the tenant-configured home sections (banners, CMS blocks, rails); settings
> returns the public-safe subset only (announcement bar, branding, social links, cookie
> consent) — never tenant_id or maintenance internals. locale via Accept-Language header or
> ?locale (default en) and currency_id (default 1) shape translations/prices.
> Tenant-scoped storefront data; cross-tenant access returns 404, never 403.

Home returns `data.banners.homepage_hero` and `data.banners.homepage_promo`.
Product detail returns `data.banners.product_page_side`. Each banner includes a
machine-key `placement`, localized `title`, `subtitle`, `description`, and
`alt_text`, both image URLs, and `link_url` and `link_target`. `url` is an alias
for `link_url`. Banner eligibility is evaluated on each read, including when
the catalog or home layout is served from cache.

Both routes return `data.banner_schedule` with `server_time` and
`next_start_at` as UTC ISO 8601 timestamps. `next_start_at` is null when the
page has no upcoming published banner. The storefront uses it to refresh
at the next start and uses each live banner's `ends_at` to remove it at expiry.

`announcement_bar` includes `pages` and `expires_at` alongside its enabled
flag, text, and link. Public settings and composed home responses suppress
copy and links once the UTC expiry is reached.

`purchase-availability` returns `data: {new_purchases_available: boolean}` with
`Cache-Control: private, no-store`. A paused store rejects new cart additions,
quantity increases, and new checkout requests with HTTP 422 and
`errors.code = new_purchases_unavailable`. Exact checkout replays and existing
purchase servicing retain their own authorization.

### Product / Related & Recommendations

```
GET    /products/{id}/related  ?limit=&placement=
GET    /products/{id}/frequently-bought-together  ?limit=
POST   /products/{id}/track-view
GET    /recommendations/personalized  ?limit=
GET    /recommendations/trending  ?limit=
GET    /recommendations/recently-viewed  ?limit=
POST   /recommendations/{productId}/track  { event, rail }
```

> Browse rails are PUBLIC (guest; tenant via the X-Tenant-ID header or domain); only Personalized
> Recommendations requires auth:user-api. Every rail returns the { rail, rail_key, rail_label,
> products[] } envelope with live re-validated product cards (id, name, slug, price, image, score).
> related optionally narrows tenant-pinned rows by placement (int enum: 1=product_page,
> 2=cart_page, 3=homepage, 4=checkout_page); every rail accepts limit.
> Telemetry beacons are queued writes and always answer 202 Accepted: track-view records a
> recently-viewed entry — guests are identified by the X-Session-Id header (no token and no
> session header means nothing is recorded); track records impression|click events for a rail,
> where rail accepts the int enum (1=related, 2=frequently_bought, 3=recently_viewed,
> 4=personalized, 5=trending, 6=bestseller) or a snake_case key (frequently_bought|fbt|
> recently_viewed|personalized|trending|bestseller|related, default related).
> Tenant-scoped storefront data; cross-tenant access returns 404, never 403.

### Product / Reviews

```
GET    /products/{product}/reviews  ?search=&rating=&isVerifiedPurchase=&per_page=
GET    /products/{product}/reviews/summary
POST   /products/{product}/reviews  { order_item_id, rating, title, body }
PUT    /products/{product}/reviews/{review}  { rating, title, body }
DELETE /products/{product}/reviews/{review}
POST   /products/{product}/reviews/{review}/images  { image (file) }  (multipart)
POST   /products/{product}/reviews/{review}/vote  { vote }
```

> Public reads — no token: approved reviews only, the cached rating summary (lazily computed on
> first read), and published questions. {product} binds the Product by numeric ID; the product's
> own tenant scopes the reads. Writes require auth:user-api and act only on the caller's OWN
> review in that product's tenant — another customer's review id returns 404, never 403.
> Create (StoreReviewRequest): order_item_id (required int — must be a delivered order line
> owned by the caller), rating (required int 1..5), title (nullable, max 200), body (nullable,
> max 5000). tenant_id/user_id/product_id come from route/context, NEVER the body. New reviews
> start pending unless the tenant's review_auto_approve setting is on (pre-moderation default).
> Update (edit window): rating/title/body only. Vote: {vote: helpful|not_helpful} — int enum
> internally (1=helpful, 2=not_helpful). Upload Review Image is multipart: an `image` file
> field (required, image, max 5120 KB).
> Review status enum: 1=pending, 2=approved, 3=rejected, 4=hidden. List filters (ReviewFilter):
> search (title/body/author), rating (1..5), isVerifiedPurchase (0|1), per_page (default 15).
> Tenant-scoped storefront data; cross-tenant access returns 404, never 403.

### Product / Questions

```
GET    /products/{product}/questions  ?per_page=
POST   /products/{product}/questions  { question }
```

> Product Q&A lives in the Review module. List is PUBLIC — published questions only
> (ProductQuestionStatus enum: 1=pending, 2=published, 3=hidden), newest first, per_page default
> 15; {product} binds the Product by numeric ID and its own tenant scopes the read.
> Ask requires auth:user-api. StoreQuestionRequest: question (required string, 5..1000 chars).
> product_id/tenant_id/user_id come from the URL binding and auth context, NEVER the body; the
> question is created pending until a vendor/tenant answers and publishes it (201 returns {id}).
> Tenant-scoped storefront data; cross-tenant access returns 404, never 403.

### Search

```
GET    /search/products  ?q=&categoryId=&brandId=&minPrice=&maxPrice=&inStock=&per_page=
```

> PUBLIC storefront keyword search — no token (guests allowed). Tenant resolved from the
> authenticated claim when a token is present, else the X-Tenant-ID header / request domain;
> an unresolvable tenant returns 404, never 403. SearchProductsRequest: q (required string,
> max 255), categoryId (int), brandId (int), minPrice/maxPrice (numeric >= 0), inStock (bool
> 0|1), per_page (int 1..100, default 12). Results are the tenant's published products only.
> Tenant-scoped storefront data; cross-tenant access returns 404, never 403.

### CMS (storefront)

```
GET    /cms/pages
GET    /cms/pages/{slug}
GET    /cms/navigation-menus/{location}
GET    /cms/content-blocks
GET    /cms/content-blocks/{key}
```

> PUBLIC by design (REQ-043-004) — policy/informational pages target pre-signup visitors, so no
> auth middleware runs; the tenant is resolved from the auth claim when a token is present, else
> the host subdomain or a validated X-Tenant-ID header. Only PUBLISHED pages and ACTIVE
> blocks/menus of the resolved tenant are exposed — drafts, archived pages, another tenant's
> content, or an unresolvable tenant all return 404, never 403 (anti-enumeration).
> pages/{slug} matches the canonical or per-locale translated slug ([A-Za-z0-9-_]+).
> navigation-menus/{location} ([a-z0-9_]+, e.g. header|footer) returns the active menu with
> ordered items and resolved link targets. content-blocks returns every active block so a
> storefront hydrates its chrome in one request; content-blocks/{key} ([a-z0-9_]+) returns one
> block rendered in the request locale.
> Tenant-scoped storefront data; cross-tenant access returns 404, never 403.

### Loyalty (buyer)

```
GET    /loyalty/account
GET    /loyalty/transactions  ?type=&from=&to=&per_page=
GET    /loyalty/expiring-points
```

> Authenticated (auth:user-api). The X-Tenant-Id header is REQUIRED on every request — a
> missing/invalid header aborts 422 tenant_context_required. account lazily creates and returns
> the caller's account: public_id, status key + int id (LoyaltyAccountStatus: 1=active,
> 2=suspended, 3=closed), points/reserved/available balances, lifetime + qualifying points,
> current tier. transactions pages the account ledger (newest effective_at first) with filters
> type (int LoyaltyTransactionType: 1=purchase_earn, 2=first_order_bonus, 3=referral_bonus,
> 4=birthday_bonus, 5=review_bonus, 6=campaign_bonus, 7=manual_credit, 8=manual_debit,
> 9=redemption_debit, 10=redemption_restore, 11=earn_reversal, 12=expiry_debit,
> 13=tier_adjustment, 14=migration_credit, 15=migration_debit), from/to (effective_at bounds,
> YYYY-MM-DD), per_page (default 15). expiring-points sums unreserved points expiring within
> the configured reminder windows (default 7/30/60 days). Reads are scoped to (tenant, caller).
> Tenant-scoped data; cross-tenant access returns 404, never 403.

### Wallet (buyer)

```
GET    /wallet/accounts  ?currency_id=&status=&page=&per_page=
GET    /wallet/accounts/{publicId}
GET    /wallet/accounts/{publicId}/ledger  ?entry_type=&date_from=&date_to=&page=&per_page=
```

> Authenticated (auth:user-api). Tenant identity comes from the resolved context only
> (X-Tenant-ID header), never from the body — a missing tenant context fails the request.
> accounts lists the caller's OWN wallets for the tenant (one per currency) with filters
> currency_id, status (int WalletAccountStatus: 1=active, 2=frozen, 3=closing, 4=closed),
> page, per_page. {publicId} is the wallet's UUID public id (route constrained whereUuid):
> show returns the account plus its 5 most recent ledger entries; ledger pages the full
> semantic ledger with entry_type (int WalletLedgerEntryType: 1=refund_credit,
> 2=refund_restoration_credit, 3=goodwill_credit, 4=manual_credit, 5=manual_debit,
> 6=checkout_debit, 7=reversal_credit, 8=reversal_debit, 9=correction_credit,
> 10=correction_debit, 11=migration_credit, 12=migration_debit, 13=recovery_offset_debit)
> and date_from/date_to (created_at bounds). Balances are DECIMAL(10,2) strings
> (posted/held/available). Wrong-tenant or wrong-owner reads return 404, never 403.

### Vendors (storefront)

```
GET    /vendors  ?search=&per_page=
GET    /vendors/{id}
GET    /vendors/slug/{slug}
GET    /vendor-addresses  ?vendor_id=&type=&search=&per_page=
GET    /vendor-addresses/{id}
```

> Authenticated (auth:user-api) — enforced in the controller constructors even though the route
> file carries no middleware. Customers see only vendors that are globally active AND approved
> for the resolved tenant (tenant_vendors.status = approved); a vendor approved on another
> tenant resolves as not-found. list supports search (name translation, email, phone, website)
> and per_page; :id resolves by numeric id, slug/:slug by slug. Vendor addresses are a vendor's
> public locations: index REQUIRES the vendor_id query param (422 when missing) and optionally
> filters type (int VendorAddressType: 1=legal, 2=warehouse, 3=office, 4=returns) and search;
> visible addresses are tenant-agnostic or explicitly scoped to the resolved tenant.
> Tenant-scoped storefront data; cross-tenant access returns 404, never 403.

### Gift Cards

```
POST   /gift-cards/validate  { code, currency_code }
POST   /gift-cards/claim  { code }
GET    /gift-cards
GET    /gift-cards/{publicId}
```

> Bearer codes are accepted only in POST bodies. Responses are masked and tenant scoped.

### Storefront / Catalog (public)

```
GET    /tenant-branches
GET    /tenant-branches/{id}
GET    /area/countries  ?currencyId=&per_page=
GET    /area/countries/{id}
GET    /area/states  ?country_id=&per_page=
GET    /area/states/country/{country_id}
GET    /area/states/{id}
GET    /area/cities  ?country_id=&state_id=&per_page=
GET    /area/cities/country/{country_id}
GET    /area/cities/state/{state_id}
GET    /area/cities/{id}
GET    /currencies
GET    /currencies/{id}
GET    /configs
GET    /configs/web
GET    /configs/mobile
GET    /configs/terms
GET    /tags
GET    /colors
```

> Public read endpoints (no token). Useful for storefront discovery, geolocation lookups,
> and shared config. Countries include nested currency when loaded (optional; may be null)
> and accept ?currencyId to narrow the list.
> 
> Core reads (configs / tags / colors) are platform-wide reference data — NOT tenant-scoped —
> so they return the same set on every surface. Configs: index returns general +
> client_mobile; /web returns general; /mobile adds client_mobile; /terms returns the
> localized privacy_policy / terms_of_services / cancellation_policy trio for the current locale.
> Colors expose a translatable title per locale plus a code swatch.
>
> Tenant branches: `address.address` resolves for the request locale;
> `address.translations` is the locale-keyed map; nested `city` / `state` /
> `country` are included when eager-loaded. The former `address.label` field
> was removed. Branch `translations` is also a locale-keyed map, not a list.
> 
> NOTE: presigned uploads are NOT public — see Contact & Support (auth:user-api required).

---

## Vendor Admin API  `/api/vendor/v1/`

> Actor: vendor-admin. Auth via `{{vendorToken}}` (guard `vendor-api`). **Every request outside
> the Auth section requires the `X-Tenant-ID` header** selecting the active tenant workspace —
> `ResolveVendorTenantMiddleware` validates it against an `approved` `tenant_vendors` row for
> `(auth.vendor_id, tenant_id)`; a missing / invalid / non-approved workspace returns **404**
> (anti-enumeration). All vendor-portal data is dual-scoped by `vendor_id` + the resolved
> `tenant_id` (Constitution Principle IV). If a call 404s unexpectedly, a missing workspace
> header is the first thing to check.

### Auth

```
POST   /auth/login  { identity, password }
POST   /auth/logout
POST   /auth/refresh-token
GET    /auth/get-info
POST   /auth/update-info  { name, email, password, password_confirmation }
POST   /me/change-password  { old_password, password, password_confirmation }
POST   /me/update-fcm-token  { token }
DELETE /me/account
POST   /forgot-password  { email }
POST   /resend-otp-code  { email }
POST   /verify-otp-code  { email, code }
POST   /reset-password  { email, code, password, password_confirmation }
```

> Vendor-admin authentication, password reset (OTP), profile, FCM, and account management against the vendor-api JWT guard (VendorAdmin model).
> Login, get-info, and update-info include the actor's own role and its permissions. Role reads return numeric permission types (1 for all and 2 for custom). Role writes accept the labels `all` and `custom`.

### Permissions & Vendor Roles

```
GET    /permissions
GET    /vendor-roles  ?search=&permissionType=&per_page=
GET    /vendor-roles/list-dropdown  ?search=&permissionType=
GET    /vendor-roles/{id}
POST   /vendor-roles  { en.name, ar.name, en.description?, ar.description?, permission_type, permissions[] }
PUT    /vendor-roles/{id}  { en.name, ar.name, en.description?, ar.description?, permission_type, permissions[] }
DELETE /vendor-roles/{id}
```

> Vendor role reads plus GAP-002 writes. Guard vendor-api; permissions vendor-roles.{show,create,update,destroy} (controller constructor — the whole group needs X-Tenant-ID). VendorRole is Astrotomic-translatable (mirrors TenantRole): `{locale}.name` required per locale (en, ar) and unique per vendor+locale; `{locale}.description` nullable (3..5000). permission_type ∈ all|custom (required), permissions[] required when custom and each key must exist in the vendor ACL catalog (unknown key → 422); grant-ceiling (SEC-001) — an actor cannot author a role granting a permission they lack (403); a role with assigned staff cannot be deleted (422); cross-vendor role ids → 404, never 403. List filters: search (translated name/description), permissionType.
### Vendor Staff

```
GET    /vendor-staff  ?search=&isActive=
GET    /vendor-staff/{id}
POST   /vendor-staff  { role_id, name, username, email, phone, password, password_confirmation, is_active, blocked }
PUT    /vendor-staff/{id}  { role_id, name, email, phone, is_active, blocked }
DELETE /vendor-staff/{id}
PUT    /vendor-staff/{id}/toggle-is-active
POST   /vendor-staff/export
POST   /vendor-staff/import  { file (file) }  (multipart)
POST   /vendor-staff/import/validate  { file (file) }  (multipart)
```

> Portal-scoped via vendorPermission: middleware; force-scoped to the authenticated vendor organization.

### Vendor Org Profile

```
GET    /vendors/me
PUT    /vendors/me  { {locale}.name, {locale}.description, phone, website }
```

> Self-service org profile. vendor_id resolved from auth context.

### Vendor Addresses

```
GET    /vendor-addresses  ?search=&type=&countryId=
POST   /vendor-addresses  { type, country_id, state_id, city_id, line1, line2, postal_code, phone }
PUT    /vendor-addresses/{id}  { type, line1, postal_code }
DELETE /vendor-addresses/{id}
GET    /vendor-addresses/{id}
```

> Self-service addresses. vendor_id from auth (never body, immutable). vendor_admin_addresses are a separate 1:1 concern (vendor-admin personal addresses).

### Vendor Documents

```
GET    /vendor-documents  ?search=&type=&status=
POST   /vendor-documents  { type, path (file) }  (multipart)
GET    /vendor-documents/{id}
```

> Index/show/store only. vendor_id forced from auth; status defaults to `pending` and is READ-ONLY here (admin verifies). type ∈ VendorDocumentType (trade_license|tax_certificate|bank_statement|identity_document|other). path is a file (pdf/jpg/jpeg/png/webp, max 15MB).

### Vendor Payout Accounts

```
GET    /vendor-payout-accounts  ?search=&tenantId=&provider=&isVerified=
POST   /vendor-payout-accounts  { tenant_id, provider, external_account_reference }
GET    /vendor-payout-accounts/{id}
PUT    /vendor-payout-accounts/{id}  { provider, external_account_reference }
DELETE /vendor-payout-accounts/{id}
```

> CRUD scoped to the auth vendor_id. is_verified stripped (admin-only); tenant_id immutable on update. UNIQUE(vendor_id, tenant_id) → 422 duplicate-account (incl. race). external_account_reference masked in lists, full on single show.

### Core (Colors, Tags, Config, Uploads)

```
GET    /colors  ?title=&code=
GET    /colors/{id}
GET    /tags
GET    /configs
POST   /presigned-upload  { upload_group_uuid, model, file_name, file_type }
```

> Vendor surface added in 062-core-vendor-surface. Unlike most vendor folders, Core is
> platform-wide reference data — Colors/Tags/CoreConfig are NOT tenant- or vendor-scoped,
> so the vendor sees the same set every surface sees and no tenant filtering applies.
> Every route is auth:vendor-api + vendorPermission:<key>.
> 
> Colors: read-only, translatable (title per locale) + code swatch. vendor.colors.show.
> Tags: read-only list. vendor.tags.show.
> Configs: vendor.configs.show — returns ONLY the general section
> (getWebClientConfigs). credentials / mobile / terms sections never leak here.
> 
> Presigned Upload: vendor.uploads.generate. Same payload + response shape as the
> admin/tenant/user surfaces (single via file_name/file_type, batch via files[], one shared
> expiry per batch). model must be in ModelRegistry::getSupportedModels(). NOTE: the S3 key
> currently reuses the generic shape — vendor-scoped key namespacing (vendors/{vendorId}/...)
> is a deferred follow-up per the 062 spec Clarifications.

### Geo / Areas (read-only)

```
GET    /area/countries  ?currencyId=&per_page=
GET    /area/countries/{id}
GET    /area/states  ?country_id=&per_page=
GET    /area/states/country/{country_id}
GET    /area/states/{id}
GET    /area/cities  ?country_id=&state_id=&per_page=
GET    /area/cities/country/{country_id}
GET    /area/cities/state/{state_id}
GET    /area/cities/{id}
```

> Platform-wide geography reference data (countries/states/cities) — global, NOT tenant- or vendor-scoped, so there is no cross-vendor 404 rule here. Read-only: the vendor surface exposes no writes. All list endpoints are pinned to active records only and return the shared {data, pagination} envelope; show returns 404 for an inactive or missing record. Countries eager-load currency and nest it on the resource (no currency_id on this surface). Optional filters: ?currencyId on countries, ?country_id on states and cities, ?state_id on cities, ?per_page on every list. Names are translated via Astrotomic (Accept-Language / locale middleware). config/vendor_acl.php registers vendor.{countries,states,cities}.show for future use, but no permission middleware is wired to these routes today — auth:vendor-api is the only gate.

### Currencies (read-only)

```
GET    /currencies  ?search=&code=
GET    /currencies/{id}
```

> Platform-level ISO 4217 reference data (global, not vendor-scoped). Read-only pricing/FX context; vendors never mutate currency rows. Non-admin surfaces force isActive=1.

### FAQs (read-only)

```
GET    /faqs
GET    /faq-categories
GET    /faqs/{id}
GET    /faq-categories/{id}
```

> Read-only access scoped to the vendor admin's tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403.

### Taxes (read-only)

```
GET    /taxes
GET    /taxes/{id}
```

> Read-only access scoped to the vendor admin's tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Used for displaying tax rates on vendor product/checkout screens.

### Brands (read-only)

```
GET    /brands
GET    /brands/{id}
```

> Read-only access scoped to the vendor admin's tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Results ordered by sort_order ascending. Exposes id, name, slug, description, image_url, website_url, sort_order.

### Categories (read-only)

```
GET    /category/categories  ?search=&parentId=
GET    /category/categories/tree
GET    /category/categories/{id}
```

> Read-only access scoped to the vendor admin's tenant_id (resolved from auth, never the body) and active records only. Cross-tenant or inactive access returns 404, never 403. Self-referencing via parent_id. tree returns the nested subtree (any depth) for the vendor's tenant active categories.

### Products (vendor-owned)

```
GET    /product/products  ?search=&status=&type=&brandId=&categoryId=
GET    /product/products/{id}
POST   /product/products  { {locale}.name, type, sku, slug, brand_id, categories[], weight, weight_unit, sort_order, is_featured }
PUT    /product/products/{id}  { {locale}.name, type, sku, slug, brand_id, categories[], sort_order, is_featured }
GET    /product/products/{id}/review
GET    /product/products/{id}/review/events  ?before_id=
POST   /product/products/{id}/submit-for-review  { idempotency_key, expected_revision, content_fingerprint, message }
DELETE /product/products/{id}
```

> Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). vendor_id + tenant_id are stamped from auth — do NOT send them. StoreProductRequest: {locale}.name required per supported locale (en, ar); {locale}.slug/description/short_description/meta_* optional. type ∈ ProductType (1=simple, 2=variable). status is PROHIBITED on create — vendors create drafts only and submit via submit-for-review. brand_id/categories must belong to the same tenant. Permissions: vendor.products.{show,create,update,destroy}.

### Product Prices (vendor-owned)

```
GET    /product-prices  ?variantId=&type=&minQty=&active=&priceRange=&dateRange=
GET    /product-prices/{id}
POST   /product-prices  { variant_id, type, price, min_quantity, start_at, end_at }
PUT    /product-prices/{id}  { variant_id, type, price, min_quantity, start_at, end_at }
DELETE /product-prices/{id}
```

> Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). vendor_id + tenant_id stamped from auth — never the body. StoreProductPriceRequest: variant_id (exists), type ∈ ProductPriceType (1=regular, 2=wholesale, 3=member), price decimal(0,2) >= 0, min_quantity integer >= 1, start_at/end_at nullable dates (end >= start). Permissions: pricing.product-prices.{show,create,update,destroy}.

### Flash Sales (vendor workspace)

```
GET    /flash-sales
GET    /flash-sales/{id}/proposals
POST   /flash-sales/{id}/proposals  { variant_id, sale_price, stock_limit, per_buyer_limit?, max_markdown_per_unit, allow_stacking, replaces_proposal_id? }
DELETE /flash-sales/{id}/proposals/{proposalId}
GET    /flash-sales/{id}/report
```

Set `X-Tenant-ID` to an approved workspace. Proposals and reports are restricted to the authenticated vendor. The submit and withdraw actions require `flash-sales.propose`. Reads use `flash-sales.show`. A tenant approver accepts an exact revision. An approved withdrawal stops new claims and preserves previously placed orders.

### Inventory Balances (vendor)

```
GET    /inventory/balances  ?variantId=&locationId=&lowStock=
```

> Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). Returns balances for the vendor's own variants only. lowStock filters to balances at/below their threshold. Permission: inventory.balances.show. Locations and movements have NO vendor surface — tenant-managed.

### Inventory Variants (vendor)

```
GET    /inventory/variants  ?search=&page=&per_page=
```

> Read-only catalog lookup for stock adjustments, including variants with no balance.
> Guard `vendor-api`; permission `inventory.adjustments.create`; route name
> `vendor-api.inventory.variants.index`. Vendor identity comes from authentication
> and tenant identity from the approved `X-Tenant-ID` workspace. Search matches SKU,
> translated product/variant names, and translated option labels. Items contain
> `{variant_id, product_id, product_name, variant_name, sku}`; unnamed variants use
> option labels joined by ` / `, falling back to SKU. `page` starts at 1;
> `per_page` defaults to 15 (1–100). Standard Inventory envelope:
> `{data: {data: [...], pagination: {total, count, per_page, current_page, total_pages}}, success, statusCode, message}`.

### Inventory Adjustments (vendor)

```
POST   /inventory/adjustments  { reason, notes, items[{ variant_id, quantity_change }] }
```

> Dual-scoped to the authenticated vendor AND its current tenant workspace (404, never 403 cross-vendor/cross-tenant). StoreInventoryAdjustmentRequest: reason (required, max 255), notes nullable, items[] required (min 1) — each item has variant_id (exists) and quantity_change (integer, NOT 0; positive = stock in, negative = stock out). Vendor adjustments apply immediately to the vendor's own variants. Permission: inventory.adjustments.create. No list/show endpoint on the vendor surface — audit trail is tenant-only.

### Orders

```
GET    /orders  ?search=&status=&paymentStatus=&shippingStatus=&userId=&currencyId=&amountRange=&dateRange=
GET    /orders/{id}
PUT    /orders/{id}/status  { status, comment }
```

> Sub-order visibility: orders whose `orders.vendor_id` is the authenticated vendor
> (2026-09-05 — scoping is decided by the order-level column stamped at checkout, no
> longer derived via order_items / products). Responses carry `vendor_id`, include only the
> vendor's own order items (items eager-load constrained to the vendor's lines) and are
> PII-redacted (no customer email/phone). Guard vendor-api; permissions orders.show
> (index/show), orders.update_status (PUT).
> 
> UpdateOrderStatusRequest: status is a STRING enum — pending|confirmed|processing|shipped|
> delivered|cancelled|refund_requested|refunded — plus nullable comment (max 500).
> Transitions are forward-only and a vendor cannot cancel an order past processing;
> ownership of at least one order_item is re-checked first (else 404).
> 
> List filters (OrderFilter): search (order_number/coupon_code/user name-email-phone/tenant),
> status, paymentStatus (pending|awaiting_confirmation|pending_approval|paid|failed|refunded|
> partial_refund), shippingStatus (pending|processing|shipped|delivered|returned), userId,
> currencyId, amountRange[min,max], dateRange[min,max]. per_page is NOT honored here —
> the page size is fixed at 15.
> 
> Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the
> active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must
> be approved (wrong/unapproved workspace → 404, never 403).

### Invoices (vendor lines)

```
GET    /invoices  ?status=&per_page=
GET    /invoices/{invoice}
```

> Read-only listing of invoices containing the vendor's own lines (Modules/Invoice), within
> the active tenant workspace. Guard vendor-api; permission invoices.show (route level).
> Scoping is dual: `invoice_items.vendor_id` (the denormalized snapshot written at issue
> time) + the resolved tenant — a vendor sees their own lines of a shared invoice, never
> sibling vendors' lines.
>
> Buyer data is limited to name and postal address. The response identifies
> the currency and separates the vendor's own line subtotal from the entire
> invoice total. Detail adds the vendor's own child order and per-line
> discount and tax values. An invoice outside the current vendor/workspace
> scope returns 404.
> status INT enum (InvoiceStatus): 1=draft, 2=issued, 3=paid, 4=partially_paid, 5=cancelled,
> 6=credited, 7=partially_credited. per_page honored (default 15).

### Commissions

```
GET    /commissions  ?orderId=&orderItemId=&currencyId=&status=&resolutionSource=&amountRange=&dateRange=&per_page=
GET    /commissions/{commission}
GET    /commission-adjustments  ?search=&orderId=&orderItemId=&refundId=&orderItemCommissionId=&currencyId=&type=&amountRange=&dateRange=&per_page=
```

> READ-ONLY vendor view of per-order-item commission rows (order_item_commissions) and
> their adjustments, within the active tenant workspace. There are NO write routes on this
> surface by construction. Guard vendor-api; permission commission.show (applied in the
> controller constructor, not the route file). Show eager-loads adjustments; a cross-vendor
> commission id → 404, never 403.
> 
> status ∈ CommissionStatus ints: 1=pending, 2=available (settlement window open),
> 3=settled (immutable), 4=reversed. resolutionSource ∈ strings: product_rule |
> category_rule | vendor_rule | tenant_rule | vendor_contract | platform_default |
> config_default. Adjustments type ∈ CommissionAdjustmentType ints: 1=refund, 2=return
> (both system-only), 3=correction, 4=goodwill, 5=manual. amountRange/dateRange take
> [min,max] pairs. NOTE: the commissions list has NO search key — only the adjustments
> list does. per_page honored (default 15).
> 
> Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the
> active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must
> be approved.

### Shipments

```
GET    /shipments  ?search=&status=&orderId=&dateRange=
POST   /shipments  { order_id, shipping_method_id, carrier, tracking_number, tracking_url, status }
GET    /shipments/{shipment}
POST   /shipments/{shipment}/tracking  { carrier, tracking_number, tracking_url }
POST   /shipments/{shipment}/events  { status, description, location, occurred_at }
```

> Vendor admins manage shipments for their own sub-orders (orders containing their
> products in the active tenant). Guard vendor-api; permissions vendor.shipments.show
> (index/show), vendor.shipments.create (store), vendor.shipments.tracking,
> vendor.shipments.events. There is deliberately NO PUT/update route on this surface —
> status advances via events/tracking; full update is tenant-surface only.
> 
> StoreVendorShipmentRequest: order_id (required integer — vendor must own an item in it,
> else 404), shipping_method_id/carrier/tracking_number/tracking_url (sometimes nullable,
> max 255), status sometimes int. ShipmentStatus ints: 1=pending, 2=picked, 3=packed,
> 4=dispatched, 5=in_transit, 6=delivered, 7=returned. addEvent: status required int,
> description/location (max 255)/occurred_at date optional. addTracking: carrier/
> tracking_number/tracking_url all optional (max 255), returns a plain message (200);
> store/addEvent return 201.
> 
> List filters are whitelisted in the controller to search (carrier/tracking_number),
> status (ShipmentStatus int), orderId, dateRange[min,max]. per_page is NOT honored —
> fixed at 15.
> 
> Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the
> active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must
> be approved (wrong scope → 404, never 403).

### Shipment Labels

```
GET    /shipments/{shipmentId}/labels
POST   /shipments/{shipmentId}/labels  { provider_id, tracking_number, label (file) }  (multipart)
```

> Modules/ShippingProvider vendor surface (REQ-048-001): purchase/list shipping labels
> for the vendor's own sub-order shipments. Guard vendor-api; permissions
> vendor.shipping-labels.show / vendor.shipping-labels.create. The list is a plain
> collection — not paginated, no filters.
> 
> Create is multipart formdata (StoreVendorShipmentLabelRequest): provider_id (required
> integer, must exist in shipping_providers), optional tracking_number (max 255), and an
> optional label file (pdf/zpl/png/jpg/jpeg, max 10MB) for the manual path — the
> carrier-driven path (REQ-048-002) ignores the file fields and populates them from
> CarrierInterface::purchaseLabel(). Returns 201 with the label + provider.
> 
> Policy gate: if the Tenant Admin has not enabled vendor_label_purchase_enabled for the
> provider, store returns 403 — a deliberate decision the vendor may know about. Wrong
> scope / unapproved workspace / foreign shipment → 404, never 403.
> 
> Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the
> active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must
> be approved.

### Returns (RMA)

```
GET    /returns  ?search=&status=&orderId=&userId=&refundMethod=&dateRange=&per_page=
GET    /returns/{return}
POST   /returns/{return}/inspect  { items[{ return_item_id, condition, restock, vendor_recommendation, inspection_notes }] }
```

> Vendor view of returns that touch the vendor's own lines, plus an ADVISORY inspection
> verdict per line (REQ-053-003). Guard vendor-api; permissions returns.show /
> returns.inspect. Nothing on this surface can move ReturnRequest.status — only the
> Tenant Admin holds that authority.
> 
> ReturnStatus ints: 1=pending, 2=approved, 3=rejected, 4=received, 5=restocked,
> 6=refunded, 7=exchanged (3/6/7 terminal). refundMethod ints: 1=original_payment,
> 2=store_credit, 3=exchange. InspectReturnRequest: items (required, min 1) with
> return_item_id (required, distinct), condition ∈ ReturnItemCondition (1=new, 2=good,
> 3=damaged, 4=unusable — only 1/2 restockable), restock (nullable boolean),
> vendor_recommendation (1=approve, 2=reject), inspection_notes (max 2000). Lines the
> vendor does not own are silently skipped; a foreign return id → 404, never 403.
> 
> List filters (ReturnRequestFilter): search (return_number/reason/notes), status,
> orderId, userId, refundMethod, dateRange[min,max]; per_page honored (default 15).
> 
> Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the
> active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must
> be approved.

### Refunds

```
GET    /refunds  ?status=&orderId=&paymentId=&per_page=
GET    /refunds/{refund}
```

> READ-ONLY refunds that touch order items owned by the vendor, PII-redacted. Refunds
> are payment/tenant driven — the vendor surface exposes no writes. Guard vendor-api;
> permission refunds.show. A refund header on a multi-vendor order is visible, but only
> the vendor's own refund lines are included; a foreign refund id → 404, never 403.
> Both list and detail add `order_number` and `payment_reference` alongside the
> existing IDs. The payment reference is `payments.provider_transaction_id`, or
> `null` for a missing payment/reference. Both relations are eager-loaded per page.
> 
> RefundStatus ints: 1=pending, 2=manual_pending, 3=succeeded, 4=failed.
> 
> List filters (RefundFilter): status, orderId, paymentId — there is NO search key on
> this filter. per_page honored (default 15).
> 
> Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the
> active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must
> be approved.

### Reviews & Questions

```
GET    /reviews  ?search=&status=&productId=&rating=&isVerifiedPurchase=&dateRange=&per_page=
GET    /reviews/{review}
POST   /reviews/{review}/respond  { body }
GET    /questions
GET    /questions/{question}
POST   /questions/{question}/answer  { answer }
```

> Reviews on the vendor's own products in the active workspace, exactly ONE public
> reply per review (REQ-071-004), and answering customer questions on own products.
> Guard vendor-api. Reads require `reviews.show`. Replies and answers require
> `reviews.respond`.
> 
> VendorRespondRequest: body (required string, max 3000). VendorAnswerQuestionRequest:
> answer (required string, max 3000). Both resolve the target through a vendor-scoped
> read first (foreign id → 404, never 403) and return 201 with {id}; a second reply to
> the same review is rejected by the service (ReviewValidationException).
> 
> ReviewStatus ints: 1=pending, 2=approved, 3=rejected, 4=hidden. ProductQuestionStatus
> ints: 1=pending, 2=published, 3=hidden. List filters (ReviewFilter): search
> (title/body/reviewer), status, productId, userId, rating (1-5), isVerifiedPurchase
> (bool), dateRange[min,max]; per_page honored (default 15).
> 
> Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the
> active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must
> be approved.

### Settlements

```
GET    /settlements  ?search=&status=&currencyId=&settlementNumber=&periodFrom=&periodTo=&per_page=
GET    /settlements/{settlement}
GET    /settlements/{settlement}/lines  ?lineType=&search=&per_page=&page=
POST   /settlements/export  { currency_id, from, to }
GET    /settlements/exports/{id}
GET    /settlements/exports/{id}/download
```

> READ-ONLY settlement statements for the resolved workspace (US5 / REQ-058-017). No
> record-mutating routes exist on this surface — export is the only POST. Guard
> vendor-api with `settlements.show` for all actions. List and detail include settlement
> information and the line endpoint paginates the immutable entries. Cross-scope ids →
> 404, never 403.
> 
> SettlementStatus ints: 1=generating, 2=closed, 3=approved, 4=payout_pending, 5=paid,
> 6=disputed, 7=failed. Lines are immutable from 2=closed onward (except disputed).
> 
> Export requires `currency_id`, `from` and `to`. It returns 202 with `data.job_id`.
> Poll until `ready` and use the authenticated `/download` endpoint in the same workspace.
> 
> List filters (SettlementFilter): search (tenant name/code), status, currencyId,
> settlementNumber, periodFrom / periodTo (period_start >= / period_end <=), dateRange;
> per_page honored (default 15).
> 
> Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the
> active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must
> be approved.

### Payouts

```
GET    /payouts  ?search=&status=&settlementId=&currencyId=&payoutNumber=&transferReference=&amountRange=&dateRange=&per_page=
GET    /payouts/{payout}
```

> READ-ONLY payout reads (US5 / REQ-058-017). Payouts are finance-driven: there is NO
> vendor payout-request route — vendors never create or mutate payouts. Guard
> vendor-api; permission payouts.show. Cross-scope ids → 404, never 403.
> 
> PayoutStatus ints: 1=pending, 2=processing, 3=held, 4=paid (terminal), 5=failed,
> 6=cancelled (terminal). Lifecycle: pending→processing|held|cancelled,
> processing→paid|failed, held→pending|cancelled, failed→pending (retry).
> 
> List filters (PayoutFilter): search (provider/provider_reference), status,
> settlementId, currencyId, payoutNumber, transferReference, amountRange[min,max],
> dateRange; per_page honored (default 15).
> 
> Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the
> active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must
> be approved.

### Reports

```
GET    /reports/{type}  ?period=&from=&to=
POST   /reports/{type}/export  ?period=&from=&to=
GET    /reports/exports/{jobId}
GET    /reports/exports/{jobId}/download
```

> Commerce analytics for the vendor's slice of the workspace. type ∈ revenue | orders |
> inventory | coupons | payments | shipping | products | users | refunds | profit
> (vendor-dimension generators exist for revenue/orders/inventory/products/refunds/profit;
> the rest are tenant-wide numbers). Guard vendor-api; permissions reports.show /
> reports.export — exportStatus is auth-only; download needs reports.export. Vendor scope is
> re-asserted against an approved tenant_vendors row → 404 otherwise.
> 
> Vendor attribution is the frozen order_items.vendor_id snapshot (EXISTS per order, never
> products.vendor_id and never payments.order_id — a checkout payment is invoice-level).
> revenue (vendor scope, order level): {paid_total, refunded_total, net_revenue,
> order_count}. refunds (added 2026-09-04): same shape as the tenant report — {refund_count,
> by_status, by_destination, refunded_total, pending_total, credit_note_count,
> credit_note_total} — restricted to refunds (and credit notes) whose order carries this
> vendor's items. Profit v3 returns the same per-currency financial activity shape scoped to the vendor and approved workspace. See [Profit fields](modules/reports.md#profit).
> 
> Shared query params (validated with abort, not a FormRequest): period ∈
> daily|weekly|monthly (default daily; anything else → 422), from / to as YYYY-MM-DD
> (from defaults to today, to defaults to from; from must be <= to).
> 
> Reads use stored snapshots namespaced vendor_{vendorId}_{type}. Profit queues a build and returns
> `refresh_queued` until generated. Another type with no snapshot returns {available:false, reason:"not_yet_available"} — not
> an error. Export queues ExportTenantReportJob on the exports queue and returns {job_id}
> (UUID); the status endpoint 404s for an unknown job or one owned by another actor. GET
> /reports/exports/{jobId}/download streams the private JSON attachment to the owning
> vendor admin only; the current workspace approval, identity and exact 24h expiry are
> re-checked server-side, so a suspended tenant-vendor link closes status and download
> (404). No unsigned download_url is returned.
> 
> Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the
> active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must
> be approved.

### Dashboard Widgets

```
GET    /dashboard/widgets/{key}  ?period=
```

> Single-widget vendor dashboard reads. key ∈ overview | sales | open_orders |
> low_stock | product_review (the vendor-api widget set); any other key → 404. Guard
> vendor-api; permission dashboard.show. WidgetRequest: optional period ∈ today|7d|30d
> (default today). Results are cached per (guard, actor, tenant, vendor, key, period).
> 
> Vendor-scoped endpoint. Request is scoped to the authenticated vendor admin and the
> active tenant workspace selected by `X-Tenant-ID`. The tenant-vendor relationship must
> be approved.

### Vendor Staff Invites

```
GET    /vendor-staff/invites  ?search=&roleId=&per_page=
POST   /vendor-staff/invites  { email, role_id }
POST   /vendor-staff/invites/accept  { token, name, password, password_confirmation }
POST   /vendor-staff/invites/{id}/resend
DELETE /vendor-staff/invites/{id}
```

> GAP-001 vendor-team invitation flow, separate from direct staff CRUD. Guard
> vendor-api; permissions vendor-staff.show (list), vendor-staff.create (invite/resend),
> vendor-staff.destroy (revoke). Invites carry no status enum — lifecycle is timestamps:
> expires_at / accepted_at / revoked_at.
> 
> InviteStaff (StoreVendorAdminInviteRequest): email (required, max 255), role_id
> (optional — must belong to the acting vendor). Already-staff email → 422. Accept is
> the ONLY unauthenticated action: send it WITHOUT the bearer token (the tenant-header
> middleware defers for unauthenticated callers). AcceptVendorAdminInviteRequest: token
> (from the email), name (min 3, max 255), password (min 8, max 256, upper+lower+digit+
> symbol, confirmed). The recipient chooses their own password — never set by the
> inviter. Resend/revoke on another vendor's invite → 404, never 403.
> 
> List filters (VendorAdminInviteFilter via controller whitelist): search (email),
> roleId; per_page honored (default 15).
> 
> All authenticated actions are vendor-scoped to the acting admin's organization; the
> workspace header rules above apply to them.

### Notifications

```
GET    /notifications  ?read=&channel=&status=&search=&per_page=
GET    /notifications/{id}
POST   /notifications/{id}/mark-as-read
POST   /notifications/mark-all-as-read
GET    /notifications/topics  ?type=&search=
GET    /notifications/subscriptions
POST   /notifications/topics/subscribe  { topic_key, channels[] }
POST   /notifications/topics/unsubscribe  { topic_key }
```

> The vendor admin's OWN notification inbox — every read is recipient-scoped by (user_id, user_type) from the auth context, so auth:vendor-api is the complete authorization story and there is NO vendor_acl permission key for this surface (same as the tenant-api and user-api inboxes). A VendorAdmin record is itself vendor-bound, so cross-vendor leakage is structurally impossible; another recipient's notification id returns 404, never 403. Listing covers both direct notifications and broadcast pivot rows on the `database` channel. Filters: read (bool), channel, status (pending|sent|failed), search, per_page (1..100). Platform Admins address vendor admins with user_type=4 (NotificationUserType::VENDOR_ADMIN) on POST {{adminUrl}}/v1/notifications/send-notification. FCM to vendor admins uses the single VendorAdmin.fcm_token column (there is no vendor_admin_fcm_tokens table). Topics are the active, subscribable catalog; subscribe/unsubscribe are idempotent.

### Settings (tenant context)

```
GET    /settings/tenant-context
```

> READ-ONLY commercial terms for the vendor's ACTIVE tenant workspace (Modules/Settings,
> REQ-032-004). Requires the X-Tenant-ID header — the whole vendor-api group runs
> ResolveVendorTenantMiddleware, so a missing/non-numeric header, a non-approved relationship
> (pending/suspended/rejected) and no relationship at all are ALL 404 with an identical body
> (anti-enumeration). Never 403.
> 
> Returns: commission_percentage / status / status_label / approved_at from tenant_vendors;
> payout_accounts[] (provider, external_account_reference, is_verified) from the vendor's own
> vendor_payout_accounts rows FOR THAT WORKSPACE — an account belonging to another tenant is
> invisible here; and tenant_terms (currency_id, timezone, tax_rate,
> vendor_marketplace_enabled, vendor_product_auto_publish, return_window_days) from the
> tenant's settings row.
> 
> NOT returned: the tenant_vendors `notes` column — that is internal admin commentary, not a
> term disclosed to the vendor.
> 
> Note on the docs: there is no payout_schedule and no auto_publish_products column on
> tenant_vendors, despite what documentation/modules/settings.md used to claim. The payout
> dimension comes from vendor_payout_accounts and auto-publish is the tenant-level default.
> 
> The same vendor reads DIFFERENT terms per workspace — switch X-Tenant-ID to switch workspace.
> 
> There is no write endpoint and no settings.manage vendor permission key: vendors read their
> terms, only tenant/platform admins set them.
> 
> Permission: vendorPermission:settings.show.

## Postman Collections

Importable, environment-aware collections live in [`postman/`](postman/). Each is
generated by a build script — re-run after route changes with
`node documentation/postman/_build_<surface>.cjs`.

| Collection | Guard | Generator | Requests |
|---|---|---|---|
| [`Admin APIs.postman_collection.json`](postman/Admin%20APIs.postman_collection.json) | admin-api | `_build_admin.cjs` | 377 |
| [`Tenant APIs.postman_collection.json`](postman/Tenant%20APIs.postman_collection.json) | tenant-api | `_build_tenant.cjs` | 460 |
| [`User APIs.postman_collection.json`](postman/User%20APIs.postman_collection.json) | user-api | `_build_user.cjs` | 161 |
| [`Vendor APIs.postman_collection.json`](postman/Vendor%20APIs.postman_collection.json) | vendor-api | `_build_vendor.cjs` | 129 |

Counts as of 2026-08-15. The collections cover **every** implemented surface
route (the request count exceeds the route count because a few endpoints have
documented request variants sharing one URL — presigned upload single/batch,
settings import inline/clone, feature-flag platform/tenant scope).

Two checkers keep them honest — run both after regenerating:

```
php artisan route:list --json > documentation/postman/_routes_check.json
node documentation/postman/_verify_routes.cjs    # forward: every collection URL is a real route
node documentation/postman/_reverse_check.cjs    # reverse: every surface route is in a collection
node documentation/postman/_verify_apiref.cjs    # api-reference.md: every endpoint line is a real route
```

`Modules/Notification/tests/Feature/PostmanCollectionMatchesRoutesTest.php` runs the
equivalent check for the Notification surfaces inside the normal test suite.

The per-surface listings in this document are generated from the same
collections (`node documentation/postman/_gen_apiref.cjs` writes the endpoint
blocks; hand-maintained prose sections stay manual).

Environments (`postman/environments/`) define `{{baseUrl}}`, `{{adminUrl}}`,
`{{tenantUrl}}`, `{{userUrl}}`, `{{vendorUrl}}` (pointing at the host root and
`/api/admin`, `/api/tenant`, `/api/user`, `/api/vendor` respectively), token and
credential variables, plus the resource-id variables the collections reference
(`{{tenantId}}`, `{{vendorId}}`, `{{walletAccountId}}`, `{{giftCardCode}}`,
loyalty ids, webhook delivery id, policy checksums, ...) for Local, Dev,
Staging, and Production.

---

## Planned API surface (not yet implemented)

> **⚠️ Historical note.** Until 2026-08-15 this section listed most commerce modules as
> "planned" — a route-file census proved they were live, and they are now fully documented in the
> per-surface sections above (Cms, Coupon, Loyalty, Wallet, GiftCard, SettlementPayout,
> Commission, PriceList, Promotion, Pricing, Seo, Storefront, Review, OrderReturn, Refund,
> Payment, Reports, Dashboard, AuditLog, Webhook, RecommendationEngine, Order, Shipping,
> ShippingProvider, Cart, Inventory). Route files remain the authoritative source.

Still genuinely planned:

- **Subscription** — planned; no module folder.

Known thin spots on otherwise implemented modules:

- **Vendor Payment surface** — Payment ships no `vendor-api` routes (vendors see
  money through Refunds/Settlements/Payouts instead).
- **Invoice write surface** — invoices are issued automatically at checkout; the
  `invoices.issue` tenant permission key has no HTTP endpoint yet, and invoice
  PDFs have no automatic render trigger (credit-note PDFs render on issue).
- **Payment intents** — `PaymentIntentStatus` exists in the enum set but intents have
  no dedicated HTTP surface; only the `paymentIntentId` list filter references them.
- **Payout request** — vendors never create or mutate payouts; the vendor surface is
  read-only by construction.

---

## Money endpoints history (specs 051/052/053 — implemented)

The Payment, Refund, and OrderReturn surfaces designed in specs `051`, `052`, and `053` are
**implemented and documented above** (Admin "Payments / Refunds / Returns" oversight sections,
Tenant "Payments / Refunds / Returns (RMA)" sections, User "Payments / Refunds / Returns (RMA)"
sections, Vendor refund reads). Full domain semantics live in
[modules/payment.md](modules/payment.md), [modules/refund.md](modules/refund.md), and
[modules/return.md](modules/return.md).

Two standing notes from those specs:

- **Refund audit** — a 2026-08-14 audit (`documentation/gaps-enhancements-bugs/Refund/`) fixed
  several contained correctness/data bugs; larger financial/architectural findings remain open
  and require the spec-kit pipeline before implementation. There is deliberately **no dedicated
  refund webhook route** — Payment owns signature verification and hands off `refund.*` events to
  `RefundServiceInterface::markSucceeded()`/`markFailed()`.
- **Inbound payment webhooks** — `POST /api/webhooks/payments/{provider}` (documented in the
  Admin section listing) is unauthenticated by design: the driver-verified HMAC signature is the
  trust boundary. Only online gateways (e.g. Paymob) receive webhooks; manual gateways (COD, bank
  transfer) are confirmed via the authenticated tenant `payments/approve|reject` endpoints.

### Storefront discovery, guest tracking and repeat purchases

All paths below use `/api/user/v1` and the resolved store. English and Arabic use the `Accept-Language` header.

| Method and path | Access | Inputs and response |
|---|---|---|
| GET `storefront/facets` | Public | Filters include `search`, `categoryId`, `brandId`, `vendorId`, `inStock` and `minRating`. Returns option IDs, product counts, rating counts, currency and price limits. |
| GET `storefront/products` | Public | Also accepts `attributeValueId`, `minRating`, `minPrice`, `maxPrice` and `currency_id`. |
| GET / PUT / DELETE `storefront/stock-watches/{variant}` | Customer | Read, subscribe or cancel. Returns `data.watching`. PUT requires a published purchasable variant with a known zero balance, otherwise 404 or 409. |
| PUT `cart/from-orders/{orderId}` | Customer | Adds the customer's previously ordered quantities at current prices in one transaction. A retry preserves existing quantities. Returns the cart, 404 for an inaccessible order, or 422 for an unavailable line. |
| POST `guest/tracking/request` | Public | Body contains `order_number` and `phone`. A valid request receives 202. Matching details trigger an SMS to the original delivery phone. |
| POST `guest/tracking` | Public | Add the six-digit `code` to the same inputs. Returns only `order_number`, localized `status`, and `shipments[].{status,updated_at}`. Failed proof returns 404. |

## Public platform API

Platform requests use `/api/platform/v1`. The plans, merchant application and customer account screens operate without a tenant header.

| Method | Resource | Request and response |
| --- | --- | --- |
| GET | `plans` | Eligible published offer versions, including exact amount, cadence, limits, `package_key` and localized `feature_details`. Send `Accept-Language: en` or `ar`. |
| POST | `merchant-applications` | Submit business and owner names, phone, requested commerce mode and a UUID idempotency key. Email and plan ID are optional. An identical retry returns the original reference. An unavailable offer on a new request returns 422 with `errors.code = offer_unavailable`. |
| POST | `merchant-applications/status` | Supply the receipt reference and the application phone. Success returns only the status. An unknown pair returns 404. |
| POST | `customer/login` | Supply `identity` and `password`. Success returns a bearer token, expiry in minutes and display name. |
| GET | `customer/session` | Supply the bearer token to retrieve the signed-in customer's name. |
| DELETE | `customer/session` | Supply the bearer token to sign out. |

The Platform APIs Postman collection includes these requests. Set the customer password and session token locally.
