# Data Model: MarketplaceOperations Module Implementation

## New Migrations

### `moderation_queue_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned, FK → tenants, cascade | — |
| `subject_type`/`subject_id` | `morphs('subject')` | `product`/`vendor`/`review` |
| `status` | enum → **`ModerationStatus`** | pending/approved/rejected/escalated |
| `assigned_to` | nullable bigint (soft ref) | — |
| `sla_due_at` | timestamp | Computed from `tenant_settings.moderation_sla_hours` or platform default |
| `rejection_reason` | nullable string | Required when `status = rejected` |
| `updated_at` | timestamp | Used as the optimistic-lock check field |

Indexes: `(tenant_id, status)`, `(tenant_id, sla_due_at)`.

### `marketplace_disputes`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned, FK → tenants, cascade | — |
| `vendor_id` | bigint unsigned (soft ref) | — |
| `order_id` | nullable bigint (soft ref) | Nullable since `Order` isn't real yet in this rollout |
| `raised_by_type`/`raised_by_id` | `morphs('raised_by')` | — |
| `ticket_id` | bigint unsigned (soft ref to `SupportTicket`) | Reference-only, per research.md R5 |
| `status` | enum → **`DisputeStatus`** | open/resolved |
| `resolution_type` | nullable enum → **`DisputeResolutionType`** | refund/replacement/dismissed |
| `resolution_note` | nullable text | — |
| `resolved_by` | nullable bigint (soft ref) | — |
| `updated_at` | timestamp | Optimistic-lock check field |

Indexes: `(tenant_id, vendor_id)`, `(tenant_id, status)`.

### `sla_breach_logs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned, FK → tenants, cascade | — |
| `queue_item_id` | bigint unsigned, FK → moderation_queue_items, cascade | — |
| `breached_at` | timestamp | — |
| `escalated_to` | nullable bigint (soft ref) | — |

Unique: `(queue_item_id)` — enforces idempotency (research.md R4) at the
schema level, not just application logic.

## New Backed Enums

- **`ModerationStatus`**, **`DisputeStatus`**, **`DisputeResolutionType`** — all with the standard helper set.

## New Contract (no additional schema)

### `MarketplaceOperationsServiceInterface`

```php
submitForModeration($subject, int $tenantId): ?ModerationQueueItem  // null if auto-publish is on
approve(int $queueItemId, string $expectedUpdatedAt): void  // optimistic-lock checked
reject(int $queueItemId, string $reason, string $expectedUpdatedAt): void
resolveDispute(int $disputeId, DisputeResolutionType $type, string $note, $resolver, string $expectedUpdatedAt): void
bulkSuspendVendor(int $vendorId): array  // returns affected tenant_vendors row ids
```

## State / Lifecycle

`ModerationQueueItem.status`: `pending` → `approved`/`rejected`/`escalated`;
`escalated` → `approved`/`rejected`; `rejected` → `pending` (resubmission,
fresh SLA). `MarketplaceDispute.status`: `open` → `resolved` (terminal,
once `resolution_type` is set).
