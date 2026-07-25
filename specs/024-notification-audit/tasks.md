# Tasks: Notification Module — Compliance Audit

**Input**: Design documents from `/specs/024-notification-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII.

**Organization**: US1 = Repository Pattern Compliance (CRITICAL, non-negotiable per Governance), US2 = Transaction Discipline (MEDIUM), US3 = Statistics Efficiency (optional, LOW).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [x] T001 Confirm current branch is `024-notification-audit` and working tree is clean (`git status`)

---

## Phase 2: US1 — Repository Pattern Compliance (CRITICAL)

**Goal**: `NotificationRepository` extends `CustomBaseRepository`, closing the one NON-NEGOTIABLE Principle II gap in this tier.

**Independent Test**: Every existing `NotificationRepository` public method used by `NotificationService` returns identical results for identical inputs; class declaration shows the `extends` clause.

- [x] T002 [US1] Add `extends CustomBaseRepository` to `Modules/Notification/App/Repositories/NotificationRepository.php`; implement the required abstract `model()` method returning `Notification::class`; verify no method name collisions between existing custom methods and inherited base methods
- [x] T003 [US1] Run/write feature tests covering every existing `NotificationRepository` method (single send lookup, broadcast recipient query, pagination, filtering) to confirm zero behavior change, in `Modules/Notification/tests/Feature/NotificationRepositoryComplianceTest.php` (depends on T002)

**Checkpoint**: US1 complete — the tier's one NON-NEGOTIABLE gap is closed.

---

## Phase 3: US2 — Transaction Discipline for Broadcast (MEDIUM)

**Goal**: `sendBroadcast()`'s DB writes are atomic; job dispatch happens strictly after commit.

**Independent Test**: A forced mid-loop failure leaves zero partial pivot rows; a successful broadcast behaves identically to today.

- [x] T004 [US2] Restructure `NotificationService::sendBroadcast()` in `Modules/Notification/App/Services/NotificationService.php`: wrap notification creation + all pivot-row writes in `DB::transaction()`; move all `SendNotificationJob::dispatch()` calls to a loop that runs after the transaction closure returns (depends on T002, since the transaction wraps repository calls that now go through the base class)
- [x] T005 [US2] Feature test: forced failure mid-loop (e.g. duplicate pivot key) results in zero persisted pivot rows for that broadcast and zero job dispatches, in `Modules/Notification/tests/Feature/BroadcastTransactionTest.php` (depends on T004)
- [x] T006 [US2] Feature test: a normal successful broadcast still creates the notification + all pivot rows + dispatches one job per recipient, unchanged from pre-audit behavior, in the same test file (depends on T004)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Statistics Endpoint Efficiency (optional, LOW)

**Goal**: `statistics()` issues 1 query instead of 6, same payload.

**Independent Test**: Query-count assertion; payload shape/values unchanged.

- [x] T007 [US3] Replace the six independent `Notification::count()`/`::where(...)->count()` calls in `Modules/Notification/App/Http/Controllers/Admin/NotificationController.php::statistics()` with a single `selectRaw()` aggregate query
- [x] T008 [US3] Feature test: assert query count drops from 6 to 1 and payload values match a fixture's expected counts, in `Modules/Notification/tests/Feature/NotificationStatisticsQueryCountTest.php` (depends on T007)

**Checkpoint**: US3 complete (optional — can be deferred without blocking the audit's core outcome).

---

## Phase 5: Polish & Cross-Cutting Concerns

- [x] T009 [P] Run `./vendor/bin/pint` against all modified `Modules/Notification` files
- [x] T010 Run `specs/024-notification-audit/quickstart.md` scenarios 1–4 end-to-end
- [x] T011 Update `documentation/modules/notification.md` to note the repository base-class fix and the broadcast transaction boundary
- [x] T012 Update `specs/SPEC-KIT-BACKLOG.md` row for `024-notification-audit` — originally the issue-creation tracker; issues #44–#55 already exist, so this task is satisfied by updating the backlog row to `merged` (commit `1c4b2eb`) post-implementation

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on US2/US3 — the NON-NEGOTIABLE fix, should land first since US2 builds on the repository change.
- **US2 (Phase 3)**: Depends on US1 (T004 depends on T002) since the transaction wraps repository calls that now route through the new base class.
- **US3 (Phase 4)**: Fully independent of US1/US2 — optional, can run any time.
- **Polish (Phase 5)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (the one NON-NEGOTIABLE Principle II fix — this alone brings the module into full constitutional compliance).
2. US2 (data-integrity hardening for broadcast).
3. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
4. US3 is optional — include only if time permits.
