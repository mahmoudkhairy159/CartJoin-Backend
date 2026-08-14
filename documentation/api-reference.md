# API Reference

> **Tenancy failure contract:** tenant resolution occurs after authentication
> and before route binding. Missing, malformed, unknown, suspended,
> non-member, unapproved-vendor, and claim-mismatch contexts all return the same
> 404 response envelope. Vendor module route groups are workspace-scoped except
> the explicitly global Area, Currency, and Auth surfaces.

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

This document describes the **implemented** API surface. Run
`php artisan route:list` after local database setup for a complete runtime
route inventory. The Postman collections in [`postman/`](postman/) are the
authoritative, importable copy of every implemented endpoint — this file is the
human-readable companion.

> **Implementation status (recensused 2026-08-15).** Identity (admin/tenant/user/vendor auth +
> RBAC), geo, core, notification, user-management, and vendor-portal modules are implemented,
> along with the full catalog (Brand, Category, Product, Tax, Search) and the commerce spine
> (Cart, Inventory, Shipping, ShippingProvider, Order, Payment, Refund).
>
> **The previous version of this note was stale.** It claimed the remaining e-commerce modules had
> empty route files and stub `apiResource` registrations. A census of every
> `Modules/*/routes/*-api.php` file found that only **three** `user-api.php` stubs remain
> (`Payment`, `Seo`, `Settings`), and that most modules previously described as scaffolded ship
> live routes — Cms, Coupon, Loyalty, Wallet, GiftCard, SettlementPayout, Commission, PriceList,
> Seo, Storefront, Review, OrderReturn, Reports, Dashboard, AuditLog, Webhook, and
> RecommendationEngine among them. See the corrected "Planned API surface" section at the bottom
> for the per-module route counts.
>
> Treat `Modules/<Name>/routes/*.php` and `php artisan route:list` as authoritative; this document
> and the Module Status Matrix both lag them.

## How to read endpoints

- Paths are shown **after** the guard prefix. The full URL is `<base>/<path>`.
- Each guard has its own base prefix:
  - admin-api  → `/api/admin/v1/...`
  - tenant-api → `/api/tenant/v1/...`
  - user-api   → `/api/user/v1/...`
  - vendor-api → `/api/vendor/v1/...`
- `{id}`, `{tenantId}`, `{provider}` are URL path parameters.
- Common field conventions: login accepts **`identity`** (email or
  username/phone); password-reset/verify use **`code`** (not `otp`);
  change-password uses **`old_password`**; FCM uses **`token`** + **`device_id`**.
- Translatable models (Tenant, Branch, Role, Country, State, City, Tag) accept
  **`{locale}.name`** and **`{locale}.description`** per supported locale
  (`en`, `ar`).

## API Surfaces

| Surface | Route File | Auth | Base Prefix | # Implemented Endpoints |
|---|---|---|---|---|
| Platform Admin API | `admin-api.php` | `auth:admin-api` (JWT) | `/api/admin/v1/` | ≈258 |
| Tenant Admin API | `tenant-api.php` | `auth:tenant-api` (JWT) | `/api/tenant/v1/` | ≈133 |
| User API | `user-api.php` | `auth:user-api` (JWT) | `/api/user/v1/` | ≈73 (+180 scaffold stubs — see note) |
| Vendor Admin API | `vendor-api.php` | `auth:vendor-api` (JWT) | `/api/vendor/v1/` | ≈62 |

> Counts verified 2026-07-03 by static analysis of module route files
> (`Route::{verb}` calls + `apiResource` × 5). **Scaffold-stub caveat:** each of
> the 36 scaffolded commerce modules registers a default
> `Route::apiResource(...)` in its `user-api.php` pointing at a stub controller —
> those ~180 routes respond but implement nothing. They are excluded from the
> implemented counts and belong to the "Planned API surface" section. Run
> `php artisan route:list` for the exact runtime inventory.

All four guards are JWT guards defined in `config/auth.php`. There is **no
separate public surface**: unauthenticated storefront routes (configs, geo
lookups, tenant-branches, contact-message submission) live in `user-api.php`
without the `auth:user-api` middleware.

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

There are **two different export contracts** in the codebase. Check the module's route file before
integrating — the shape is not uniform.

### A. Asynchronous job (`POST`)

Used by **Admins, Users, Tenants, Tenant Branches, Tenant Admins, Vendors** — the resources with a
queued Excel export (PERF-001).

```
POST   /{resource}/export                     → 202 Accepted  { job_id, ... }
GET    /{resource}/export/{job}/status
GET    /{resource}/export/{job}/download      → streams the workbook
POST   /{resource}/import                     (multipart)
POST   /{resource}/import/validate            → 202 Accepted  { job_id, ... }   (queued dry run)
GET    /{resource}/import/validate/{job}/status
```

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
- **Completed jobs expire.** Requesting the status of an expired job returns an error envelope, not
  a download — clients must offer a re-run rather than a dead download link.
- Jobs are owner-scoped: another requester's job id resolves to a 404-style not-found envelope.

### B. Synchronous download (`GET`)

Used by **Area (countries/states/cities), AuditLog, Brand, Category, ContactMessage, Coupon, Faqs,
SupportTicket, Tax, Settings**.

```
GET    /{resource}/export                     → streams the file directly
```

No job, no polling. Several are rate-limited — `contact-messages` is `throttle:5,1` and `coupons`
is `throttle:10,1`, so clients should surface **429** as a cooldown rather than a failure.

### C. Reports

A third variant with its own path shape:

```
POST   /reports/{type}/export                 → job
GET    /reports/exports/{jobId}
```

---

## Admin API  `/api/admin/v1/`

> Source modules: `Auth`, `Admin`, `Core`, `Notification`, `Tenant` (+branches),
> `TenantAdmin`, `User`, `Area`. Auth via `{{adminToken}}`.

### Auth
```
POST   /auth/login                         { identity, password }
POST   /auth/logout
POST   /auth/refresh-token
GET    /auth/get-info
POST   /auth/update-info                   { name, username, email, phone, image?, birth_date? }
POST   /me/change-password                 { old_password, password, password_confirmation }
POST   /me/update-fcm-token                { token, device_id? }
GET    /me/get-fcm-token
DELETE /me/account                         (deactivate self)
POST   /forgot-password                    { email }
POST   /resend-otp-code                    { email }
POST   /verify-otp-code                    { email, code }
POST   /reset-password                     { email, code, password, password_confirmation }
```

