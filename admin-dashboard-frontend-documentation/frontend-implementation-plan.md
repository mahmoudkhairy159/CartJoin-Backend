# Frontend Implementation Plan — Platform Admin Dashboard

**Project:** Angular Multitenancy E-commerce **Platform Admin** Dashboard
**Backend:** `Laravel-Multitenancy-Ecommerce-Single-DB` (Laravel 12 modular monolith, single shared database)
**API surface:** **`admin-api` guard only** — `/api/admin/v1/**`
**Visual/UX reference:** Tagus — Material Design Angular Admin Dashboard Template (ThemeForest `B5XFTUCx`)
**Status:** Implementation started — `001-admin-auth` foundation and auth surface scaffolded
**Last updated:** 2026-09-05 (rev 4.2 — per-order tender allocation landed in backend
`ce6e521b`; two generated enums gained `SPLIT`, no admin-api shape change. Rev 4.1 — checkout
orchestration moved `Modules/Order` → `Modules/Invoice`; HTTP contract unchanged. See the dated
follow-up sections at the end of §14.
Rev 4 —
backend spec `079-multi-vendor-checkout` folded in: the new
read-only **Invoices** admin surface joins §3.4/§10 and Phase 14; order responses embed
`invoice_id`/`invoice_number`/`payments[]`/`currency`; `PaymentFilter` gains `invoiceId`;
**ORDER-OPEN-1 resolved**; new PAY-OPEN-1 / INV-OPEN-1 registered in §14.3. Rev 3 re-sequenced
§11 phases to the backend's `module_order` dependency layers; §10 is nav-ordered, not
build-ordered)

---

## 0. How to read this document

This is the single planning source for building the frontend. It is written so that a developer
_or_ an AI agent can execute it without re-deriving decisions.

Every factual claim below was verified against backend **source code** — route files, API
resources, enums, casts, middleware, and config — not against the backend's prose documentation.
Where the two disagree, this document follows the code and says so explicitly.

Rules that apply to everything:

1. **The backend is the contract.** Never invent an endpoint, field, status code, or permission
   key. If it is not in a `Modules/*/routes/admin-api.php` file or the Admin Postman collection,
   it does not exist.
