# [DOC] Commission API, status, Postman, and task records are stale

**Module:** Commission
**Category:** doc
**Severity:** low
**Priority:** P3
**Status:** open
**Confidence:** high

**Location(s):**
- `documentation/modules/commission.md:5-5`
- `documentation/modules/commission.md:96-123`

**Related documentation:**
- `documentation/api-reference.md:1-80`
- `documentation/postman/Tenant APIs.postman_collection.json:1-20`
- `specs/SPEC-KIT-BACKLOG.md:109-109`

**Related specs:**
- `specs/057-commission/spec.md:3-3`
- `specs/057-commission/tasks.md:1-40`

## Description

The module document labels Commission implemented but still calls its endpoints planned and leaves vendor-statement export as a TODO. The canonical API reference and all maintained Postman collections contain no Commission surface, while every task remains unchecked despite many artifacts existing.

## Evidence

Status, API, task, and client-tooling sources describe mutually incompatible states. The export TODO is actually accurate, but the implemented banner and endpoint table obscure that gap.

## Expected behavior

One reconciled documentation set identifies implemented, partial, and missing behavior and gives clients accurate routes, inputs, guards, permissions, and limitations.

## Actual behavior

Maintainers cannot tell whether to build, audit, or consume Commission without inspecting code, and Postman users cannot exercise the live APIs.

## Why it matters

Stale status claims hide incomplete finance behavior and increase integration and release mistakes.

## Root cause

Implementation, Spec-Kit task tracking, module docs, API reference, and generated collections were not reconciled together.

## Suggested direction

After fixes are planned, update the module status, check task evidence accurately, document every surface, and regenerate/verify all relevant collections from live routes.

## Tests required

- Route-to-API-reference consistency check.
- Postman route verification includes Commission endpoints.
- Documentation link/status linting.

## Affected modules

- Documentation, Admin, Tenant, Vendor, and SettlementPayout.

## Dependencies / Related findings

- `API-001-export-endpoint-produces-no-downloadable-export.md`

## Recommendation

Reconcile documentation only after accepting the audit classification.

## Acceptance criteria

- Status, spec, tasks, API reference, module doc, and collections agree.
- Partial export/settlement limitations are explicit.
