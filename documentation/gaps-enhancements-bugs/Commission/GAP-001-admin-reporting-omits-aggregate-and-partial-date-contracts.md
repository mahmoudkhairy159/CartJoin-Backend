# [GAP] Admin reporting omits aggregate and partial-date contracts

**Module:** Commission
**Category:** gap
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Http/Controllers/Admin/CommissionController.php:59-86`
- `Modules/Commission/App/Queries/CommissionByVendorQuery.php:17-32`

**Related code:**
- `Modules/Commission/App/Queries/ClawbackRatioQuery.php:15-25`

**Related specs:**
- `specs/057-commission/spec.md:210-215`

## Description

When platform Admin omits `tenant_id`, the reports endpoint returns a prose instruction rather than cross-tenant reporting. When only one date boundary is supplied, every query silently ignores it because filtering requires both values.

## Evidence

Both `from` and `to` are independently nullable in controller validation; query classes apply `whereBetween` only when both are non-null.

## Expected behavior

The Admin contract either supplies authorized platform aggregation or explicitly requires a tenant. Date validation requires a complete range or implements one-sided comparisons.

## Actual behavior

Valid-looking requests return no report or unexpectedly unbounded lifetime data.

## Why it matters

Finance users can make decisions from a broader period than requested, and platform oversight promised by the Admin surface is absent.

## Root cause

Controller and query contracts evolved independently without a typed report request/range object.

## Suggested direction

Define platform versus tenant report modes, use a FormRequest with `required_with`/ordering rules, and centralize the date-range predicate.

## Tests required

- Platform aggregate authorization and totals, or explicit tenant-required 422.
- From-only, to-only, reversed, timezone, and inclusive-boundary behavior.

## Affected modules

- Admin, Reports, and Dashboard.

## Dependencies / Related findings

- `ARCH-001-http-and-service-layers-bypass-module-boundaries.md`

## Recommendation

Make reporting request semantics explicit before publishing the API.

## Acceptance criteria

- No accepted date input is silently ignored.
- Platform report behavior is implemented and documented consistently.
