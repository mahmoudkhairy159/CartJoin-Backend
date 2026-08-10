# ContactMessage Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active — code-verified 2026-07-03 (routes, models, ACL).

**Namespace**: `Modules\ContactMessage`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php`
**Priority**: P2 — promotions & content phase

## Responsibility

Manages inbound User inquiries submitted by authenticated customers.
Tenant admin staff and platform admins can review messages, update their status,
attach feedback, and delete them. Messages are strictly tenant-scoped.

## Architecture

Follows the `BaseModule` layering used across the codebase:

```
Controller
  └── ContactMessageServiceInterface (DI-bound in ContactMessageServiceProvider)
        └── ContactMessageService (extends BaseService)
              └── ContactMessageRepository (extends CustomBaseRepository)
                    └── Model (Filterable + int-backed status enum)
```

### Key Classes

| Layer | Class |
|---|---|
| Interface | `ContactMessageServiceInterface` (extends `BaseServiceInterface`; adds `updateStatus`) |
| Service | `ContactMessageService` (extends `BaseService`) |
| Repository | `ContactMessageRepository` (extends `CustomBaseRepository`; `fileFields(): []`) |
| Model | `ContactMessage`, `ContactMessageReply` |
| Filter | `ContactMessageFilter` (EloquentFilter) |
| Export | `ContactMessageReportExport` (extends `BaseExportFile`) |
| Enum | `ContactMessageStatus` (int-backed: `NEW=1`, `IN_REVIEW=2`, `REPLIED=3`, `CLOSED=4`) |
| Form Requests | `Admin\ContactMessages\UpdateContactStatusRequest`, `Tenant\ContactMessages\UpdateContactStatusRequest`, `User\ContactMessages\StoreContactMessageRequest` |

### Controllers

- **Admin** (`Admin\ContactMessageController`, `Admin\Reports\ContactMessageReportController`) extend `BaseController` and use `handleIndex` / `handleShow` / `handleDestroy`. `updateStatus` calls `ContactMessageService::updateStatus()` which stamps the polymorphic `updated_by_id`/`updated_by_type` pair.
- **Tenant** (`Tenant\ContactMessageController`) extends `BaseController`, force-scopes every query to the auth tenant's `tenant_id` via `indexFilters()` + `requireTenantOwnership()`. Cross-tenant access returns **404, never 403** (Constitution Principle I).
- **User** (`User\ContactMessageController`) extends plain `Controller` + `ApiResponseTrait`; authenticated users can list their own messages, submit new ones, and view their own (ownership check → 404 on mismatch).

## ACL Permission Keys (`config/acl.php`)

```
contact-messages.show
contact-messages.update
contact-messages.destroy
reports.contact-messages.show
reports.contact-messages.export
```

## API Endpoints

### Admin (`admin-api` guard, auth + `permission:` middleware)

```
GET    /api/admin/v1/contact-messages                  index   (filters: search, status, userId, tenantId, assignedToId, dateRange)
GET    /api/admin/v1/contact-messages/{id}             show
PATCH  /api/admin/v1/contact-messages/{id}/update-status updateStatus  { status, feedback?, assigned_to_id? }
DELETE /api/admin/v1/contact-messages/{id}             destroy

# Reports
GET    /api/admin/v1/reports/contact-messages          index   (paginated report)
GET    /api/admin/v1/reports/contact-messages/export   export  (Excel download)
```

### Tenant (`tenant-api` guard, auth + `tenantPermission:` middleware, tenant-scoped)

```
GET    /api/tenant/v1/contact-messages                 index   (filters: search, status, userId, dateRange — tenant-forced)
GET    /api/tenant/v1/contact-messages/{id}            show
PATCH  /api/tenant/v1/contact-messages/{id}/update-status updateStatus  { status, feedback? }
DELETE /api/tenant/v1/contact-messages/{id}            destroy
```

### User (`user-api` guard, auth required — submission requires an authenticated customer)

```
GET    /api/user/v1/contact-messages                   index   (own messages only)
POST   /api/user/v1/contact-messages                   store   { name, phone, message, email?, subject? }
GET    /api/user/v1/contact-messages/{id}              show    (own message only — 404 otherwise)
```

## Business Rules

- `tenant_id`, `user_id`, and `ip_address` are auto-resolved on submission (never from the request body for tenant context).
- On submission the `status` is forced to `ContactMessageStatus::NEW` (`1`).
- `updateStatus` stamps the polymorphic `updated_by_id`/`updated_by_type` pair with the authenticated admin (`Admin::class`) or tenant admin (`TenantAdmin::class`).
- Cross-tenant and cross-user access returns **404, never 403** (existence is not enumerable).
- The `status` field is an int-backed enum (`ContactMessageStatus`); API responses expose `status` (int) and `status_label` (translated string).

## Database Tables

### `contact_messages`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `user_id` | bigint unsigned | nullable |
| `name` | varchar | nullable |
| `email` | varchar | nullable |
| `phone` | varchar | nullable |
| `subject` | varchar | nullable |
| `message` | text | nullable |
| `status` | tinyInteger | default `1`; 1=new, 2=in_review, 3=replied, 4=closed |
| `assigned_to_id` | bigint unsigned | nullable; FK → admins (set by Admin surface only) |
| `ip_address` | varchar | nullable |
| `feedback` | text | nullable |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs); `Admin::class` or `TenantAdmin::class` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, status)`, `INDEX(tenant_id, created_at)`, `INDEX(tenant_id, user_id)`

---

### `contact_message_replies`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `contact_message_id` | bigint unsigned | — |
| `replier_id` | bigint unsigned | nullable (nullableMorphs) |
| `replier_type` | varchar | nullable (nullableMorphs) |
| `body` | text | — |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(contact_message_id)`

> The `contact_message_replies` table and `ContactMessageReply` model exist for the reply workflow. Dedicated reply/assign API endpoints are **not yet wired**; status/feedback updates are the currently implemented management path.

## Dependencies

`BaseModule`, `Tenant`, `User`, `Admin`

## Tenancy Ownership (Feature 077)

Contact messages are `T`; replies are `P→T` through their message.
