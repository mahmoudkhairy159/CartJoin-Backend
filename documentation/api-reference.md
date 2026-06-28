# API Reference

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

This document describes the **implemented** API surface. Run
`php artisan route:list` after local database setup for a complete runtime
route inventory. The Postman collections in [`postman/`](postman/) are the
authoritative, importable copy of every implemented endpoint — this file is the
human-readable companion.

> **Implementation status (as of June 2026):** Identity (admin/tenant/user/vendor
> auth + RBAC), geo, core, notification, user-management, and vendor-portal
> modules are implemented. The 47 e-commerce CRUD modules (Product, Category,
> Order, Cart, etc.) are scaffolded but ship **empty** route files. The
> "Planned API surface" section at the bottom lists what those modules will
> expose once built.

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

| Surface | Route File | Auth | Base Prefix | # Endpoints |
|---|---|---|---|---|
| Platform Admin API | `admin-api.php` | `auth:admin-api` (JWT) | `/api/admin/v1/` | 148 |
| Tenant Admin API | `tenant-api.php` | `auth:tenant-api` (JWT) | `/api/tenant/v1/` | 78 |
| User API | `user-api.php` | `auth:user-api` (JWT) | `/api/user/v1/` | 50 |
| Vendor Admin API | `vendor-api.php` | `auth:vendor-api` (JWT) | `/api/vendor/v1/` | 12 |

All four guards are JWT guards defined in `config/auth.php`. There is **no
separate public surface**: unauthenticated storefront routes (configs, geo
lookups, tenant-branches, contact-message submission) live in `user-api.php`
without the `auth:user-api` middleware.

## Response Envelope

All responses use `ApiResponseTrait`:

```json
// Success
{ "success": true, "statusCode": 200, "data": {...}, "message": "optional" }

// Paginated list
{ "success": true, "statusCode": 200, "data": { "items": [...], "pagination": { "total": 100, "per_page": 15, "current_page": 1, "last_page": 7 } } }

// Error
{ "success": false, "statusCode": 422, "message": "Validation failed", "errors": { "field": ["message"] } }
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
POST   /roles                              { {locale}.name, {locale}.description?, permission_type=all|custom, permissions?[] }
PUT    /roles/{id}                         { {locale}.name, permission_type, permissions?[] }
DELETE /roles/{id}
```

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

### Core (dashboard, config, tags, colors, contact, support, imports)
```
GET    /dashboard
GET    /configs                            PUT /configs (dynamic keys per config/core_config)
GET    /configs/tenant-terms               GET /configs/client-terms
GET    /tags                               GET /tags/list-dropdown      POST /tags      PUT /tags/{id}   DELETE /tags/{id}
GET    /colors                             GET /colors/list-dropdown    POST /colors    PUT /colors/{id} DELETE /colors/{id}
GET    /contact-messages                   GET /contact-messages/{id}   PUT /contact-messages/{id}/update-status { status, feedback? }   DELETE /contact-messages/{id}
GET    /reports/contact-messages           GET /reports/contact-messages/export
GET    /support-tickets                    GET /support-tickets/{id}    PUT /support-tickets/{id} { status }
GET    /import-templates                   GET /import-templates/{key}
POST   /presigned-upload                   { upload_group_uuid, model, file_name?, file_type?, files?[] }  (auth:admin-api)
```

### Notifications (management + own notifications)
```
GET    /notifications                      GET /notifications/{id}   PUT /notifications/{id}   DELETE /notifications/{id}
POST   /notifications/{id}/mark-as-read    POST /notifications/mark-all-as-read
GET    /notifications/statistics/overview  POST /notifications/test
POST   /notifications/send-notification    { user_type, user_ids?[], channels?[], translations[{ title, message }], type?, data? }
POST   /notifications/{id}/resend
GET    /me/notifications                   POST /me/notifications/{id}/mark-as-read   POST /me/notifications/mark-all-as-read
```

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

### Core, Geo (read), Notifications
```
GET    /dashboard
GET    /configs | /configs/web | /configs/mobile | /configs/terms | /configs/client-terms
GET    /colors   GET /tags
GET    /import-templates   GET /import-templates/{key}
POST   /presigned-upload                   { upload_group_uuid, model, file_name?, file_type?, files?[] }  (auth:tenant-api)

GET    /countries   GET /countries/{country}
GET    /states/country/{country_id}   GET /states/{id}
GET    /cities/country/{country_id}   GET /cities/state/{state_id}   GET /cities/{id}

GET    /notifications                      GET /notifications/{id}
POST   /notifications/{id}/mark-as-read    POST /notifications/mark-all-as-read
GET    /notifications/topics               GET /notifications/subscriptions
POST   /notifications/topics/subscribe     { topic_key, channels?[] }
POST   /notifications/topics/unsubscribe   { topic_key }
```

---

## User API  `/api/user/v1/`

