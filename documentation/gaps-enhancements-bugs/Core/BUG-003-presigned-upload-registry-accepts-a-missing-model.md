# [BUG] Presigned upload registry accepts a missing model

**Module:** Core
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Core/App/Services/PresignedUpload/ModelRegistry.php:7-29`
- `Modules/Core/App/Services/PresignedUpload/ModelRegistry.php:31-48`

**Related code:**
- `Modules/Core/App/Http/Requests/PresignedUpload/BaseGeneratePresignedUploadRequest.php:14-29`
- `Modules/Core/App/Services/PresignedUpload/PresignedUploadService.php:70-83`

**Related documentation:**
- `documentation/modules/core.md:238-242`

**Related specs:**
- `specs/022-core-audit/spec.md:91-94`

## Description

`ModelRegistry` lists `TenantOwner` as `Modules\Tenant\App\Models\TenantOwner`, but that class does not exist. `getSupportedModels()` returns every map key without checking `FILES_DIRECTORY`, so request validation accepts `model=TenantOwner`; the service later rejects it as unsupported.

## Evidence

- Repo-wide class search finds no `TenantOwner` model.
- Tenant ownership is represented by TenantAdmin state/requests, not a model in `Modules/Tenant/App/Models`.
- Validation uses `getSupportedModels()` (all keys), while runtime directory resolution uses `getFileDirectory()` (existing constant required).

## Expected behavior

Every value accepted by request validation resolves to a real, upload-capable target, and unsupported values fail uniformly as validation errors.

## Actual behavior

`TenantOwner` passes the `Rule::in` check and then returns a service/controller 400 instead of a 422 validation response.

## Why it matters

The public contract advertises a target that can never work and proves the registry's validation list can drift from runtime capability.

## Root cause

Supported names and runtime-capable names are derived by different methods, with no boot-time registry validation.

## Reproduction / Failure scenario

1. Call any authorized presigned endpoint with a valid payload and `model=TenantOwner`.
2. Request validation succeeds.
3. `resolveFileDirectory()` returns no directory and the controller responds 400.

## Suggested direction

Remove the stale entry and derive accepted values only from validated registrations. Fail application boot or registration when a class/constant is missing.

## Tests required

- Every advertised model resolves a directory.
- Missing classes/constants cannot register.
- Unknown or invalid targets return the standard 422 validation envelope.

## Affected modules

- Core and Tenant/TenantAdmin upload clients.

## Dependencies / Related findings

- `SEC-001-presigned-uploads-are-unbounded-and-unowned.md`

## Recommendation

Make the registry self-validating before adding more targets.

## Acceptance criteria

- No nonexistent model appears in the accepted request values.
- Accepted and runtime-supported model sets are identical.
- Contract tests iterate the complete registry.

## Resolution

Fixed on 2026-08-14. The stale `TenantOwner` registry entry was removed,
supported models are filtered through `class_exists()` and `FILES_DIRECTORY`, and
request validation now uses the runtime-capable model set.