### Permissions & Roles
```
GET    /permissions
GET    /roles                              ?search=
GET    /roles/list-dropdown
GET    /roles/list                         (no pagination)
GET    /roles/{id}
POST   /roles                              { {locale}.name, {locale}.description?, permission_type=all|custom|1|2, permissions?[] }
PUT    /roles/{id}                         { {locale}.name, permission_type, permissions?[] }
DELETE /roles/{id}
```
> **`permission_type` is asymmetric (documented 2026-08-15).** On **write** the
> `RolePermissionTypeCast` accepts either the string (`all` / `custom`) or the int. On **read** the
> cast always returns the `RolePermissionType` enum, which serializes to its **int** backing value:
> **`1 = ALL`, `2 = CUSTOM`**. So `POST` may send `"all"`, but the role in the response — including
> the `role` embedded in every login/`get-info` payload — carries `"permission_type": 1`. Clients
> must compare against the int, not the string.
>
> `permissions` is an `array` cast: a flat list of permission-key strings, or `null`. When
> `permission_type` is `ALL`, `Admin::hasPermission()` returns true for every key regardless of the
> array's contents.

### Admins (platform staff)
```
GET    /admins                             ?search=&isActive=&roleId=&blocked=
GET    /admins/list-dropdown
GET    /admins/{id}
POST   /admins                             { name, username?, email, phone, birth_date?, is_active, blocked, role_id, password, password_confirmation, image? }
PUT    /admins/{id}                        { name, email, phone, is_active, blocked, role_id, password?, image? }
DELETE /admins/{id}
POST   /admins/{id}/deactivate
POST   /admins/export
POST   /admins/import                      (multipart file)
POST   /admins/import/validate             (multipart file)
```

### Users (end-customers, platform-wide)
```
GET    /users                              ?search=&isActive=
GET    /users/list-dropdown
GET    /users/tenant/{tenantId}
GET    /users/{id}
POST   /users                              { name, username?, email?, phone, password, password_confirmation, is_active, blocked, image?, tenant_id }
PUT    /users/{id}                         { name, email?, phone, password?, is_active, blocked, image? }
DELETE /users/{id}
POST   /users/{id}/toggle-is-active
POST   /users/{id}/restore-account
POST   /users/export
POST   /users/import                       (multipart file)
POST   /users/import/validate              (multipart file)
```

### Tenants
```
GET    /tenants                            ?search=&isActive=
GET    /tenants/list-dropdown
GET    /tenants/{id}
POST   /tenants                            { {locale}.name, code?, type, is_active, email?, phone, image? }
PUT    /tenants/{id}                       { {locale}.name, type, is_active, email?, phone, image? }
DELETE /tenants/{id}
PUT    /tenants/{id}/toggle-is-active
PUT    /tenants/update-working-hours/{id}  { working_days[{ day, is_open, slots[{ from, to }] }] }
PUT    /tenants/update-owners/{id}         { owner_ids[] }
POST   /tenants/export
POST   /tenants/import                     (multipart file)
POST   /tenants/import/validate            (multipart file)
```

### Tenant Admins (tenant staff)
```
GET    /tenant-admins                      ?search=&isActive=
GET    /tenant-admins/list-dropdown
GET    /tenant-admins/tenant/{tenantId}
GET    /tenant-admins/{id}
POST   /tenant-admins                      { tenant_id, role_id, name, username?, email, phone, password, password_confirmation, image?, is_active?, blocked? }
PUT    /tenant-admins/{id}                 { role_id?, name, email, phone, password?, image?, is_active?, blocked? }
DELETE /tenant-admins/{id}
POST   /tenant-admins/{id}/deactivate
POST   /tenant-admins/{id}/restore-account
POST   /tenant-admins/export
POST   /tenant-admins/import               (multipart file)
POST   /tenant-admins/import/validate      (multipart file)
```

### Tenant Permissions & Roles
```
GET    /tenant-permissions
GET    /tenant-roles
GET    /tenant-roles/all
GET    /tenant-roles/{id}
POST   /tenant-roles                       { {locale}.name, {locale}.description?, permission_type, permissions?[] }
PUT    /tenant-roles/{id}                  { {locale}.name, permission_type, permissions?[] }
DELETE /tenant-roles/{id}
```

### Tenant Branches
```
GET    /tenant-branches
GET    /tenant-branches/list-dropdown
GET    /tenant-branches/tenant/{tenantId}
GET    /tenant-branches/{id}
POST   /tenant-branches                    { {locale}.name, tenant_id, address{ address, latitude, longitude }, phone?, email? }
PUT    /tenant-branches/{id}               { {locale}.name, tenant_id, address{...} }
DELETE /tenant-branches/{id}
POST   /tenant-branches/export
POST   /tenant-branches/import             (multipart file)
POST   /tenant-branches/import/validate    (multipart file)
```

### Geo / Areas (Country, State, City — full CRUD)
```
GET    /countries                          GET /countries/list-dropdown
POST   /countries                          { {locale}.name, code, phone_code, longitude, latitude, is_active }
GET    /countries/{country}                PUT /countries/{country}    DELETE /countries/{country}

GET    /states                             GET /states/list-dropdown   GET /states/country/{country_id}
POST   /states                             { {locale}.name, country_id, longitude, latitude, code?, is_active }
GET    /states/{state}                     PUT /states/{state}         DELETE /states/{state}    POST /states/export

GET    /cities                             GET /cities/list-dropdown   GET /cities/country/{country_id}   GET /cities/state/{state_id}
POST   /cities                             { {locale}.name, country_id, state_id, longitude, latitude, is_active }
GET    /cities/{city}                      PUT /cities/{city}          DELETE /cities/{city}    POST /cities/export
```

### Core (dashboard, config, tags, colors, imports)
```
GET    /configs                            PUT /configs (dynamic keys per config/core_config)
GET    /configs/tenant-terms               GET /configs/client-terms
GET    /tags                               GET /tags/list-dropdown      POST /tags      PUT /tags/{id}   DELETE /tags/{id}
GET    /colors                             GET /colors/list-dropdown    POST /colors    PUT /colors/{id} DELETE /colors/{id}
GET    /import-templates                   GET /import-templates/{key}
POST   /presigned-upload                   { upload_group_uuid, model, file_name?, file_type?, files?[] }  (auth:admin-api)
```