2. **Scope is the `admin-api` guard.** Tenant, vendor, and customer surfaces are out of scope —
   see [§3.5](#35-what-is-out-of-scope).
3. **Tagus is a reference, not a dependency.** See [§8.0](#80-licensing-and-how-to-use-tagus).
4. **DECISION** = already settled here. **PREREQ** = needs a backend change before the dependent
   phase.

### Source material inspected

| Source                                                                                                            | Used for                                                 |
| ----------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------- |
| `Modules/*/routes/admin-api.php` (all 49 modules)                                                                 | The authoritative route inventory                        |
| `documentation/postman/Admin APIs.postman_collection.json`                                                        | Feature grouping — **58 folders, 377 requests**          |
| `Modules/*/App/Enums/*.php` (129 files)                                                                           | Enum catalogue and backing types                         |
| `Modules/*/config/acl.php` (44 files)                                                                             | **223 permission keys**                                  |
| `Modules/Admin/App/resources/**/*Collection.php` (204 collections)                                                | Pagination envelope                                      |
| `Modules/Admin/App/{Enums/RolePermissionType.php, Casts/RolePermissionTypeCast.php}`                              | Permission model                                         |
| `Modules/{Admin,Auth}/App/Http/Controllers/**`                                                                    | Login + export/import job contract                       |
| `Modules/Core/App/{Http/Controllers/Admin/PresignedUploadController.php, Constants/PresignedUploadConstants.php}` | Upload flow                                              |
| `config/{jwt,cors,broadcasting}.php`                                                                              | Token TTL, CORS, realtime                                |
| Tagus `tagus/src/**`                                                                                              | Layout shell, theme service, SCSS tokens, Material usage |
| This repo (`package.json`, `angular.json`, `src/`)                                                                | Current scaffold state                                   |

### ⚠️ Verified contract corrections

The backend's `documentation/api-reference.md` is wrong on four points. **Follow this table, not
that file.** Each was confirmed by reading source.

| #      | The backend docs say                     | Verified reality                                                                                                                                                                                                                                             |
| ------ | ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **C1** | Paginated lists are `data.items[]`       | **`data.data[]`** + `data.pagination`. 197 of 204 collections use `data`; only **2** use `items` (`NotificationCollection`, Loyalty user `LoyaltyTransactionCollection`). Rev 4 refinement (verified 2026-09-04): the **Admin** `NotificationCollection` uses `data[]` — the `items[]` producer on this surface is the **Shared** collection backing `/me/notifications`. Three further shape variants need normalizer tolerance: SettlementPayout collections wrap as **`data.meta{}`** (`features/settlements.md`), Inventory emits `pagination{total, count, per_page, current_page, total_pages}` with no `last_page`/`from`/`to` (`features/inventory.md`), and Wallet/Loyalty lists emit `{items, pagination:{current_page, last_page, total}}` (`features/wallet.md`, `features/loyalty.md`).                                                                                    |
| **C2** | `permission_type` is `'all' \| 'custom'` | **Int enum on read**: `1 = ALL`, `2 = CUSTOM`. The cast accepts a string on _write_ but always serializes an int on _read_.                                                                                                                                  |
| **C3** | Every enum is int-backed starting at `1` | **131 backed enums: 110 int, 21 string** (as of backend `ce6e521b`). String-backed includes `Order\OrderStatus`, `Order\PaymentStatus`, `Order\ShippingStatus`, all `Commission\*`, all `Coupon\*`, all `Payment\*`, `Settings\*`. _(Counts confirmed by running the codegen in §9.3.)_ |
| **C4** | Exports are always queued jobs           | **Two patterns** — async job _and_ synchronous file download. See [§6.5](#65-exports-and-imports).                                                                                                                                                           |

---

## 1. Frontend architecture overview

### 1.1 Current state of this repository

An implemented dashboard with shared UI, layout, and feature areas (source checked 2026-09-05).
Inspect current code and the feature documentation index before assuming functionality is missing:

- Angular **22.1**, standalone, **zoneless** (no `zone.js` dependency)
- **Client-side application**; current `angular.json` has no SSR entry points
- **Vitest** (`@angular/build:unit-test`), not Karma/Jasmine
- **SCSS + Angular Material 22.1.x/CDK 22.1.x** are now installed for `001-admin-auth`
- TypeScript 6.0, Prettier, npm

Tagus is **Angular 20 + zone.js + Material 20 + SCSS + Karma** — not drop-in compatible. That gap
drives D1–D4.

### 1.2 Architectural decisions

| #   | Decision                                                                                                                                                                    | Rationale                                                                                                                                                                                                                 |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| D1  | **Keep Angular 22 standalone + zoneless.** Don't downgrade to match Tagus.                                                                                                  | Tagus is a _design_ reference; its code is ported, not consumed.                                                                                                                                                          |
| D2  | **Remove SSR; ship a CSR SPA.** Delete `server.ts`, `main.server.ts`, `app.config.server.ts`, `app.routes.server.ts`; drop `outputMode`/`ssr`/`server` from `angular.json`. | Every route sits behind a JWT in browser storage. SSR gives no SEO/TTFB value for an authenticated admin panel and complicates auth and storage (Tagus itself guards every `localStorage` call with `isPlatformBrowser`). |
| D3  | **Add SCSS**; convert `styles.css` → `styles.scss`.                                                                                                                         | Tagus's design system is SCSS + CSS custom properties. Porting is only practical in SCSS.                                                                                                                                 |
| D4  | **Angular Material 22.1.x with M3 `mat.theme()`**, mirroring Tagus's `styles.scss`.                                                                                         | Tagus is Material-based; matching the primitives is what makes the port faithful. Material/CDK must stay on matching 22.1.x versions for Angular 22.                                                                      |
| D5  | **One area, routes at root.** No per-guard route trees.                                                                                                                     | Single guard, single token, single nav. _(Revised from rev 1, which had three areas.)_                                                                                                                                    |
| D6  | **Signals for state; RxJS only at the HTTP boundary.** No NgRx.                                                                                                             | CRUD-over-REST with per-screen state; a global store would be ceremony.                                                                                                                                                   |
| D7  | **All server access via a typed feature API service** extending a generic `CrudApiService<T>`. Components never touch `HttpClient`.                                         | Mirrors the backend's Controller → Service → Repository discipline; makes envelope/error handling exactly one code path.                                                                                                  |
| D8  | **Vitest stays.** Don't port Tagus's Karma setup.                                                                                                                           | Already configured; Angular 22's default.                                                                                                                                                                                 |
| D9  | **Runtime i18n (`en`/`ar`) + RTL**, not `@angular/localize`.                                                                                                                | Backend content is translatable with `{locale}.field` payloads; admins switch language at runtime, and build-time i18n would double every build.                                                                          |
| D10 | **Raise bundle budgets** from 500 kB/1 MB to ~700 kB warning / 1.5 MB error.                                                                                                | Material + ApexCharts + editor exceed the scaffold defaults even with lazy loading.                                                                                                                                       |
| D11 | **Code-generate enums and permission keys** from backend source.                                                                                                            | 129 enums and 223 permission keys are too many to hand-transcribe and would silently drift. See [§9.3](#93-code-generation-required).                                                                                     |
| D12 | **Notifications poll behind a `NotificationTransport` interface.**                                                                                                          | Pusher is installed and is the default broadcaster, but **zero `ShouldBroadcast` events exist** — there is no realtime today. The interface makes a later Pusher swap a one-file change.                                  |

### 1.3 Layered view

```
┌──────────────────────────────────────────────────────────────┐
│ Feature components (smart)  — one folder per domain           │
│   inject feature API service + signals; no HttpClient         │
├──────────────────────────────────────────────────────────────┤
│ Shared UI (dumb)  — Tagus-derived presentational components   │
│   page-header, stat-card, data-table, filter-bar, dialogs …   │
├──────────────────────────────────────────────────────────────┤
│ Feature API services  — extend CrudApiService<T>              │
├──────────────────────────────────────────────────────────────┤
│ Core  — ApiClient, interceptors, auth/session, permissions,   │
│         guards, error/notification, i18n, config              │
├──────────────────────────────────────────────────────────────┤
│ Generated  — domain/enums/*.ts, permission-keys.ts (D11)      │
├──────────────────────────────────────────────────────────────┤
│ HttpClient (fetch) → Laravel  /api/admin/v1/**                │
└──────────────────────────────────────────────────────────────┘
```

---

## 2. Recommended folder structure

```
src/
├── main.ts
├── styles.scss                     # ported from Tagus styles.scss (theme + globals)
├── styles/
│   ├── _tokens.scss                # CSS custom properties (Tagus palette, spacing, radius)
│   ├── _utilities.scss             # ported from Tagus _utilities.scss
│   ├── _form.scss                  # ported from Tagus _form.scss
│   ├── _ui-kit.scss                # ported from Tagus _ui-kit.scss
│   ├── _sidebar.scss               # ported from Tagus _sidebar.scss
│   ├── _tables.scss
│   └── _rtl.scss                   # RTL overrides (Tagus .rtl-enabled)
│
├── app/
│   ├── app.ts / app.html / app.scss
│   ├── app.config.ts
│   ├── app.routes.ts
│   │
│   ├── core/
│   │   ├── api/
│   │   │   ├── api-client.service.ts        # envelope unwrap + pagination normalization (C1)
│   │   │   ├── crud-api.service.ts          # generic list/show/store/update/destroy
│   │   │   ├── query-params.util.ts         # filters → ?search=&isActive=&dateRange[from]=
│   │   │   ├── export-job.service.ts        # async job polling + sync download (C4)
│   │   │   └── presigned-upload.service.ts
│   │   ├── auth/
│   │   │   ├── auth.service.ts              # login/logout/refresh/otp/reset
│   │   │   ├── session.store.ts             # signals: token, admin, role, permissions
│   │   │   ├── token.storage.ts             # the ONLY place that touches storage
│   │   │   └── auth.models.ts
│   │   ├── authorization/
│   │   │   ├── permission.service.ts        # has(), hasAny(), hasAll()
│   │   │   ├── permission-keys.ts           # GENERATED — 223-member union (D11)
│   │   │   └── has-permission.directive.ts
│   │   ├── interceptors/
│   │   │   ├── auth-token.interceptor.ts
│   │   │   ├── locale.interceptor.ts        # Accept-Language
│   │   │   ├── loading.interceptor.ts
│   │   │   └── error.interceptor.ts
│   │   ├── guards/
│   │   │   ├── auth.guard.ts
│   │   │   ├── guest.guard.ts
│   │   │   ├── permission.guard.ts
│   │   │   └── unsaved-changes.guard.ts
│   │   ├── errors/                          # ApiError model, global error handler
│   │   ├── i18n/                            # translation service, locale + RTL switch
│   │   ├── notifications/                   # NotificationTransport (polling impl) — D12
│   │   ├── config/
│   │   └── models/                          # ApiResponse<T>, Paginated<T>, ApiError
│   │
│   ├── layout/
│   │   ├── dashboard-layout/                # Tagus shell: sidebar + header + outlet + footer
│   │   ├── auth-layout/                     # Tagus "blank-page" shell
│   │   ├── sidebar/                         # data-driven, permission-filtered
│   │   ├── header/                          # search, notifications bell, profile
│   │   ├── footer/
│   │   ├── customizer/                      # ported Tagus theme customizer
│   │   ├── theme/theme.service.ts
│   │   └── navigation/
│   │       ├── nav-item.model.ts
│   │       └── nav.config.ts                # the 9 nav sections of §3
│   │
│   ├── shared/
│   │   ├── components/
│   │   │   ├── page-header/ stat-card/ data-table/ filter-bar/
│   │   │   ├── confirm-dialog/ form-dialog/ status-chip/
│   │   │   ├── translatable-input/          # {locale}.name tabs (en/ar)
│   │   │   ├── image-upload/                # multipart + presigned
│   │   │   ├── entity-select/               # /list-dropdown backed autocomplete
│   │   │   ├── tenant-select/               # the cross-tenant filter (§5)
│   │   │   ├── date-range-picker/ money/ empty-state/ error-state/ skeleton/
│   │   │   ├── export-button/ import-dialog/
│   │   │   └── permission-matrix/           # role permission editor (223 keys)
│   │   ├── directives/ pipes/ validators/
│   │   └── charts/                          # ApexCharts wrappers
│   │
│   ├── features/                            # one folder per §10 group
│   │   ├── auth/  dashboard/  admins/  roles/  users/
│   │   ├── tenants/  tenant-admins/  tenant-roles/  tenant-branches/
│   │   ├── vendors/  vendor-admins/  vendor-roles/  tenant-vendors/
│   │   ├── vendor-documents/  vendor-payout-accounts/  vendor-addresses/
│   │   ├── geo/  currencies/  core-config/  tags/  colors/
│   │   ├── products/  categories/  brands/  taxes/  coupons/  banners/  flash-sales/
│   │   ├── orders/  payments/  refunds/  returns/  shipments/  inventory/
│   │   ├── shipping-providers/  commissions/  settlements/  payouts/
│   │   ├── wallet/  gift-cards/  loyalty/  price-lists/  user-groups/
│   │   ├── cms/  reviews/  seo/  storefront/  faqs/
│   │   ├── support-tickets/  notifications/
│   │   ├── audit-logs/  webhooks/  feature-flags/  settings/
│   │   ├── search-query-log/  reports/  jobs/
│   │   └── profile/
│   │
│   └── domain/
│       ├── enums/                           # GENERATED — 129 enums (D11)
│       └── models/
│
├── environments/
├── scripts/generate-backend-types.mjs       # D11 codegen
└── public/
```

### Feature folder shape (repeat for every feature)

```
features/tenants/
├── tenants.routes.ts                   # lazy routes + permission data
├── services/tenants-api.service.ts     # extends CrudApiService<Tenant>
├── models/tenant.model.ts              # + tenant-filters.model.ts, tenant-payload.model.ts
├── pages/
│   ├── tenant-list/
│   ├── tenant-form/
│   └── tenant-detail/
└── components/                         # working-hours-editor, owners-editor, …
```

**Naming:** files `kebab-case.role.ts`; classes `PascalCase`; route paths match the backend
resource segment so URLs and permission keys stay legible together.

> **Service files are named after the plural resource** — `tenants-api.service.ts`,
> `vendors-api.service.ts`, `products-api.service.ts`. Singular would produce
> `tenant-api.service.ts` and `vendor-api.service.ts`, which read like the **`tenant-api` /
> `vendor-api` guards** — surfaces this app deliberately does not talk to (§3.5). The plural
> keeps that distinction unambiguous in imports and in review.

---

## 3. Dashboard structure

One authenticated area. Routes live at the root — `/dashboard`, `/tenants`, `/vendors`, … — with
`/auth/*` as the only unauthenticated tree.

The 58 verified Postman folders map to **9 nav sections**:

### 3.1 Overview

Dashboard widgets, Reports.

### 3.2 Tenancy

Tenants (+ working hours, owners), Tenant Admins, Tenant Roles & Permissions, Tenant Branches,
Tenant Settings.

### 3.3 Marketplace

Vendors, Vendor Admins, Vendor Roles & Permissions, **Tenant-Vendors** (approval state machine),
Vendor Documents, Vendor Payout Accounts, Vendor Addresses.

### 3.4 Catalog · Commerce · Finance · Platform · Ops · Support

- **Catalog** — Products, Categories, Brands, Taxes, Coupons, Banners, Flash Sales
- **Commerce oversight** (read-only) — Orders, Invoices, Payments, Refunds, Returns, Shipments,
  Inventory Balances; Shipping Providers (full CRUD)
- **Finance** — Commissions (+ adjustments), Settlements & Payouts, Wallet, Gift Cards, Loyalty,
  Price Lists & User Groups
- **Platform** — Admins, Roles & Permissions, Users, Configs, Tags, Colors, Currencies, Geo,
  Feature Flags, Platform Settings
- **Ops** — Audit Logs, Webhooks (+ deliveries), Notifications, Search Query Log, Job Center,
  Import Templates, Presigned Upload
- **Support** — Support Tickets, FAQs, CMS moderation, SEO, Reviews, Storefront
  Settings

Full endpoint inventory per folder is in [§10](#10-feature-breakdown).

### 3.5 What is out of scope

| Surface             | Guard        | Why excluded                         |
| ------------------- | ------------ | ------------------------------------ |
| Tenant Admin portal | `tenant-api` | Separate application                 |
| Vendor portal       | `vendor-api` | Separate application                 |
| Customer storefront | `user-api`   | Shopper-facing; separate application |

Consequences: **no `X-Tenant-ID` header anywhere**, no workspace switching, no per-guard token
juggling. If any of these surfaces is added later it belongs in its own app or its own lazy area
with its own token — do not retrofit multi-guard machinery into this one.

> **Recorded for the future:** the vendor portal has an unsolved bootstrap problem. Every vendor
> route (including `/vendors/me`) runs `ResolveVendorTenantMiddleware` and requires a valid
> `X-Tenant-ID`, but no endpoint tells a vendor admin which tenants they're approved on.
> `Modules/Auth/routes/vendor-api.php` is deliberately unscoped ("authentication must complete
> before workspace selection") and is where such an endpoint would belong.

---

## 4. Authentication and authorization

### 4.1 Login

Verified in `Modules/Auth/App/Http/Controllers/Admin/AuthController.php`:

```
POST /api/admin/v1/auth/login    { identity, password }
  → 200 { success, statusCode, data: { admin: {…}, token, expires_in_minutes }, message }
```

`identity` is email **or** username/phone — one field, not `email`.

| Status | Meaning                                                                   | UI                               |
| ------ | ------------------------------------------------------------------------- | -------------------------------- |
| 401    | Invalid credentials (also unknown identity — deliberate anti-enumeration) | Generic "invalid credentials"    |
| 400    | Account blocked                                                           | Blocked message + support link   |
| 403    | Account inactive                                                          | Inactive message                 |
| 429    | Temporarily blocked (too many attempts)                                   | Cooldown message; disable submit |
| 422    | Validation                                                                | Field errors from `errors`       |

Other auth endpoints: `logout`, `refresh-token`, `get-info`, `update-info`,
`me/change-password` (`{ old_password, password, password_confirmation }`),
`me/update-fcm-token`, `me/get-fcm-token`, `DELETE me/account`, `forgot-password`,
`resend-otp-code`, `verify-otp-code`, `reset-password` (`{ email, code, password, password_confirmation }`).

> Password reset uses **`code`**, not `otp`.

**Auth contract corrections recorded by `001-admin-auth` (N1–N11):** message-only successes may omit
`data`; validation bodies may omit `success`; blocked login is permanent; route throttles use the
framework body plus `Retry-After`; resend/verify/device registration can return `201`; refresh-token
returns only credential data; recovery must not reveal account existence; profile update requires
`phone` and only uses multipart when an avatar is present; device listing is a flat token array and
tokens are never rendered; password policy is min 8 / max 256 / lower / upper / digit / symbol /
confirmation; frontend scheduling works with the current JWT TTL while the backend TTL ordering
remains a recommendation.

### 4.2 Permissions — corrected model (C2)

The permission list arrives on the admin's role. `BaseRoleResource` exposes
`{ id, name, description, permission_type, permissions, admins_count }`.

```ts
export const RolePermissionType = { ALL: 1, CUSTOM: 2 } as const;

export interface Role {
  id: number;
  name: string;
  description: string | null;
  permission_type: 1 | 2; // ← int on read. Docs claim 'all'|'custom'; that's the WRITE form.
  permissions: PermissionKey[] | null; // cast to array in Eloquent
  admins_count?: number;
}
```

```ts
// core/authorization/permission.service.ts — mirrors Admin::hasPermission()
has(key: PermissionKey): boolean {
  const role = this.session.admin()?.role;
  if (!role) return false;
  if (role.permission_type === RolePermissionType.ALL) return true;
  return role.permissions?.includes(key) ?? false;
}
```

**Key shape:** mostly `{resource}.{action}`, but **not always two segments**. Verified exceptions
include `catalog.products.publish`, `payments.transactions.show`, `loyalty.programs.show-all`,
`settings.platform.manage`, and snake_case resources
(`user_groups.show`, `price_lists.show`). **Never parse permission keys — treat them as opaque
strings** from the generated union.

Used in exactly three places: `permissionGuard` on routes, `*appHasPermission` on
buttons/columns, and `navItem.permission` filtering.

> **Frontend permission checks are UX, not security.** The server re-checks every request via
> `permission:` middleware. A hidden button is not access control.

### 4.3 Token handling

**DECISION:** single token in `localStorage` under one key (`auth.admin.token`), all access
funneled through `TokenStorage`.

The backend issues a bearer JWT in the response body, not an `HttpOnly` cookie, so the token must
live somewhere JS can read — XSS-exposed by construction. Mitigate with a strict CSP, no
`innerHTML` of server content, and short-lived tokens.

> **PREREQ-1 (backend):** `config/jwt.php` currently sets `ttl` to **43200 min (30 days)** and
> `refresh_ttl` to **20160 min (14 days)** — so the refresh window **expires before the token**,
> which is backwards. Recommend `JWT_TTL=60` and `JWT_REFRESH_TTL` comfortably larger than `ttl`
> (e.g. 20160). The frontend builds proactive refresh regardless, so it works either way; but a
> 30-day token in `localStorage` is a real exposure.

**Refresh strategy:** schedule a refresh at `expires_in_minutes − 2 min` while the tab is active.
On a 401 from a non-auth endpoint, attempt one refresh, replay once, hard-logout on failure. Queue
concurrent 401s behind a single in-flight refresh.

### 4.4 Interceptor chain (order matters)

```
auth-token → locale → loading → error
```

| Interceptor  | Behavior                                                                                                                            |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------- |
| `auth-token` | `Authorization: Bearer <token>`; skips `/auth/login`, `/forgot-password`, `/resend-otp-code`, `/verify-otp-code`, `/reset-password` |
| `locale`     | `Accept-Language: en\|ar`                                                                                                           |
| `loading`    | Global request counter for the top progress bar; opt-out via context token for background polls                                     |
| `error`      | Maps the error envelope to `ApiError`; applies §4.5                                                                                 |

There is **no tenant-header interceptor** — the admin surface never sends `X-Tenant-ID`.

### 4.5 Error policy

| Status        | Policy                                                                                                                                          |
| ------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| 401           | One refresh + replay; else clear session → `/auth/login?returnUrl=…`                                                                            |
| 403           | Toast "You don't have permission" — **do not log out**                                                                                          |
| **404**       | **"Not found."** The backend returns 404 (never 403) for unknown/cross-scope resources. Never imply the record exists elsewhere; never log out. |
| 422           | Map `errors: { field: [msg] }` onto the reactive form via `setErrors`; unmapped keys → form-level summary                                       |
| 429           | Toast with cooldown; disable submit                                                                                                             |
| 5xx / network | Error state with retry                                                                                                                          |

---

## 5. Cross-tenant data handling

The platform admin is **central** — the one actor that legitimately reads and writes across
tenants. The isolation rules that govern the tenant and vendor surfaces do **not** apply here in
the same form.

### 5.1 What that means concretely

1. **`tenant_id` IS a legitimate request-body field** on admin create endpoints — `POST /users`,
   `/faqs`, `/faq-categories`, `/tenant-admins`, `/tenant-branches`, `/category/categories`,
   `/brands`, `/tenant-vendors`, `/vendor-payout-accounts`. Admin forms must collect it.
   _(This inverts the tenant/vendor-surface rule "never send `tenant_id`" — that rule is not this
   surface's rule.)_
2. **`?tenantId=` is a legitimate list filter** on cross-tenant endpoints —
   support-tickets, faqs, categories, brands, tenant-vendors, search query log, and the commerce
   oversight lists.
3. **`X-Tenant-ID` is never sent.** It belongs to the vendor and guest-storefront surfaces.
4. **404 still means "not found."** The anti-enumeration contract is unchanged.

### 5.2 UI treatment

- A shared **`<app-tenant-select>`** fed by `GET /tenants/list-dropdown`, used both as a list
  filter and as a form control on create screens.
- Oversight screens that aggregate across tenants carry a visible **"All tenants"** badge in the
  page header, so the operator is never unsure of scope.
- List screens that support `?tenantId=` persist the selection in the URL query, not in a store —
  so a filtered view is shareable and survives reload.
- Every row on a cross-tenant list shows its owning tenant as a column. Without it, two rows from
  different tenants are indistinguishable.

---

## 6. API integration

### 6.1 Response envelope — corrected (C1)

```jsonc
// success
{ "success": true, "statusCode": 200, "data": { … }, "message": "optional" }

// paginated list — THE REAL SHAPE (197 of 204 collections)
{ "success": true, "statusCode": 200,
  "data": {
    "data": [ … ],
    "pagination": { "total": 100, "per_page": 15, "current_page": 1,
                    "last_page": 7, "from": 1, "to": 15 }
  } }

// error
{ "success": false, "statusCode": 422, "message": "Validation failed",
  "errors": { "field": ["message"] } }
```

**Two documented outliers use `items` instead of `data`:**
`Modules/Notification/App/resources/Shared/Notification/NotificationCollection.php` and
`Modules/Loyalty/App/Http/Resources/User/LoyaltyTransactionCollection.php`. Notifications appear
on this surface, so this is not theoretical.

```ts
export interface ApiResponse<T> {
  success: boolean;
  statusCode: number;
  data: T;
  message?: string;
}
export interface Pagination {
  total: number;
  per_page: number;
  current_page: number;
  last_page: number;
  from: number | null;
  to: number | null;
}
export interface Paginated<T> {
  items: T[];
  pagination: Pagination;
}
export interface ApiError {
  statusCode: number;
  message: string;
  errors?: Record<string, string[]>;
}
```

`ApiClient` **normalizes both shapes** to `Paginated<T>.items` so features never branch:

```ts
private toPaginated<T>(body: ApiResponse<any>): Paginated<T> {
  const d = body.data;
  return { items: d.data ?? d.items ?? [], pagination: d.pagination };
}
```

### 6.2 Base URL

```ts
export const environment = {
  production: false,
  apiBaseUrl: 'http://localhost:8000/api/admin/v1',
};
```

### 6.3 Generic CRUD service

```ts
export abstract class CrudApiService<T, TPayload = Partial<T>, TFilters = Record<string, unknown>> {
  protected abstract readonly path: string; // e.g. 'tenants'
  list(filters?: TFilters, page = 1, perPage = 15): Observable<Paginated<T>>;
  listDropdown(): Observable<SelectOption[]>; // where /list-dropdown exists
  show(id: number): Observable<T>;
  store(payload: TPayload): Observable<T>;
  update(id: number, payload: TPayload): Observable<T>;
  destroy(id: number): Observable<void>;
  action(id: number, verb: string, body?: unknown): Observable<T>; // toggle-is-active, approve, …
}
```

> **Not every resource is a uniform CRUD.** Verified irregularities: Categories and Products sit
> under a module prefix (`/category/categories`, `/product/products`); Geo sits under `/area/*`;
> several resources use PATCH for `toggle-is-active` while Tenants and Vendors use PUT; oversight
> resources (Orders, Invoices, Payments, Refunds, Returns, Shipments) are **index + show only**
> (Invoices adds one diagnostics read, `invoice-sequences/integrity`). Model the
> path and verbs per feature — do not assume.

### 6.4 Backend conventions

| Convention                                                                               | Frontend handling                                                                                                      |
| ---------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| **Enums: 110 int-backed, 20 string-backed (C3)**                                         | Generated per enum with its real backing type. Never hardcode literals in templates — use `status-chip` / `enumLabel`. |
| **Booleans as `0`/`1` tinyint**                                                          | `is_active` etc. are `0 \| 1` in payloads; convert at the DTO boundary.                                                |
| **Translatable models** take `{locale}.name` / `{locale}.description` for `en` + `ar`    | `<app-translatable-input>` builds `{ en: {...}, ar: {...} }`.                                                          |
| **Money is `DECIMAL(10,2)`**                                                             | **String end-to-end.** Never `parseFloat` for arithmetic; format for display only.                                     |
| **Slugs are server-generated** where `eloquent-sluggable` is used (Brand, …)             | Never send `slug` there.                                                                                               |
| **Filters** are camelCase query params (`?search=&isActive=&tenantId=&dateRange[from]=`) | `query-params.util.ts` serializes and drops `null`/`''`/`undefined`.                                                   |
| **File uploads** are multipart (`image`, `path`, `proof`)                                | `FormData`; never set `Content-Type` manually.                                                                         |

### 6.5 Exports and imports — corrected (C4)

**Two patterns. Check the route file before building the button.**

**A. Asynchronous job** — Admins, Users, Tenants, Tenant Branches, Tenant Admins, Vendors:

```
POST /v1/{resource}/export            → 202 Accepted { job_id, … }
GET  /v1/{resource}/export/{job}/status
GET  /v1/{resource}/export/{job}/download      → streams the file
POST /v1/{resource}/import            (multipart)
POST /v1/{resource}/import/validate   → 202 + job_id (dry-run preview)
GET  /v1/{resource}/import/validate/{job}/status
```

Status payload (from `AdminService::showExportJob()`):

```jsonc
{ "job_id": "…", "status": "QUEUED|PROCESSING|COMPLETED|FAILED|EXPIRED",
  "requested_at": "…", "completed_at": "…",
  "expires_at": "…",        // only when COMPLETED
  "row_count": 1234,        // export jobs, when COMPLETED
  "preview": { … },         // import-validate jobs, when COMPLETED
  "error": "…" }            // only when FAILED
```

> `status` is the enum **name string**, not the int. Completed jobs **expire** — an expired job
> returns an error envelope, not a download. Handle `EXPIRED` explicitly with a "re-run export"
> action.

**B. Synchronous download** — Geo, Audit Logs, Brands, Categories, Coupons,
FAQs, Support Tickets, Taxes, Settings: `GET /v1/{resource}/export` streams the file directly. No
job, no polling. Several are rate-limited (`throttle:10,1` on coupons) — surface 429 as a
cooldown, not an error.

**Reports** use a third variant: `POST /v1/reports/{type}/export` → `GET /v1/reports/exports/{jobId}`.

`<app-export-button>` takes a `mode: 'async' | 'sync'` input so the distinction is explicit at
every call site.

### 6.6 Presigned upload

`POST /v1/presigned-upload` (requires `uploads.generate`):

```jsonc
// single: { upload_group_uuid, model, file_name, file_type, file_size }
{ "upload_url": "…", "s3_key": "…", "expires_at": "…",
  "file_name": "…", "file_type": "…", "file_size_bytes": 123,
  "upload_session_id": 1, "upload_group_uuid": "…" }

// batch: { upload_group_uuid, model, files: [...] }
{ "files": [ … ], "expires_at": "…", "count": 3 }
```

Client flow: request → `PUT` the file to `upload_url` → submit `s3_key` / `upload_group_uuid`
with the entity payload.

**Limits** (`PresignedUploadConstants`): **10-minute** URL expiry, **5 MB** per file, **10 files**
per batch, file name ≤ 255 chars. Allowed image MIME types are jpeg/jpg/png/gif/svg+xml/webp;
attachment types add pdf/doc/docx/xls/xlsx/ppt/pptx. Enforce these client-side before requesting a
URL — a rejected upload after a 5 MB transfer is a bad experience.

### 6.7 Caching

- Reference data (geo, currencies, colors, tags, configs, `list-dropdown` calls) — cache in memory
  per session (`shareReplay(1)`).
- Entity lists — no cache; refetch on navigation and after mutation.
- Cascading geo selects use `/area/states/country/{id}` and `/area/cities/state/{id}`.

### 6.8 CORS

`config/cors.php` allows `*` origins and `*` headers with `supports_credentials: false` — bearer
tokens work and no frontend change is needed. **Flagged as a production hardening item for the
backend**, not a blocker.

---

## 7. Routes and guards

```ts
export const routes: Routes = [
  { path: 'auth', canMatch: [guestGuard],
    loadChildren: () => import('./features/auth/auth.routes') },
  { path: '', component: DashboardLayoutComponent, canMatch: [authGuard],
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'dashboard' },
      { path: 'dashboard',  loadComponent: … },
      { path: 'tenants',    data: { permission: 'tenants.show', breadcrumb: 'Tenants' },
                            canMatch: [permissionGuard],
                            loadChildren: () => import('./features/tenants/tenants.routes') },
      …
    ] },
  { path: 'forbidden', loadComponent: … },
  { path: '**', loadComponent: () => NotFoundComponent },
];
```

`/auth` children: `login`, `forgot-password`, `verify-code`, `reset-password`, `logout`.

Feature child routes follow one shape:

```
''         → list    (permission: '<resource>.show')
'create'   → form    (permission: '<resource>.create')
':id'      → detail  (permission: '<resource>.show')
':id/edit' → form    (permission: '<resource>.update', canDeactivate: unsavedChangesGuard)
```

| Guard                 | Type            | Behavior                                              |
| --------------------- | --------------- | ----------------------------------------------------- |
| `authGuard`           | `CanMatch`      | Valid token, else `/auth/login?returnUrl=…`           |
| `guestGuard`          | `CanMatch`      | Already authenticated → `/dashboard`                  |
| `permissionGuard`     | `CanMatch`      | `route.data.permission` (key or key[]) → `/forbidden` |
| `unsavedChangesGuard` | `CanDeactivate` | Dirty form → confirm dialog                           |

Route `data` carries `{ permission, breadcrumb, title }` for the Tagus page-header and `Title`.

---

## 8. UI design system — Tagus

### 8.0 Licensing and how to use Tagus

Tagus is a ThemeForest item. Under the standard Regular License it may be used in **one** end
product; the license does not permit redistributing the template source as source.

- ✅ Port markup/SCSS/component patterns **into** this application as first-party code.
- ✅ Keep the purchase record in a private location; reference it (not the key) in
  `documentation/design-system.md`.
- ❌ Do **not** commit the unmodified `tagus/` folder here; do not publish the template source.
- ❌ Do not copy demo photography or demo content into production.
- ⚠️ Verify the exact license variant before this repo is made public. **This is the one live open
  question in this document.**

### 8.1 Design tokens (from Tagus `styles.scss`)

```scss
:root {
  --fontFamily: 'Open Sans', sans-serif;
  --headingFontFamily: 'Raleway', sans-serif;
  --heraBlueColor: #757fef; /* primary   */
  --aareRiverColor: #00b69b; /* success   */
  --blackColor: #260944; /* headings  */
  --paragraphColor: #5b5b98; /* body text */
  --whiteColor: #ffffff;
  --fontSize: 15px;
  --transition: 0.5s;
  --borderBoxShadow: rgba(0, 0, 0, 0.05) 0 6px 24px 0, rgba(0, 0, 0, 0.08) 0 0 0 1px;
}
```

Body background `#f5f5f5`. Headings h1 38 / h2 30 / h3 26 / h4 22 / h5 18 / h6 14 px, weight 700,
Raleway. Material M3 via `mat.theme()` with `primary: mat.$azure-palette`,
`tertiary: mat.$blue-palette`, `typography: Open Sans`, `density: 0`.
For Angular 22 this means **Angular Material/CDK 22.1.x**, not the older Material 20 baseline from
the Tagus reference.

**Extend, don't replace:** add the semantic tokens this domain needs (`--warningColor`,
`--dangerColor`, `--infoColor`, status-chip backgrounds) alongside Tagus's, in `_tokens.scss`.

### 8.2 Layout shell (from Tagus `app.html`)

```html
<div
  class="app-shell"
  [class.card-borderd-theme]="…"
  [class.card-border-radius]="…"
  [class.rtl-enabled]="…"
>
  <app-sidebar />
  <div
    class="main-content d-flex flex-column"
    [class.active]="isToggled"
    [class.right-sidebar]="…"
    [class.hide-sidebar]="…"
  >
    <app-header />
    <router-outlet />
    <div class="flex-grow-1"></div>
    <app-footer />
  </div>
  <app-customizer />
</div>
```

Auth routes use Tagus's `blank-page` variant. In Tagus this is a long hardcoded `router.url`
check — **replace it with a separate `AuthLayoutComponent`**. That is the one place worth
deliberately improving on the template.

### 8.3 Behaviors to port

| Behavior                                                                              | Tagus source                                                 | Port note                                                                                                     |
| ------------------------------------------------------------------------------------- | ------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------- |
| Sidebar collapse                                                                      | `ToggleService` (BehaviorSubject) + `.active`                | Convert to a signal in `ThemeService`                                                                         |
| Dark theme                                                                            | `body.dark-theme`, persisted                                 | Keep; honor `prefers-color-scheme` on first visit                                                             |
| Sidebar-dark / header-dark / right-sidebar / hide-sidebar / card-border / card-radius | `CustomizerSettingsService`                                  | Port all — cheap, and users expect the customizer                                                             |
| RTL                                                                                   | `.rtl-enabled` + body class                                  | Wire to the language switcher so `ar` ⇒ RTL automatically                                                     |
| Accordion nav                                                                         | `mat-accordion` + `mat-expansion-panel` + `routerLinkActive` | **Rebuild data-driven** from `NavItem[]` with permission filtering — do not hand-write ~900 lines of nav HTML |
| Scroll-to-top on nav                                                                  | `ViewportScroller` in `App`                                  | Use `withInMemoryScrolling` in `provideRouter` instead                                                        |
| Custom scrollbar                                                                      | `ngx-scrollbar`                                              | Optional; drop if it fights zoneless                                                                          |

### 8.4 Component mapping

| Need                     | Tagus reference                                 | Build as                                                                                                                        |
| ------------------------ | ----------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| KPI tiles                | `dashboard/ecommerce` stat cards                | `<app-stat-card>`                                                                                                               |
| Data table               | `tables/data-table` (MatTable + MatPaginator)   | `<app-data-table>` — **server-side** paging/sort/filter from `Paginated<T>`. Tagus's demo is client-side; do not copy that part |
| Forms                    | `forms/basic-form`, `wizard-form`               | Reactive forms + `_form.scss`; `MatStepper` for multi-step                                                                      |
| Rich text                | `ngx-editor` / `ngx-quill`                      | Pick **one** — recommend `ngx-quill` — for CMS moderation views                                                                 |
| File upload              | `forms/file-uploader`                           | `<app-image-upload>` wrapping multipart + presigned                                                                             |
| Charts                   | `charts/apexcharts`, `charts/chartjs`           | **ApexCharts only.** Shipping both is dead weight                                                                               |
| Dialogs                  | `ui-kit/dialog` (`MatDialog`)                   | `<app-confirm-dialog>`, `<app-form-dialog>`                                                                                     |
| Chips/badges             | `ui-kit/chips`, `badges`                        | `<app-status-chip>` driven by generated enum maps                                                                               |
| Date range               | `ui-kit/datepicker` + `material-moment-adapter` | Backend expects `dateRange[from]`/`[to]`. **Replace moment with `date-fns`** — moment is legacy                                 |
| Notifications panel      | `pages/notifications`, header menu              | Header bell + `/notifications`                                                                                                  |
| Profile/account/security | `pages/{profile,account,security}`              | My profile, change password, FCM devices                                                                                        |
| Invoice view             | `invoice/`                                      | Settlement/payout statement printing                                                                                            |
| Empty/error/404/500      | `common/not-found`, `internal-error`            | `<app-empty-state>`, `<app-error-state>`                                                                                        |
| Icons                    | Remixicon + flaticon + Material Symbols         | **Two max** — Material Symbols + Remixicon. Drop flaticon                                                                       |

### 8.5 Screens to model on Tagus

- Dashboard → Tagus **eCommerce** + **SaaS App** dashboards
- Support screens → Tagus **Help/Support Desk** dashboard
- Product create/edit → `pages/ecommerce-page/create-product`
- Order detail → `products-order-details`
- Users list → `products-customers`
- Vendors list → `product-sellers`
- Role permission matrix → no Tagus equivalent; build from `ui-kit/checkbox` + expansion panels

### 8.6 Responsive and accessibility

- Sidebar auto-collapses < 1200 px, becomes an overlay drawer < 992 px; header search collapses
  to an icon < 768 px.
- Tables below `md` switch to a stacked card list rather than horizontal scroll.
- Accessibility needs supplementing, not copying: visible focus rings, `aria-current` on active
  nav, labels on every `mat-form-field`, dialog focus trapping (CDK provides it), announced toasts
  (`LiveAnnouncer`), ≥ 4.5:1 contrast — verify `#5b5b98`-on-white body text and chip colors.

---

### 8.7 UX polish and motion workflow

Every current or future UI implementation includes a focused audit of hierarchy, spacing,
typography, action clarity, responsive content, and interaction states. Refine existing shared
components before adding abstractions. Preserve data logic, reactive forms, permissions, and
server paging/filtering. Treat Tagus as the visual source and reuse semantic theme tokens.

Use purposeful gradients/shadows only within that system; glass/glow effects need a matching
Tagus reference and readable fallback. Use native CSS/SCSS motion with Angular, brief route
entry, stable tables/static cards, keyboard-equivalent feedback, and reduced-motion support.
Keep Material/CDK overlay transitions and focus management. No Tailwind or Framer Motion.

The implementation examples, audit findings, and verification matrix are maintained in
[features/ui-ux-polish.md](features/ui-ux-polish.md). Future feature docs must record the chosen
Tagus references, improvements, consumers, executed checks, and any unverified visual states.
Build/dev-server commands still require an explicit request.

## 9. Core building blocks

### 9.1 Checklist

**Layouts:** `DashboardLayout`, `AuthLayout`, `Sidebar`, `Header`, `Footer`, `Customizer`,
`PageHeader`/breadcrumbs.

**Shared components:** `data-table`, `filter-bar`, `stat-card`, `confirm-dialog`, `form-dialog`,
`status-chip`, `translatable-input`, `image-upload`, `entity-select`, `tenant-select`,
`date-range-picker`, `money`, `empty-state`, `error-state`, `skeleton`, `export-button`,
`import-dialog`, `permission-matrix`, chart wrappers.

**Services:** `ApiClient`, `CrudApiService`, `AuthService`, `SessionStore`, `TokenStorage`,
`PermissionService`, `ThemeService`, `NavigationService`, `ToastService`, `I18nService`,
`LoadingService`, `ConfirmService`, `PresignedUploadService`, `ExportJobService`,
`NotificationTransport`, `BreadcrumbService`.

**Interceptors:** `auth-token`, `locale`, `loading`, `error`.

**Guards:** `authGuard`, `guestGuard`, `permissionGuard`, `unsavedChangesGuard`.

**Models:** `ApiResponse<T>`, `Paginated<T>`, `Pagination`, `ApiError`, `NavItem`,
`TableColumn<T>`, `FilterDefinition`, `SelectOption`, `Translatable<T>`, `ExportJob`, plus one
model + filters + payload type per resource.

### 9.2 Notification transport (D12)

```ts
export interface NotificationTransport {
  unreadCount(): Signal<number>;
  stream(): Observable<NotificationItem[]>;
  start(): void;
  stop(): void;
}
```

Ship `PollingNotificationTransport` (interval on `GET /me/notifications`, paused when the tab is
hidden). A future `PusherNotificationTransport` is a drop-in — but note the backend has **no
broadcast events yet**, so that swap is blocked on backend work, not frontend work.

### 9.3 Code generation (required — D11)

`scripts/generate-backend-types.mjs` reads the backend repo and emits committed TypeScript:

| Input                       | Count                             | Output                                                                                                                                |
| --------------------------- | --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `Modules/*/App/Enums/*.php` | **131 backed enums**              | `src/app/domain/enums/*.ts` — const object + value union + label map + type guard per enum, **preserving int vs string backing (C3)** |
| `Modules/*/config/acl.php`  | 41 files with keys / **223 keys** | `src/app/core/authorization/permission-keys.ts` — a `PermissionKey` union + `PERMISSION_KEYS` array                                   |

```bash
node scripts/generate-backend-types.mjs                    # write
node scripts/generate-backend-types.mjs --check            # CI: fail on drift
node scripts/generate-backend-types.mjs --backend <path>   # or set BACKEND_REPO_PATH
```

**Name collisions — two exist, both handled automatically.** `PaymentStatus` (in `Order` _and_
`Payment`) and `Gender` (in `TenantAdmin` _and_ `VendorAdmin`). Any enum name claimed by more than
one module is emitted module-prefixed (`OrderPaymentStatus`, `PaymentPaymentStatus`,
`TenantAdminGender`, `VendorAdminGender`); uncontested names stay bare. A flat namespace would
silently clobber one side.

**Labels are not generated.** The PHP `label()` methods return backend _translation keys_, not
text. The generator emits a humanized fallback map (`<Enum>Labels`); wire it through the i18n
service for real `en`/`ar` copy.

The script is dependency-free (file reads only — no PHP runtime, no npm packages, no shell) and
deletes stale enum files on each run so a removed backend enum cannot linger. Run on backend
change, commit the output, and wire `--check` into CI.

**Verified against the live backend:** 129 enums (109 int / 20 string), 223 keys from 41 modules,
129 unique exported symbols, zero filename collisions.

---

## 10. Feature breakdown

**58 folders, 377 requests.** Verified against
`documentation/postman/Admin APIs.postman_collection.json` and the module route files.
Counts are Postman request counts.

> **This section is grouped by nav section, not by build order.** Features are grouped here the way
> the operator sees them in the sidebar (§3). They are **built** in the backend's `module_order`
> sequence — see the layer→phase map in [§11](#11-implementation-phases). The two orderings differ
> deliberately: Taxes, for example, appears under *Catalog* in the nav but is built in Phase 11
> because `Tax` is a Layer 8 module.

### Identity & access

| Feature             | #   | Notable endpoints                                                                                                                                                                                    |
| ------------------- | --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Auth                | 13  | login, logout, refresh-token, get-info, update-info, me/change-password, me/update-fcm-token, me/get-fcm-token, DELETE me/account, forgot-password, resend-otp-code, verify-otp-code, reset-password |
| Permissions & Roles | 8   | `/permissions`, `/roles` (+ `/list-dropdown`, `/list`), CRUD                                                                                                                                         |
| Admins              | 12  | CRUD, `/deactivate`, `/reactivate`, `/toggle-status`, export (async), import, import/validate                                                                                                        |
| Users               | 12  | CRUD, `/tenant/{tenantId}`, `/toggle-is-active`, `/restore-account`, export (async), import                                                                                                          |

### Tenancy

| Feature                    | #   | Notable endpoints                                                                                            |
| -------------------------- | --- | ------------------------------------------------------------------------------------------------------------ |
| Tenants                    | 12  | CRUD, `/toggle-is-active` (PUT), `/update-working-hours/{id}`, `/update-owners/{id}`, export (async), import |
| Tenant Admins              | 12  | CRUD, `/tenant/{tenantId}`, `/deactivate`, `/restore-account`, export (async), import                        |
| Tenant Permissions & Roles | 7   | `/tenant-permissions`, `/tenant-roles` (+ `/all`), CRUD                                                      |
| Tenant Branches            | 10  | CRUD, `/tenant/{tenantId}`, export (async), import                                                           |
| Tenant Settings            | 5   | `/settings/tenants/{id}` GET/PUT, `/export`, `/import`                                                       |

### Marketplace

| Feature                    | #   | Notable endpoints                                                                                                              |
| -------------------------- | --- | ------------------------------------------------------------------------------------------------------------------------------ |
| Vendors                    | 10  | CRUD, `/toggle-is-active` (PUT), export (async), import                                                                        |
| Vendor Admins              | 11  | CRUD, `/vendor/{vendorId}`, `/toggle-is-active`, `/restore-account`, export, import                                            |
| Vendor Roles & Permissions | 7   | `/vendor-roles` (+ `/all`), CRUD, `/vendor-permissions`                                                                        |
| **Tenant-Vendors**         | 8   | index, store, show, `/approve`, `/suspend`, `/reject`, `/pending`, `/commission` — **state machine; invalid edges return 422** |
| Vendor Documents           | 7   | CRUD, `/approve`, `/reject` (multipart `path`)                                                                                 |
| Vendor Payout Accounts     | 7   | CRUD, `/verify`, `/unverify` — reference masked in lists, full on show; duplicate `(vendor,tenant)` → 422                      |
| Vendor Addresses           | 5   | CRUD                                                                                                                           |

### Catalog

| Feature     | #   | Notable endpoints                                                                                      |
| ----------- | --- | ------------------------------------------------------------------------------------------------------ |
| Products    | 5   | `/product/products` index/show/store/update/destroy (**note module prefix**)                           |
| Categories  | 9   | `/category/categories` CRUD + `/list-dropdown`, `/tree`, `/export` (sync), `/toggle-is-active` (PATCH) |
| Brands      | 8   | CRUD + `/list-dropdown`, `/export` (sync), `/toggle-is-active` (PATCH)                                 |
| Taxes       | 8   | CRUD + `/list-dropdown`, `/export` (sync), `/toggle-is-active` (PATCH)                                 |
| Coupons     | 7   | CRUD + `/{id}/redemptions`, `/export` (sync, `throttle:10,1`)                                          |
| Banners     | 6   | CRUD + `/toggle-is-active`                                                                             |
| Flash Sales | 3   | index, show, update (moderation only)                                                                  |

### Commerce oversight (read-only unless noted)

| Feature            | #   | Notable endpoints     |
| ------------------ | --- | --------------------- |
| Orders             | 2   | index, show — since 079 the responses embed `invoice_id`/`invoice_number`, a `currency` object, and (show) the order's `payments[]`; since 2026-09-05 also `vendor_id` + `vendor {id, name, slug}` and a `?vendor_id=` list filter |
| Invoices           | 3   | index, show, `/invoice-sequences/integrity` (added by 079; see `features/invoices.md`) |
| Payments           | 2   | index, show — `?invoiceId=` filter added by 079 (invoice-based payments) |
| Refunds            | 2   | index, show           |
| Returns            | 2   | index, show           |
| Shipments          | 2   | index, show           |
| Inventory Balances | 1   | `/inventory/balances` |
| Shipping Providers | 5   | **full CRUD**         |

### Finance

| Feature                   | #   | Notable endpoints                                                                   |
| ------------------------- | --- | ----------------------------------------------------------------------------------- |
| Commissions               | 5   | index, show, `/reports`, `/commission-adjustments` index + store                    |
| Settlements & Payouts     | 4   | `/settlements`, `/payouts`, `/payouts/{id}/hold`, `/release`                        |
| Wallet                    | 5   | `/overview`, `/reconciliation-cases` (+ show), `/accounts/{id}/freeze`, `/unfreeze` |
| Gift Cards                | 3   | `/gift-card-overview`, `/gift-card-reconciliation`, `/gift-card-security-alerts`    |
| Loyalty                   | 3   | `/loyalty/overview`, `/reconciliation`, `/risk-alerts`                              |
| Price Lists & User Groups | 4   | `/price-lists` (+ show), `/user-groups` (+ show)                                    |

### Platform & reference data

| Feature                     | #   | Notable endpoints                                                                                                                                   |
| --------------------------- | --- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| Geo / Areas                 | 27  | `/area/{countries,states,cities}` full CRUD + `/list-dropdown`, `/export` (sync), `/toggle-is-active`, `/states/country/{id}`, `/cities/state/{id}` |
| Currencies                  | 8   | CRUD + `/list-dropdown`, `/activate`, `/deactivate`                                                                                                 |
| Core (Config, Tags, Colors) | 16  | `/configs` GET/PUT + `/tenant-terms`, `/client-terms`; `/tags` CRUD; `/colors` CRUD                                                                 |
| Platform Settings           | 2   | `/settings/platform` GET/PUT                                                                                                                        |
| Feature Flags               | 3   | `/settings/feature-flags`, PUT `/{key}`                                                                                                             |
| Import Templates            | 2   | index, `/{key}` download                                                                                                                            |
| Presigned Upload            | 2   | single + batch                                                                                                                                      |

### Ops & support

| Feature                   | #   | Notable endpoints                                                                                                                                                  |
| ------------------------- | --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Notifications             | 12  | index, show, update, destroy, mark-as-read, mark-all, `/statistics/overview`, `/send-notification`, `/{id}/resend`, `/me/notifications` (+ mark-as-read, mark-all) |
| Audit Logs                | 3   | index, show, `/export` (sync)                                                                                                                                      |
| Webhooks                  | 5   | index, `/deliveries`, `/{webhook}/deliveries/{delivery}`, `/block`, `/unblock`                                                                                     |
| Search Query Log          | 1   | `/search/query-log`                                                                                                                                                |
| Reports                   | 3   | `/reports/{type}`, `POST /reports/{type}/export`, `GET /reports/exports/{jobId}`                                                                                   |
| Dashboard Widgets         | 1   | `/dashboard/widgets/{key}` — **one key per call, no list endpoint**                                                                                                |
| Export/Import Job Polling | 15  | status + download for admins, users, tenants, tenant-branches, vendors                                                                                             |
| Support Tickets           | 5   | index, show, update, PATCH, `/export` (sync)                                                                                                                       |
| FAQs                      | 16  | faqs CRUD + `/reorder`, `/export`, `/toggle-is-active`; faq-categories CRUD + `/list-dropdown`, `/export`, `/toggle-is-active`                                     |
| CMS Moderation            | 9   | pages / navigation-menus / content-blocks — index, show, `/moderate` each                                                                                          |
| Reviews                   | 3   | index, show, destroy                                                                                                                                               |
| SEO Oversight             | 3   | `/seo/redirects` (+ show), `/seo/meta`                                                                                                                             |
| Storefront Settings       | 1   | `/storefront/settings`                                                                                                                                             |

### Not part of this app

**Inbound Webhook Receivers** (`POST /api/webhooks/payments/{provider}`,
`/api/webhooks/shipping-providers/{provider}`) appear in the Postman collection but are
**server-to-server endpoints with HMAC signature auth** — never called from a browser. Excluded.

---

## 11. Implementation phases

**Feature phases follow the backend's own module dependency order** — the `module_order` array in
`config/modules.php`, consumed by `app/Console/Commands/MigrateOrderedModules.php` and
`MigrateFreshOrderedModules.php` (`php artisan module:migrate-fresh-ordered`). That array is the
authoritative statement
of which module's data can exist before which other module's data, so building the admin UI in the
same order guarantees that every screen has seedable, non-empty data by the time it is built, and
that a foreign-key parent always has an admin CRUD screen before its child does.

Phases 0–3 are frontend infrastructure and have no module dependency. Each phase ends with a
demoable increment.

> **One deliberate exception.** `Auth` sits at backend Layer 3 (it has no migrations, so its
> position there is arbitrary), but the frontend cannot render a single authenticated screen
> without it. Auth is therefore built at **Phase 3**, before any feature layer. No other module is
> reordered.

### Module layer → phase map

| Backend layer | Modules                                                          | Phase   |
| ------------- | ---------------------------------------------------------------- | ------- |
| —             | (infrastructure)                                                  | 0–2     |
| 3 (hoisted)   | `Auth`                                                            | 3       |
| 0             | `Admin`, `Area`, `Currency`                                       | 4       |
| 1             | `Tenant`                                                          | 5       |
| 2             | `Core`, `Notification`, `User`                                    | 6       |
| 3             | `Settings`, `Vendor`, `VendorAdmin`                               | 7       |
| 4             | `Category`, `Brand`, `Cms`, `Faqs`, `Seo`                         | 8       |
| 5–6           | `Product`, `Search`                                               | 9       |
| 7             | `Banner`, `FlashSale`, `Storefront`, `Review`, `Coupon`           | 10      |
| 8             | `Inventory`, `Shipping`, `Tax`, `Commission`                      | 11      |
| 9             | `Loyalty`                                                         | 12      |
| 10            | `Order`, `Wallet`, `OrderReturn`                                  | 13      |
| 11            | `Payment`, `Refund`, `Invoice`, `SettlementPayout`, `ShippingProvider`, `GiftCard`, `PriceList`, `SupportTicket`, `Webhook` | 14 |
| 12            | `Reports`, `Dashboard`, `AuditLog`                                | 15      |
| —             | (hardening)                                                       | 16      |

**Modules in `module_order` with no `admin-api` surface — no phase, nothing to build:**
`Pricing` (Layer 6), `Promotion` and `Wishlist` (Layer 7), `Cart` (Layer 9),
`RecommendationEngine` (Layer 12). Each **does** ship a `routes/admin-api.php`, but every one of
them declares **zero routes** — an empty file is not an endpoint. Re-check with
`grep -cE 'Route::(get|post|put|patch|delete|apiResource)' Modules/<M>/routes/admin-api.php`
before concluding a module was skipped in error; if that count becomes non-zero, the module joins
the phase matching its `module_order` layer.

### Phase 0 — Project setup

1. **Remove SSR (D2)** — delete `server.ts`, `main.server.ts`, `app.config.server.ts`,
   `app.routes.server.ts`; drop `ssr`/`outputMode`/`server` from `angular.json`; remove
   `@angular/ssr`, `@angular/platform-server`, `express`, `@types/express`.
2. Add `@angular/material`, `@angular/cdk`, `sass`, `apexcharts`, `ng-apexcharts`, `remixicon`,
   `ngx-quill`, `date-fns`.
3. `styles.css` → `styles.scss`; wire `mat.theme()`; port Tagus tokens + `_utilities`, `_form`,
   `_ui-kit`, `_sidebar`.
4. Raise budgets (D10); add ESLint + Prettier + husky/lint-staged; path aliases (`@core/*`,
   `@shared/*`, `@features/*`, `@domain/*`).
5. `environments/`, envelope models, folder skeleton.

**Exit:** themed blank page boots; `ng build` and `ng test` green.

### Phase 1 — Core infrastructure + codegen

`ApiClient` (with C1 normalization), `CrudApiService`, `query-params.util`, four interceptors,
`TokenStorage`, `SessionStore`, `AuthService`, `PermissionService` + directive, guards,
`LoadingService`, `ToastService`, `I18nService` + RTL, global error handler,
`ExportJobService`, `PresignedUploadService`, **and `scripts/generate-backend-types.mjs`**
producing the 129 enums + 223-key union.

**Exit:** unit-tested core against a mocked backend; generated types committed.

### Phase 2 — Layout & design system

`DashboardLayout`, `AuthLayout`, data-driven `Sidebar`, `Header`, `Footer`, `Customizer`,
`ThemeService`, `PageHeader`/breadcrumbs, `data-table`, `filter-bar`, `stat-card`,
`confirm-dialog`, `status-chip`, `tenant-select`, empty/error/skeleton states.

**Exit:** a "kitchen sink" route renders every shared component in light/dark/RTL.

### Phase 3 — Auth

Login, forgot-password → resend-otp → verify-otp → reset-password, change password, logout,
refresh scheduling, session restore on reload, `returnUrl`, the full §4.1 error table.

**Exit:** real login against a local backend.

### Phase 4 — Layer 0: `Admin`, `Area`, `Currency` _(the CRUD blueprint)_

The three modules with no database dependencies at all, so nothing can be blocked here.

- **Admins** — CRUD, deactivate/reactivate/toggle-status, **async** export/import + job polling.
- **Roles & Permissions** — the **permission matrix over the 223 generated keys**, plus
  `/permissions`, `/roles/list-dropdown`.
- **Geo / Areas** — countries → states → cities, the cascading `/area/states/country/{id}` and
  `/area/cities/state/{id}` selects, `/list-dropdown`, **sync** export, `toggle-is-active`.
- **Currencies** — CRUD, `/list-dropdown`, `/activate`, `/deactivate`.

This phase establishes the pattern every later feature clones: list + filter bar + server-side
paging + create/edit + delete + toggle + permission gating + **both** export modes (Admins is
async, Geo is sync). Build Admins first and treat its list/form/detail as the reference
implementation.

Also here (cheap, unblocks nav): read `Modules/Dashboard/config/` to resolve the widget-key
registry (there is no API for it) and stub `/dashboard` with placeholder tiles. Real widget data
lands in Phase 15.

**Exit:** Admins/Roles/Geo/Currencies work end to end in light + dark + RTL; both export modes
proven; `<app-entity-select>` and `<app-permission-matrix>` are real components.

### Phase 5 — Layer 1: `Tenant`

Tenants (+ `/update-working-hours/{id}`, `/update-owners/{id}`, `toggle-is-active` via **PUT**),
Tenant Admins, Tenant Permissions & Roles, Tenant Branches, Tenant Settings
(`/settings/tenants/{id}` GET/PUT + export/import).

First phase where `tenant_id` appears as a **legitimate request-body field** (§5) and where
`<app-tenant-select>` becomes real — every later cross-tenant screen depends on it, which is
exactly why Tenant sits this early in `module_order`.

**Exit:** the tenancy surface is complete; `<app-tenant-select>` is fed by
`GET /tenants/list-dropdown` and reused as both filter and form control.

### Phase 6 — Layer 2: `Core`, `Notification`, `User`

- **Core** — `/configs` GET/PUT (+ `/tenant-terms`, `/client-terms`), Tags CRUD, Colors CRUD,
  Import Templates, and the **Presigned Upload** wiring (§6.6).
- **Notification** — inbox, `/me/notifications`, mark-as-read/mark-all, broadcast composer
  (`/send-notification`, `/{id}/resend`), `/statistics/overview`. Note this module is one of the
  **two `items[]` pagination outliers** (C1) — assert it against a real fixture here.
- **Users** — CRUD, `/tenant/{tenantId}`, `toggle-is-active`, `/restore-account`, async
  export/import. Depends on both `Admin` and `Tenant`, which is why it cannot precede Phase 5.

**Exit:** reference data caching (§6.7) is in place; the header notification bell is live behind
`NotificationTransport` (D12); presigned upload is exercised by a real form.

### Phase 7 — Layer 3: `Settings`, `Vendor`, `VendorAdmin`

- **Platform Settings** (`/settings/platform` GET/PUT) and **Feature Flags**
  (`/settings/feature-flags`, PUT `/{key}`).
- **Vendors**, **Vendor Admins**, **Vendor Roles & Permissions**.
- **Tenant-Vendors state machine** — approve / suspend / reject / pending / commission, with 422
  invalid-edge handling. This is the phase's hardest screen and the reason `Vendor` must follow
  `Tenant`.
- **Vendor Documents** (approve/reject, multipart `path`), **Vendor Payout Accounts**
  (verify/unverify, masked reference in lists), **Vendor Addresses**.

**Exit:** the full marketplace onboarding path is operable from the admin side.

### Phase 8 — Layer 4: `Category`, `Brand`, `Cms`, `Faqs`, `Seo`

Everything that hangs directly off `Tenant` and must exist before products can reference it.

Categories (tree UI, `/category/categories` — **note the module prefix**, `toggle-is-active` via
**PATCH**), Brands (server-generated slugs — never send `slug`), CMS moderation (pages /
navigation-menus / content-blocks + `/moderate`), FAQs + FAQ categories (`/reorder`), SEO
redirects and meta.

All five are cross-tenant lists: each needs the owning-tenant column and `?tenantId=` support (§5).
Categories, Brands and FAQs all use the **sync** export pattern.

**Exit:** the catalog's referenced entities and the tenant-facing content surfaces are complete.

### Phase 9 — Layers 5–6: `Product`, `Search`

Products (`/product/products` — **module prefix again**, index/show/store/update/destroy only) and
the Search Query Log (`/search/query-log`, read-only).

`Pricing` (Layer 6) has no admin surface — nothing to build.

**Exit:** cross-tenant product moderation works; product screens correctly resolve category, brand
and tax references built in Phase 8.

### Phase 10 — Layer 7: `Banner`, `FlashSale`, `Storefront`, `Review`, `Coupon`

Banners (CRUD + toggle), Flash Sales (index/show/update — moderation only), Storefront Settings,
Reviews (index/show/destroy), Coupons (CRUD + `/{id}/redemptions`, **sync** export with
`throttle:10,1`).

`Promotion` and `Wishlist` have no admin surface — nothing to build.

### Phase 11 — Layer 8: `Inventory`, `Shipping`, `Tax`, `Commission`

Inventory Balances (`/inventory/balances`, read-only), Shipments (index/show), Taxes (CRUD +
`/list-dropdown`, **sync** export, **PATCH** toggle), Commissions (index, show, `/reports`,
`/commission-adjustments` index + store).

Taxes lands here rather than with the catalog because `Tax` sits at Layer 8 in `module_order`;
Phase 9's product forms must therefore treat the tax reference as read-only lookup data until this
phase ships. Flag any product screen that needs tax editing earlier as a phase-ordering exception
before deviating.

### Phase 12 — Layer 9: `Loyalty`

`/loyalty/overview`, `/reconciliation`, `/risk-alerts`. Note the user-facing
`LoyaltyTransactionCollection` is the **second `items[]` outlier** (C1) — not on this surface, but
worth asserting if any loyalty list is added later.

`Cart` has no admin surface — nothing to build.

### Phase 13 — Layer 10: `Order`, `Wallet`, `OrderReturn`

Orders (index/show — since 079 the payload embeds the umbrella invoice link and the payments
trail; see `features/orders.md` rev 3), Wallet (`/overview`, `/reconciliation-cases` + show,
`/accounts/{id}/freeze`, `/unfreeze`), Returns (index/show).

`Wallet` follows `Order` because of the `order_wallet_payments.order_id` FK (DATA-001) — the order
detail screen must exist before wallet payments can be linked from a reconciliation case.

### Phase 14 — Layer 11: post-order, finance, and platform services

`Payment`, `Refund`, `Invoice`, `SettlementPayout`, `ShippingProvider`, `GiftCard`, `PriceList`,
`SupportTicket`, `Webhook`:

Payments (index/show, `?invoiceId=`), Invoices (index/show + the
`/invoice-sequences/integrity` diagnostics read — `Invoice` sits between `Refund` and
`SettlementPayout` in `module_order`; see `features/invoices.md`), Refunds (index/show),
Settlements & Payouts (+ `/payouts/{id}/hold`, `/release`, invoice-style statement printing),
Shipping Providers (**full CRUD** — the only writable resource in the commerce-oversight group),
Gift Cards (overview / reconciliation / security alerts), Price Lists & User Groups, Support
Tickets (+ **sync** export), Webhooks (+ deliveries, block/unblock).

### Phase 15 — Layer 12: analytics and ops

Reports (`/reports/{type}`, `POST /reports/{type}/export` → `GET /reports/exports/{jobId}` — the
**third** export variant), Dashboard widgets (real data replacing the Phase 4 placeholders,
`GET /dashboard/widgets/{key}`, one key per call), Audit Logs (+ **sync** export), and the
**Job Center** — a unified view over every async export/import job introduced from Phase 4 onward.

`RecommendationEngine` has no admin surface — nothing to build.

### Phase 16 — Hardening

Accessibility audit, performance/bundle audit, e2e coverage of critical paths, error/empty-state
sweep, `ar` completeness + RTL QA, security review (CSP, XSS, token handling), documentation
completion.

---

## 12. Testing and validation

### 12.1 Layers

| Layer       | Tool                                | Scope                                                     | Target                |
| ----------- | ----------------------------------- | --------------------------------------------------------- | --------------------- |
| Unit        | Vitest + `TestBed`                  | services, guards, interceptors, pipes, validators         | ≥ 80 % on `core/`     |
| Component   | Vitest + DOM queries                | shared components, forms, tables                          | ≥ 60 % on `shared/`   |
| Integration | Vitest + `provideHttpClientTesting` | feature service ↔ API contract                            | every feature service |
| E2E         | Playwright _(to add)_               | login, CRUD happy path, permission hiding, export polling | critical paths        |
| Contract    | codegen drift check                 | generated enums/keys vs backend source                    | CI                    |

### 12.2 Non-negotiable test cases

**Envelope (C1)**

- `data.data[]` unwraps to `Paginated.items`.
- **`data.items[]` also unwraps** — assert against a Notification-shaped fixture.
- `pagination.from`/`to` survive as `number | null`.

**Permissions (C2)**

- `permission_type: 1` grants everything, including keys absent from `permissions`.
- `permission_type: 2` respects the array; `permissions: null` grants nothing.
- Multi-segment keys (`catalog.products.publish`, `settings.platform.manage`) match exactly.

**Enums (C3)**

- An int-backed enum and a string-backed enum both round-trip.
- `OrderPaymentStatus` and `PaymentPaymentStatus` are distinct symbols; likewise
  `TenantAdminGender` / `VendorAdminGender`.
- `generate-backend-types.mjs --check` passes in CI (drift gate).

**Exports (C4)**

- Async: `202` → poll → `COMPLETED` → download.
- Async: `EXPIRED` renders a re-run action, not a download link.
- Async: `FAILED` surfaces `error`.
- Sync: `GET /export` downloads without polling; 429 shows a cooldown.

**Auth**

- Each login status maps to its message (401/400/403/429/422).
- 401 on a data endpoint triggers exactly one refresh and one replay; concurrent 401s share it.
- Session survives reload; expired token redirects to login.
- 403 does **not** log out; 404 does **not** log out.

**Cross-tenant (§5)**

- Admin create payloads **do** include `tenant_id` where the backend requires it.
- `?tenantId=` round-trips through the URL query.
- No request anywhere carries `X-Tenant-ID`.

**Upload**

- Files > 5 MB and batches > 10 are rejected client-side before a URL is requested.
- Disallowed MIME types are rejected.

### 12.3 Manual checklist per feature

Light + dark + RTL · mobile/tablet/desktop · empty/loading/error/no-permission states · 422 field
mapping · unsaved-changes prompt · pagination + sort + filter round-trip · export/import ·
keyboard-only navigation.

---

## 13. Documentation to create in this repo

| File                              | Purpose                                                                               |
| --------------------------------- | ------------------------------------------------------------------------------------- |
| `frontend-implementation-plan.md` | **This document**                                                                     |
| `README.md` (doc folder)          | Index of every feature doc with the per-surface scope statement                        |
| `README.md` (root)                | Setup, scripts, environment config, backend prerequisites                             |
| `architecture.md`                 | Layers, folder structure, data flow, decision log (D1–D12)                            |
| `design-system.md`                | Tokens, typography, component catalog, Tagus provenance + license note                |
| `api-integration.md`              | Envelope (C1), `CrudApiService`, filters, uploads, export patterns (C4), error policy |
| `authentication.md`               | Guards, token lifecycle, refresh, permission model (C2)                               |
| `cross-tenant-handling.md`        | §5 rules — when `tenant_id` is legitimate, tenant filtering, 404 contract             |
| `codegen.md`                      | How `generate-backend-types.mjs` works, when to re-run, drift check                   |
| `routing.md`                      | Route map, guard matrix, route `data` conventions                                     |
| `component-library.md`            | Shared component APIs with examples                                                   |
| `state-management.md`             | Signal patterns, caching rules                                                        |
| `i18n-rtl.md`                     | Locale switching, translation keys, RTL rules, translatable payloads                  |
| `testing.md`                      | Strategy, tooling, required cases, fixtures                                           |
| `contributing.md`                 | Branching, commits, PR checklist                                                      |
| `features/<name>.md`              | Per feature: endpoints, permissions, screens, models, enums                           |
| `CHANGELOG.md`                    | Release notes                                                                         |

---

## 14. Answers, assumptions, and remaining risks

### 14.1 Resolved questions (rev 1 → rev 2)

| #       | Question                       | Answer                                                                                                                                                 |
| ------- | ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| OPEN-1  | Vendor workspace discovery     | **Moot** — vendor portal out of scope. Bootstrap gap recorded in §3.5 for whoever builds it.                                                           |
| OPEN-2  | Which modules have live routes | **Resolved by full inventory.** The status matrix is stale; ~11 "Scaffolded" modules have live admin routes. §10 is the verified list.                 |
| OPEN-3  | Enum values                    | **129 enums, code-generated (§9.3).** 109 int, 20 string. Two name collisions (`PaymentStatus`, `Gender`) auto-prefixed. Generator built and verified. |
| OPEN-4  | Export/import job contract     | **Documented in §6.5.** `202` + `job_id`; status is the enum _name_ string; jobs expire.                                                               |
| OPEN-5  | Presigned upload               | **Documented in §6.6.** 10-min URLs, 5 MB, 10-file batches, `uploads.generate`.                                                                        |
| OPEN-6  | Token TTL                      | **30-day `ttl`, 14-day `refresh_ttl`** — backwards. Frontend builds refresh; backend fix is **PREREQ-1** (§4.3).                                       |
| OPEN-8  | Realtime                       | **None exists** — Pusher installed, zero `ShouldBroadcast` events. Polling behind `NotificationTransport` (D12).                                       |
| OPEN-9  | Impersonation                  | **Not supported** — no routes.                                                                                                                         |
| OPEN-10 | Dashboard widgets              | `GET /dashboard/widgets/{key}`, one key per call. Key registry read from `Modules/Dashboard/config/` in Phase 4.                                       |
| A2      | CORS                           | `*` origins/headers, `supports_credentials: false`. Works; production hardening flagged.                                                               |
| A6      | Pagination                     | **Corrected — C1.**                                                                                                                                    |

### 14.2 Assumptions

| #   | Assumption                                                                                                                                       |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| A1  | This dashboard serves the platform admin only; other guards get their own apps.                                                                  |
| A2  | Backend reachable at one origin per environment (CORS confirmed permissive).                                                                     |
| A3  | JWT arrives in the response body; no cookie-session option exists.                                                                               |
| A4  | The role object is the complete client-side permission source. `GET /permissions` lists _available_ keys (for the role editor), not the actor's. |
| A5  | Supported locales are `en` and `ar`.                                                                                                             |
| A7  | Only the 6 resources in §6.5-A have async export; everything else is synchronous. Verify per feature before building the button.                 |

### 14.3 Live open questions

| #          | Question                                                                                                         | Blocks  |
| ---------- | ---------------------------------------------------------------------------------------------------------------- | ------- |
| **OPEN-7** | Which ThemeForest license variant was purchased, and will this repo be public? Determines what may be committed. | Phase 0 |
| ~~**OPEN-11**~~ | **Resolved 2026-08-22.** The original D-003 premise was false because `TenantResource` already declared both relations; the controller now eager-loads `workingHours.slots` and `owners`. Tenant show supplies current values and both replace-all editors pre-fill. | — |
| **OPEN-12** | *(Tenants, spec 003 — was D-002)* Tenant deletion has no dependent-record check on the backend; cascades only `working_hours`. Client mitigates with a typed-name confirmation stating no safeguard applies; backend should add the check. | None (mitigated) |
| **OPEN-13** | *(Tenants, spec 003 — was spec OPEN-5)* The tenant list's `indexSelected()` omits `email`/`phone`/`updated_at` while `BaseTenantResource` still emits them — three permanently-null fields on every row. Add the columns to `indexSelected()` or stop advertising them. | None (frontend ships without the columns) |
| **OPEN-14** | *(Tenants)* Trading-hours range validation: `UpdateWorkingHoursRequest` checks `H:i` format and presence but not `from < to` or non-overlapping slots. Client enforces start-before-end; open-with-no-slots is also inert on the platform (see **OPEN-17**). | None (client-enforced) |
| **OPEN-15** | *(004 / B-001)* Branch list **and** detail `*Selected()` return only `['id','tenant_id']`, so `phone`, `email`, `created_at`, `updated_at` are always null. Select the columns or stop emitting them. | None (fields omitted from UI; FR-028 notes on form) |
| ~~**OPEN-16**~~ | **Resolved with OPEN-11.** Feature 004's D-003 record now preserves the false original premise and documents the eager-load correction. | — |
| **OPEN-17** | *(004 / B-002)* Platform's "slots required when open" check never fires (compares open flag as boolean while validating as 0/1 int). Fix the request rule; client already enforces it. | None (client-enforced) |
| **OPEN-18** | *(004 / B-004)* Branch controller accepts `createdBetween`/`createdBy`/`updatedBy` but `TenantBranchFilter` implements none of them — silently discarded. Implement the filters or remove them from the controller. | None (client never sends them) |
| **F005-OPEN-9** | *(005 / OPEN-9)* The current mirror's untracked base admin resource and `indexSelected()` disagree with the refreshed list contract: the resource still contains username/phone and omits self-deletion, while the controller does not select the owner/lifecycle/timestamp fields required by the row contract. Reconcile both backend layers. | None (frontend follows the requested refreshed contract) |
| **F005-OPEN-10** | *(005 / OPEN-10)* Tenant-role translated names are globally unique per locale. Scope uniqueness to `tenant_id` so different tenants can use the same role name. | None (422 surfaced as-is) |
| **F005-OPEN-11** | *(005 / OPEN-11)* Tenant-role resources discard the owning tenant even though the controller loads it. Emit `tenant_id`/tenant to remove the required-selection workaround. | None (list is selection-scoped) |
| **F005-OPEN-12** | *(005 / OPEN-12)* Tenant-admin export/import have dispatch routes but no status/download or validation-status retrieval routes. Add the three missing companions before bulk UI is enabled. | US7 deferred (D-004) |
| **F005-OPEN-15** | *(005 / OPEN-15, separate frontend work item)* Backend sorting now supports `id`/`created_at`/`updated_at`, but feature 003 strips sorting and feature 004 forbids it. Reconcile those two features without changing them under 005. | None |
| **F005-OPEN-16** | *(005 / OPEN-16)* Tenant permission keys remain opaque strings. Consider generating a dedicated union if future clients must reason about rather than only display them. | None |
| **F005-OPEN-19** | *(005 / C-009 contradiction)* The tenant permission catalogue is auth-only, but it contains permission keys rather than role entities. Both role-entity list endpoints are explicitly gated by `tenant-roles.show`, so an admin creator without that permission cannot populate the required role selector. Decide whether to add a separately authorized tenant-scoped picker endpoint or require `tenant-roles.show`. | T039 and quickstart section 6 blocked |
| ~~**F005-OPEN-20**~~ | **Resolved.** `GET /tenant-roles/all` now whitelists `search` + `tenantId` and returns `BaseTenantRoleResource`. It is the tenant-scoped role picker. *(The contradiction recorded here came from reading a stale copy of the backend mirror — see the mirror-drift note below.)* | — |
| **F005-OPEN-21** | *(005 / detail relation loading)* `TenantAdminResource` conditionally exposes tenant, created_by, and updated_by, but the current `showWith()` loads only role/address, so those declared fields are absent at runtime. | Detail tenant/audit presentation |
| **F005-OPEN-22** | *(005 / lifecycle authorization)* The activate/deactivate toggle endpoint is gated by `tenant-admins.destroy`; activation is non-destructive but must use that permission until backend authorization is split or renamed. | None (frontend matches enforced permission) |
| **F006-DEV-1** | *(006 / deviation from §6.4 line 629)* Cascading geo selects use `…/list-dropdown?countryId=` / `?stateId=` with an explicit `per_page`, **not** the parent-scoped reads this plan prescribes. `StateController::getByCountryId()` and both `CityController` equivalents pass no filters at all, so those routes accept no `search`, no `isActive` and nothing else, and cap at ten rows. The three parent-scoped routes are consequently unwired anywhere in the app. Adopt this for every later address screen, or ask backend to accept filters on the parent-scoped reads (the underlying service methods already take a `$filters` array). | None (deviation shipped and documented in `features/area.md`) |
| **F006-DEV-2** | *(006 / active-scope interaction)* Geo pickers deliberately do **not** send `isActive=1`. `app/Scopes/ActiveScope.php` exempts the `admin-api` guard, and pinning active-only would leave a record whose parent was later deactivated un-editable — `entity-select` could no longer resolve the stored id to a name and would render `#34`. Any future picker over admin-managed reference data should make the same choice. | None |
| **F006-OPEN-1** | *(006)* Cascade deletes have no dry run. Country and state deletion removes every dependent row with a message-only 200; the confirm dialog's child counts are best-effort from two `per_page=1` list reads and degrade to a count-free warning on failure. A "delete impact" endpoint would make this safe rather than careful. | None (mitigated) |
| **F006-OPEN-2** | *(006)* Geo dropdown feeds order by `created_at desc`, not by name, and the repositories' unused `listForDropdown()` helpers that would have sorted ascending are not called by the controllers. Either use them or delete them. | None (client sorts the fetched page) |
| **OPEN-23** | *(codegen / backend mirror incomplete)* The in-repo `Laravel-Multitenancy-Ecommerce-Single-DB/` checkout is **missing `Modules/Vendor`**, so `npm run gen:types` currently emits 196 keys from 41 modules while the committed `permission-keys.ts` header records 225 keys from 43 modules. Regenerating would delete every `vendors.*`, `vendor-documents.*`, `vendor-payout-accounts.*` and `tenant-vendors.*` key plus 7 vendor enums that seven live feature folders import, breaking the build. `gen:types:check` therefore fails on a clean tree. **Restore `Modules/Vendor` to the checkout before running codegen again.** | ContactMessage removal is docs-only until this is fixed; the generated enum + 5 ACL keys still ship |
| **F006-OPEN-3** | *(006)* `COUNTRIES_CACHE_{locale}` and the global `STATES_CACHE` are never invalidated by admin geo writes (5-day TTL). They feed other read paths, so a country edited here can stay stale elsewhere. | None (not a frontend-fixable cache) |
| ~~**F006-OPEN-4**~~ | **Resolved by 006.** A city's `state_id` was validated with a bare `exists:` and could belong to a different country. Now correlated in `Store`/`UpdateCityRequest`, with a feature test. | — |
| ~~**F006-OPEN-5**~~ | **Resolved by 006.** Address resources expose loaded geography relations. Branch addresses now emit nested `country`/`state`/`city` resources, eager-loaded by the admin, tenant and user branch controllers. | — |
| **CAT-OPEN-1** | *(Categories)* Depth violations return **500, not 422** — `CategoryService` throws `ValidationException` but `BaseController::handleStore/handleUpdate`'s blanket `catch (Exception)` swallows it, emitting a flat `errors[]` string array the standard 422→field-mapping path cannot consume. Let `ValidationException` propagate or re-emit a 422 with the field map. | None (client pre-checks depth from `/tree`; 500 with `errors[0]` rendered inline) |
| **CAT-OPEN-2** | *(Categories)* `/tree` validates `tenant_id` with a bare `$request->validate()` (snake_case, the only non-camelCase filter on this surface) and the surrounding `catch` converts a missing/invalid value into a **500** instead of a 422. Convert to a `BaseFormRequest` and align the parameter casing. | None (tree screen gates on tenant selection before any request) |
| **CAT-OPEN-3** | *(Categories)* Deleting a parent does not cascade or block: `parent_id` has **no FK constraint** (`create_categories_table.php` declares a bare `unsignedBigInteger`), so children are orphaned pointing at a missing id. Product-category references unverified against `Modules/Product`. | None (confirm dialog warns explicitly about orphaned children) |
| **BRAND-OPEN-1** | *(Brands)* Duplicate brand names are rejected on **create** but accepted on **update** — `UpdateBrandRequest::withValidator()` reads `route('id')` while `apiResource` registers the parameter as `{brand}`, so the check never fires (and `onUpdate => false` would make it moot anyway). Two brands in one tenant can hold the same displayed name. Fix the route parameter or accept the behaviour. | None (no client-side pre-flight — it would race) |
| **BRAND-OPEN-2** | *(Brands)* The owning tenant is never eager-loaded on the admin surface (`indexWith()`/`showWith()` = `['translations']` only), so the mandatory owning-tenant column is a client-side join against `/tenants/list-dropdown`. One-line backend fix: add `'tenant'` to both. | None (client-side join; a tenant created after the cache renders as `#id`) |
| **PROD-OPEN-1** | *(Products)* Duplicate SKU within a tenant returns **500, not 422** — uniqueness is enforced in `ProductService::ensureUniqueSkuAndSlug()` by throwing a bare `Exception`, so it can never reach the validation contract. Move it into the Store/Update requests as a tenant-scoped `Rule::unique`. | None (client surfaces a save hint on 5xx; no pre-flight — it would race) |
| **PROD-OPEN-2** | *(Products)* `{locale}.name` is `nullable` in the requests but `NOT NULL` in `product_translations` — a blank name passes validation, fails at insert, and surfaces as a 500. Add `required` on the default locale at minimum. | None (form requires both locales client-side) |
| **PROD-OPEN-3** | *(Products)* Category assignment is unreachable from the admin surface: `categories` is handled by the service but never validated by the admin requests, and `ProductResource` never renders it even though `showWith()` eager-loads it. Add `categories` to the requests + resource, or drop the eager-load. | None (`categoryId` list filter works for "what is in category X") |
| **PROD-OPEN-4** | *(Products)* Four ACL keys have no admin route — `catalog.products.publish/export/import` and `catalog.attributes.manage` — yet appear in the role editor's permission matrix while granting nothing. Either add routes or remove the keys. | Role matrix is misleading |
| ~~**ORDER-OPEN-1**~~ | **Resolved 2026-09-04.** The `order_status_history` migration now exists (`Modules/Order/Database/migrations/2026_06_20_190300_create_order_status_history_table.php`), so the both-endpoints 500 on a fresh database is gone. *(Rev 2's note stands as history: `features/orders.md` rev 1 cited a migration that did not exist at the time; rev 3 re-verified it.)* | — |
| **ORDER-OPEN-2** | *(Orders)* `show` on an unknown id returns **500, not 404**: `Admin\OrderController` does not extend `BaseController` and has no try/catch, `BaseService::findOneById()` throws a bare `\Exception`, and `bootstrap/app.php` registers no renderer for it. Breaks the platform-wide 404-not-403 contract (§4). | None — the detail page treats 404 **and** 500 as not-found |
| **ORDER-OPEN-3** | *(Orders)* `index` forwards neither `per_page` nor `sortBy`/`sortDirection` to `BaseService::getAll()`, so page size is pinned at 15 and ordering is fixed at `created_at desc, id desc`. The repository already supports both; only the controller fails to forward them. | Pager offers the single honoured size; no sortable headers |
| **ORDER-OPEN-4** | *(Orders)* `OrderResource` emits only `tenant_id` — `tenant` is neither eager-loaded nor serialized — so the mandatory owning-tenant column (§5.2) is a client-side join against `/tenants/list-dropdown`. Same one-line fix as **BRAND-OPEN-2**. | Client-side join; a tenant missing from the dropdown renders as `#id` |
| **ORDER-OPEN-5** | *(Orders)* `status_history` and `notes` bypass the Resource layer (`whenLoaded` with no wrapper), so they leak raw columns including `tenant_id` and **PHP fully-qualified class names** in `changed_by_type`/`created_by_type`, carry no `*_label`, and their shape is coupled to the migration with no Resource to review in a diff. Add `OrderStatusHistoryResource`/`OrderNoteResource`. | Types kept tolerant; FQCNs reduced to a class basename and never rendered |
| **ORDER-OPEN-6** | *(Orders)* Columns that exist but are not serialized: `orders.refunded_total`, `orders.paid_at`, `orders.coupon_id` (filterable via `?couponId=` yet invisible), and `order_items.vendor_id`. The screen shows a `partial_refund` payment status with no refunded amount, and a marketplace order's per-vendor split is invisible. | Fields omitted from the UI |
| ~~**ORDER-OPEN-7**~~ | **Resolved 2026-09-05.** `orders` now carries its own `vendor_id` (one order per vendor group, stamped at checkout) and `OrderFilter::vendorId()` matches it directly via `?vendor_id=`; the resource embeds `vendor {id, name, slug}`. *(History: the filter previously hopped through the mutable `items.product.vendor_id`, making the vendor filter approximate.)* | Vendor→orders tab is exact; Vendor column/fact added to the orders screens |
| **ORDER-OPEN-8** | *(Orders)* The Coupon module publishes no `/coupons/list-dropdown`, so `?couponId=` has no honest picker. It ships as a relationship-scope-only filter reachable from a coupon detail page. | No coupon filter control on the orders list |
| **ORDER-OPEN-9** | *(Orders)* `status`, `payment_status`, `shipping_status` and `order_addresses.type` are persisted as database-native `enum` columns, contradicting the backend's own tinyInteger convention for closed sets. Harmless today (the wire format is the string either way), but normalising them to ints would flip every generated enum on this feature from string- to int-backed. | Watch item — no client-side compensating control exists |
| **PAY-OPEN-1** | *(Payments — 079 fallout)* `invoice_id` is filterable (`PaymentFilter::invoiceId`) and is the primary ownership link for checkout payments (`order_id` is NULL on them), but `Admin\PaymentResource` does not serialize it — a payment row cannot display or link its invoice, and the invoice→payment link is one-directional. Add the field (plus optionally an `invoice:id,invoice_number` embed). Related: the order detail's embedded `payments[]` is `hasMany(order_id)`, so umbrella payments never appear in it — the screen labels those orders "paid via invoice" instead. | `features/payments.md` Constraint 6 |
| **INV-OPEN-1** | *(Invoices — 079 surface)* `InvoiceFilter` has **no `tenantId` method** — the only cross-tenant oversight list without the standard tenant narrowing filter (§5.2). Rows carry `tenant_id`, so the owning-tenant column still renders; the screen ships without the tenant filter control until the backend adds the method. Also: the buyer is a bare `user_id` (no name/email serialized) and the admin guard exposes `pdf_ready` with no `/pdf` download route — both deliberate-reading gaps, noted in `features/invoices.md`. | Invoice screens build without the tenant filter; buyer column joins client-side |
| **SHIP-OPEN-1** | *(Shipments — **blocker**)* The admin controller's constructor applies `adminPermission:shipments.show` (`ShipmentController.php:23`), but **no `adminPermission` middleware alias is registered anywhere** (`bootstrap/app.php:57` registers only `permission`) — resolving either admin route throws, so both endpoints 500 for every caller. Backend fix: use the standard `permission:` alias. | Whole feature blocked (`features/shipments.md`) |
| **SHIP-OPEN-2** | *(Shipments)* `show` does not override `showWith`, so the detail payload eager-loads only `['tenant']` while `index` loads `tenant, shippingMethod, vendor, events` — the detail is **thinner** than the list row. Add the eager-load override. | Detail timeline needs list-row hydration |
| **SHIPPROV-OPEN-1** | *(Shipping Providers — **blocker**)* `Admin\ShippingProviderController` extends `BaseController` without overriding `indexWith`/`showWith`, so the base default `['tenant']` eager-load applies — but `ShippingProvider` deliberately has **no `tenant()` relation** (global registry). `RelationNotFoundException` is swallowed by the blanket `catch (Exception)` → **index and show 500 on every call**. Override both to `[]`. | Whole feature blocked (`features/shipping-providers.md`) |
| **SHIPPROV-OPEN-2** | *(Shipping Providers)* `update`/`destroy` on an unknown id return **500, not 404** — the repository `findOrFail` is swallowed into `false`, so the service throws "Failed to update/delete", which `handleNotFoundException` does not recognise. Edit screens must treat a 500 after a successful GET as "record vanished — refresh". | None (client-compensated) |
| **SETTLE-OPEN-1** | *(Settlements & Payouts)* `PayoutCollection`/`SettlementCollection` paginate under **`meta{}`** instead of `pagination{}`, with no `from`/`to` — a third envelope shape beyond C1's two. Extend `ApiClient::toPaginated()` before building the screens. | Normalizer update required |
| **INV2-OPEN-1** | *(Inventory Balances)* Pagination param is **`perPage`** (camelCase, default 15) and the collection emits `pagination{total, count, per_page, current_page, total_pages}` — no `per_page` snake key, no `last_page`/`from`/`to`. Per-service query-param override + tolerant `Paginated<T>` required. | None (client-compensated) |
| **AUDIT-OPEN-1** | *(Audit Logs)* `GET /audit-logs/export` returns **JSON in the response envelope, capped at 10,000 rows** — not a file download, not a job. It matches neither §6.5 pattern. Either stream a CSV or rename; the frontend must not render a download button. | Export affordance is "load as JSON" |
| **NOTIF-OPEN-1** | *(Notifications)* `NotificationResource::recipients_count` reads `$this->recipients_count ?? 0` while the query supplies `users_count` — broadcast recipient counts can render as 0. Align the count key. | Feature ships without relying on the count |

### 14.4 Risks

| Risk                                                                                | Impact        | Mitigation                                                                                                                      |
| ----------------------------------------------------------------------------------- | ------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| **Backend doc drift** — four verified contradictions already found                  | High          | Treat `Modules/*/routes/*.php` as ground truth; codegen for enums/keys; contract tests; per-feature docs record exact endpoints |
| **Scope** — 58 features, 377 endpoints                                              | High          | Strict phase order; one CRUD blueprint (Phase 4) cloned everywhere; schematic for feature scaffolds                             |
| **Irregular resource shapes** — module prefixes, PATCH vs PUT, index-only resources | Medium        | §6.3 warning; verify the route file per feature; never assume uniform CRUD                                                      |
| **Two export patterns** silently mixed up                                           | Medium        | `mode` input on `<app-export-button>` makes it explicit at the call site                                                        |
| **Long-lived token in `localStorage`**                                              | Medium        | PREREQ-1 (short TTL), strict CSP, no `innerHTML` of server data, sanitize rich text                                             |
| **Tagus↔Angular 22 port cost**                                                      | Medium        | Port design, rewrite behavior with signals; never copy demo data or client-side table logic                                     |
| **Bundle size** — Material + charts + editor                                        | Medium        | Lazy features; ApexCharts only; one editor; CI budget checks                                                                    |
| **Permission-key typos**                                                            | Medium        | Generated union type; never inline string literals                                                                              |
| **RTL/Arabic regressions**                                                          | Medium        | RTL is a QA lane throughout, not a final pass                                                                                   |
| **Zoneless + third-party libs** (`ngx-scrollbar`, editors)                          | Low–Medium    | Validate each in Phase 0; drop or wrap anything that misbehaves                                                                 |
| **Production CORS `*`**                                                             | Low (backend) | Flagged for the backend team                                                                                                    |

---

### Relationship navigation contract follow-up (2026-09-02)

- **REL-1 resolved:** Product admin show now serializes complete category ID/name summaries and
  eager-loads their translations for the Categories tab.
- **REL-2 resolved:** Flash-sale admin show now serializes its sale rows with distinct variant and
  product identifiers, translated product names, decimal-string prices, and stock fields.
- Both fixes are limited to the in-repo admin controllers/resources and are preserved in
  `documentation/backend-patches/relationship-read-projections.patch`; deploy them with the UI.

### Invoice-based payments follow-up (2026-09-04, backend spec `079-multi-vendor-checkout`)

Backend source was re-verified against this plan and the commerce feature docs; what changed and
where it is recorded:

- **New admin surface — Invoices** (read-only, 3 endpoints incl. the sequence-integrity
  diagnostics read): §3.4, §6.3, §10, Phase 14, and `features/invoices.md`'s new Admin section.
  Registered gaps: no `?tenantId=` filter (INV-OPEN-1), bare `user_id` buyer, `pdf_ready` with no
  admin download route.
- **Order payload grew** — every row now carries `invoice_id` + `invoice_number` + a `currency`
  object; `show` adds a `payments[]` trail (`PaymentResource`). Recorded in
  `features/orders.md` rev 3, including the umbrella caveat: an order's embedded `payments[]`
  never contains the checkout payment that paid it (that payment is invoice-level, `order_id`
  NULL). The `order_status_history` migration gap (**ORDER-OPEN-1**) is resolved.
- **Payments** gained the `?invoiceId=` filter and an invoice-aware `userId` filter
  (`features/payments.md` rev 2); the resource's missing `invoice_id` is **PAY-OPEN-1**.
- **Refunds admin surface is unchanged** — one `order_id` per refund, no invoice/credit-note link
  (noted in `features/refunds.md`); the invoice-aware refund legs live on the tenant guard only.
- Phase counts in §10 still reconcile with the Postman collection: **58 folders / 377 requests**
  (the Invoices folder was already counted in the 377).

### Checkout orchestration relocated to `Modules/Invoice` (2026-09-05)

Checkout moved out of `Modules/Order` into `Modules/Invoice`: its unit of work is the umbrella
**invoice**, which issues one invoice, creates that invoice's N vendor-split child orders, and
initiates payment against the invoice.

- **No admin-api change and no client migration.** `POST /api/user/v1/checkout` (out of scope
  here — buyer guard) keeps its URI, route name `user-api.checkout`, request body,
  mandatory `Idempotency-Key` header, `data = {invoice, payment|null}` response and 201/200/422/503
  status codes. The two admin order endpoints and every admin resource shape are untouched.
- Checkout response `message` strings now resolve from renamed keys —
  `invoice::app.checkout.success`, `invoice::app.checkout.payment-unavailable`,
  `invoice::app.checkout.idempotency-key-required` (English text unchanged). Reinforces the
  existing rule to branch on `statusCode`, never on `message`.
- Two additive out-of-scope-guard changes recorded in `features/invoices.md`: the buyer invoice
  **list** now embeds `orders[]` (previously detail-only), and vendor order reads now return only
  the calling vendor's own `items[]` while order-level totals still cover the whole child order.

### Per-order tender allocation (backend `ce6e521b`, 2026-09-05)

Checkout now splits the buyer's cart-level **gift-card / wallet / loyalty** authorisations into
per-order legs, proportional to each vendor order's payable remainder and exact to the cent.
Previously all three tenders attached to the first vendor group's order only.

- **No admin-api shape change.** `OrderResource` still returns the same ten money strings; the
  difference is that `gift_card_total` / `wallet_total` / `external_payment_due` are now
  meaningful on **every** child order, so the tender-breakdown panel stops showing a
  misleading `0.00` on sibling orders (`features/orders.md`).
- **Two generated enums gained a case** — `WalletHoldStatus.SPLIT = 5` and
  `LoyaltyReservationStatus.SPLIT = 5` (terminal state of a parent hold/reservation that
  was divided). Regenerated via `bun run gen:types`; `gen:types:check` passes. No admin
  screen renders either enum today, so nothing else changed. The C3 counts are now
  131 enums (110 int / 21 string); permission keys are unchanged at 222.
- Embedded backend reference (`Laravel-Multitenancy-Ecommerce-Single-DB/`) fast-forwarded
  `a0599524` → `ce6e521b`, which also brings in the Invoice-module checkout relocation
  (rev 4.1) so the reference and this plan now agree.

### Order-level vendor ownership (backend `orders.vendor_id`, 2026-09-05)

The `orders` table gained a nullable `vendor_id` FK → `vendors` (`nullOnDelete`, indexed with
`tenant_id`), stamped by checkout from the vendor group (`NULL` = tenant/platform-owned products).

- **Admin-api shape change (additive).** `OrderResource` now serialises `vendor_id` and an
  embedded `vendor {id, name, slug}` object on list and show (`vendor` is eager-loaded on both).
  `GET /orders` accepts `?vendor_id=` (`vendorId` alias), matched on `orders.vendor_id`.
- **Orders feature:** Vendor column on the list, vendor fact on the detail, `vendor_id` filter
  control backed by the existing vendor picker; both link to `/vendors/:id` via
  `<app-entity-link type="vendor">` (`features/orders.md` rev 3.2).
- **Relationship navigation:** the Vendor → Orders tab now scopes with `vendor_id` and is
  audit-grade — **ORDER-OPEN-7 resolved** (`features/relationship-navigation.md`,
  `features/vendors.md`).
- No enum or permission changes.

### Feature-doc coverage completion (2026-09-04)

Every admin-api feature in §10 now has a verified doc — see [`README.md`](README.md) for the
index. The sixteen docs added in this pass (shipments, inventory, shipping-providers,
settlements, wallet, gift-cards, price-lists, platform-settings, notifications, audit-logs,
webhooks, search-query-log, reports, dashboard-widgets, reviews, storefront-settings) surfaced
**two backend blockers** — **SHIP-OPEN-1** and **SHIPPROV-OPEN-1** (both surfaces 500 on every
request; see §14.3) — plus three pagination-shape variants that `ApiClient` must tolerate before
the finance screens are built (**SETTLE-OPEN-1**, **INV2-OPEN-1**, and the partial-pagination
lists in `wallet.md`/`loyalty.md`).


## 15. Definition of done (per feature)

- [ ] Routes registered with `permission` + `breadcrumb` data and guarded
- [ ] Feature API service extends `CrudApiService` with typed model, filters, payload — **path and
      verbs verified against the module's route file**
- [ ] List screen: server-side pagination, sort, filter bar, empty/loading/error states
- [ ] Cross-tenant lists show an owning-tenant column and support `?tenantId=`
- [ ] Create/edit: reactive form, 422 mapping, unsaved-changes guard, translatable inputs where
      the backend model is translatable, `tenant_id` collected where the backend requires it
- [ ] Destructive actions behind `ConfirmDialog`
- [ ] Every action gated by `*appHasPermission` with a **generated** key
- [ ] Enums rendered via `status-chip`/`enumLabel` from **generated** enums — no literals
- [ ] Export wired with the **correct mode** (async job polling vs sync download)
- [ ] UX audit and focused polish completed using §8.7; keyboard, touch, long bilingual content,
      and reduced motion checked; actual visual evidence or verification limits recorded
- [ ] Verified in light + dark + RTL, mobile + desktop
- [ ] Unit tests for the service; component tests for list and form
- [ ] `documentation/features/<name>.md` written
- [ ] No `X-Tenant-ID` header anywhere

---

## 16. Immediate next steps

1. Answer **OPEN-7** (license variant / repo visibility).
2. Raise **PREREQ-1** with the backend: shorten `JWT_TTL`, make `refresh_ttl` exceed `ttl`.
3. Execute **Phase 0** — mechanical, unblocks everything.
4. Build **Phase 1**, ending with `generate-backend-types.mjs` and committed generated types.
5. Use Phase 4's Admins screen as the reference CRUD implementation every later feature clones.
6. When adding a feature not listed in §11, place it by looking up its module in the backend's
   `module_order` array — not by where it appears in the sidebar. If the module is absent from
   `module_order`, that is a backend gap; raise it rather than guessing a phase.
