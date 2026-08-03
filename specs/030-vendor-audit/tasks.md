# Tasks: Vendor Module — Compliance Audit

**Input**: Design documents from `/specs/030-vendor-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage; this module carries a NON-NEGOTIABLE Principle IV fix).

**Organization**: US1 = Vendor-Portal Dual-Scoping (CRITICAL), US2 = ACL Configuration Completeness (HIGH), US3 = Schema and Performance Cleanup (MEDIUM), US4 = Test Coverage (HIGH).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `030-vendor-audit` and working tree is clean (`git status`)
- [X] T002 Add `Modules/Vendor/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Vendor-Portal Dual-Scoping (CRITICAL)

**Goal**: Every vendor-portal request is scoped by both `vendor_id` and an approved `tenant_id`.

**Independent Test**: A vendor's sub-resource under a non-approved or wrong tenant is inaccessible via `vendor-api`, regardless of `vendor_id` match.

- [X] T003 [US1] Create `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php`: reads `X-Tenant-ID`, validates a `tenant_vendors` row for `(auth.vendor_id, tenant_id)` with `status=approved`, 404s if absent/invalid, merges the resolved `tenant_id` into the request (mirroring `ResolvesTenantContext`'s pattern)
- [X] T004 [US1] Register the middleware on the `vendor-api` route group in `Modules/Vendor/App/Providers/VendorServiceProvider.php` (or the module's `RouteServiceProvider`, per existing convention)
- [X] T005 [US1] Update `Modules/Vendor/App/Http/Controllers/Vendor/VendorController.php` to scope by the resolved `tenant_id` alongside `vendor_id` wherever tenant-relevant data is touched
- [X] T006 [P] [US1] Update `Modules/Vendor/App/Http/Controllers/Vendor/VendorAddressController.php` and `Modules/Vendor/App/Repositories/VendorAddressRepository.php::findOneByVendorId` to add the `tenant_id` scoping dimension
- [X] T007 [P] [US1] Update `Modules/Vendor/App/Http/Controllers/Vendor/VendorDocumentController.php` the same way
- [X] T008 [P] [US1] Update `Modules/Vendor/App/Http/Controllers/Vendor/VendorPayoutAccountController.php` and `VendorPayoutAccountRepository`'s equivalent `findOneByVendorId` method to validate against the resolved (approved) `tenant_id`, not just store it
- [X] T009 [US1] Feature test: dual-scoping — approved workspace succeeds, non-approved/wrong/missing `X-Tenant-ID` returns 404, in `Modules/Vendor/tests/Feature/VendorPortalDualScopingTest.php` (depends on T003-T008)

**Checkpoint**: US1 complete — the NON-NEGOTIABLE Principle IV gap is closed.

---

## Phase 3: US2 — ACL Configuration Completeness (HIGH)

**Goal**: Every permission key the module gates on appears in a real ACL config.

- [X] T010 [P] [US2] Create `Modules/Vendor/config/tenant_acl.php` registering `tenant-vendors.*` and tenant-scoped `vendor-addresses.*`/`vendor-payout-accounts.*` keys; register it in `VendorServiceProvider::registerConfig()`
- [X] T011 [P] [US2] Create `Modules/Vendor/config/vendor_acl.php` registering `vendor-documents.*`, `vendor-payout-accounts.*` keys; register it in `VendorServiceProvider::registerConfig()`
- [X] T012 [US2] Manual/feature test: confirm every `tenantPermission:`/`vendorPermission:` key referenced in `Modules/Vendor` controllers appears in one of the two new config files (depends on T010, T011)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Schema and Performance Cleanup (MEDIUM)

- [X] T013 [US3] Write migration `drop_name_from_vendors_table.php`: drops `vendors.name`, `down()` re-adds it nullable
- [X] T014 [P] [US3] Update `Modules/Vendor/App/Http/Controllers/Admin/TenantVendorController.php:71,76` to eager-load `'vendor.translations'` instead of `'vendor'`
- [X] T015 [P] [US3] Update `Modules/Vendor/App/Http/Controllers/Tenant/VendorAddressController.php:53` the same way
- [X] T016 [P] [US3] Update `Modules/Vendor/App/Http/Controllers/Tenant/VendorPayoutAccountController.php:63` the same way
- [X] T017 [US3] Feature test: query-count assertion confirming no N+1 on `vendor.name` for tenant-vendor/payout-account/address list responses, in `Modules/Vendor/tests/Feature/VendorNamePerformanceTest.php` (depends on T014-T016)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Test Coverage (HIGH)

- [X] T018 [P] [US4] Write `Modules/Vendor/tests/Feature/VendorControllerTest.php` covering Admin CRUD (401/403/422/200/201/404)
- [X] T019 [P] [US4] Write `Modules/Vendor/tests/Feature/TenantVendorStateMachineTest.php` covering valid and invalid state transitions (pending→approved/rejected, approved→suspended, suspended→approved/pending, and one illegal transition returning 422)
- [X] T020 Consolidate address/document/payout-account CRUD coverage across Admin/Tenant/Vendor surfaces (builds on T009's dual-scoping test)

**Checkpoint**: US4 complete.

---

## Phase 6: Polish & Cross-Cutting Concerns

- [X] T021 [P] Run `./vendor/bin/pint` against all modified/new `Modules/Vendor` files
- [X] T022 Run `specs/030-vendor-audit/quickstart.md` scenarios 1–5 end-to-end
- [X] T023 Update `specs/SPEC-KIT-BACKLOG.md` row for `030-vendor-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — the NON-NEGOTIABLE fix, must land first.
- **US2 (Phase 3)**: Independent of US1, but logically related (both address Principle IV compliance).
- **US3 (Phase 4)**: Independent.
- **US4 (Phase 5)**: Depends on T002 and benefits from US1/US3's test tasks being written first.
- **Polish (Phase 6)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (dual-scoping) — the tier's second Critical/NON-NEGOTIABLE fix, alone brings the module into Principle IV compliance.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US2/US3/US4 — High/Medium, can proceed in any order once US1 is verified.

## Cross-reference (047-shipping-audit)

`specs/047-shipping-audit` (Shipping module audit, merged to `master`) closed
the rollout-wide `App\Traits\ResolvesTenantContext::resolvedTenantId()`
`vendor-api` branch bug first flagged here in 030. **The middleware and enum
030 built — `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware`
and `Modules\Vendor\App\Enums\TenantVendorStatus` — were consumed unchanged by
047**: 047 mounted the middleware on Shipping's vendor route group and
compared `tenant_vendors.status` against `TenantVendorStatus::APPROVED->value`
(never the string `'approved'`). No edits to `Modules/Vendor` were made by
047. The shared-trait fix's only live downstream beneficiary is Inventory
(`049-inventory-audit`), whose sequenced cleanup of its `??` dead fallback is
now unblocked.

