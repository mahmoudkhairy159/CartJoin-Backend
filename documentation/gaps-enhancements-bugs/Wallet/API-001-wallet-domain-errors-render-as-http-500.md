# [API] Wallet domain errors render as HTTP 500

**Module:** Wallet
**Category:** api
**Severity:** high
**Priority:** P1
**Status:** fixed (2026-08-14)
**Confidence:** high

**Resolution:** Registered one centralized renderer for `WalletException` in
`bootstrap/app.php` (`$exceptions->render(...)`), covering every subtype
since all Wallet exceptions extend the same base class. It returns the
project's standard envelope (`data`, `success`, `statusCode`, `message`,
`errors`) using `getStatusCode()`/`getTranslationKey()`/`getErrorCode()`,
which every subclass already implemented but which nothing previously
consumed. Not-found, self-approval, state-conflict, idempotency-conflict,
and invalid-amount exceptions now render 404/403/409/409/422 respectively
instead of 500.

**Location(s):**
- `Modules/Wallet/App/Exceptions/WalletException.php:9-36`
- `Modules/Wallet/App/Exceptions/WalletStateConflictException.php:7-26`

**Related code:**
- `bootstrap/app.php:87-140`

**Related documentation:**
- `AGENTS.md:199-205`

**Related specs:**
- `specs/061-wallet/spec.md:200-206`

## Description

Wallet exceptions define custom status metadata but remain plain `RuntimeException` objects. Laravel has no Wallet exception renderer, so expected 404, 403, 409, and 422 outcomes become internal-server errors.

## Evidence

`WalletException` exposes `getStatusCode()` but does not implement Symfony's HTTP exception contract or a `render()` method. Bootstrap exception handling maps only tenant-resolution, authentication, and route-not-found exceptions.

## Expected behavior

Not-found/wrong-tenant cases return 404, self-approval denial returns 403, state/idempotency conflicts return 409, and invalid amounts return 422 in the project envelope.

## Actual behavior

Uncaught Wallet domain exceptions are treated as ordinary runtime failures and render HTTP 500.

## Why it matters

Clients cannot distinguish recoverable business outcomes from server failures; wrong-tenant semantics and retry behavior become incorrect, and monitoring is polluted.

## Root cause

The module encodes HTTP intent as unused custom properties without connecting those exceptions to Laravel's rendering pipeline.

## Reproduction / Failure scenario

1. Call a Wallet detail endpoint with another tenant's public ID.
2. The service throws `WalletNotFoundException`.
3. No renderer translates it.
4. The API responds 500 instead of tenant-safe 404.

## Suggested direction

Add one centralized renderer for `WalletException` that uses stable error code, translation key, and status code while preserving the required envelope. Keep domain services transport-neutral if preferred by adapting at module HTTP boundary.

## Tests required

- HTTP tests for every Wallet exception subtype and envelope.
- Wrong-tenant record access returns 404, never 403/500.
- Conflict and validation errors use 409/422.
- Self-approval returns 403.

## Affected modules

- TenantAdmin, Admin, User, and shared exception handling.

## Dependencies / Related findings

- `TEST-001-wallet-test-suite-omits-most-live-contracts.md`

## Recommendation

Fix exception rendering before exposing Wallet endpoints as stable APIs.

## Acceptance criteria

- Every Wallet domain exception renders its documented HTTP status.
- Responses use the repository-standard API envelope and translated message.
- HTTP tests cover tenant isolation and conflict semantics.
