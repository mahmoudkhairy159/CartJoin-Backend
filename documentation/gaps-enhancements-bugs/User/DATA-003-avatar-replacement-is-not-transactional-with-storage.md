# [DATA] Avatar replacement is not transactional with storage

**Module:** User
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/User/App/Repositories/UserRepository.php:23-35`
- `app/Traits/UploadFileTrait.php:15-21`
- `app/Traits/UploadFileTrait.php:67-77`

**Related code:**
- `Modules/User/App/Http/Controllers/User/UserController.php:83-101`
- `Modules/User/App/Http/Requests/User/User/UpdateUserImageRequest.php:9-18`

**Related documentation:**
- `documentation/workflows/customer-management.md:26-35`
- `documentation/modules/user.md:180-189`

**Related specs:**
- `specs/029-user-audit/spec.md`

## Description

Avatar replacement deletes the old S3 object before uploading the new object and before the user row is updated. There is no compensation or deferred cleanup. If upload or persistence fails, the database still points to the deleted old key; if upload succeeds but update fails, the new object is orphaned as well.

## Evidence

- `updateUserImage()` loads the row, calls `deleteFile(old)`, then uploads, then updates the model.
- `deleteFile()` performs the irreversible S3 deletion and swallows deletion exceptions.
- The method has no transaction/compensation boundary and does not preserve the new key for cleanup on database failure.

## Expected behavior

Upload the replacement first, commit the database reference, then remove the old object after commit; failures preserve the old valid avatar and clean up unreferenced new objects.

## Actual behavior

Storage mutation precedes persistence, so partial failure can produce broken image links or orphaned objects.

## Why it matters

Routine S3/database/network failures cause visible customer data loss and accumulating storage garbage that SQL rollback cannot repair.

## Root cause

The repository treats remote object operations as if they participated in the database transaction.

## Reproduction / Failure scenario

1. Give a user an existing avatar key.
2. Start replacement and let old-object deletion succeed.
3. Make the new upload or database update fail.
4. The row still references the now-missing old key; a successful upload followed by DB failure additionally leaves an orphan.

## Suggested direction

Use a staged replacement lifecycle: upload first, update the row transactionally, delete the old key after commit, and compensate by deleting the new key on failed persistence. Make cleanup idempotent and observable.

## Tests required

- Upload failure preserves the old object and database key.
- Database failure removes the newly uploaded object and preserves the old one.
- Successful commit deletes the old object only after the row points to the new key.
- Retries and cleanup failures are safe and observable.

## Dependencies / Related findings

- [BUG-004](BUG-004-update-endpoints-report-success-after-persistence-failure.md)

## Recommendation

Schedule for next release — prevent avoidable avatar loss and storage leakage.

## Acceptance criteria

- No failed replacement leaves a database key pointing to a deleted object.
- No failed database update permanently orphans the new object.
- Old-object deletion occurs only after commit.
- Failure and retry paths have deterministic tests and logging.

## Review status update

Fixed on 2026-08-14. `UserRepository::updateUserImage()` now uploads the replacement object first, then updates the row; if that update throws, the newly uploaded object is deleted (compensated) and the exception is re-thrown — the old object is never touched, so a failed replacement always leaves the row pointing at a still-existing valid key. Only after a successful row update is the old object deleted. The update failure now propagates instead of being silently absorbed, which also feeds into [BUG-004](BUG-004-update-endpoints-report-success-after-persistence-failure.md)'s fix (the self-service `updateImage()` controller already wraps this call in try/catch and returns a non-success response on exception).
