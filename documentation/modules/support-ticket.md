# Support Ticket Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active — code-verified 2026-07-03 (routes, models, ACL).

**Namespace**: `Modules\SupportTicket`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php`
**Priority**: P1 — User and marketplace operations support

## Responsibility

Tracks support requests from Users, tenant staff, and platform operators. Tickets
may relate to orders, returns, payments, vendor onboarding, catalog moderation, or
technical incidents. Messages, attachments, and links provide a threaded workflow.

## Architecture

Follows the `BaseModule` layering used across the codebase:

```
Controller
  └── SupportTicketServiceInterface (DI-bound in SupportTicketServiceProvider)
        └── SupportTicketService (extends BaseService)
              └── SupportTicketRepository (extends CustomBaseRepository)
                    └── Model (Filterable + int-backed status/priority enums)
```

### Key Classes

| Layer | Class |
|---|---|
| Interface | `SupportTicketServiceInterface` (extends `BaseServiceInterface`; adds `getByCreator`) |
| Service | `SupportTicketService` (extends `BaseService`) |
| Repository | `SupportTicketRepository` (extends `CustomBaseRepository`; `fileFields(): ['image' => 'image']`) |
| Model | `SupportTicket`, `SupportTicketMessage`, `SupportTicketAttachment`, `SupportTicketLink` |
| Filter | `SupportTicketFilter`, `SupportTicketMessageFilter`, `SupportTicketAttachmentFilter`, `SupportTicketLinkFilter` (EloquentFilter) |
| Export | `SupportTicketReportExport` (extends `BaseExportFile`) |
| Enum | `SupportTicketStatus` (int: `SUBMITTED=1`, `REVIEWING=2`, `RESOLVED=3`, `REJECTED=4`), `SupportTicketPriority` (int: `LOW=1`, `NORMAL=2`, `HIGH=3`, `URGENT=4`), `SupportTicketVisibility` (int: `PUBLIC=1`, `INTERNAL=2`) |
| Form Requests | `Admin\SupportTickets\UpdateSupportTicketRequest`, `Tenant\SupportTickets\UpdateSupportTicketRequest`, `User\SupportTickets\StoreSupportTicketRequest` |

### Controllers

- **Admin** (`Admin\SupportTicketController`) extends `BaseController`; uses `handleIndex` / `handleShow` / `handleUpdate` / `handleExport`. On update, the service stamps `reviewed_by` / `reviewed_at` when a response or status is supplied.
- **Tenant** (`Tenant\SupportTicketController`) extends `BaseController`, force-scopes every query to the auth tenant's `tenant_id` via `indexFilters()` + `requireTenantOwnership()`. Cross-tenant access returns **404, never 403** (Constitution Principle I).
- **User** (`User\SupportTicketController`) extends plain `Controller` + `ApiResponseTrait`; authenticated users list their own tickets via `getByCreator(User::class, auth id)`, submit new tickets (with optional image upload), and view their own (ownership check → 404 on mismatch).

## ACL Permission Keys (`config/acl.php`)

```
support-tickets.show
support-tickets.update
support-tickets.export
```

## API Endpoints

### Admin (`admin-api` guard, auth + `permission:` middleware)

```
GET    /api/admin/v1/support-tickets                index   (filters: search, status, priority, tenantId, creatorType, creatorId, assignedType, assignedId, reviewedBy, dateRange)
GET    /api/admin/v1/support-tickets/export         export  (Excel download)
GET    /api/admin/v1/support-tickets/{id}           show
PUT    /api/admin/v1/support-tickets/{id}           update  { subject?, response?, status?, priority?, assigned_id?, assigned_type? }
PATCH  /api/admin/v1/support-tickets/{id}           update
```

### Tenant (`tenant-api` guard, auth + `tenantPermission:` middleware, tenant-scoped)

```
GET    /api/tenant/v1/support-tickets               index   (filters: search, status, priority, creatorType, creatorId, dateRange — tenant-forced)
GET    /api/tenant/v1/support-tickets/{id}          show
PUT    /api/tenant/v1/support-tickets/{id}          update  { response?, status?, priority? }
PATCH  /api/tenant/v1/support-tickets/{id}          update
```

### User (`user-api` guard, auth required)

```
GET    /api/user/v1/support-tickets                 index   (own tickets via getByCreator)
POST   /api/user/v1/support-tickets                 store   { subject, description, priority?, image? (multipart) }
GET    /api/user/v1/support-tickets/{id}            show    (own ticket only — 404 otherwise)
```

## Rules

- `tenant_id`, `creator_type`, and `creator_id` are resolved from auth context on submission (never the request body for tenant context).
- On submission, `status` defaults to `SupportTicketStatus::SUBMITTED` (`1`) and `priority` defaults to `SupportTicketPriority::NORMAL` (`2`).
- Updating a ticket with a `response` or `status` stamps `reviewed_by` (auth id) and `reviewed_at` (now).
- Internal messages/attachments (`visibility = 2`) are hidden from Users; the user-facing resource does not expose them.
- Cross-tenant and cross-user access returns **404, never 403** (existence is not enumerable).
- `status`/`priority` are int-backed enums; API responses expose the int value plus a translated `*_label`.
- Image uploads go to the `support_tickets` directory (handled by `UploadFileTrait`).

## Models

| Model | Table | Key Fields |
|---|---|---|
| `SupportTicket` | `support_tickets` | `tenant_id`, `subject`, `description`, `image`, `creator_type`, `creator_id`, `assigned_type`, `assigned_id`, `status`, `priority`, `response`, `reviewed_by`, `reviewed_at` |
| `SupportTicketMessage` | `support_ticket_messages` | `tenant_id`, `ticket_id`, `author_type`, `author_id`, `body`, `visibility` |
| `SupportTicketAttachment` | `support_ticket_attachments` | `tenant_id`, `ticket_id`, `support_ticket_message_id`, `disk`, `path`, `file_name`, `mime_type`, `size`, `visibility` |
| `SupportTicketLink` | `support_ticket_links` | `tenant_id`, `ticket_id`, `linkable_type`, `linkable_id`, `relation` |

## Database Tables

### `support_tickets`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | nullable; FK → tenants, cascade |
| `subject` | varchar | — |
| `description` | text | nullable |
| `image` | varchar | nullable |
| `creator_id` | bigint unsigned | nullable (nullableMorphs) |
| `creator_type` | varchar | nullable (nullableMorphs) |
| `assigned_id` | bigint unsigned | nullable (nullableMorphs) |
| `assigned_type` | varchar | nullable (nullableMorphs) |
| `status` | tinyInteger | default `1`; 1=submitted, 2=reviewing, 3=resolved, 4=rejected |
| `priority` | tinyInteger | default `2`; 1=low, 2=normal, 3=high, 4=urgent |
| `response` | text | nullable |
| `reviewed_by` | bigint unsigned | nullable |
| `reviewed_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, status)`, `INDEX(priority)`

---

### `support_ticket_messages`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | nullable; FK → tenants, cascade |
| `ticket_id` | bigint unsigned | FK → support_tickets, cascade |
| `author_id` | bigint unsigned | nullable (nullableMorphs) |
| `author_type` | varchar | nullable (nullableMorphs) |
| `body` | text | — |
| `visibility` | tinyInteger | default `1`; 1=public, 2=internal |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, ticket_id)`