### ContactMessage (admin surface; `permission:contact-messages.*` / `permission:reports.contact-messages.*`)
```
GET    /contact-messages                   ?search=&status=&userId=&tenantId=&assignedToId=&dateRange=
GET    /contact-messages/{id}
PATCH  /contact-messages/{id}/update-status   { status (1=new,2=in_review,3=replied,4=closed), feedback?, assigned_to_id? }
DELETE /contact-messages/{id}
GET    /reports/contact-messages           GET /reports/contact-messages/export
```

### SupportTicket (admin surface; `permission:support-tickets.*`)
```
GET    /support-tickets                    ?search=&status=&priority=&tenantId=&creatorType=&creatorId=&assignedType=&assignedId=&reviewedBy=&dateRange=
GET    /support-tickets/export
GET    /support-tickets/{id}
PUT    /support-tickets/{id}               { subject?, response?, status? (1=submitted,2=reviewing,3=resolved,4=rejected), priority? (1=low,2=normal,3=high,4=urgent), assigned_id?, assigned_type? }
```

### FAQs (admin surface; `permission:faqs.*` / `permission:faq-categories.*`)
```
GET    /faqs                               ?search=&isActive=&tenantId=&faqCategoryId=&dateRange=
GET    /faqs/export                        PUT /faqs/reorder   { ids: [int] }
POST   /faqs                               { {locale}.question, {locale}.answer, tenant_id, faq_category_id?, sort_order?, is_active? }
GET    /faqs/{id}                          PUT /faqs/{id}   DELETE /faqs/{id}
PATCH  /faqs/{id}/toggle-is-active

GET    /faq-categories                     ?search=&isActive=&tenantId=&dateRange=
GET    /faq-categories/list-dropdown       GET /faq-categories/export
POST   /faq-categories                     { {locale}.name, tenant_id, sort_order?, is_active? }
GET    /faq-categories/{id}                PUT /faq-categories/{id}   DELETE /faq-categories/{id}
PATCH  /faq-categories/{id}/toggle-is-active
```
> Admin is global — `tenant_id` must be supplied on create. `{locale}.question`/
> `{locale}.answer` (FAQ) and `{locale}.name` (FAQ Category) required per supported
> locale (en, ar). `is_active` is tinyInteger (0/1).

### Categories (admin surface; `permission:categories.*`)
```
GET    /category/categories                ?search=&isActive=&tenantId=&parentId=&dateRange=
GET    /category/categories/list-dropdown  GET /category/categories/tree?tenant_id=   GET /category/categories/export
POST   /category/categories                { tenant_id, parent_id?, image?, icon?, sort_order?, is_active, {locale}.{name,slug,meta_title?,meta_description?,description?} }
GET    /category/categories/{id}           PUT /category/categories/{id}   DELETE /category/categories/{id}
PATCH  /category/categories/{id}/toggle-is-active
```
### Categories (tenant surface; `tenantPermission:categories.*`)
```
GET    /category/categories                (auto-scoped to authenticated tenant)
GET    /category/categories/list-dropdown  GET /category/categories/tree
POST   /category/categories                { parent_id?, image?, icon?, sort_order?, is_active, {locale}.{name,slug,...} }
GET    /category/categories/{id}           PUT /category/categories/{id}   DELETE /category/categories/{id}
PATCH  /category/categories/{id}/toggle-is-active
```
### Categories (vendor & user surfaces; `auth:vendor-api` / `auth:user-api`, read-only, active only)
```
GET    /category/categories                (auto-scoped to authenticated tenant)
GET    /category/categories/tree           GET /category/categories/{id}
```
> Hierarchy is adjacency-list (`parent_id`); `tree` returns the full nested subtree (any
> depth) via a self-referencing recursive relation. `tenant_id` is never read from the
> request (body or query) on tenant/user/vendor surfaces — always resolved from the
> authenticated user's guard. Slug uniqueness is per (tenant, locale). `is_active` tinyInteger (0/1).

### Brands (admin surface; `permission:brands.*`)
```
GET    /brands                             ?search=&isActive=&tenantId=&websiteUrl=&dateRange=
GET    /brands/list-dropdown               GET /brands/export
POST   /brands                             { tenant_id, website_url?, image?, sort_order?, is_active, {locale}.{name,description?} }
GET    /brands/{id}                        PUT /brands/{id}   DELETE /brands/{id}
PATCH  /brands/{id}/toggle-is-active
```
### Brands (tenant surface; `tenantPermission:brands.*`)
```
GET    /brands                             (auto-scoped to authenticated tenant)
POST   /brands                             { website_url?, image?, sort_order?, is_active, {locale}.{name,description?} }
GET    /brands/{id}                        PUT /brands/{id}   DELETE /brands/{id}
PATCH  /brands/{id}/toggle-is-active
```
### Brands (vendor & user surfaces; read-only, active only)
```
GET    /brands                             (scoped to authenticated tenant, ordered by sort_order asc)
GET    /brands/{id}
```
> `tenant_id` is never read from the body on tenant/user/vendor surfaces — stamped from
> the authenticated user. `is_active` tinyInteger (0/1). Slugs are auto-generated
> (`cviebrock/eloquent-sluggable`) from `{locale}.name` — never supplied by the client.
> `image` is a multipart file upload. Vendor ACL only exposes `brands.show` (read-only).

### Notifications (management + own notifications)
```
GET    /notifications                      GET /notifications/{id}                      notifications.show
GET    /notifications/statistics/overview                                               notifications.show
PUT    /notifications/{id}                 POST /notifications/{id}/mark-as-read        notifications.update
POST   /notifications/mark-all-as-read     { user_id, user_type? }                      notifications.update
DELETE /notifications/{id}                                                              notifications.destroy
POST   /notifications/send-notification    { user_type, user_ids?[], channels?[], translations{locale:{title,message}}, type?, data? }
POST   /notifications/{id}/resend          { locale? }                                  notifications.resend
GET    /me/notifications                   POST /me/notifications/{id}/mark-as-read   POST /me/notifications/mark-all-as-read
```
> `user_type` is a `NotificationUserType` int: 1=customer, 2=tenant_admin, 3=admin,
> 4=vendor_admin. Omit `user_ids` to broadcast to every user of that type. The list is
> pinned to `channel=database` (email/sms/fcm rows are delivery artefacts of the same
> message). `statistics/overview` returns `{total, sent, pending, failed, read, unread}`
> from one aggregate query. Resend accepts only `failed`/`pending` notifications —
> anything else is 422. `/me/notifications/*` is the admin's own inbox: recipient-scoped
> by `(user_id, user_type)`, auth-only, no permission key. Static segments are registered
> before `/{id}`, which is `whereNumber`-constrained.
> **Removed:** `POST /notifications/test` (debug-only endpoint, deleted 2026-07-26).

