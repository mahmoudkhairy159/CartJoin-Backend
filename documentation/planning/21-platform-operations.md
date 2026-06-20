# 21 — Platform Operations: Audit Log, Media Library & Feature Flags

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

---

## Part A: Audit Log

### Module: `AuditLog`
**Namespace**: `Modules\AuditLog`
**Dependencies**: Core, Admin, Tenant

### Why
A production multi-tenant platform must track every significant data change:
who changed what, when, from what value to what value. This supports:
- Security investigation
- User dispute resolution
- Compliance (GDPR, financial auditing)
- Debugging production issues

### Data Model

```
audit_logs
  id (BIGINT, auto-increment)
  tenant_id (nullable — NULL = platform-level action)
  auditable_type (varchar)   -- e.g. "Modules\Product\App\Models\Product"
  auditable_id (bigint)
  event (varchar)            -- created|updated|deleted|restored|custom_event
  actor_type (varchar)       -- Admin|TenantAdmin|User|System
  actor_id (bigint, nullable)
  actor_name (varchar, nullable)  -- snapshot of actor name at time of action
  old_values (json, nullable)
  new_values (json, nullable)
  ip_address (varchar, nullable)
  user_agent (varchar, nullable)
  url (varchar, nullable)
  created_at
  INDEX(tenant_id, auditable_type, auditable_id)
  INDEX(tenant_id, actor_type, actor_id, created_at)
  INDEX(created_at)  -- for purge job
```

### Implementation

Use the `owen-it/laravel-auditing` package OR build a lightweight custom
`AuditableTrait` that hooks into Eloquent model events.

```php
trait Auditable
{
    protected static function bootAuditable(): void
    {
        static::created(fn ($model) => AuditLog::record('created', $model));
        static::updated(fn ($model) => AuditLog::record('updated', $model, $model->getChanges()));
        static::deleted(fn ($model) => AuditLog::record('deleted', $model));
    }
}
```

Attach to: Products, Orders, Inventory adjustments, Payments, Coupons,
Shipping zones, Tenant settings, Admin/TenantAdmin records.

Do NOT audit: notification records, search logs, view counts (high-volume, low value).

### API Endpoints

```
// Admin (full cross-tenant access)
GET  /api/admin/audit-logs?entity=products&entity_id=5&actor=admin&from=...

// Tenant admin (own tenant only)
GET  /api/tenant/audit-logs?entity=orders&entity_id=100
GET  /api/tenant/audit-logs/export
```

### ACL Keys
```
audit_logs.view
audit_logs.export
```

### Retention Policy
Audit logs older than 2 years (configurable) are purged by `PurgeAuditLogsJob`
running monthly. Archived to S3/cold storage before deletion.

---

## Part B: Media Library

### Extension to: Core Module

### Why
Currently every module calls `UploadFileTrait` independently, storing files
with no central registry. A centralized media library enables:
- Reuse images across products
- View all uploaded files with disk usage per tenant
- Hard delete with dependency check (cannot delete image used by a product)
- CDN URL generation (CloudFront, BunnyCDN)

### Data Model

```
media
  id, tenant_id, uploader_id, uploader_type
  original_name (varchar)
  file_name (varchar)       -- stored filename
  file_path (varchar)       -- relative path on disk
  disk (varchar)            -- local|s3|cloudfront
  size (bigint)             -- bytes
  mime_type (varchar)
  width, height (int, nullable)
  alt_text (varchar, nullable)
  folder (varchar, nullable)   -- virtual folder for organisation
  created_at, updated_at
  INDEX(tenant_id, mime_type)
  INDEX(tenant_id, folder)

media_usages (polymorphic — which models use this media)
  media_id, useable_type, useable_id
  INDEX(media_id)
  INDEX(useable_type, useable_id)
```

### CDN Integration

```php
MediaService::url(Media $media): string
{
  return match ($media->disk) {
    's3'   => Storage::disk('s3')->temporaryUrl($media->file_path, now()->addHours(1)),
    'cdn'  => config('cdn.base_url') . '/' . $media->file_path,
    default => Storage::url($media->file_path),
  };
}
```

### Image Processing (queued)

`ProcessImageVariantsJob` fires after upload:
- Generate thumbnail (150×150)
- Generate medium (600×600)
- Convert to WebP
- Update `media.width`, `media.height`

### API Endpoints

