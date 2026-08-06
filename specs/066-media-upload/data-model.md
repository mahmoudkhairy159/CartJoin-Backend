# Data Model: MediaUpload

## `media`

| Column | Type | Notes |
|---|---|---|
| id | bigint | primary key |
| tenant_id | foreignId | required, cascades with tenant |
| vendor_id | unsigned bigint nullable | vendor scope; soft reference |
| owner_type/owner_id | nullable morphs | attachment target, nullable while pending |
| disk | string | normally `s3` |
| path | string | source object key |
| mime_type | string | detected server-side |
| size | unsigned bigint | source bytes |
| status | unsigned tinyint | `MediaStatus` |
| variants | json nullable | variant name → storage path |
| timestamps | timestamps | standard Laravel timestamps |

Indexes: `(tenant_id,status)`, `(tenant_id,vendor_id)`, and
`(owner_type,owner_id)`. Usage is `SUM(size)` for the tenant's non-deleted
registry rows; physical object deletion occurs through the service/job.
