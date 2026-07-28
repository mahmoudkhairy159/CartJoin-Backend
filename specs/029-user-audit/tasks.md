# Tasks: User Module — Compliance Audit

**Input**: Design documents from `/specs/029-user-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage).

**Organization**: US1 = Address Book API Surface (HIGH), US2 = Dead Code Resolution (MEDIUM), US3 = Test Coverage (HIGH), US4 = Code Consistency (LOW).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `029-user-audit` and working tree is clean (`git status`)
- [X] T002 Add `Modules/User/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Address Book API Surface (HIGH)

**Goal**: A customer can fully manage their own addresses via `user-api`.

**Independent Test**: Full CRUD + set-default works for the owning customer; 404 for any other customer's address ID.

- [X] T003 [US1] Create `Modules/User/App/Contracts/UserAddressServiceInterface.php` and `Modules/User/App/Services/UserAddressService.php` (standard CRUD, plus `setDefaultShipping`/`setDefaultBilling` calling `UserAddress::setAsDefaultShipping()`/`setAsDefaultBilling()`, plus delete-time pointer-clearing per Clarifications)
- [X] T004 [US1] Create `Modules/User/App/Repositories/UserAddressRepository.php` extending `CustomBaseRepository`, all queries scoped by `user_id`
- [X] T005 [US1] Create `Modules/User/App/Filters/UserAddressFilter.php` with a `userId()` filter method; add `Filterable`/`modelFilter()` to `UserAddress` model
- [X] T006 [US1] Create `Modules/User/App/Http/Requests/User/UserAddress/{Store,Update}UserAddressRequest.php` extending `BaseFormRequest`
- [X] T007 [US1] Create `Modules/User/App/resources/User/UserAddress/{UserAddressResource,BaseUserAddressResource,UserAddressCollection}.php`
- [X] T008 [US1] Create `Modules/User/App/Http/Controllers/User/UserAddressController.php`: index/show/store/update/destroy scoped to the authenticated user's `id`, plus `setDefaultShipping`/`setDefaultBilling` actions; ownership check returns 404 for a foreign address (mirroring `Tenant/UserController::requireTenantOwnership()`'s pattern) (depends on T003-T007)
- [X] T009 [US1] Register `/me/addresses` routes (index/show/store/update/destroy) and `/me/addresses/{id}/set-default-shipping`, `/me/addresses/{id}/set-default-billing` in `Modules/User/routes/user-api.php` (depends on T008)
- [X] T010 [US1] Register `UserAddressServiceInterface` → `UserAddressService` binding in `Modules/User/App/Providers/UserServiceProvider.php` (depends on T003)
- [X] T011 [US1] Feature test: full address CRUD + set-default lifecycle, plus cross-user 404 checks, plus delete-clears-default-pointer, in `Modules/User/tests/Feature/UserAddressControllerTest.php` (depends on T009, T010)

**Checkpoint**: US1 complete — the confirmed functional gap is closed.

---

## Phase 3: US2 — Dead Code Resolution (MEDIUM)

**Goal**: No unreachable controller method remains.

- [X] T012 [US2] Remove `UserController::setFcmToken()`, `UpdateFcmTokenRequest`, and any now-unused `setFcmToken()` method on `UserService`/`UserRepository`/`UserServiceInterface` (verify no other caller exists before removing)
- [X] T013 [US2] Update `documentation/modules/user.md` to remove any residual reference implying User owns FCM-token registration, confirming Auth module ownership

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Test Coverage (HIGH)

**Goal**: Baseline coverage for User CRUD across all guards and the new Address surface.

- [X] T014 [P] [US3] Write `Modules/User/tests/Feature/UserControllerTest.php` covering CRUD across Admin/Tenant/User guards (401/403/422/200/201/404), including a cross-tenant 404 assertion for the Tenant guard
- [X] T015 Consolidate `Modules/User/tests/Feature/UserAddressControllerTest.php` (started in T011) as the Address coverage

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Code Consistency (LOW)

- [X] T016 [P] [US4] Add `declare(strict_types=1);` to the 21 files identified in the audit (`User`, `UserAddress`, `OTP`, `FcmToken`, `UserAuthProvider` models; both repositories; both service providers; `UserFilter`; `User/UserController`; `UserAddressType` enum; and the listed API Resources)

---

## Phase 6: Polish & Cross-Cutting Concerns

- [X] T017 [P] Run `./vendor/bin/pint` against all modified/new `Modules/User` files
- [X] T018 Run `specs/029-user-audit/quickstart.md` scenarios 1–4 end-to-end (walkthrough only — no test runner per human override)
- [X] T019 Update `specs/SPEC-KIT-BACKLOG.md` row for `029-user-audit` to `merged` (Phase D)

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Independent — the confirmed functional gap, should land first.
- **US2 (Phase 3)**: Independent.
- **US3 (Phase 4)**: Depends on T002 and benefits from US1's test task being written first.
- **US4 (Phase 5)**: Independent.
- **Polish (Phase 6)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (Address API surface) — the confirmed functional gap blocking future Order/Checkout work.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US2/US3/US4 — Medium/Low, can proceed in any order.
