# [TEST] Core tests are stale and miss critical regressions

**Module:** Core
**Category:** test
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Core/Tests/Feature/PresignedUploadAuthorizationTest.php:10-27`
- `Modules/Core/Tests/Feature/PresignedUploadAuthorizationTest.php:61-80`
- `Modules/Core/Tests/Feature/VendorPresignedUploadTest.php:76-85`
- `Modules/Core/Tests/Feature/CoreConfigServiceComplianceTest.php:74-96`

**Related code:**
- `Modules/Admin/App/Http/Middleware/CheckPermission.php:17-30`
- `Modules/VendorAdmin/App/Http/Middleware/CheckPermission.php:20-35`
- `Modules/Core/App/Http/Requests/Admin/CoreConfig/UpdateCoreConfigRequest.php:12-24`
- `phpunit.xml:20-22`
- `phpunit.xml:170-182`

**Related documentation:**
- `documentation/modules/core.md:229-242`

**Related specs:**
- `specs/022-core-audit/spec.md:70-75`
- `specs/062-core-vendor-surface/spec.md:75-82`

## Description

The Core suite is registered, but several assertions/fixtures no longer match live behavior, upload success tests depend on ambient S3 configuration, and the suite omits every newly confirmed lifecycle/data defect.

## Evidence

- Admin and Vendor denied-upload tests call `assertUnauthorized()` (401), while live permission middleware returns HTTP 403.
- The config update test creates a runtime registry entry without `validation`, but the live FormRequest unconditionally reads that key.
- Presigned success tests invoke the real signer; `phpunit.xml` supplies no AWS key/secret/region/bucket.
- Existing tests focus on spec 022/062 wiring/vendor reads and do not cover config atomicity, upload ownership/limits/finalization, guest key drift, schema races, working-hour integrity, or duplicated model listeners.

## Expected behavior

The registered suite is deterministic, reflects current HTTP contracts, isolates external configuration, and contains regressions for Core's shared invariants.

## Actual behavior

Known stale assertions/fixtures can fail independently of product behavior, while serious defects remain untested.

## Why it matters

A noisy suite erodes trust and can hide real regressions in a base module used across the platform.

## Root cause

Feature-specific tests were not maintained after shared permission normalization and later Core changes, and the upload service has no injectable signer boundary in tests.

## Reproduction / Failure scenario

1. Compare denied-upload assertions with the current permission middleware response.
2. Evaluate the dynamic config fixture through current request rules; `validation` is missing.
3. Run in a clean environment without AWS variables; allowed-upload cases rely on absent ambient signer configuration.

## Suggested direction

Repair existing fixtures/status assertions, inject/fake the signer, and add focused regression tests for each confirmed finding. Keep the suite registered under its current correct `phpunit.xml` entry.

## Tests required

- Correct 401 unauthenticated versus 403 unauthorized assertions on every surface.
- Hermetic signer tests with no ambient AWS dependency.
- Regression coverage listed in related Core findings.

## Affected modules

- Core CI confidence and downstream modules relying on its shared services/traits.

## Dependencies / Related findings

- `SEC-001-presigned-uploads-are-unbounded-and-unowned.md`
- `BUG-001-core-config-bulk-updates-are-non-atomic.md`
- `BUG-005-action-tracking-registers-model-listeners-twice.md`

## Recommendation

Repair the existing suite before adding breadth, then use confirmed defects as the test backlog.

## Acceptance criteria

- Core tests are hermetic and match current status contracts.
- No fixture omits required registry fields.
- Each confirmed Core bug has a failing-before/passing-after regression test.

## Review note

Reviewed on 2026-08-14 and left open. No PHPUnit tests were run or added because
the repository instructions require explicit user confirmation before running
tests; regression coverage should be added in a dedicated follow-up.
