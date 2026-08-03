# Tasks: Banner Module — Compliance Audit

**Input**: Design documents from `/specs/038-banner-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage).

**Organization**: US1 = Vendor Tenant Resolution Cleanup (CRITICAL-latent), US2 = Documented Tenant-Isolation Exception (HIGH), US3 = Documentation Accuracy (HIGH), US4 = Enum Convention Compliance (MEDIUM), US5 = Test Coverage (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `038-banner-audit` and working tree is clean (`git status`)
- [X] T002 Add `Modules/Banner/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Vendor Tenant Resolution Cleanup (CRITICAL-latent)

**Goal**: No code path reads a nonexistent `tenant_id` attribute off `VendorAdmin`.

- [X] T003 [US1] Remove the `vendor-api` fallback branch from `BannerService::resolvedTenantId()`
- [X] T004 [P] [US1] Remove the equivalent fallback from `Modules/Banner/App/Http/Controllers/User/BannerController.php`
- [X] T005 [US1] Feature/unit test confirming `resolvedTenantId()` only resolves `tenant-api`/`user-api` guards, in `Modules/Banner/tests/Unit/BannerTenantResolutionTest.php` (depends on T003-T004)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Documented Tenant-Isolation Exception (HIGH)

- [X] T006 [US2] Add a code comment in `BannerService::createOne()`/`StoreBannerRequest.php` explaining the sanctioned Admin body-sourced `tenant_id` exception

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Documentation Accuracy (HIGH)

- [X] T007 [US3] Update `documentation/modules/banner.md` status line from "Scaffolded" to "Implemented"
- [X] T008 [P] [US3] Update the placement table to match the real 6-value `BannerPlacement` enum
- [X] T009 [P] [US3] Move click-tracking from MVP acceptance criteria to a documented future-phase item
- [X] T010 [P] [US3] Add the REQ-038-002 exception note to the doc (depends on T006)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Enum Convention Compliance (MEDIUM)

- [X] T011 [US4] Add `getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()` to `Modules/Banner/App/Enums/BannerPlacement.php`
- [X] T012 [US4] Unit test covering the new enum helper methods, in `Modules/Banner/tests/Unit/BannerPlacementTest.php` (depends on T011)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Test Coverage (MEDIUM)

- [X] T013 [P] [US5] Write `Modules/Banner/tests/Feature/BannerControllerTest.php` covering Admin/Tenant CRUD (401/403/422/200/201/404)
- [X] T014 [P] [US5] Write `Modules/Banner/tests/Feature/BannerSchedulingTest.php` covering not-yet-active/expired/active window behavior
- [X] T015 [US5] Write `Modules/Banner/tests/Feature/BannerTenantScopingTest.php` covering cross-tenant read rejection on User surface

**Checkpoint**: US5 complete.

---

## Phase 7: Polish & Cross-Cutting Concerns

- [X] T016 [P] Run `./vendor/bin/pint` against all modified/new `Modules/Banner` files
- [X] T017 Run `specs/038-banner-audit/quickstart.md` scenarios 1–5 end-to-end
- [X] T018 Update `specs/SPEC-KIT-BACKLOG.md` row for `038-banner-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — highest severity, should land first.
- **US2 (Phase 3)**: Independent.
- **US3 (Phase 4)**: Independent; T010 depends on T006 (US2).
- **US4 (Phase 5)**: Independent.
- **US5 (Phase 6)**: Depends on T002 and benefits from US1's test task being written first.
- **Polish (Phase 7)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (vendor tenant resolution cleanup) — closes the latent Critical-class gap.
2. **STOP and VALIDATE** with quickstart.md scenarios 1.
3. US2/US3/US4/US5 — can proceed in any order once US1 is verified.

## Cross-reference (047-shipping-audit)

`specs/047-shipping-audit` (Shipping module audit, merged to `master`) closed
the rollout-wide `App\Traits\ResolvesTenantContext::resolvedTenantId()`
`vendor-api` branch bug. **Correction to 038's earlier framing:** Banner was
**never** a consumer of that shared trait — `BannerService`,
`Tenant\BannerController`, and `User\BannerController` each have their own
local `resolvedTenantId()` (the Unit test `BannerTenantResolutionTest` even
asserts the `vendor-api` guard is excluded from Banner's loop). So the
shared-trait change in 047 did not affect Banner.

