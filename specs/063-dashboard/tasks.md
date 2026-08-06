# Tasks: Dashboard Module

## Phase 1 — Specification and Design

- [X] T001 Rewrite `specs/063-dashboard/spec.md` against live Order/Payment dependencies
- [X] T002 Rewrite `documentation/modules/dashboard.md` with current API and deferred scope
- [X] T003 Regenerate `specs/063-dashboard/{plan,research,data-model,quickstart}.md` and `contracts/api-contracts.md`

## Phase 2 — Foundation

- [X] T004 Add `DashboardWidgetSnapshot` and reversible migration under `Modules/Dashboard/Database/migrations/`
- [X] T005 Add `DashboardRepository` with centralized tenant/vendor aggregate scoping
- [X] T006 Add `DashboardServiceInterface` and cached registry implementation
- [X] T007 Bind the service and merge ACL catalogs in `DashboardServiceProvider.php`

## Phase 3 — Guarded Surfaces

- [X] T008 [US1] Add tenant widgets controller, request validation, and route
- [X] T009 [US2] Add vendor widgets controller and approved-workspace route middleware
- [X] T010 [US3] Add platform widgets controller and route
- [X] T011 Remove customer resource routes and CRUD behavior from `routes/user-api.php`
- [X] T012 Add admin, tenant, and vendor `dashboard.show` ACL catalogs and translations

## Phase 4 — Verification

- [X] T013 Register `Modules/Dashboard/tests` in `phpunit.xml`
- [X] T014 Validate changed PHP syntax and route discovery without running tests
- [ ] T015 [P] Add Dashboard feature tests for 401/403/404/422/success, reconciliation, cache, and cross-scope isolation in `Modules/Dashboard/tests/Feature/`
- [ ] T016 Run Dashboard PHPUnit tests after explicit repository-owner approval

## Dependencies

T001–T003 precede implementation. T004–T007 precede T008–T012. T015 precedes T016.

## MVP

T001–T014 deliver the API foundation. T015–T016 remain the test-verification gate because repository rules forbid unapproved test execution.