### Vendor domain (global marketplace management — `permission:` middleware)
```
# Vendors (org entities)
GET    /vendors                            ?search=&isActive=
GET    /vendors/list-dropdown
POST   /vendors                            { {locale}.name, {locale}.description?, slug?, email, phone?, website?, logo?, is_active? }
PUT    /vendors/{id}                       DELETE /vendors/{id}          GET /vendors/{id}
PUT    /vendors/{id}/toggle-is-active      POST /vendors/export          POST /vendors/import   POST /vendors/import/validate

# Tenant–Vendor association (onboard + status state machine)
POST   /tenant-vendors                     { tenant_id, vendor_id, commission_percentage?, notes? }   (status forced to pending)
GET    /tenant-vendors                     ?search=&status=&tenantId=&vendorId=
GET    /tenant-vendors/{id}
POST   /tenant-vendors/{id}/approve        { status, notes? }   POST /tenant-vendors/{id}/suspend   POST /tenant-vendors/{id}/reject
POST   /tenant-vendors/{id}/pending        POST /tenant-vendors/{id}/commission   { commission_percentage }

# Vendor documents (verification files — full CRUD + approve/reject)
GET    /vendor-documents                   ?search=&vendorId=&type=&status=
POST   /vendor-documents                   { vendor_id, type, path (file), status? }   (multipart)
GET    /vendor-documents/{id}              PUT /vendor-documents/{id}   DELETE /vendor-documents/{id}
POST   /vendor-documents/{id}/approve      POST /vendor-documents/{id}/reject

# Vendor payout accounts (per vendor per tenant — full CRUD + verify/unverify)
GET    /vendor-payout-accounts             ?search=&vendorId=&tenantId=&provider=&isVerified=
POST   /vendor-payout-accounts             { vendor_id, tenant_id, provider, external_account_reference, is_verified? }
GET    /vendor-payout-accounts/{id}        PUT /vendor-payout-accounts/{id}   DELETE /vendor-payout-accounts/{id}
POST   /vendor-payout-accounts/{id}/verify  POST /vendor-payout-accounts/{id}/unverify

# Vendor addresses (full CRUD)
GET    /vendor-addresses                   ?search=&vendorId=&tenantId=&type=&countryId=
POST   /vendor-addresses                   { vendor_id, tenant_id?, type?, country_id?, state_id?, city_id?, line1?, line2?, postal_code?, phone? }
PUT    /vendor-addresses/{id}              DELETE /vendor-addresses/{id}   GET /vendor-addresses/{id}
```
> **Status enum:** tenant-vendors `status` is an int (`1=pending, 2=approved, 3=suspended,
> 4=rejected`). Status transitions are state-machine-guarded — invalid edges return 422
> (`invalid-transition`). Payout-account `(vendor_id, tenant_id)` is unique — duplicates
> return 422 (`duplicate-account`). `external_account_reference` is masked in list responses,
> full on single `show`.

### Search Query Log (`permission:search-query-log.show`) — `037-search`
```
GET    /search/query-log                    ?tenantId=&zeroResultsOnly=&dateRange[from]=&dateRange[to]=&page=
```
> Cross-tenant (optional `tenantId` filter). Returns `SearchQueryLogCollection`.

---

## Tenant API  `/api/tenant/v1/`

> Actor: tenant-admin. Source modules: `Auth`, `Tenant`, `TenantAdmin`,
> `User`, `Core`, `Area`, `Notification`. Auth via `{{tenantToken}}`.
> `tenant_id` is **always** injected from the authenticated tenant context —
> never send it in a request body.

### Auth
```
POST   /auth/login                         { identity, password }
POST   /auth/logout
POST   /auth/refresh-token
GET    /auth/get-info
POST   /auth/update-info                   { name, username?, email, phone, image?, birth_date? }
POST   /auth/update-fcm-token              { token, device_id? }
DELETE /auth/account
POST   /change-password                    { old_password, password, password_confirmation }
POST   /forgot-password                    { email }
POST   /resend-otp-code                    { email }
POST   /verify-otp-code                    { email, code }
POST   /reset-password                     { email, code, password, password_confirmation }
```

### My Store (self-service)
```
GET    /me                                 (own tenant profile)
PUT    /me                                 { {locale}.name, email?, phone, image? }
POST   /me/update-working-hours            { working_days[{ day, is_open, slots[{ from, to }] }] }
POST   /me/update-owners                   { owner_ids[] }
```

### Dealer Platform (browse other tenants)
```
GET    /dealer-platform/tenants
GET    /dealer-platform/tenants/{id}
```

### Tenant Branches
```
GET    /tenant-branches                    GET /tenant-branches/tenant/{tenantId}   GET /tenant-branches/{id}
POST   /tenant-branches                    { {locale}.name, tenant_id, address{ address, latitude, longitude }, phone?, email? }
PUT    /tenant-branches/{id}               DELETE /tenant-branches/{id}
```

### Tenant Admins (staff), Roles & Permissions
```
GET    /tenant-admins                      ?search=&isActive=
GET    /tenant-admins/{id}
POST   /tenant-admins                      { tenant_id, role_id, name, username?, email, phone, password, password_confirmation, image?, is_active?, blocked? }
PUT    /tenant-admins/{id}                 { role_id?, name, email, phone, password?, image?, is_active?, blocked? }
DELETE /tenant-admins/{id}
POST   /tenant-admins/{id}/deactivate
POST   /tenant-admins/export               POST /tenant-admins/import   POST /tenant-admins/import/validate

GET    /permissions
GET    /tenant-roles                       GET /tenant-roles/list-dropdown   GET /tenant-roles/all   GET /tenant-roles/{id}
POST   /tenant-roles                       { {locale}.name, {locale}.description?, permission_type, permissions?[] }
PUT    /tenant-roles/{id}                  DELETE /tenant-roles/{id}
```

### Users (tenant-scoped)
```
GET    /users                              ?search=&isActive=      GET /users/list-dropdown   GET /users/tenant/{tenantId}
GET    /users/{id}
POST   /users                              { name, username?, email?, phone, password, password_confirmation, is_active, blocked, image? }
PUT    /users/{id}                         { name, email?, phone, password?, is_active, blocked, image? }
DELETE /users/{id}
POST   /users/{id}/toggle-is-active        POST /users/export      POST /users/import   POST /users/import/validate
```
> **Tenant isolation:** wrong-tenant resource requests return **404, never 403**.

