# Tasks: Reports Module

**Input:** `spec.md`, `plan.md`, `data-model.md`, `contracts/api-contracts.md`

## Phase 1: Foundation

- [x] T001 Add `Modules/Reports/tests` to `phpunit.xml`.
- [x] T002 Create `CommerceReportSnapshot` and its repository with tenant,
  type, granularity, period, payload, and generated-at casts.
- [x] T003 Create generator/service contracts and the unavailable exception.
- [x] T004 Implement `ReportService` registry resolution, idempotent snapshot
  write, exact-period read, and scope-aware unavailable responses.

## Phase 2: Registered generators

- [x] T005 Implement shared period and decimal-safe aggregate helpers.
- [x] T006 Implement revenue and orders generators from finalized orders and
  payments.
- [x] T007 Implement inventory generator from `inventory_balances`.
- [x] T008 Implement coupon generator from confirmed `coupon_redemptions` and
  related orders.
- [x] T009 Implement payments, shipping, products, and users generators from
  their live tables.
- [x] T010 Register all generators in `ReportsServiceProvider`.

## Phase 3: Jobs and scheduling

- [x] T011 Implement `GenerateReportsSnapshotsJob` with per-attempt failure
  isolation and logging.
- [x] T012 Implement `CleanOldReportSnapshotsJob` with 90-day retention.
- [x] T013 Register daily generation and weekly cleanup schedules.

## Phase 4: API and export

- [x] T014 Implement admin, tenant, and vendor request validation, controllers,
  resources, and ACL files.
- [x] T015 Add read routes and export/status routes with project route names.
- [x] T016 Implement `ExportReportJob` on the `exports` queue with a 24-hour
  private-file expiry and actor/scope ownership checks.

## Phase 5: Verification

- [ ] T017 Add feature coverage for source reconciliation, exact-period reads,
  unavailable keys, and empty periods.
- [ ] T018 Add job-resilience, tenant-isolation, vendor approval, and export
  ownership coverage.
- [x] T019 Update Reports documentation, backlog entry, `.specify/feature.json`,
  and the spec checklist; format new files with Pint.
