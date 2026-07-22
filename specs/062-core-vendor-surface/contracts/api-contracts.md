# API Contract Deltas: Core Module — Vendor Surface

All endpoints are **new** to the vendor surface (Core's `vendor-api.php` is currently an empty stub). The request/response shapes are identical to the equivalent admin/tenant/user endpoints — this contract documents the route + middleware + permission deltas only.

## Vendor surface (`api/vendor/v1/...`) — NEW

| Method | Route | Route name | Middleware | Permission | Controller action |
|---|---|---|---|---|---|
| GET | `/colors` | `vendor-api.colors.index` | `auth:vendor-api` | `vendor.colors.show` | `Vendor\ColorController@index` |
| GET | `/colors/{id}` | `vendor-api.colors.show` | `auth:vendor-api` | `vendor.colors.show` | `Vendor\ColorController@show` |
| GET | `/tags` | `vendor-api.tags.index` | `auth:vendor-api` | `vendor.tags.show` | `Vendor\TagController@index` |
| GET | `/configs` | `vendor-api.configs.index` | `auth:vendor-api` | `vendor.configs.show` | `Vendor\CoreConfigController@index` |
| POST | `/presigned-upload` | `vendor-api.presigned-upload.generate` | `auth:vendor-api` | `vendor.uploads.generate` | `Vendor\PresignedUploadController@generate` |

## Request/response envelopes

- **Response envelope**: unchanged — `App\Traits\ApiResponseTrait` (`{data, success, statusCode, message}`).
- **Color list/show**: same payload shape as `api/admin/v1/colors` and `/colors/{id}` (the vendor `ColorResource`/`ColorCollection` mirror the admin resources). Includes `translations` for translatable titles.
- **Tag list**: same payload shape as `api/admin/v1/tags` (vendor `TagResource`/`TagCollection` mirror the admin resources).
- **Config index**: the **general + contacts** sections only (via `CoreConfigServiceInterface::getWebClientConfigs()`). Shape matches `api/user/v1/configs/web`. The `credentials`, `mobile`, `terms`, and other admin-only sections are absent.
- **Presigned upload**: identical request body and response shape to `api/admin/v1/presigned-upload` (same `GeneratePresignedUploadRequest` rules; same `{upload_url, s3_key, expires_at, file_name, file_type}` single result and `{files[], expires_at, count}` batch result). Reuses the existing generic S3 key shape.

## Authorization outcomes

| Caller state | Outcome |
|---|---|
| Unauthenticated (no/invalid JWT) | 401 — `{success:false, message:"Unauthenticated.", statusCode:401}` |
| Authenticated vendor admin, **without** the route's permission | 401 HTTP status, body `{success:false, message:"Unauthorized.", statusCode:403}` (matches the existing `vendorPermission` middleware behavior in `Modules\VendorAdmin\App\Http\Middleware\CheckPermission`) |
| Authenticated vendor admin, **with** the permission | 200 with the payload above |

> The `vendorPermission` middleware's HTTP-status/body mismatch (401 HTTP, `statusCode:403` body) is a pre-existing platform characteristic shared by all vendor endpoints; this feature inherits it unchanged rather than normalizing it (out of scope).

## Request validation — Presigned upload

Identical to the admin surface: a vendor `GeneratePresignedUploadRequest` extends the existing `BaseGeneratePresignedUploadRequest` (same `upload_group_uuid`, `model`, `file_name`/`file_type`, `files[]` rules and model allowlist). No vendor-specific validation is added in this feature.