---

### `support_ticket_attachments`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | nullable; FK → tenants, cascade |
| `ticket_id` | bigint unsigned | FK → support_tickets, cascade |
| `support_ticket_message_id` | bigint unsigned | nullable; FK → support_ticket_messages, set null |
| `disk` | varchar | default `public` |
| `path` | varchar | — |
| `file_name` | varchar | nullable |
| `mime_type` | varchar | nullable |
| `size` | bigint unsigned | default `0` |
| `visibility` | tinyInteger | default `1`; 1=public, 2=internal |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, ticket_id)`

---

### `support_ticket_links`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | nullable; FK → tenants, cascade |
| `ticket_id` | bigint unsigned | FK → support_tickets, cascade |
| `linkable_id` | bigint unsigned | nullable (nullableMorphs) |
| `linkable_type` | varchar | nullable (nullableMorphs) |
| `relation` | varchar | nullable (e.g. "order", "refund") |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, ticket_id)`

## TODOs

- [ ] Wire dedicated message/attachment/link API endpoints (threaded conversation + file upload).
- [ ] Add SLA timers and escalation rules.
- [ ] Add notification templates for ticket updates.
- [ ] Add vendor-api surface if vendors need to manage their own tickets.

## Dependencies

`BaseModule`, `Tenant`, `User`, `Admin`
