# [TEST] Commission tests miss concurrency, HTTP, and job contracts

**Module:** Commission
**Category:** test
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Commission/Tests/Feature/CommissionReversalTest.php:108-149`
- `Modules/Commission/Tests/Feature/CommissionRuleIntegrityTest.php:106-135`

**Related code:**
- `Modules/Commission/Tests/Feature/CommissionCaptureTest.php:91-174`
- `Modules/Commission/Tests/Feature/SettlementAndAdjustmentTest.php:50-118`

**Related specs:**
- `specs/057-commission/tasks.md:46-53`
- `specs/057-commission/tasks.md:109-116`

## Description

Seven live test files cover core calculation and sequential service behavior but omit real concurrency, HTTP guards/scoping/envelopes, queued listener failure semantics, export delivery, reporting correctness, and cross-tenant adjustment linkage.

## Evidence

The rule duplicate and partial-refund tests are sequential. Capture asserts event dispatch but not after-commit behavior. No test invokes Admin/Tenant/Vendor routes or the export/listener jobs.

## Expected behavior

Financial and tenant contracts are tested at their real boundaries, including independent database connections and queue/transaction behavior.

## Actual behavior

The critical reversal race, tenant-link corruption, pending settlement bypass, rule activation ambiguity, and fake export all pass the current suite by construction.

## Why it matters

Tests provide confidence in happy-path math while missing the failures most likely to cause cross-tenant or financial loss.

## Root cause

The task graph names broader tests but remains unchecked and implementation settled on direct service examples.

## Suggested direction

Add focused regression suites with real HTTP middleware, two connections/processes where required, queue fakes plus integration tests, and cross-module SettlementPayout/Refund scenarios.

## Tests required

- Every critical/high finding in this report.
- Vendor/tenant/admin authentication, permission, and 404 behavior.
- Jobs, retries, after-commit events, reports, and export artifacts.

## Affected modules

- Refund, Order, SettlementPayout, Tenant, Vendor, and Admin.

## Dependencies / Related findings

- All Commission findings.

## Recommendation

Add regressions alongside fixes; prioritize tenant isolation and concurrency.

## Acceptance criteria

- Critical races run with independently committed transactions.
- HTTP and queued production paths, not only direct services, are covered.
- New Commission tests remain registered in PHPUnit.
