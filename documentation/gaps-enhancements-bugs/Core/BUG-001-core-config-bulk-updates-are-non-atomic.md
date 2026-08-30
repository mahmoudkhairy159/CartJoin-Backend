# [BUG] CoreConfig bulk updates are non-atomic

**Module:** Core
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Core/App/Repositories/CoreConfigRepository.php:48-73`
- `Modules/Core/App/Http/Controllers/Admin/CoreConfigController.php:55-81`

**Related code:**
- `app/Traits/UploadFileTrait.php:15-21`
- `app/Traits/UploadFileTrait.php:67-77`
- `Modules/Core/config/core_config.php`

**Related documentation:**
- `documentation/modules/core.md:47-59`
- `documentation/modules/settings.md:86-94`

**Related specs:**
- `specs/022-core-audit/spec.md:26-48`

## Description

The single bulk-update endpoint iterates the submitted config keys and independently uploads files and calls `updateOrCreate()` for each row. There is no database transaction, no compensation for uploaded objects, and no deletion of a previously stored file after a successful replacement.

## Evidence

- `updateConfigs()` writes each key immediately and returns `true` after the loop.
- A failure on a later key does not roll back earlier rows.
- File keys are uploaded before their row update; S3 side effects are not compensated when the database write fails.
- Replacing a file-typed config key never deletes the old object.
- The controller returns a 500 after the partial update, so clients cannot know which values changed.

## Expected behavior

A bulk config request either applies its complete validated change set or applies none of it, with explicit staged-file cleanup and old-file retirement after a successful commit.

## Actual behavior

Earlier scalar/file changes remain committed when a later update fails, new uploads can be orphaned, and every replaced config image remains in storage.

## Why it matters

Core settings include maintenance/auth feature flags, contact data, mobile behavior, and branding. A partial failure can leave a platform-wide configuration state that no submitted request actually represented, while repeated branding changes leak storage indefinitely.

## Root cause

The service is a thin delegate and the repository implements a multi-row/file unit of work as unrelated per-key operations.

## Reproduction / Failure scenario

1. Submit two known config keys, with the first valid and the second causing a storage/database failure.
2. Observe the endpoint return 500.
3. Query `core_configs`: the first key is already changed.
4. Repeatedly replace a file-typed config; old S3 paths remain because no delete is issued.

## Suggested direction

Stage uploads first with compensation on failure, wrap row changes in one database transaction, and retire old files only after commit. Return a stable failure without exposing exception internals.

## Tests required

- A failure on key N leaves every earlier config unchanged.
- Failed file/database updates delete newly staged objects.
- Successful replacement deletes the previous object only after commit.
- Mixed scalar/file bulk updates are atomic.

## Affected modules

- Auth and Notification consumers of Core flags, plus every client consuming platform branding/contact/mobile settings.

## Dependencies / Related findings

- `SEC-002-core-controllers-disclose-raw-exception-details.md`

## Recommendation

Treat config updates as one explicit unit of work before adding further security-sensitive Core keys.

## Acceptance criteria

- A bulk request has all-or-nothing database semantics.
- File side effects are compensated on failure and old files are retired after commit.
- Clients receive an unambiguous success/failure result with no partial state.

## Resolution

Fixed on 2026-08-14. CoreConfig updates now stage file uploads, wrap row writes in
a single transaction, delete staged files on failure, and delete replaced files
only after the transaction succeeds.
