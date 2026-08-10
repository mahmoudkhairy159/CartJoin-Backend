# [DOC] Wallet status, API reference, and Postman are stale

**Module:** Wallet
**Category:** doc
**Severity:** low
**Priority:** P3
**Status:** open
**Confidence:** high

**Location(s):**
- `documentation/README.md:156-164`
- `documentation/api-reference.md:785-799`
- `documentation/postman/Admin APIs.postman_collection.json`
- `documentation/postman/Tenant APIs.postman_collection.json`
- `documentation/postman/User APIs.postman_collection.json`
- `documentation/postman/Vendor APIs.postman_collection.json`

**Related code:**
- `Modules/Wallet/routes/admin-api.php`
- `Modules/Wallet/routes/tenant-api.php`
- `Modules/Wallet/routes/user-api.php`

**Related documentation:**
- `documentation/modules/wallet.md:206-239`
- `specs/SPEC-KIT-BACKLOG.md:111`

**Related specs:**
- `specs/061-wallet/tasks.md:276-300`

## Description

Root documentation still labels Wallet scaffolded and the API reference groups it among modules with no callable endpoints. Maintained Postman collections contain no Wallet requests despite live Admin, Tenant, and User routes.

## Evidence

The status matrix says “Scaffolded,” while the backlog records implementation on 2026-08-06. The API reference explicitly says modules in its Wallet section have no live endpoints. None of the four collection JSON files contains Wallet entries.

## Expected behavior

Repository indexes, API contracts, and maintained client collections should reflect the live surface and clearly identify intentionally empty Vendor scope.

## Actual behavior

Developers and testers are directed to stale implementation status and cannot discover or exercise Wallet endpoints from canonical API tooling.

## Why it matters

Stale contracts delay integration, hide implemented security requirements, and make audit/test planning unreliable.

## Root cause

Cross-module documentation/Postman convergence remained deferred after Wallet-owned implementation.

## Reproduction / Failure scenario

1. Read the root status matrix or API reference.
2. Conclude Wallet is scaffolded and has no endpoints.
3. Inspect module routes and find live guarded surfaces.
4. Search Postman collections and find no matching requests.

## Suggested direction

Update status/API docs from live routes, regenerate collections, and document current limitations and unresolved audit findings rather than claiming complete convergence.

## Tests required

- Route-to-documentation verification includes Wallet.
- Postman route verifier covers Admin, Tenant, and User Wallet routes.
- Vendor collection explicitly records intentional absence if needed.

## Affected modules

- Documentation and Postman tooling.

## Dependencies / Related findings

- `TEST-001-wallet-test-suite-omits-most-live-contracts.md`

## Recommendation

Regenerate canonical API artifacts after behavioral contracts are corrected.

## Acceptance criteria

- Root status matches live implementation state.
- API reference documents every Wallet route, guard, permission, request, and response.
- Maintained Postman collections include current Wallet requests and examples.
