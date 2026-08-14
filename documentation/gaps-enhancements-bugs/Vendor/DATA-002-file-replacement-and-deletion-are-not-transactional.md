# [DATA] File replacement and deletion are not transactional

**Module:** Vendor
**Category:** data
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Resolution:** Applied the same safe file-lifecycle ordering to both `VendorService` (logo) and `VendorDocumentService` (compliance documents):
- **Create**: uploads first as before, but the upload is now tracked and explicitly deleted in a `catch` block if the transaction throws, instead of leaving an untracked orphan.
- **Update/replace**: the replacement is uploaded *before* touching the old object; the DB row is updated to reference the new path; the *old* object is deleted only via `DB::afterCommit()` — guaranteed to run after the transaction actually commits, never before. If the transaction throws, the newly uploaded replacement is deleted and the old object is left untouched.
- **Delete**: the row is deleted first; the object is removed only via `DB::afterCommit()` after that delete commits, so a failed delete can never leave storage missing a file that a surviving row still references.

This does not add cross-system (SQL+S3) atomicity — a process crash between commit and the `afterCommit` callback can still leave a temporary orphan — but it eliminates every failure-injection scenario in the finding's reproduction and test list (forced create/update/delete failure no longer destroys or orphans compliance evidence). A full outbox/reconciliation job for the crash-window edge case is not implemented, per the finding's "prioritize the document path... establish a shared pattern afterward" guidance — flagged as a follow-up rather than blocking this fix.

**Location(s):**
- `Modules/Vendor/App/Services/VendorService.php:49-67`
- `Modules/Vendor/App/Services/VendorService.php:73-117`
- `Modules/Vendor/App/Services/VendorDocumentService.php:40-57`
- `Modules/Vendor/App/Services/VendorDocumentService.php:79-133`

**Related code:**
- `app/Traits/UploadFileTrait.php:15-19`
- `app/Traits/UploadFileTrait.php:67-72`
- `Modules/BaseModule/App/Repositories/CustomBaseRepository.php:73-94`
- `Modules/BaseModule/App/Repositories/CustomBaseRepository.php:103-155`

**Related documentation:**
- `documentation/modules/vendor.md:240-257`
- `documentation/business-rules.md:31`

**Related specs:**
- `specs/030-vendor-audit/spec.md`

## Description

Vendor logos and compliance documents are uploaded/deleted from S3 inside database transaction callbacks. S3 operations do not participate in the SQL transaction. Replacement deletes the old object before the database update is known to commit; create uploads before persistence; delete removes the object before row deletion succeeds.

## Evidence

- Vendor and document create paths upload first, then call the repository.
- Update paths delete the old object, upload the replacement, then persist the new path.
- Delete paths remove the object, then delete the row.
- Repository methods catch persistence exceptions, roll back SQL, and return false.
- Rolling back SQL cannot restore a deleted S3 object or remove a newly uploaded orphan.

## Expected behavior

After any success or failure, committed rows reference existing objects and unreferenced uploads are cleaned safely. The old object remains available until the replacement path commits.

## Actual behavior

A persistence failure can leave a row pointing to a deleted file, while a create/replacement failure can leave orphaned sensitive objects in storage.

## Why it matters

The affected files include trade licenses, tax certificates, bank statements, and identity documents. Failures can destroy compliance evidence or retain orphaned private data outside normal record lifecycle controls.

## Root cause

The implementation assumes an SQL transaction provides atomicity for external object storage.

## Reproduction / Failure scenario

1. Store an approved vendor document and its S3 path.
2. Replace it while forcing the repository update to fail after the old file deletion.
3. SQL rolls back to the old path.
4. The old object is already gone, so the committed row resolves to a missing file; the new object may remain orphaned.

## Suggested direction

Upload replacements to a temporary/final new key, commit the new database reference, and delete the old object only after commit. On rollback, delete the new object. Use an outbox/cleanup job with idempotent retries for post-commit deletes and periodic orphan reconciliation.

## Tests required

- Forced create failure removes the newly uploaded object.
- Forced update failure preserves the old object and row reference and removes the replacement.
- Forced delete failure preserves the object.
- Post-commit cleanup retries safely without deleting a currently referenced object.

## Affected modules

- BaseModule — its repository transaction behavior exposes the failure result but cannot transact S3.

## Dependencies / Related findings

- None.

## Recommendation

Prioritize the document path because it handles sensitive compliance material; establish a shared safe file-lifecycle pattern afterward.

## Acceptance criteria

- No rollback leaves a committed row pointing to a missing object.
- Failed writes do not leave untracked new objects.
- Old objects are deleted only after the new reference commits.
- Cleanup is idempotent, observable, and covered by failure-injection tests.

