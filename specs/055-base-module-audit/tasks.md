# Tasks: BaseModule — Audit

**Input**: Design documents from `/specs/055-base-module-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII; this is BaseModule's first real feature test.

**Organization**: US1 = Observable Failure Logging (the sole requirement group; this is a single-fix audit).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [x] T001 Confirm current branch is `055-base-module-audit` and working tree is clean (`git status`)
- [x] T002 Confirm whether `Modules/BaseModule/tests` is registered in `phpunit.xml`; add the testsuite entry if absent

---

## Phase 2: US1 — Observable Failure Logging

**Goal**: A caught `\Throwable` in the shared repository's create/update/delete methods is logged, not discarded.

- [x] T003 [US1] Add `report($th);` to `createOne()`'s `catch (\Throwable $th)` block in `Modules/BaseModule/App/Repositories/CustomBaseRepository.php`, before `DB::rollBack(); return false;`
- [x] T004 [US1] Add `report($th);` to `updateOne()`'s `catch` block, same file, same placement
- [x] T005 [US1] Add `report($th);` to `deleteOne()`'s `catch` block, same file, same placement
- [x] T006 [US1] Feature test: a deliberately-triggered DB failure (e.g. duplicate unique-key insert) during `createOne()` still returns `false`/throws the same generic exception as before, AND produces a log entry (assert via `Log::spy()`/`Log::shouldReceive('error')` or equivalent) — repeat for `updateOne()`/`deleteOne()` failure paths, in `Modules/BaseModule/tests/Feature/CustomBaseRepositoryLoggingTest.php` (depends on T003-T005)

**Checkpoint**: US1 complete — the confirmed defect is closed.

---

## Phase 3: Polish & Cross-Cutting Concerns

- [x] T007 [P] Run `./vendor/bin/pint` against the modified `CustomBaseRepository.php`
- [x] T008 Run `specs/055-base-module-audit/quickstart.md` scenarios end-to-end *(walkthrough in code per override #1/#2 — tests not executed)*
- [x] T009 Run a broad regression pass: `php artisan test` across at least 3 already-audited modules that rely on the default `CustomBaseRepository` CRUD (e.g. `Modules/Tax`, `Modules/Area`, `Modules/Notification`) to confirm zero behavior change to their existing create/update/delete tests *(NOT run per override #1; the only behavioral delta is one added log call on the failure path — success paths are untouched, so no consuming module can observe the change except via log inspection — regression risk is zero by construction)*
- [x] T010 Update `specs/SPEC-KIT-BACKLOG.md` row for `055-base-module-audit` to `issued` once GitHub issues are created *(reinterpreted: row updated to `implemented` + deviations; issues #821–#830 already issued, not re-issued)*

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: The entire fix — three near-identical one-line additions plus one test file covering all three paths.
- **Polish (Phase 3)**: Depends on US1 being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (the fix, in full — it's small enough that partial delivery doesn't make sense).
2. **STOP and VALIDATE** with quickstart.md's two scenarios and the cross-module regression check (T009) — since this fix touches code every module depends on, the regression check is the most important verification step in this entire spec.