```
// Tenant admin
GET|POST         /api/tenant/media
GET              /api/tenant/media/{media}
PUT              /api/tenant/media/{media}         (update alt_text, folder)
DELETE           /api/tenant/media/{media}         (fails if in use)
GET              /api/tenant/media/usage/{media}   (which products use this)
GET              /api/tenant/media/disk-usage       (total bytes used)
```

---

## Part C: Feature Flags

### Extension to: Tenant Module (`tenant_settings`)

### Current Simple Flags (already planned)
```
vendor_marketplace_enabled   (unsignedTinyInteger, default 1)
allow_guest_checkout         (unsignedTinyInteger, default 1)
maintenance_mode             (unsignedTinyInteger, default 0)
```

### Full Feature Flag System

Add to `tenant_settings`:

```sql
-- Catalog features
feature_reviews_enabled         UNSIGNED TINYINT DEFAULT 1
feature_qa_enabled              UNSIGNED TINYINT DEFAULT 0
feature_comparison_enabled      UNSIGNED TINYINT DEFAULT 1
feature_recently_viewed_enabled UNSIGNED TINYINT DEFAULT 1
feature_restock_alerts_enabled  UNSIGNED TINYINT DEFAULT 1
feature_price_alerts_enabled    UNSIGNED TINYINT DEFAULT 0

-- Shopping features
feature_wishlist_enabled        UNSIGNED TINYINT DEFAULT 1
feature_flash_sales_enabled     UNSIGNED TINYINT DEFAULT 1
feature_coupons_enabled         UNSIGNED TINYINT DEFAULT 1
feature_gift_cards_enabled      UNSIGNED TINYINT DEFAULT 0
feature_loyalty_enabled         UNSIGNED TINYINT DEFAULT 0
feature_abandoned_cart_recovery UNSIGNED TINYINT DEFAULT 0

-- Checkout features
feature_guest_checkout          UNSIGNED TINYINT DEFAULT 1
feature_multi_currency          UNSIGNED TINYINT DEFAULT 0
feature_subscriptions_enabled   UNSIGNED TINYINT DEFAULT 0

-- Product features
feature_digital_products        UNSIGNED TINYINT DEFAULT 0
feature_bundles_enabled         UNSIGNED TINYINT DEFAULT 0
feature_preorders_enabled       UNSIGNED TINYINT DEFAULT 0
feature_bulk_pricing_enabled    UNSIGNED TINYINT DEFAULT 0
feature_price_lists_enabled     UNSIGNED TINYINT DEFAULT 0

-- Vendor marketplace
feature_vendor_marketplace      UNSIGNED TINYINT DEFAULT 0
```

### Runtime Feature Check

```php
// Helper:
tenantFeature('reviews_enabled')  // → bool

// In middleware / controller:
if (!tenantFeature('gift_cards_enabled')) {
    abort(404);
}
```

### API

```
GET  /api/public/features   → public feature flags (which modules are enabled)
GET|PUT /api/tenant/features → tenant admin enable/disable features
```

---

## Part D: Async Job Status Tracker

### Extension to: Core Module

All import/export/report jobs need a status tracking mechanism.

### Data Model

```
async_jobs
  id, tenant_id,
  type (import_products|export_orders|generate_report|regenerate_sitemap|...)
  status (pending|processing|completed|failed)
  input_params (json, nullable)
  result_path (varchar, nullable)    -- path to generated file
  result_expires_at (timestamp, nullable)
  progress_current (int, default 0)
  progress_total (int, nullable)
  error_message (text, nullable)
  started_at, completed_at
  created_by_id, created_by_type
  created_at, updated_at
  INDEX(tenant_id, status)
  INDEX(tenant_id, type, created_at)
```

### API

```
GET  /api/tenant/jobs                      list recent jobs
GET  /api/tenant/jobs/{jobId}              poll status + progress
GET  /api/tenant/jobs/{jobId}/download     download result file (if completed)
DELETE /api/tenant/jobs/{jobId}            cancel pending job
```

Jobs self-update their `async_jobs` record:
```php
class ExportOrdersJob
{
    public function handle(): void
    {
        AsyncJob::markProcessing($this->jobId);
        // ...
        AsyncJob::markCompleted($this->jobId, $filePath);
    }

    public function failed(Throwable $e): void
    {
        AsyncJob::markFailed($this->jobId, $e->getMessage());
    }
}
```
