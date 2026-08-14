# [SEC] Core controllers disclose raw exception details

**Module:** Core
**Category:** sec
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Core/App/Http/Controllers/Tenant/CoreConfigController.php:35-44`
- `Modules/Core/App/Http/Controllers/User/CoreConfigController.php:35-44`
- `Modules/Core/App/Http/Controllers/User/PresignedUploadController.php:55-66`
- `Modules/Core/App/Http/Controllers/Vendor/PresignedUploadController.php:68-79`

**Related code:**
- `Modules/Core/App/Http/Controllers/Tenant/ColorController.php:32-47`
- `Modules/Core/App/Http/Controllers/Tenant/TagController.php:35-49`
- `Modules/Core/App/Http/Controllers/Admin/CoreConfigController.php:76-81`

**Related documentation:**
- `.specify/memory/constitution.md:107-123`
- `documentation/architecture.md:304-308`

**Related specs:**
- `specs/022-core-audit/spec.md:91-94`

## Description

Multiple Core controllers copy caught exception messages—and sometimes numeric codes—into API error payloads. Some affected config routes are public, and upload routes are available to low-privilege customers or scoped actors.

## Evidence

- Tenant/User config failures return `[$e->getMessage(), $e->getCode()]`.
- Presigned controllers return AWS/config/runtime messages in the `errors` array.
- Tenant Color/Tag return repository/database exception text.
- The same controllers do not report/log through one sanitized exception boundary.

## Expected behavior

Clients receive the standard localized failure envelope with a stable public error code; complete exceptions are reported only to server-side observability.

## Actual behavior

Database, filesystem, AWS endpoint/configuration, class, and internal path details can be reflected to callers when failures occur.

## Why it matters

Implementation disclosure improves attacker reconnaissance and makes API failure contracts depend on vendor/database exception wording.

## Root cause

Controller-local try/catch blocks use exception text as response data instead of delegating to the application's sanitized error handler.

## Reproduction / Failure scenario

1. Trigger a storage signing/configuration error as an authenticated customer, or a database error on a public config route.
2. Inspect the response `errors` array.
3. Observe the underlying exception message/code.

## Suggested direction

Report exceptions server-side with correlation IDs, then return stable localized errors. Preserve explicit validation/404/403 exceptions without converting them to 500.

## Tests required

- Representative DB and S3 failures never expose exception messages/codes.
- Server-side reporting receives the full exception.
- Standard envelope/status behavior remains intact.

## Affected modules

- Core API consumers on all four guards.

## Dependencies / Related findings

- `BUG-001-core-config-bulk-updates-are-non-atomic.md`

## Recommendation

Centralize Core exception handling instead of maintaining divergent controller catches.

## Acceptance criteria

- No 5xx Core response includes raw throwable text or code.
- Every unexpected failure is reported with a correlation identifier.
- Public and authenticated surfaces share the same sanitized envelope.

## Resolution

Fixed on 2026-08-14. Core controllers no longer return caught throwable messages
or codes in 5xx responses; unexpected exceptions are reported server-side and
callers receive the stable failure envelope.
