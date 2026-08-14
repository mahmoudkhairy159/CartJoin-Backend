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

> **Implementation status (2026-08-15).** All **49** route-bearing modules are
> documented below — identity/RBAC, geo, core, notification, user management, the
> vendor portal, the full catalog, and the complete commerce spine (Cart, Order,
> Payment, Refund, OrderReturn, Shipping, ShippingProvider, Coupon, Promotion,
> Pricing, PriceList, Commission, SettlementPayout, Wallet, Loyalty, GiftCard,
> Webhook, Cms, Seo, Storefront, Review, RecommendationEngine, Search, Reports,
> Dashboard, AuditLog). Only **Invoice** and **Subscription** remain planned (no
> module folder). The per-request folder notes carry the validation rules,
> enum value tables, permission keys, and scoping contracts.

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
| Platform Admin API | `admin-api.php` | `auth:admin-api` (JWT) | `/api/admin/v1/` | 372 |
| Tenant Admin API | `tenant-api.php` | `auth:tenant-api` (JWT) | `/api/tenant/v1/` | 459 |
| User API | `user-api.php` | `auth:user-api` (JWT) | `/api/user/v1/` | 160 |
| Vendor Admin API | `vendor-api.php` | `auth:vendor-api` (JWT) | `/api/vendor/v1/` | 128 |

> Counts from `php artisan route:list --json` on 2026-08-15 (1,119 surface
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
exports: **Commissions** (`POST /commissions/export`), **Settlements**
(`POST /settlements/export`), **Loyalty** (`POST /loyalty/exports`), **Wallet**
(`POST /wallet/exports`), and **Reports** (`POST /reports/{type}/export`).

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
- Polling routes exist for admins, users, tenants, tenant-branches, and vendors (see the
  `Export/Import Job Polling` section under Admin and the `Users / Import-Export Jobs` section
  under Tenant). **Tenant Admins and Vendor Admins dispatch export jobs but expose no polling
  routes on their own surfaces** — poll from the Admin surface.
- Loyalty/Wallet/Settlement exports are polled through their own `GET /{module}/exports/{id}`
  endpoints (UUID public ids), not the generic `{job}` shape.

### B. Synchronous download (`GET`)

Used by **Area (countries/states/cities), AuditLog (JSON, capped 10k rows), Brand, Category,
ContactMessage, Coupon, Faqs, SupportTicket, Tax, Products (tenant), Orders (tenant)**.

```
GET    /{resource}/export                     → streams the file directly (or JSON for audit-logs)
```

No job, no polling — except **tenant Orders**, whose `GET /orders/export` applies the list filters
but returns `{ job_id }` for a queued workbook (a GET-to-job hybrid). Several exports are
rate-limited — `contact-messages` is `throttle:5,1` and `coupons` is `throttle:10,1`, so clients
should surface **429** as a cooldown rather than a failure.

### C. Reports

A third variant with its own path shape:

```
POST   /reports/{type}/export                 → job  ({type} ∈ revenue|orders|inventory|coupons|payments|shipping|products|users)
GET    /reports/exports/{jobId}
```

---
