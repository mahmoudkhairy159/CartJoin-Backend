# Media Upload Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Core\App\Media`
**Guards**: all authenticated guards
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `api.php`
**Priority**: P1 - product, CMS, review, ticket, and vendor documents

## Responsibility

Centralizes secure upload, validation, storage, image transformations, attachment ownership, CDN paths, and deletion rules. Media may belong to products, variants, banners, CMS pages, reviews, support tickets, vendor documents, or tenant branding.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Media` | `media` | `tenant_id`, `owner_type`, `owner_id`, `disk`, `path`, `mime_type`, `size`, `checksum` |
| `MediaVariant` | `media_variants` | `media_id`, `conversion`, `path`, `width`, `height`, `size` |
| `UploadSession` | `upload_sessions` | `tenant_id`, `actor_type`, `actor_id`, `status`, `expires_at` |

## Rules

- Tenant-owned media includes `tenant_id`; global platform assets do not.
- Vendor uploads require current tenant validation plus vendor ownership when attached to tenant data.
- File type, size, antivirus scanning, and image dimension validation run before publish.
- Private documents use signed URLs and short expirations.

## TODOs

- [ ] Add media lifecycle states: uploaded, scanned, attached, quarantined, deleted.
- [ ] Add CDN invalidation strategy for replaced storefront assets.
- [ ] Add orphan cleanup scheduled job.
