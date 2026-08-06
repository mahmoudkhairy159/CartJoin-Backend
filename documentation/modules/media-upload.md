# Media Upload Module

> **Status:** Implemented MVP — central media registry, quota-gated Core
> presigning, content-based registration, queued image variants, scoped API
> management, and orphan cleanup.

**Namespace:** Modules\\MediaUpload
**Guards:** admin-api, tenant-api, vendor-api, user-api
**Route files:** admin-api.php, tenant-api.php, vendor-api.php, user-api.php

## Responsibility

MediaUpload owns the tenant-scoped media registry. Core remains the owner of
presigned S3 URL generation. MediaUpload checks quota before delegating to Core,
then inspects the completed object before registering it. Existing Product,
CMS, Review, ticket, and vendor-document tables are not retrofitted by this MVP.

The old document's UploadSession, ImportJob, ImportRowError, and ExportJob
section was duplicate ownership documentation. Those physical tables belong to
Core's existing infrastructure and are not recreated here.

## Flow

1. Tenant/vendor/user calls media/presign with a file size.
2. MediaUpload compares current tenant usage with the configured quota.
3. On success, MediaUpload delegates URL generation/key naming to Core.
4. The client uploads directly to S3 and calls media/register.
5. MediaUpload reads the object, detects MIME from content, rejects extension
   mismatches, and creates a pending row.
6. Images are queued for GD re-encoding and thumb/medium/large variants;
   non-images become ready immediately.

## Data model

### media

Tenant-owned fields are tenant_id, optional vendor_id, disk, path,
server-detected mime_type, source size, tiny-integer status, and variant paths.
owner_type/owner_id is nullable while an upload is unattached.

Statuses are pending, ready, failed, and quarantined. Failed and quarantined
objects continue to count toward quota until deleted.

### media_quotas

One row per tenant stores an optional persistent quota_bytes override. The
configured default applies when no override exists.

## API surface

| Surface | Routes |
|---|---|
| Tenant | GET /media, GET /media/quota, POST /media/presign, POST /media/register, DELETE /media/{id} |
| Vendor | GET /media, POST /media/presign, POST /media/register, DELETE /media/{id} |
| User | POST /media/presign, POST /media/register, DELETE /media/{id} |
| Admin | GET /media/{id}, PUT /media/quota-config, POST /media/{id}/quarantine |

Vendor routes mount ResolveVendorTenantMiddleware; the workspace comes from
X-Tenant-ID and must be an approved tenant_vendors relationship. All
cross-scope misses return 404.

## Configuration

config/mediaupload.php controls the disk, default quota, orphan TTL, allowed
MIME types, and variant widths. The scheduled SweepOrphanedMediaJob runs
hourly and deletes only old pending rows without an owner.

## Deferred work

CDN invalidation, antivirus scanning, WebP/AVIF conversion policy, and
retrofitting existing module-specific media consumers remain separate work.
