# API Contract: MarketplaceOperations Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /marketplace/moderation-queue` | `tenantPermission:marketplace.moderate` | Own tenant's pending items |
| `POST /marketplace/moderation-queue/{id}/approve` | `tenantPermission:marketplace.moderate` | Optimistic-lock checked |
| `POST /marketplace/moderation-queue/{id}/reject` | `tenantPermission:marketplace.moderate` | `{reason}` |
| `GET /marketplace/disputes` | `tenantPermission:marketplace.disputes.manage` | Own tenant's disputes |
| `POST /marketplace/disputes/{id}/resolve` | `tenantPermission:marketplace.disputes.manage` | `{resolution_type, note}` |
| `GET /marketplace/sla-breaches` | `tenantPermission:marketplace.sla.view` | Own tenant |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /marketplace/moderation-status` | `vendorPermission:marketplace.moderate.view` | Own submissions only, read-only |
| `GET /marketplace/disputes` | `vendorPermission:marketplace.disputes.view` | Disputes they're party to, read-only |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /marketplace/disputes` | `permission:marketplace.disputes.manage` | Cross-tenant |
| `POST /marketplace/disputes/{id}/resolve` | `permission:marketplace.disputes.manage` | Cross-tenant |
| `GET /marketplace/sla-breaches` | `permission:marketplace.sla.view` | Cross-tenant |
| `POST /marketplace/vendors/{vendorId}/bulk-suspend` | `permission:marketplace.vendors.bulk-suspend` | Suspends across every linked tenant |

## User surface — REMOVED

No User-facing MarketplaceOperations capability exists per the doc's own
"Guards" header. The existing stray `User/MarketplaceOperationsController`
stub and its route are removed, not built out.

## Response shape

`ModerationQueueItemResource` exposes `subject` (resolved), `status`,
`sla_due_at`, `rejection_reason`. `MarketplaceDisputeResource` exposes
`vendor`/`ticket` (resolved references), `status`, `resolution_type`,
`resolution_note`.