### Vendor domain (tenant-scoped, `tenantPermission:` middleware)
```
# Tenant–Vendor association (force-scoped to the authenticated tenant)
GET    /tenant-vendors                     ?search=&status=&vendorId=
GET    /tenant-vendors/{id}
POST   /tenant-vendors/{id}/approve        { status, notes? }   POST /tenant-vendors/{id}/suspend   POST /tenant-vendors/{id}/reject
POST   /tenant-vendors/{id}/pending        POST /tenant-vendors/{id}/commission   { commission_percentage }

# Vendor addresses (tenant-scoped read-only)
GET    /vendor-addresses                   ?search=&vendorId=&type=&countryId=
GET    /vendor-addresses/{id}

# Vendor payout accounts (tenant-scoped read-only; reference always masked)
GET    /vendor-payout-accounts             ?search=&vendorId=&provider=&isVerified=
GET    /vendor-payout-accounts/{id}
```
> Status transitions here are governed by the same state machine as the admin surface;
> invalid edges return **422**. The tenant surface has **no** tenant-vendor `store`
> (onboarding is admin-owned).

### Core, Geo (read), Notifications
```
GET    /configs | /configs/web | /configs/mobile | /configs/terms | /configs/client-terms
GET    /colors   GET /tags
GET    /import-templates   GET /import-templates/{key}
POST   /presigned-upload                   { upload_group_uuid, model, file_name?, file_type?, files?[] }  (auth:tenant-api)

GET    /countries   GET /countries/{country}
GET    /states/country/{country_id}   GET /states/{id}
GET    /cities/country/{country_id}   GET /cities/state/{state_id}   GET /cities/{id}

GET    /notifications                      ?read=&channel=&status=&search=&per_page=
GET    /notifications/{id}
POST   /notifications/{id}/mark-as-read    POST /notifications/mark-all-as-read
GET    /notifications/topics               ?type=&search=
GET    /notifications/subscriptions
POST   /notifications/topics/subscribe     { topic_key, channels?[] }
POST   /notifications/topics/unsubscribe   { topic_key }
```
> The notification routes are the tenant admin's **own** inbox — recipient-scoped by
> `(user_id, user_type)` from the auth context, so `auth:tenant-api` is the complete
> authorization story (no `tenantPermission:` key). Another recipient's id returns
> **404, never 403**. `/topics` and `/subscriptions` are registered before `/{id}`.

### ContactMessage & SupportTicket (tenant-scoped, `tenantPermission:` middleware)
```
# Contact messages — force-scoped to the authenticated tenant (404, never 403 cross-tenant)
GET    /contact-messages                   ?search=&status=&userId=&dateRange=
GET    /contact-messages/{id}
PATCH  /contact-messages/{id}/update-status   { status (1=new,2=in_review,3=replied,4=closed), feedback? }
DELETE /contact-messages/{id}

# Support tickets — force-scoped to the authenticated tenant
GET    /support-tickets                    ?search=&status=&priority=&creatorType=&creatorId=&dateRange=
GET    /support-tickets/{id}
PUT    /support-tickets/{id}               { response?, status?, priority? }
```

### FAQs & FAQ Categories (tenant-scoped, `tenantPermission:` middleware)
```
# FAQs — force-scoped to the authenticated tenant (404, never 403 cross-tenant)
GET    /faqs                               ?search=&isActive=&faqCategoryId=&dateRange=
PUT    /faqs/reorder                       { ids: [int] }   (all ids must belong to tenant)
GET    /faqs/{id}
POST   /faqs                               { {locale}.question, {locale}.answer, faq_category_id?, sort_order?, is_active? }
PUT    /faqs/{id}                          DELETE /faqs/{id}
PATCH  /faqs/{id}/toggle-is-active

# FAQ categories — force-scoped to the authenticated tenant
GET    /faq-categories                     ?search=&isActive=&dateRange=
GET    /faq-categories/{id}
POST   /faq-categories                     { {locale}.name, sort_order?, is_active? }
PUT    /faq-categories/{id}                DELETE /faq-categories/{id}
PATCH  /faq-categories/{id}/toggle-is-active
```
> `tenant_id` is auto-merged from the authenticated tenant context (never sent by client).

### Search Query Log (tenant-scoped, `tenantPermission:search-query-log.show`) — `037-search`
```
GET    /search/query-log                    ?zeroResultsOnly=&dateRange[from]=&dateRange[to]=&page=
```
> Force-scoped to the authenticated tenant. Returns `SearchQueryLogCollection`.

---

## User API  `/api/user/v1/`

> Actor: end-customer (shopper). Source modules: `Auth`, `User`, `Core`,
> `Notification`, `Tenant` (branches), `Area`, `ContactMessage`,
> `SupportTicket`, `Faqs`. Auth via `{{userToken}}` on protected routes; public
> endpoints need no token.

### Auth (identity = email or phone; phone auto-merges into identity)
```
POST   /auth/login                         { identity, password }
POST   /auth/token/refresh
DELETE /auth/logout
POST   /auth/forgot-password               { identity }
POST   /auth/forgot-password/resend-code   { identity }
POST   /auth/reset-password/verify-code    { identity, code }
POST   /auth/reset-password                { identity, code, password, password_confirmation }
POST   /auth/change-password               { old_password, password, password_confirmation }
POST   /auth/social-login                  { provider: facebook|google|apple, provider_token, phone? }
GET    /auth/social/{provider}/redirect
GET    /auth/social/{provider}/callback
POST   /me/update-fcm-token                { token, device_id? }
DELETE /me/account                         (self-delete)
```
> Disabled stubs (registered, return 404): `POST /auth/verification/verify`,
> `POST /auth/verification/resend`, `POST /auth/phone/change/request`,
> `POST /auth/phone/change/confirm`.

### My Profile (`/me`, auth required)
```
GET    /me/get
POST   /me/update                          { name, phone }
POST   /me/update-image                    (multipart image)
POST   /me/update-language                 { language }
```

