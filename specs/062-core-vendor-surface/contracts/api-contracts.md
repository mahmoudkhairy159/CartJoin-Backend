# API Contract Delta: Core Vendor Surface

All existing paths and success payloads remain unchanged:

| Method | Path | Permission |
|---|---|---|
| GET | `/api/vendor/v1/colors` | `vendor.colors.show` |
| GET | `/api/vendor/v1/colors/{id}` | `vendor.colors.show` |
| GET | `/api/vendor/v1/tags` | `vendor.tags.show` |
| GET | `/api/vendor/v1/configs` | `vendor.configs.show` |
| POST | `/api/vendor/v1/presigned-upload` | `vendor.uploads.generate` |

## Required request context

- JWT authenticated by `vendor-api`.
- `X-Tenant-ID: <positive integer>` header.
- Approved `tenant_vendors` relationship for authenticated `vendor_id` and header tenant.
- Route-specific vendor permission.

`tenant_id` in query parameters or request bodies is not authoritative and cannot replace the header.

## Error precedence

| Condition | HTTP | Body rule |
|---|---:|---|
| Unauthenticated | 401 | Standard unauthenticated envelope |
| Missing/invalid/unapproved workspace | 404 | Identical anti-enumeration envelope |
| Approved workspace but permission missing | Existing vendor RBAC denial contract | Standard vendor permission envelope |
| Valid workspace and permission | Existing endpoint result | No payload change |

## Config confidentiality

The config route continues to call `getWebClientConfigs()` and exposes only the general and contacts allowlist. Credentials, mobile, terms, and internal sections are excluded.
