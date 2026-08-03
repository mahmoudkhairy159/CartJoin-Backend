# Tasks: Shipping Module — Compliance Audit

**Input**: Design documents from `/specs/047-shipping-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage); this module carries two High-severity Principle I/IV fixes, one of which is a repo-wide shared-file change.

**Organization**: US1 = Vendor Tenant-Context Resolution (HIGH, repo-wide), US2 = Vendor Approval Enforcement (HIGH), US3 = Strict-Types Hygiene (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `047-shipping-audit` and working tree is clean (`git status`)
- [X] T002 Add `Modules/Shipping/tests` test suite entry to `phpunit.xml` (currently absent — confirmed via `grep -n "Shipping" phpunit.xml`)

---

## Phase 2: US1 — Vendor Tenant-Context Resolution (HIGH, repo-wide)

**Goal**: `resolvedTenantId()` resolves the real active tenant workspace for the `vendor-api` guard, fixing the shared trait for every consuming module in one change.

- [X] T003 [US1] In `app/Traits/ResolvesTenantContext.php::resolvedTenantId()`, change the `vendor-api` case to read the `X-Tenant-Id` header (falling back to a `tenant_id` query parameter), matching Cart's/Wishlist's own `resolveTenantId()` pattern, instead of `Auth::guard('vendor-api')->user()->tenant_id`
- [X] T004 [US1] Feature test: a Vendor-guard Shipping request with a valid `X-Tenant-Id` header correctly scopes `index`/`show`/`store`/`addTracking`/`addEvent` to that tenant, in `Modules/Shipping/tests/Feature/VendorShipmentControllerTest.php` (depends on T003)
- [X] T005 [US1] Run `php artisan test Modules/Brand/tests Modules/Product/tests Modules/Pricing/tests Modules/Banner/tests` (whichever exist) to confirm no regression from the shared trait change (depends on T003)

**Checkpoint**: US1 complete — the Vendor shipment surface, and every other module's Vendor surface using the trait, now resolves tenant context correctly.

---

## Phase 3: US2 — Vendor Approval Enforcement (HIGH)

**Goal**: A vendor whose tenant approval has been revoked cannot perform any Vendor shipment action.

- [X] T006 [US2] Add an `ensureVendorApproved(int $tenantId, int $vendorId): void` helper to `Modules/Shipping/App/Services/ShipmentService.php`, checking `tenant_vendors.status = 'approved'` for the pair via a `DB::table` existence check, throwing `ModelNotFoundException` when not approved
- [X] T007 [US2] Call `ensureVendorApproved()` at the start of `listForVendor`, `findOneForVendor`, `createForVendor`, `addTrackingForVendor`, `addEventForVendor` (depends on T006)
- [X] T008 [US2] Feature test: a vendor with a revoked/non-approved `tenant_vendors` link is rejected (404) from all five Vendor actions, even with genuine order-item ownership, in `Modules/Shipping/tests/Feature/VendorApprovalTest.php` (depends on T006-T007)

**Checkpoint**: US2 complete — the "approved" half of Principle IV's dual-scoping requirement is now enforced.

---

## Phase 4: US3 — Strict-Types Hygiene (MEDIUM)

- [X] T009 [P] [US3] Add `declare(strict_types=1);` to `Modules/Shipping/App/Providers/ShippingServiceProvider.php`
- [X] T010 [P] [US3] Add `declare(strict_types=1);` to `Modules/Shipping/App/Providers/RouteServiceProvider.php`
- [X] T011 [P] [US3] Add `declare(strict_types=1);` to `Modules/Shipping/App/Providers/EventServiceProvider.php`
- [X] T012 [US3] Verify with `grep -L "declare(strict_types=1);" Modules/Shipping/App/Providers/*.php` returning empty output (depends on T009-T011)

**Checkpoint**: US3 complete.

---

## Phase 5: Polish & Cross-Cutting Concerns

- [X] T013 [P] Run `./vendor/bin/pint` against all modified `Modules/Shipping` files and `app/Traits/ResolvesTenantContext.php`
- [X] T014 Run `specs/047-shipping-audit/quickstart.md` scenarios 1–4 end-to-end
- [X] T015 Add a note to `specs/030-vendor-audit/tasks.md`, `specs/034-brand-audit/tasks.md`, `specs/035-product-audit/tasks.md`, `specs/036-pricing-audit/tasks.md`, and `specs/038-banner-audit/tasks.md` cross-referencing that the shared `ResolvesTenantContext` bug they each independently flagged is fixed by this spec's T003
- [X] T016 Update `specs/SPEC-KIT-BACKLOG.md` row for `047-shipping-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — highest blast radius (repo-wide), should land and be regression-tested first.
- **US2 (Phase 3)**: Independent of US1, but logically follows it (both fixes touch the Vendor shipment path; testing US2 after US1 avoids conflating two simultaneous behavior changes).
- **US3 (Phase 4)**: Fully independent — can run in parallel with US1/US2.
- **Polish (Phase 5)**: Depends on all desired stories being complete.

---

## Phase 6: Audit findings beyond the issued task list (added during implementation)

These were not in the issued task list (issues #619–#634) but were required
by the audit's ground-truth pass against the live code. Each is recorded as a
deviation / new finding, per `prompt.md`.

- [X] T017 [deviation] **REQ-047-001 mechanism corrected.** The spec
  prescribed only the shared-trait change. The repo already has
  `ResolveVendorTenantMiddleware` (built in 030) mounted by seven modules;
  Shipping never mounted it. Fix: mount the middleware on Shipping's vendor
  route group (the primary fix, satisfying REQ-047-001 *and* REQ-047-002 at
  the edge) + switch `Vendor/ShipmentController` to the middleware-merged
  `tenantId()` read + drop the trait from that controller. The shared-trait
  change (T003) was still made per the Clarification, as the secondary fix.
- [X] T018 [deviation] **Trait blast radius corrected.** The spec claimed
  Brand/Product/Pricing/Banner/Shipping use the trait. Reality: only three
  application files import it (Pricing's `ProductPriceService`, Inventory's
  Vendor adjustment controller, Shipping's Vendor controller — now decoupled).
  Brand/Product/Banner have their own local `resolvedTenantId()`. Recorded in
  backlog note + T015 cross-references.
- [X] T019 [deviation] **REQ-047-002 value corrected.** `research.md` and T006
  specified `where('status', 'approved')`. `tenant_vendors.status` is a
  tinyint enum (`TenantVendorStatus::APPROVED = 2`). Fix compares
  `TenantVendorStatus::APPROVED->value` — never a string literal.
- [X] T020 [new finding, §6.1] **`shipment_events.status` was a `string`
  column feeding an int-backed enum cast — a live 500.** The migration column,
  model cast, request rule, and resource were all fixed in one coherent edit
  to `unsignedTinyInteger` + `ShipmentStatus` cast + `integer`/`Rule::in(...)`
  + `status_label`. In-place migration edit (no new file), per Hard Override 4.
- [X] T021 [Phase D, §7] **Documentation corrected.** `documentation/modules/shipping.md`
  (contracts, service methods, calculator signatures, shipment_events.status,
  vendor surface enforcement, conventions, endpoints + X-Tenant-ID, Carrier
  Phase 2) and `documentation/README.md` (matrix row scaffolded → Active).

## Implementation Strategy

### MVP First

1. Setup → US1 (shared trait fix) — the highest-value, highest-blast-radius fix; run the cross-module regression suite immediately.
2. **STOP and VALIDATE** with quickstart.md scenario 1, and confirm Brand/Product/Pricing/Banner's existing suites (if any) still pass.
3. US2 (approval enforcement) — validate with quickstart.md scenario 2.
4. US3 — Medium severity, can proceed in parallel with either story once Setup is done.