### My Addresses (`/me/addresses`, auth required) — added `029-user-audit`
```
GET    /me/addresses                       ?type=&per_page=   (own addresses only)
POST   /me/addresses                       { type?, label?, phone?, address, latitude?, longitude?, city_id?, state_id?, country_id?, postal_code? }
GET    /me/addresses/{id}
PUT    /me/addresses/{id}                  { …same fields, all sometimes/nullable }
DELETE /me/addresses/{id}                  (clears default pointer if it was a default)
POST   /me/addresses/{id}/set-default-shipping
POST   /me/addresses/{id}/set-default-billing
```
> Owner-scoped: every query resolves `user_id` from the authenticated customer
> (never the body); `tenant_id` is resolved from the user's own record. A
> foreign address id returns **404, never 403**. Deleting an address that is the
> customer's default shipping and/or billing clears the pointer on `users` to
> `null` in the same transaction. Self-service only — no Admin/Tenant surface.

### Notifications (auth required)
```
GET    /notifications                      ?read=&channel=&status=&search=&per_page=
GET    /notifications/{id}
POST   /notifications/{id}/mark-as-read    POST /notifications/mark-all-as-read
GET    /notifications/topics               ?type=&search=
GET    /notifications/subscriptions
POST   /notifications/topics/subscribe     { topic_key, channels?[] }
POST   /notifications/topics/unsubscribe   { topic_key }
```
> The customer's **own** inbox — recipient-scoped by `(user_id, user_type)` from the
> auth context. Another recipient's id returns **404, never 403**. `/topics` and
> `/subscriptions` are registered before `/{id}`, which is `whereNumber`-constrained.

### Contact & Support (auth required)
```
GET    /contact-messages                   (own messages only)
POST   /contact-messages                   { name, phone, message, email?, subject? }
GET    /contact-messages/{id}              (own message only — 404 otherwise)
GET    /support-tickets                    (own tickets via creator morph)
POST   /support-tickets                    { subject, description, priority?, image? }  (multipart when image)
GET    /support-tickets/{id}               (own ticket only — 404 otherwise)
POST   /presigned-upload                   { upload_group_uuid, model, file_name?, file_type?, files?[] }
```

### FAQs (storefront, auth required)
```
GET    /faqs                               (active only, scoped to user's tenant_id, ordered by sort_order asc)
GET    /faqs/{id}                          (404 if inactive or cross-tenant)
GET    /faq-categories                     (active only, scoped to user's tenant_id)
GET    /faq-categories/{id}
```
> `tenant_id` is resolved from the authenticated customer (never the body).
> Inactive or cross-tenant records return **404, never 403**.

### Storefront / Catalog (PUBLIC — no token)
```
GET    /tenant-branches                    GET /tenant-branches/{id}
GET    /countries                          GET /countries/{country}
GET    /states/country/{country_id}        GET /states/{id}
GET    /cities/country/{country_id}        GET /cities/state/{state_id}   GET /cities/{id}
GET    /configs | /configs/web | /configs/mobile | /configs/terms
GET    /tags                               GET /colors
```
> `tenant-branches` (BUG-001, DOC-001): tenant is resolved by the canonical
> storefront mechanism (`InitializeCurrentTenant` → `StorefrontTenantResolver`)
> — never a query selector. A guest supplies `X-Tenant-ID` (validated,
> numeric, active) or reaches the storefront via a matching subdomain; an
> authenticated customer's own `tenant_id` claim is used instead. No token is
> ever required. Missing/unresolvable tenant or a cross-tenant `{id}` → **404**
> (never 422/403).

### Search (PUBLIC — no token) — `037-search`
```
GET    /search/products                    ?q={query}&categoryId=&brandId=&minPrice=&maxPrice=&inStock=&per_page=
```
> Tenant resolved via `X-Tenant-ID` header (validated, numeric, active) or authenticated user's `tenant_id`.
> Missing/unresolvable tenant → **404**. Returns `ProductCollection` (data + pagination).

---

## Vendor Admin API  `/api/vendor/v1/`

> Actor: vendor-admin. Source modules: `Auth` (session, OTP, profile, FCM,
> account), `VendorAdmin` (staff, roles, permissions), `Vendor` (org profile,
> addresses, documents, payout accounts). Auth via `{{vendorToken}}`.
>
> **Every request requires `X-Tenant-ID`** selecting the active tenant workspace.
> `ResolveVendorTenantMiddleware` validates it against an `approved`
> `tenant_vendors` row for `(auth.vendor_id, tenant_id)`; a missing / invalid /
> non-approved workspace returns **404** (anti-enumeration). All vendor-portal
> data is dual-scoped by `vendor_id` + the resolved `tenant_id` (Constitution
> Principle IV).

### Auth (fully implemented)
```
POST   /auth/login                         { identity, password }
POST   /auth/logout
POST   /auth/refresh-token
GET    /auth/get-info
POST   /auth/update-info                   { name, email, password?, password_confirmation? }
POST   /me/change-password                 { old_password, password, password_confirmation }
POST   /me/update-fcm-token                { token, device_id? }
DELETE /me/account                         (soft-delete self)
POST   /forgot-password                    { email }
POST   /resend-otp-code                    { email }
POST   /verify-otp-code                    { email, code }
POST   /reset-password                     { email, code, password, password_confirmation }
```

### Vendor staff & roles (portal-scoped, `vendorPermission:` middleware)
```
GET    /vendor-staff                       GET /vendor-staff/{id}
POST   /vendor-staff                       PUT /vendor-staff/{id}   DELETE /vendor-staff/{id}
PUT    /vendor-staff/{id}/toggle-is-active
POST   /vendor-staff/export                POST /vendor-staff/import   POST /vendor-staff/import/validate

GET    /vendor-roles                       GET /vendor-roles/list-dropdown   GET /vendor-roles/{id}
GET    /permissions

GET    /vendors/me                         PUT /vendors/me              (org profile self-service)

# Self-service addresses (vendor_id from auth; 404 on cross-vendor)
GET    /vendor-addresses                   GET /vendor-addresses/{id}
POST   /vendor-addresses                   PUT /vendor-addresses/{id}   DELETE /vendor-addresses/{id}

# Self-service documents (index/show/store only; status defaults pending, read-only)
GET    /vendor-documents                   ?type=&status=
POST   /vendor-documents                   { type, path (file) }   (multipart)
GET    /vendor-documents/{id}

# Self-service payout accounts (CRUD scoped to own vendor_id; is_verified stripped)
GET    /vendor-payout-accounts             ?tenantId=&provider=&isVerified=
POST   /vendor-payout-accounts             { tenant_id, provider, external_account_reference }
GET    /vendor-payout-accounts/{id}        PUT /vendor-payout-accounts/{id}   DELETE /vendor-payout-accounts/{id}
```
> Vendor isolation: wrong-vendor requests return **404, never 403**. The portal cannot
> mutate document `status` or payout `is_verified` (admin-only), and cannot change a
> payout account's `tenant_id` (immutable). Payout `external_account_reference` is masked
> in list responses, full on single `show`. Duplicate `(vendor_id, tenant_id)` returns 422.
> **Vendor-portal roles are vendor-scoped** (per `031`): `/vendor-roles` lists only the
> acting vendor's roles, and a foreign vendor's role 404s on `show`; `role_id` on staff
> store/update must belong to the acting vendor (422 otherwise).

