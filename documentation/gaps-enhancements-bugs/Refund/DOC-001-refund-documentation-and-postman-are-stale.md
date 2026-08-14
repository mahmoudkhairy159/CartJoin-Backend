# [DOC] Refund documentation and Postman coverage are stale

**Module:** Refund
**Category:** doc
**Severity:** low
**Priority:** P3
**Status:** partially-fixed (2026-08-14)
**Confidence:** high

**Location(s):** `documentation/api-reference.md:845-871`, `documentation/README.md:128-138`, `documentation/modules/refund.md:5-19`, `documentation/modules/refund.md:204-246`
**Related code:** `Modules/Refund/routes/admin-api.php:12-18`, `Modules/Refund/routes/tenant-api.php:17-37`, `Modules/Refund/routes/user-api.php:12-18`, `Modules/Refund/routes/vendor-api.php:12-18`
**Related documentation:** `documentation/postman/Admin APIs.postman_collection.json`, `documentation/postman/Tenant APIs.postman_collection.json`, `documentation/postman/User APIs.postman_collection.json`, `documentation/postman/Vendor APIs.postman_collection.json`
**Related specs:** `specs/SPEC-KIT-BACKLOG.md:104`, `specs/052-refund/spec.md`

## Description

The documentation still describes Refund as scaffolded or planned and contains integration notes that no longer match the live module. The four maintained Postman collections contain no Refund requests despite four implemented API surfaces.

## Evidence

- The API reference labels refund endpoints as planned rather than documenting the live routes and contracts.
- The documentation status matrix reports Refund as scaffolded while the module has services, repositories, migrations, controllers, integrations, and feature tests.
- The module document contains stale statements about unavailable Wallet behavior, absent events, and cascade behavior that conflict with the current implementation.
- A bounded search of the Admin, Tenant, User, and Vendor Postman collections found no Refund route entries.
- The Spec-Kit backlog records a mature Refund specification, further contradicting the scaffold designation.

## Expected behavior

Repository documentation and API collections should accurately describe the implemented surfaces, guards, permissions, request/response schemas, state transitions, integrations, limitations, and operational risks.

## Actual behavior

Readers receive conflicting signals about whether Refund exists and which behaviors are supported, and API consumers have no maintained example requests.

## Why it matters

Stale contracts lead to incorrect integrations, incomplete manual testing, support confusion, and unsafe maintenance decisions around financial behavior.

## Root cause

The live module and later Wallet, GiftCard, Commission, and webhook integrations evolved without a documentation and collection refresh.

## Reproduction / Failure scenario

1. A developer consults the API reference or status matrix and concludes Refund is only planned.
2. Another developer reads the module page and assumes Wallet or events are unavailable.
3. Neither can exercise the implemented endpoints from the maintained Postman collections.

## Suggested direction

Reconcile the module page, status matrix, API reference, and Postman collections against the live route list and current specs. Clearly document known operational limitations until they are fixed.

## Tests required

- Documentation link and route-reference validation.
- Postman route verification against the live route list using the repository's verifier.
- Schema/example review for every Refund surface and state.
- No application test execution is required for the documentation-only change.

## Dependencies / Related findings

- `TEST-001-refund-tests-encode-stale-and-incomplete-contracts.md`
- `GAP-002-finance-operations-and-reconciliation-are-missing.md`
- `BUG-001-mixed-tender-refunds-can-overcompensate-customers.md`

## Recommendation

Make Refund documentation explicitly implementation-backed and regenerate all four API collections after correcting the contracts.

## Acceptance criteria

- The root status matrix reflects Refund's actual implementation state.
- The API reference documents every live Admin, Tenant, User, and Vendor Refund route.
- The module document matches current Wallet, GiftCard, Commission, event, and transaction behavior.
- Each Postman collection contains appropriately authenticated Refund requests for its surface.
- The Postman route verifier reports no Refund route drift.
- Known unresolved financial risks are linked to the audit rather than described as completed behavior.

## Resolution (2026-08-14) — partial

Fixed: `documentation/README.md`'s status matrix now reads "Implemented,
with an open audit" instead of "Scaffolded"; `documentation/api-reference.md`'s
Refund section replaced the entirely stale scaffold/planned-routes writeup
with the live Admin/Tenant/Vendor/User route table (including
`refunds/{refund}/withdraw` and `idempotency_key`); `documentation/modules/refund.md`
was reconciled against the live implementation (Wallet as a live destination,
vendor snapshot, rounding allocator, idempotency, withdrawal, FKs) and now
links every still-open finding to this audit instead of describing it as
resolved.

**Not done in this pass:** Postman collection regeneration
(`documentation/postman/*.postman_collection.json` still contain no Refund
requests) and the route-drift verifier run — these require executing the
repository's Postman build/verify scripts, which was out of scope for this
documentation-only pass.
