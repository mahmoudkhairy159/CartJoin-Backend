# Quickstart: Verifying the Core Vendor Surface

Manual/integration verification scenarios for a human running `/speckit.implement` on this spec later. Each scenario names the endpoint, the auth/permission setup, and the expected outcome. See [contracts/api-contracts.md](contracts/api-contracts.md) for exact shapes and [data-model.md](data-model.md) for the reused service methods.

## Prerequisites

- A `VendorAdmin` record with a `Role` granting (or denying) the relevant `vendor.*` permission, authenticated against the `vendor-api` JWT guard.
- Existing seeded `colors`, `tags`, and `core_configs` rows (the standard platform seeders).
- S3 filesystem config present (`filesystems.disks.s3`) — presigned-URL generation is a local crypto operation, no live S3 call is made to mint the URL.

## Scenario 1: Vendor reads colors (list + show)

1. As a vendor admin **with** `vendor.colors.show`, call `GET /api/vendor/v1/colors` — expect 200, paginated list with the same shape as `GET /api/admin/v1/colors` (each item has `id`, `code`, `title`, `translations`).
2. Call `GET /api/vendor/v1/colors/{id}` with a real color id — expect 200 with a single `ColorResource` payload.
3. As a vendor admin **without** `vendor.colors.show`, repeat — expect the permission-denied outcome (see contracts).
4. Call either endpoint with no `Authorization` header — expect 401.

## Scenario 2: Vendor reads tags

1. As a vendor admin **with** `vendor.tags.show`, call `GET /api/vendor/v1/tags` — expect 200, paginated list matching `GET /api/admin/v1/tags`.
2. As a vendor admin **without** `vendor.tags.show`, repeat — expect permission-denied.

## Scenario 3: Vendor reads storefront config (general + contacts only)

1. As a vendor admin **with** `vendor.configs.show`, call `GET /api/vendor/v1/configs` — expect 200 with the `general` + `contacts` sections only.
2. **Security check**: confirm the response contains **no** `credentials`, `mobile`, `client_mobile`, `terms`, or `client_terms` keys. (This is enforced by `CoreConfigServiceInterface::getWebClientConfigs()` reusing the storefront allowlist.)
3. Compare the payload to `GET /api/user/v1/configs/web` — they must be identical (both call `getWebClientConfigs()`).

## Scenario 4: Vendor generates a presigned upload URL

1. As a vendor admin **with** `vendor.uploads.generate`, `POST /api/vendor/v1/presigned-upload` with a valid single-file body (`upload_group_uuid`, `model` in the allowlist, `file_name`, `file_type`) — expect 200 with `{upload_url, s3_key, expires_at, file_name, file_type}`, identical shape to `POST /api/admin/v1/presigned-upload`.
2. Repeat with a `files[]` batch body — expect 200 with `{files[], expires_at, count}`.
3. As a vendor admin **without** `vendor.uploads.generate`, repeat — expect permission-denied.
4. Call with no `Authorization` header — expect 401.

## Scenario 5: No regression on existing surfaces

1. Run the Core feature tests added in `022-core-audit` (`CoreConfigServiceComplianceTest`, `PresignedUploadAuthorizationTest`, `WeekDayEnumTest`) plus the new vendor tests — all must pass unchanged, confirming the admin/tenant/user surfaces are untouched.
2. Confirm `GET /api/admin/v1/colors/{id}` (added in `022-core-audit`) still returns 200 — the new vendor Color controller must not collide with or alter the admin route.

## Scenario 6: Route inventory

1. Run `php artisan route:list --path=api/vendor/v1` — expect exactly the 5 Core vendor routes from [contracts/api-contracts.md](contracts/api-contracts.md), each carrying `auth:vendor-api` + its `vendorPermission:<key>`.
2. Confirm `vendor_acl.php` is merged into the platform vendor permission registry (e.g. `config('vendor-acl')` contains the `colors`/`tags`/`configs`/`uploads` groups).