### FAQs (read-only, scoped to vendor's tenant_id)
```
GET    /faqs                               (active only, scoped to vendor's tenant_id)
GET    /faqs/{id}                          (404 if inactive or cross-tenant)
GET    /faq-categories                     (active only)
GET    /faq-categories/{id}
```
> Read-only. `tenant_id` resolved from the authenticated vendor admin (never the body).

### Notifications (own inbox + topic subscriptions, auth required)
```
GET    /notifications                      ?read=&channel=&status=&search=&per_page=
GET    /notifications/{id}
POST   /notifications/{id}/mark-as-read    POST /notifications/mark-all-as-read
GET    /notifications/topics               ?type=&search=
GET    /notifications/subscriptions
POST   /notifications/topics/subscribe     { topic_key, channels?[] }
POST   /notifications/topics/unsubscribe   { topic_key }
```
> The vendor admin's **own** inbox — recipient-scoped by `(user_id, user_type)` from the
> auth context, so `auth:vendor-api` is the complete authorization story and there is
> **no** `vendor_acl` key for this surface (same as the tenant and user inboxes). A
> `VendorAdmin` record is itself vendor-bound, so cross-vendor leakage is structurally
> impossible; another recipient's id returns **404, never 403**. Shares
> `BaseUserNotificationController` with the tenant and user surfaces.
>
> Platform Admins address vendor admins with `user_type=4`
> (`NotificationUserType::VENDOR_ADMIN`) on `POST /api/admin/v1/notifications/send-notification`.
> FCM to vendor admins resolves via the `VendorAdmin::fcmTokens()` relation
> (`vendor_admin_fcm_tokens` table, one row per device) — matching the
> Admin/TenantAdmin/User pattern. The legacy single `VendorAdmin.fcm_token`
> column was removed.

---

## Postman Collections

Importable, environment-aware collections live in [`postman/`](postman/). Each is
generated by a build script — re-run after route changes with
`node documentation/postman/_build_<surface>.cjs`. The collection request counts are a
curated subset; `php artisan route:list` is the authoritative inventory.

| Collection | Guard | Generator | Requests |
|---|---|---|---|
| [`Admin APIs.postman_collection.json`](postman/Admin%20APIs.postman_collection.json) | admin-api | `_build_admin.cjs` | 255 |
| [`Tenant APIs.postman_collection.json`](postman/Tenant%20APIs.postman_collection.json) | tenant-api | `_build_tenant.cjs` | 193 |
| [`User APIs.postman_collection.json`](postman/User%20APIs.postman_collection.json) | user-api | `_build_user.cjs` | 84 |
| [`Vendor APIs.postman_collection.json`](postman/Vendor%20APIs.postman_collection.json) | vendor-api | `_build_vendor.cjs` | 89 |

Counts as of 2026-07-26. `documentation/postman/_verify_routes.cjs` cross-checks every
generated URL against `php artisan route:list --json` (needs a migrated database);
`Modules/Notification/tests/Feature/PostmanCollectionMatchesRoutesTest.php` runs the
equivalent check for the Notification surfaces inside the normal test suite.

The Admin, Tenant, and Vendor collections include the full vendor domain: vendors,
tenant-vendors (onboard + status state machine + commission), vendor-documents,
vendor-payout-accounts, and vendor-addresses — with request bodies reflecting the int
status enum (`1=pending, 2=approved, 3=suspended, 4=rejected`), multipart `path` file
uploads for documents, and masking/422 notes on payout accounts.

> **User collection:** the vendor-documents / vendor-payout-accounts / tenant-vendors
> work added **no** `user-api` routes, so the User collection was not modified. (The
> storefront `vendors` / `vendor-addresses` read endpoints on `user-api` are pre-existing
> and out of scope for this change.)

Environments (`postman/environments/`) define `{{adminUrl}}`, `{{tenantUrl}}`,
`{{userUrl}}`, `{{vendorUrl}}` (pointing at `/api/admin`, `/api/tenant`,
`/api/user`, `/api/vendor` respectively) plus token/credential variables for
Local, Dev, Staging, and Production.

---

## Planned API surface (not yet implemented)

> **⚠️ This section was substantially wrong and was corrected on 2026-08-15.** A route-file census
> (`grep -cE "Route::(get|post|put|patch|delete|apiResource)" Modules/*/routes/*-api.php` across all
> 49 modules) found that **most modules previously listed here ship live, non-stub routes**. The
> list below now reflects the census. Route files remain the authoritative source — this document
> lags them.

Modules **previously listed as planned that are in fact live** (admin/tenant/vendor/user route
counts from the census):

| Module | admin | tenant | vendor | user |
|---|---:|---:|---:|---:|
| Cms | 9 | 20 | 0 | 5 |
| Coupon | 7 | 7 | 0 | 1 |
| Loyalty | 3 | 30 | 0 | 3 |
| Wallet | 5 | 18 | 0 | 6 |
| GiftCard | 3 | 10 | 0 | 4 |
| SettlementPayout | 4 | 20 | 5 | — |
| Commission | 5 | 10 | 3 | — |
| PriceList | 4 | 16 | 0 | 0 |
| Seo | 3 | 9 | 0 | 0 |
| Storefront | 1 | 4 | 0 | 4 |
| Review | 3 | 10 | 4 | 9 |
| OrderReturn | 2 | 9 | 3 | 6 |
| Refund | 2 | 6 | 2 | 2 |
| Payment | 2 | 6 | 0 | 5 |
| Reports | 3 | 3 | 3 | 0 |
| Dashboard | 1 | 1 | 1 | 0 |
| AuditLog | 3 | 3 | 0 | 0 |
| Webhook | 5 | 10 | 0 | 0 |
| RecommendationEngine | 0 | 6 | 0 | 7 |

Genuinely **thin or absent** surfaces as of the census:

