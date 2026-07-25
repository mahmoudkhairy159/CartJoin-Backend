# API Contract: MediaUpload Module — Implementation

## User surface (`api/user/v1`) — MODIFIED (replacing the stub)

| Route | Description |
|---|---|
| `POST /media/register` | `{s3_key, model_name}` — confirm a completed presigned upload |
| `DELETE /media/{id}` | Own uploaded, unattached media only |

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /media` | `tenantPermission:media.show` | Library view, own tenant |
| `DELETE /media/{id}` | `tenantPermission:media.delete` | Replace/delete |
| `GET /media/quota` | `tenantPermission:media.show` | Current usage vs. configured limit |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `POST /media/register` | `vendorPermission:media.upload` | Own vendor + active tenant workspace |
| `DELETE /media/{id}` | `vendorPermission:media.delete` | Own vendor's media only |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `PUT /media/quota-config` | `permission:media.quota-config` | Configure per-tenant quota |
| `POST /media/{id}/quarantine` | `permission:media.abuse-takedown` | Abuse takedown |

## Response shape

`MediaResource` exposes `path`/`mime_type`/`size`/`status`/`variants`
(thumb/medium/large URLs once ready).
