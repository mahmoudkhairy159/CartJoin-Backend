# ContactMessage Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\ContactMessage`
**Guards**: `auth:admin`, `auth:tenant-admin`, public
**Route files**: `admin-api.php`, `tenant-api.php`, `public-api.php`
**Priority**: P2 — build in the promotions & content phase; extends Core's contact_messages

## Responsibility

Manages inbound User inquiries submitted through the public storefront
contact form. Extends the base `contact_messages` table in Core with an
assignment and reply workflow: tenant admin staff can be assigned to messages,
add internal replies, and track message status through to resolution.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `ContactMessage` | `contact_messages` | `tenant_id`, `user_id` (nullable), `name`, `email`, `phone`, `subject`, `message`, `status` (new\|in_review\|replied\|closed), `assigned_to_id`, `ip_address` |
| `ContactMessageReply` | `contact_message_replies` | `contact_message_id`, `replier_id`, `replier_type`, `body` |

> `ContactMessage` reuses and extends Core's `contact_messages` table.
> The `ContactMessageReply` table is new and added by this module's migration.

## Services & Contracts

| Interface | Implementation |
|---|---|
| `ContactMessageServiceInterface` | `ContactMessageService` |

### Key Service Methods
- `list(array $filters): LengthAwarePaginator` — tenant-scoped, filterable by status
- `create(array $data): ContactMessage` — public submission; auto-resolves tenant from context
- `assign(ContactMessage $message, int $adminId): ContactMessage`
- `reply(ContactMessage $message, string $body, $replier): ContactMessageReply` — fires `ContactMessageReplied` event
- `updateStatus(ContactMessage $message, string $status): ContactMessage`
- `close(ContactMessage $message): ContactMessage`

## ACL Permission Keys (`config/acl.php`)

```
contact_messages.show
contact_messages.assign
contact_messages.reply
contact_messages.update_status
contact_messages.destroy
```

## API Endpoints

```
// Admin surface (cross-tenant view)
GET              /api/admin/contact-messages
GET              /api/admin/contact-messages/{message}

// Tenant admin surface
GET              /api/tenant/contact-messages
GET              /api/tenant/contact-messages/{message}
PUT              /api/tenant/contact-messages/{message}        (update status)
POST             /api/tenant/contact-messages/{message}/assign { admin_id }
POST             /api/tenant/contact-messages/{message}/reply  { body }
DELETE           /api/tenant/contact-messages/{message}

// Public surface (unauthenticated submission)
POST             /api/public/contact-messages   { name, email, phone, subject, message }
```

## Business Rules

- `tenant_id` is auto-resolved from middleware context on public submission
- `ip_address` is captured for spam detection
- An assignment dispatches a `database` + `push` notification to the assigned admin
- A reply dispatches an email to the submitter and updates `status = replied`
- Closing a message sets `status = closed`

## Events

| Event | Fired When | Listener Action |
|---|---|---|
| `ContactMessageCreated` | Public form submitted | Notify tenant admin (database + push) |
| `ContactMessageAssigned` | Message assigned to admin | Notify assigned admin |
| `ContactMessageReplied` | Admin adds a reply | Send reply email to User |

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
| `status` | enum(new, in_review, replied, closed) | default `new` |
| `assigned_to_id` | bigint unsigned | nullable; soft ref to tenant_admins |
| `ip_address` | varchar | nullable |
| `feedback` | text | nullable |
| `updated_by` | bigint unsigned | nullable; FK → admins, set null |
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

## Dependencies

`Core`, `Tenant`, `User`, `Notification`
