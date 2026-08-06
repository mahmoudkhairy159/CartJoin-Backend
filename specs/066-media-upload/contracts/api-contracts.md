# API Contracts: MediaUpload

- `POST /api/{tenant|vendor|user}/v1/media/presign`: accepts Core-compatible
  `file_name`, `file_type`, `file_size`, `upload_group_uuid`, and `model`; checks
  quota then delegates URL generation to Core.
- `POST /api/{tenant|vendor|user}/v1/media/register`: accepts `s3_key`, `model`,
  optional owner morph, and optional vendor context; inspects the uploaded
  object and returns the pending media resource.
- `GET /api/tenant/v1/media` and `GET /api/admin/v1/media`: scoped library/list.
- `GET /api/tenant/v1/media/quota`: usage and configured quota.
- `DELETE /api/{tenant|vendor|user}/v1/media/{id}`: scoped physical deletion.
- `PUT /api/admin/v1/media/quota-config`: set tenant quota.
- `POST /api/admin/v1/media/{id}/quarantine`: administrative takedown.

All responses use the project response envelope; cross-scope misses are 404.
