# Support Ticket Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Core\App\SupportTicket`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`, `auth:api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `api.php`
**Priority**: P1 - customer and marketplace operations support

## Responsibility

Tracks support requests from customers, tenant staff, vendor admins, and platform operators. Tickets may relate to orders, returns, payments, vendor onboarding, catalog moderation, or technical incidents.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `SupportTicket` | `support_tickets` | `tenant_id`, `creator_type`, `creator_id`, `assigned_type`, `assigned_id`, `status`, `priority` |
| `SupportTicketMessage` | `support_ticket_messages` | `tenant_id`, `ticket_id`, `author_type`, `author_id`, `body` |
| `SupportTicketAttachment` | `support_ticket_attachments` | `tenant_id`, `ticket_id`, `media_id`, `visibility` |
| `SupportTicketLink` | `support_ticket_links` | `tenant_id`, `ticket_id`, `linkable_type`, `linkable_id` |

## Rules

- Customers can see only their own tenant-scoped tickets.
- Vendor admins can see only tickets involving their vendor and current tenant.
- Platform admins can view cross-tenant tickets for abuse, incidents, and escalations.
- Private internal notes are hidden from customers and vendors.

## TODOs

- [ ] Add SLA timers and escalation rules.
- [ ] Add ticket linking to order, return, refund, and vendor application records.
- [ ] Add notification templates for ticket updates.