> Actor: end-customer (shopper). Source modules: `Auth`, `User`, `Core`,
> `Notification`, `Tenant` (branches), `Area`, `ContactMessage`,
> `SupportTicket`. Auth via `{{userToken}}` on protected routes; public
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

### Notifications (auth required)
```
GET    /notifications                      ?read=&channel=&status=&per_page=
GET    /notifications/{id}
POST   /notifications/{id}/mark-as-read    POST /notifications/mark-all-as-read
GET    /notifications/topics               GET /notifications/subscriptions
POST   /notifications/topics/subscribe     { topic_key, channels?[] }
POST   /notifications/topics/unsubscribe   { topic_key }
```

### Contact & Support (auth required)
```
POST   /contact-messages                   { name, email?, phone, message }
GET    /support-tickets                    GET /support-tickets/{id}
POST   /support-tickets                    { description, image? }  (multipart when image)
POST   /presigned-upload                   { upload_group_uuid, model, file_name?, file_type?, files?[] }
```

### Storefront / Catalog (PUBLIC — no token)
```
GET    /tenant-branches                    GET /tenant-branches/tenant/{tenantId}   GET /tenant-branches/{id}
GET    /countries                          GET /countries/{country}
GET    /states/country/{country_id}        GET /states/{id}
GET    /cities/country/{country_id}        GET /cities/state/{state_id}   GET /cities/{id}
GET    /configs | /configs/web | /configs/mobile | /configs/terms
GET    /tags                               GET /colors
```

---

## Vendor Admin API  `/api/vendor/v1/`

> Actor: vendor-admin. Source modules: `Auth` (session, OTP, profile, FCM,
> account), `VendorAdmin` (staff, roles, permissions), `Vendor` (org profile,
> addresses). Auth via `{{vendorToken}}`.

### Auth (fully implemented)
```
POST   /auth/login                         { identity, password }
POST   /auth/logout
POST   /auth/refresh-token
GET    /auth/get-info
POST   /auth/update-info                   { name, email, password?, password_confirmation? }
POST   /me/change-password                 { old_password, password, password_confirmation }
POST   /me/update-fcm-token                { token }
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

GET    /vendor-addresses                   GET /vendor-addresses/{id}
POST   /vendor-addresses                   PUT /vendor-addresses/{id}   DELETE /vendor-addresses/{id}

GET    /vendors/me                         PUT /vendors/me              (org profile self-service)
```

---

## Postman Collections

Importable, environment-aware collections live in [`postman/`](postman/):

| Collection | Guard | Requests |
|---|---|---|
| [`Admin-APIs.postman_collection.json`](postman/Admin-APIs.postman_collection.json) | admin-api | 148 |
| [`Tenant-APIs.postman_collection.json`](postman/Tenant-APIs.postman_collection.json) | tenant-api | 78 |
| [`User-APIs.postman_collection.json`](postman/User-APIs.postman_collection.json) | user-api | 50 |
| [`Vendor-APIs.postman_collection.json`](postman/Vendor-APIs.postman_collection.json) | vendor-api | 12 |

Environments (`postman/environments/`) define `{{adminUrl}}`, `{{tenantUrl}}`,
`{{userUrl}}`, `{{vendorUrl}}` (pointing at `/api/admin`, `/api/tenant`,
`/api/user`, `/api/vendor` respectively) plus token/credential variables for
Local, Dev, Staging, and Production.

---

## Planned API surface (not yet implemented)

The following module groups are scaffolded (`Modules/<Name>/`) but ship **empty**
route files for all four guards. They will be implemented per the roadmap in
`ecommerce-roadmap.md`. Listed here so consumers know the intended contract.

- **Catalog & discovery:** Category, Brand, Product, ProductVariant, Pricing,
  PriceList, Search, RecommendationEngine, Seo, Storefront
- **Shopping & merchandising:** Wishlist, Cart, Coupon, Promotion, FlashSale,
  GiftCard
- **Transaction & fulfillment:** Order, OrderReturn, Inventory, Payment, Refund,
  Shipping, ShippingProvider
- **Finance & marketplace:** Tax, Commission, SettlementPayout, Wallet,
  Loyalty, StoreCreditWallet
- **Content, trust & support:** Cms, Banner, Faqs, Review
- **Operations:** Dashboard, Reports, CommerceReport, AuditLog, MediaUpload,
  ImportExport, MarketplaceOperations, Webhook

---

## HTTP Status Code Reference

| Code | Meaning |
|---|---|
| 200 | Success |
| 201 | Created |
| 401 | Unauthenticated |
| 403 | Forbidden (insufficient permissions) |
| 404 | Not found (also used for cross-tenant resource requests) |
| 422 | Validation failure |
| 429 | Rate limit exceeded |
| 501 | Not implemented (reserved for future endpoints) |
| 502 | Payment gateway error |
| 503 | Service temporarily unavailable |
