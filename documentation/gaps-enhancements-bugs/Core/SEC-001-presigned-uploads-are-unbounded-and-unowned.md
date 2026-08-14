# [SEC] Presigned uploads are unbounded and unowned

**Module:** Core
**Category:** sec
**Severity:** high
**Priority:** P1
**Status:** partial
**Confidence:** high

**Location(s):**
- `Modules/Core/App/Http/Requests/PresignedUpload/BaseGeneratePresignedUploadRequest.php:14-56`
- `Modules/Core/App/Services/PresignedUpload/PresignedUploadService.php:15-32`
- `Modules/Core/App/Services/PresignedUpload/PresignedUploadService.php:91-115`
- `Modules/Core/Database/migrations/2026_06_20_298200_create_upload_sessions_table.php:11-26`

**Related code:**
- `Modules/Core/App/Services/PresignedUpload/ModelRegistry.php:21-64`
- `app/Traits/UploadFileTrait.php:103-138`
- `Modules/Core/App/Http/Controllers/User/PresignedUploadController.php:20-54`

**Related documentation:**
- `documentation/modules/core.md:225-242`
- `documentation/multitenancy.md:118-125`

**Related specs:**
- `specs/062-core-vendor-surface/spec.md:110-114` — explicitly deferred persisted sessions and vendor key namespacing

## Description

The upload API validates a caller-declared filename, MIME label, batch count, UUID, and model name, then signs an unrestricted S3 `PutObject`. The signature has no content-length range, checksum, quota, or server-observed content validation. It does not create the existing `upload_sessions` record, bind the key to an actor/tenant/vendor, provide a completion endpoint, inspect the uploaded object, or schedule expired-temp cleanup.

The shared registry also lets every surface select every registered model directory. An ordinary authenticated customer can therefore mint writes under temporary Admin, Tenant, TenantAdmin, SupportTicket, or CoreConfig namespaces, even though the random filename prevents direct overwrite.

## Evidence

- Request rules contain no file-size field or per-surface model allowlist.
- The signed command contains only bucket, key, and caller-declared `ContentType`.
- The client supplies `upload_group_uuid`; the generated key has no actor, tenant, or vendor component.
- `upload_sessions` already has tenant, actor, status, and expiry columns, but repo-wide tracing finds no model or caller.
- No application caller consumes `resolveUploadedOrPresignedFile()` or `PresignedOrUploadedFile`, and no temp cleanup job was found.

## Expected behavior

Every signed upload is a server-created, actor-bound session with a size/content policy, allowed target for that surface, expiry, finalize/inspection step, and deterministic cleanup.

## Actual behavior

Any authenticated customer—or any privileged actor with the generic upload grant—can write arbitrarily large, spoofed-content objects to unowned temp keys. Those objects have no accountable lifecycle and cannot be safely finalized by the current application.

## Why it matters

Self-service accounts can turn the endpoint into persistent S3 cost/storage abuse. Future use of the existing temp-file mover would also make cross-principal object claiming possible because it checks existence only, not session ownership.

## Root cause

URL signing shipped as a standalone operation while the schema and server-side lifecycle needed to authorize, constrain, commit, and expire uploads remained unused scaffolding.

## Reproduction / Failure scenario

1. Authenticate as a customer.
2. Request a signed URL with `model=Admin` and a valid image MIME label.
3. PUT a very large non-image body using the signed content-type header.
4. The object is accepted under `temp/admins/...`; no session, quota, inspection, ownership record, or cleanup action exists.

## Suggested direction

Persist an upload session from resolved actor/tenant/vendor context, generate the group ID server-side, apply per-surface target allowlists, and use a size-constrained signing policy. Finalization should `HEAD`/inspect the object, verify size/type/checksum and ownership, atomically commit it to the intended model, and expire abandoned sessions on the maintenance queue.

## Tests required

- Customer, tenant, vendor, and admin surfaces can request only their allowed targets.
- Oversized, wrong-content, expired, foreign-session, and replayed uploads are rejected.
- Finalization records ownership and moves only the caller's object.
- Abandoned temp objects are deleted after expiry.

## Affected modules

- Admin, Tenant, TenantAdmin, VendorAdmin, User, SupportTicket, and every future presigned-upload consumer.

## Dependencies / Related findings

- `BUG-003-presigned-upload-registry-accepts-a-missing-model.md`
- `TEST-001-core-tests-are-stale-and-miss-critical-regressions.md`

## Recommendation

Fix before expanding presigned uploads to additional model write paths.

## Acceptance criteria

- Every signed key is bound to an authenticated actor and resolved scope in a persisted session.
- Signing enforces a documented maximum size and permitted target/content policy.
- A verified finalize path and expired-session cleanup exist.
- No surface can mint a key for an unrelated model namespace.

## Resolution

Partially fixed on 2026-08-14. Generation now requires declared file sizes,
enforces `MAX_FILE_SIZE_BYTES`, filters model targets per surface, namespaces
temporary keys by authenticated actor and resolved tenant where present, and
persists one `upload_sessions` row per signed object. A verified finalize path
and expired-session cleanup job remain open follow-up work.
