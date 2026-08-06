# Tasks: Core Vendor Surface Hardening

**Input**: `spec.md`, `plan.md`, `research.md`, `data-model.md`, `contracts/api-contracts.md`, `quickstart.md`

**Testing policy**: Test code is updated, but PHPUnit execution is not a task because repository instructions require separate user confirmation.

## Phase 1: Setup and Audit

- [X] T001 Reactivate feature 062 in `.specify/feature.json` and inspect current backlog, memory, documentation, Core vendor code, and feature-030 middleware.
- [X] T002 [P] Confirm the original 062 endpoints, ACL catalog, controllers, resources, and feature tests exist in `Modules/Core/`.
- [X] T003 [P] Compare Core's vendor route provider with implemented vendor-capable modules and identify the missing `ResolveVendorTenantMiddleware` integration.

## Phase 2: Foundational Workspace Authorization

- [X] T004 [US1] Register the shared resolver as `vendorWorkspace` in `bootstrap/app.php` and mount the alias on the complete Core `api/vendor` group in `Modules/Core/App/Providers/RouteServiceProvider.php`, preserving Core's dependency direction.
- [X] T005 [P] [US1] Update the route contract comment and strict declaration in `Modules/Core/routes/vendor-api.php`.

**Checkpoint**: Every existing and future Core vendor route inherits approved workspace resolution.

## Phase 3: Approved Reference-Data Access

- [X] T006 [US1] Add `Modules/Core/tests/Concerns/InteractsWithApprovedVendorWorkspace.php` to create a real approved vendor workspace fixture.
- [X] T007 [US1] Update `Modules/Core/tests/Feature/VendorColorReadTest.php` to send the approved workspace header and cover missing-header 404 behavior.
- [X] T008 [P] [US1] Update `Modules/Core/tests/Feature/VendorTagAndConfigReadTest.php` to send the approved workspace header while preserving config confidentiality assertions.

## Phase 4: Approved Presigned Upload Access

- [X] T009 [US2] Update `Modules/Core/tests/Feature/VendorPresignedUploadTest.php` to send the approved workspace header for single, batch, and permission-denied scenarios.

## Phase 5: Strict Types and Documentation

- [X] T010 [P] [US3] Add `declare(strict_types=1);` to the Core vendor controllers and vendor API resources introduced by feature 062.
- [X] T011 [P] [US3] Add `declare(strict_types=1);` to the Core vendor route, ACL config, route provider, and touched vendor feature tests.
- [X] T012 Rewrite `specs/062-core-vendor-surface/` artifacts against the current constitution, feature-030 middleware, and live implementation.
- [X] T013 Update `documentation/modules/core.md` to replace the obsolete middleware deferral with the approved-workspace contract.
- [X] T014 Update `specs/SPEC-KIT-BACKLOG.md` and the managed `AGENTS.md` active-plan pointer to record the post-implementation hardening refresh.

## Phase 6: Non-Test Verification

- [X] T015 Inspect the final diff for accidental changes to admin, tenant, or user Core surfaces.
- [X] T016 Validate PHP syntax for changed PHP files and record PHPUnit commands in `quickstart.md` for owner-authorized execution.

## Dependencies

- T004 blocks the updated success fixtures because valid requests now require the workspace header.
- T006 blocks T007–T009.
- Documentation tasks depend on the final technical decision.
- T015–T016 run after implementation and artifact updates.

## Independent Story Criteria

- **US1**: Approved vendor workspace can read colors, tags, and allowlisted config; missing workspace returns 404.
- **US2**: Approved vendor workspace can generate presigned uploads without changing the payload contract.
- **US3**: Non-vendor surfaces are untouched and every feature-062 PHP file uses strict types.

## MVP

T004–T008 close the constitutional violation for Core reference reads. T009–T016 complete upload coverage, conventions, and documentation.
