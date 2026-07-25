# API Contract: SupportTicket Module Audit

## User surface (`api/user/v1`) — MODIFIED

| Route | Change |
|---|---|
| `POST /support-tickets` | Now resolves `tenant_id` from `X-Tenant-Id` header (or `tenant_id` query fallback) before creation |

## User surface (`api/user/v1`) — NEW

| Route | Description |
|---|---|
| `GET /support-tickets/{id}/messages` | Own ticket's public messages only |
| `POST /support-tickets/{id}/messages` | `{body}` — always created as `visibility = public` |

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /support-tickets/{id}/messages` | `tenantPermission:support-tickets.show` | All visibilities |
| `POST /support-tickets/{id}/messages` | `tenantPermission:support-tickets.update` | `{body, visibility}` |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /support-tickets/{id}/messages` | `permission:support-tickets.show` | All visibilities |
| `POST /support-tickets/{id}/messages` | `permission:support-tickets.update` | `{body, visibility}` |

## Response shape

`SupportTicketMessageResource` exposes `author` (resolved display name),
`body`, `visibility` (label), `created_at`. The User-facing collection
filters out `internal`-visibility rows entirely, not just masking them.
