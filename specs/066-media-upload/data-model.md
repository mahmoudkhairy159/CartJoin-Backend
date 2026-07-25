# Data Model: MediaUpload Module Implementation

## New Migration

### `media`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned, FK → tenants, cascade | Always resolved from context |
| `vendor_id` | nullable bigint unsigned (soft ref, no FK) | Set only for vendor-owned media |
| `owner_type`/`owner_id` | `nullableMorphs('owner')` | The entity this media is attached to (nullable until attached) |
| `disk` | string | Storage disk (matches Core's presigned-upload target) |
| `path` | string | The S3 key / storage path |
| `mime_type` | string | Server-sniffed, never client-trusted |
| `size` | unsigned bigint | Bytes |
| `status` | enum → **new `MediaStatus` backed enum cast** | pending/ready/failed/quarantined |
| `variants` | json, nullable | `{thumb: '...', medium: '...', large: '...'}` once generated |
| `created_at`/`updated_at` | timestamps | — |

Indexes: `(tenant_id, status)`, `(tenant_id, vendor_id)`, `(owner_type, owner_id)`.

## New Backed Enum

- **`MediaStatus`** (`pending`, `ready`, `failed`, `quarantined`) — with the standard helper set, per the doc's own explicit TODO request.

## New Contract (no additional schema)

### `MediaServiceInterface`

```php
registerUpload(string $s3Key, string $modelName, $owner, int $tenantId, ?int $vendorId): Media
checkQuota(int $tenantId, int $incomingBytes): void
delete(int $mediaId): bool
```

`registerUpload()` internally calls Core's `PresignedUploadService` (for
the presign step, called before registration) — this spec's `Media` row is
created only after the client confirms the actual upload completed.

## State / Lifecycle

`Media.status`: `pending` (registered, awaiting variant generation) →
`ready` (variants generated successfully) or `failed` (variant generation
errored) — never left in `pending` indefinitely (either transitions or is
swept by `SweepOrphanedMediaJob` if never attached to an owner).
`quarantined` is a manual/abuse-takedown terminal state (Platform Admin
action).
