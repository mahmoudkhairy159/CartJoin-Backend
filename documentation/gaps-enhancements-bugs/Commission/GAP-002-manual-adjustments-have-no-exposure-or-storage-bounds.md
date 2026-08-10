# [GAP] Manual adjustments have no exposure or storage bounds

**Module:** Commission
**Category:** gap
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Http/Requests/Tenant/CommissionAdjustment/StoreCommissionAdjustmentRequest.php:15-30`
- `Modules/Commission/App/Http/Requests/Admin/CommissionAdjustment/StoreCommissionAdjustmentRequest.php:19-33`

**Related code:**
- `Modules/Commission/Database/migrations/2026_06_20_250200_create_commission_adjustments_table.php:18-28`
- `Modules/Commission/App/Http/Resources/Tenant/CommissionAdjustment/CommissionAdjustmentResource.php:13-29`

**Related documentation:**
- `documentation/business-requirements/finance-admin.md:92-100`

## Description

Adjustment amount regexes allow arbitrary-length decimals even though storage is `DECIMAL(12,2)`. Metadata is an unbounded arbitrary array returned verbatim, and no amount/exposure approval policy or idempotency key exists.

## Evidence

The action checks only nonzero amount, reason, approved relationship, and linked currency. A syntactically valid oversized amount reaches the database; repeated identical commands create repeated liabilities.

## Expected behavior

Requests validate storage precision and configured financial limits, bound metadata, and provide replay/maker-checker controls proportionate to privileged exposure.

## Actual behavior

Oversized values become database errors rather than 422, and an authorized actor can create unlimited repeated corrections up to column capacity.

## Why it matters

Operational mistakes can create large vendor liabilities and API instability without a deterministic review/replay boundary.

## Root cause

Syntactic money validation was implemented without storage or risk-policy validation.

## Suggested direction

Add a reusable decimal-bound rule, configured approval thresholds, idempotency keys, and a documented metadata schema/redaction policy.

## Tests required

- Maximum/minimum precision and overflow return 422.
- Duplicate idempotency key replays safely.
- Threshold approval and metadata size/type limits.

## Affected modules

- TenantAdmin, Admin, SettlementPayout, and AuditLog.

## Dependencies / Related findings

- `BUG-001-cross-tenant-adjustment-links-corrupt-reversal-headroom.md`

## Recommendation

Bound financial exposure before broad finance-role rollout.

## Acceptance criteria

- No validated amount can overflow its database column.
- Adjustment replay and high-value approval behavior are explicit and tested.
