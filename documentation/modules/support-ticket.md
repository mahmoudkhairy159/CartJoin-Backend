# Support Ticket Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Core\App\SupportTicket`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 - User and marketplace operations support

## Responsibility

Tracks support requests from Users, tenant staff, vendor admins, and platform operators. Tickets may relate to orders, returns, payments, vendor onboarding, catalog moderation, or technical incidents.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `SupportTicket` | `support_tickets` | `tenant_id`, `creator_type`, `creator_id`, `assigned_type`, `assigned_id`, `status`, `priority` |
| `SupportTicketMessage` | `support_ticket_messages` | `tenant_id`, `ticket_id`, `author_type`, `author_id`, `body` |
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
| `status` | varchar | default `submitted` |
| `priority` | varchar | default `normal` |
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
| `visibility` | enum(public, internal) | default `public` |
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
| `visibility` | enum(public, internal) | default `public` |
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

---

## Rules

- Users can see only their own tenant-scoped tickets.
- Vendor admins can see only tickets involving their vendor and current tenant.
- Platform admins can view cross-tenant tickets for abuse, incidents, and escalations.
- Private internal notes are hidden from Users and vendors.

## TODOs

- [ ] Add SLA timers and escalation rules.
- [ ] Add ticket linking to order, return, refund, and vendor application records.
- [ ] Add notification templates for ticket updates.