- **Pricing** — 1 tenant / 1 vendor / 1 user route only; no admin surface.
- **Promotion** — 2 tenant routes only; no admin, vendor, or user surface.
- **Invoice** — planned module, spec `076-invoice`; **no `Modules/Invoice/` folder exists**.
- **Subscription** — planned; no module folder.

Deliberately **not** in this section:

- **Already implemented** — `Order`, `Inventory`, `Shipping`,
  `ShippingProvider`, `Cart`, `Wishlist`, `Product`, `Search`, `Tax`,
  `FlashSale`, `Banner`, `Faqs`. These were previously (and wrongly) listed
  above as planned; each has live routes documented in its own module doc,
  which is the authoritative source for them.
- **Settings** — implemented (shipped 2026-07-30, spec `032-settings`); see
  [modules/settings.md](modules/settings.md) for its live routes.
- **ImportExport** — the standalone `Modules/ImportExport` scaffold was
  **removed on 2026-07-25**. Import/export is being built inside `Core`, which
  already owns the `import_jobs` / `import_row_errors` / `export_jobs` /
  `upload_sessions` tables. There is no ImportExport API surface, planned or
  otherwise.
- **BaseModule** — shared base classes, not an API surface at all. See
  [modules/base-module.md](modules/base-module.md).

---

## Planned money endpoints (Tier 7 — specs 051/052/053)

Designed in the specs, not yet implemented. Full semantics in
[modules/payment.md](modules/payment.md), [modules/refund.md](modules/refund.md),
and [modules/return.md](modules/return.md).

### Payment — `051`

> Implemented. Vendor surface is not wired (no vendor routes/controllers).
> Full detail in [modules/payment.md](modules/payment.md).

| Method | Path | Guard | Notes |
|---|---|---|---|
| GET | `/api/user/v1/payment/methods` | `user-api` | Active gateways for the resolved tenant |
| POST | `/api/user/v1/orders/{order}/pay` | `user-api` | `{ payment_gateway }` (optional; omitted = lowest `sort_order`); online → redirect URL, manual → `awaiting_confirmation` |
| GET | `/api/user/v1/payments` · `/{payment}` | `user-api` | Own payments only (scoped via `order.user_id`) |
| POST | `/api/user/v1/payments/{payment}/proof` | `user-api` | Bank transfer only, multipart `proof` (jpg/jpeg/png/webp/pdf, max 5120 KB); → `pending_approval` |
| GET | `/api/tenant/v1/payments` · `/{payment}` | `tenant-api` | `tenantPermission:payments.show` |
| POST | `/api/tenant/v1/payments/{payment}/approve` | `tenant-api` | `tenantPermission:payments.capture.confirm`; manual capture → `paid`, records `confirmed_by` |
| POST | `/api/tenant/v1/payments/{payment}/reject` | `tenant-api` | `tenantPermission:payments.capture.confirm`; `{ reason }` (required); → back to `awaiting_confirmation` |
| GET\|POST | `/api/tenant/v1/payment-gateways` | `tenant-api` | apiResource; `tenantPermission:payment-gateways.show` / `.create` |
| GET\|PUT\|DELETE | `/api/tenant/v1/payment-gateways/{gateway}` | `tenant-api` | `tenantPermission:payment-gateways.show` / `.update` / `.destroy`; credentials never echoed |
| GET | `/api/admin/v1/payments` · `/{payment}` | `admin-api` | `permission:payments.transactions.show`; cross-tenant, read-only |
| POST | `/api/webhooks/payments/{provider}` | none | `throttle:500,1`; HMAC signature verified by the resolved driver (`payment-gateway.{provider}` binding); trust boundary is the signature, not a JWT |

### Refund — `052`

> **Implemented, with an open audit.** Full domain layer, controllers,
> ACL, and tests are live across all four surfaces. A 2026-08-14 audit
> (`documentation/gaps-enhancements-bugs/Refund/`) found and fixed several
> contained correctness/data bugs (idempotent initiation, fail-closed line
> resolution, manual withdrawal, bounded rounding, immutable vendor
> snapshot, zero-amount rejection, destination/audit-actor exposure, source
> identity, missing FKs); several larger financial/architectural findings
> remain open and require the spec-kit pipeline before implementation — see
> [modules/refund.md](modules/refund.md) and the audit README for detail.
> There is deliberately **no dedicated refund webhook route** — Payment owns
> signature verification and hands off `refund.*` events to
> `RefundServiceInterface::markSucceeded()`/`markFailed()`.

| Method | Path | Guard | Notes |
|---|---|---|---|
| POST | `/api/tenant/v1/orders/{order}/refunds/preview` | `tenant-api` | `tenantPermission:refunds.show`; `{ lines[], amount }` → canonical refundable math, no mutation |
| POST | `/api/tenant/v1/orders/{order}/refunds` | `tenant-api` | `tenantPermission:refunds.create`; `{ lines[], amount, method, reason, idempotency_key? }`; validated against remaining headroom |
| GET | `/api/tenant/v1/refunds` · `/{refund}` | `tenant-api` | `tenantPermission:refunds.show` |
| POST | `/api/tenant/v1/refunds/{refund}/settle` | `tenant-api` | `tenantPermission:refunds.settle`; `manual_pending` → `succeeded`, records `settled_by` |
| POST | `/api/tenant/v1/refunds/{refund}/withdraw` | `tenant-api` | `tenantPermission:refunds.withdraw`; `manual_pending` → `failed`, records `withdrawn_by`, releases headroom |
| GET | `/api/vendor/v1/refunds` · `/{refund}` | `vendor-api` | `vendorPermission:refunds.show`; own order items in active workspace only (via `order_items.vendor_id` snapshot); 404 otherwise |
| GET | `/api/user/v1/refunds` · `/{refund}` | `user-api` | Own refunds only, read-only, scoped via `order.user_id` |
| GET | `/api/admin/v1/refunds` · `/{refund}` | `admin-api` | `permission:refunds.show`; cross-tenant, read-only |

### OrderReturn — `053`

| Method | Path | Guard | Notes |
|---|---|---|---|
| GET | `/api/user/v1/orders/{order}/return-eligibility` | `user-api` | Window + non-returnable check |
| POST | `/api/user/v1/orders/{order}/returns/preview` | `user-api` | `{ items[] }` → eligibility + refund preview, no mutation |
| POST | `/api/user/v1/orders/{order}/returns` | `user-api` | Create the request |
| POST | `/api/tenant/v1/returns/{return}/{approve\|reject\|mark-received\|restock\|refund}` | `tenant-api` | Guarded transitions; refund amount derives from **inspected** quantities |
