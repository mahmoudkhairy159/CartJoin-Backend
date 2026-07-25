# Quickstart: Verifying the MediaUpload Implementation

## REQ-066-001 — MIME sniffing

```bash
# Upload a PDF but register it claiming it's an image
curl -X POST /api/user/v1/media/register -H "Authorization: Bearer <user-jwt>" \
  -d '{"s3_key": "uploads/fake.jpg", "model_name": "SupportTicket"}'
# Expect: rejected — server-side MIME sniff detects the real content type
# doesn't match what the extension/registration implied.
```

## REQ-066-002 — Variant generation

```bash
php artisan tinker
>>> $media = \Modules\MediaUpload\App\Models\Media::factory()->create(['status' => 'pending']);
>>> \Modules\MediaUpload\App\Jobs\GenerateMediaVariantsJob::dispatchSync($media->id);
>>> $media->fresh()->status; // expect 'ready'
>>> $media->fresh()->variants; // expect thumb/medium/large URLs, no EXIF data in any
```

## REQ-066-003 — Quota enforcement

```bash
curl -X POST /api/vendor/v1/media/register -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1" \
  -d '{"file_name": "huge.jpg", "file_size": 999999999999, "model_name": "Product"}'
# Expect: rejected with a specific "quota exceeded" reason before any presigned URL is generated.
```

## REQ-066-004 — Orphan sweep

```bash
php artisan tinker
>>> \Modules\MediaUpload\App\Jobs\SweepOrphanedMediaJob::dispatchSync();
# Expect: pending, unattached media past its TTL is removed; ready/attached media is untouched.
```

## Regression check

```bash
php artisan test Modules/MediaUpload/tests/Feature/
```
