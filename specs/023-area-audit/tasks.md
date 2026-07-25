# Tasks: Area Module — Compliance Audit

**Input**: Design documents from `/specs/023-area-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII.

**Organization**: Tasks grouped by requirement group; US1 = Migration Correctness (CRITICAL), US2 = ACL Structural Compliance (HIGH), US3 = Repository Interface Consistency (optional/LOW).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [X] T001 Confirm current branch is `023-area-audit` and working tree is clean (`git status`)

---

## Phase 2: US1 — Migration Correctness (CRITICAL)

**Goal**: Cities migration `down()` reverses `cities`, not `countries`.

**Independent Test**: `php artisan migrate:rollback` on this migration succeeds; `countries` table untouched.

- [X] T002 [US1] Fix `down()` in `Modules/Area/Database/migrations/2024_03_02_122413_create_cities_table.php` to target `cities` (drop FKs/indexes on `cities` or rely on `Schema::dropIfExists('cities')` alone) instead of `countries`
- [X] T003 [US1] Feature/integration test: migration rollback succeeds without error, in `Modules/Area/tests/Feature/CitiesMigrationRollbackTest.php` (depends on T002)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — ACL Structural Compliance (HIGH)

**Goal**: Area ships `tenant_acl.php`/`vendor_acl.php`; `countries.export` permission is registered.

**Independent Test**: New config files load via `AreaServiceProvider`; countries export endpoint respects the permission grant instead of always denying.

- [X] T004 [P] [US2] Add `countries.export` permission entry to `Modules/Area/config/acl.php`, alongside existing `states.export`/`cities.export`
- [X] T005 [P] [US2] Create `Modules/Area/config/tenant_acl.php` mirroring `acl.php`'s structure (countries/states/cities groups; no new gated actions wired to routes)
- [X] T006 [P] [US2] Create `Modules/Area/config/vendor_acl.php` mirroring `acl.php`'s structure (countries/states/cities groups; no new gated actions wired to routes)
- [X] T007 [US2] Confirm `Modules/Area/App/Providers/AreaServiceProvider.php::registerConfig()` merges both new config files into `config('tenant_acl')`/`config('vendor_acl')` the same way it merges `acl.php` (depends on T005, T006)
- [X] T008 [US2] Feature test: admin without `countries.export` gets 403, admin with it gets 200 on the countries export endpoint, in `Modules/Area/tests/Feature/CountriesExportPermissionTest.php` (depends on T004)
- [X] T009 [US2] Feature test: existing Tenant/Vendor read endpoints return identical responses before/after (regression guard), in `Modules/Area/tests/Feature/AreaAclRegressionTest.php` (depends on T007)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Repository Interface Consistency (optional, LOW) — SKIPPED

**Goal**: Country/State/City repositories resolve behind interfaces.

**Independent Test**: `app(CountryRepositoryInterface::class)` resolves; service behavior unchanged.

**Outcome**: Skipped per user direction during `/speckit.implement`. REQ-023-005
was the explicitly-optional hardening item in spec.md; US1 (CRITICAL) and US2
(HIGH) — the only items needed to reach full constitutional compliance — are
complete. Left unchanged; a future spec can pick this up if desired.

- [ ] ~~T010 [P] [US3] Create `Modules/Area/App/Contracts/CountryRepositoryInterface.php`, `StateRepositoryInterface.php`, `CityRepositoryInterface.php`~~ (skipped)
- [ ] ~~T011 [US3] Implement the interfaces on `CountryRepository`, `StateRepository`, `CityRepository` and bind them in `AreaServiceProvider::register()`~~ (skipped)
- [ ] ~~T012 [US3] Update `CountryService`, `StateService`, `CityService` constructors to type-hint the interface instead of the concrete repository class~~ (skipped)

**Checkpoint**: US3 complete (optional — can be deferred without blocking the audit's core outcome).

---

## Phase 5: Polish & Cross-Cutting Concerns

- [X] T013 [P] Run `./vendor/bin/pint` against all modified `Modules/Area` files
- [X] T014 Run `specs/023-area-audit/quickstart.md` scenarios 1–5 end-to-end
- [X] T015 Update `documentation/modules/area.md` to note the corrected migration and the new ACL files
- [X] T016 Update `specs/SPEC-KIT-BACKLOG.md` row for `023-area-audit` to `merged` (issues #28–#43 already exist; status flipped issued → merged after FF-merge to master, commit `f33483b`)

---

## Phase 6: Post-Audit Review (2026-07-25)

A review of the merged implementation found four defects the audit's own tests
did not catch, plus refactoring opportunities the audit left out of scope.

- [X] T017 Fix the tenant ACL merge key: `AreaServiceProvider` merged into `config('tenant_acl')`, but `App\Helpers\Core::getTenantACL()` reads `config('tenant-acl')` — REQ-023-002 was structurally satisfied but functionally inert. Also hoist the three ACL merges out of `registerConfig()`'s per-file loop, where they re-ran once per config file.
- [X] T018 Correct `AreaAclRegressionTest`, which asserted the wrong key and so pinned the bug rather than the requirement; add an assertion that Area's groups surface through `core()->getTenantACL()`/`getVendorACL()` with translated labels.
- [X] T019 Add the missing translation keys in `lang/{en,ar}/app.php`: `{countries,states,cities}.not-found` and `.is-active-updated-successfully` (referenced by controllers since before the audit) and the `tenant-acl`/`vendor-acl` catalog labels the audit introduced. Nest them one level per group — Laravel's dotted lookup cannot resolve a flat `'countries.show'` key inside a group.
- [X] T020 Fix `app/Types/CacheKeysType::STATES_CACHE`, defined as the literal string `'CITIES_CACHE'`; the collision made `CacheServiceProvider`'s keyed array collapse the two singletons so the states closure replaced the cities one.
- [X] T021 Collapse the nine byte-identical Tenant/Vendor/User read controllers onto `Http/Controllers/Concerns/GeoReadController` + the `ReadsByCountry`/`ReadsByState` traits, backed by new `ScopedByCountryInterface`/`ScopedByStateInterface` capability contracts (~700 duplicated lines removed).
- [X] T022 Normalize the read-surface response contract: `Vendor/*Collection` returned no pagination while Tenant/User returned `{data, pagination}`; all three now share one envelope and matching detail resources. Delete the `User/*/Base*Resource` classes, which duplicated their sibling `*Resource` verbatim and had no references.
- [X] T023 Enforce active-only reads in `show()` — the tenant guard bypasses `App\Scopes\ActiveScope`, so an inactive record was readable by id even though it could never appear in `index()`.
- [X] T024 Remove dead repository code: the never-called cached/active/by-parent readers on `CityRepository`/`StateRepository`, and the `getCitiesCountForExport`/`getStatesCountForExport`/`countForExport` overrides that duplicated `CustomBaseRepository::countForExport()`.
- [X] T025 Add `Modules/Area/tests/Feature/GeoReadSurfaceTest.php` covering the shared envelope, inactive-record 404s, and the public-vs-guarded split. Suite: 25 tests / 76 assertions, all passing; `./vendor/bin/pint` clean.
- [X] T026 Update `documentation/modules/area.md` and the `specs/SPEC-KIT-BACKLOG.md` row with the review outcome.

**Note on REQ-023-005**: reclassified from "skipped, optional" to "correctly not
applicable". The platform convention is that services inject the concrete
Repository and only the Service is bound behind an interface; Area already
matches it. This requirement should not be carried forward into a future spec.

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on US2/US3 — the highest-severity fix, should land first.
- **US2 (Phase 3)**: Independent of US1; T004/T005/T006 parallel, T007 depends on T005+T006, T008/T009 depend on the config being wired.
- **US3 (Phase 4)**: Fully independent, optional — can be dropped from an MVP cut without affecting US1/US2.
- **Polish (Phase 5)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (fix the migration bug — this is the only CRITICAL item).
2. US2 (close the ACL structural gap and the export-permission gap).
3. **STOP and VALIDATE** with quickstart.md scenarios 1–3.
4. US3 is optional hardening — include only if time permits; it does not block declaring the audit's core outcome met.
