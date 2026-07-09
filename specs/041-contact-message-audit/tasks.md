# Tasks: ContactMessage Module — Compliance Audit

**Input**: Design documents from `/specs/041-contact-message-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (module has no `tests/` directory at all today); carries two Critical correctness fixes.

**Organization**: US1 = Crash Fix (CRITICAL), US2 = Foreign Key Fix (CRITICAL), US3 = Rate Limiting (HIGH), US4 = Guest Access Resolution (MEDIUM), US5 = Assignment Semantics Fix (MEDIUM), US6 = Dead Code Cleanup (LOW), US7 = Test Coverage (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `041-contact-message-audit` and working tree is clean (`git status`)
- [ ] T002 Create `Modules/ContactMessage/tests/{Feature,Unit}` directories and add a `Modules/ContactMessage/tests` entry to `phpunit.xml`

---

## Phase 2: US1 — Crash Fix (CRITICAL)

- [ ] T003 [US1] Change `Admin/Reports/ContactMessageReportController` to extend `BaseController` (or implement `internalServerErrorResponse()` locally if extending isn't viable)
- [ ] T004 [US1] Feature test: forced exception in `index()`/`export()` returns a graceful error response, not a fatal error, in `Modules/ContactMessage/tests/Feature/ContactMessageReportControllerTest.php` (depends on T003)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Foreign Key Fix (CRITICAL)

- [ ] T005 [US2] Write migration `convert_updated_by_to_polymorphic_on_contact_messages_table.php`: drop the FK-constrained `updated_by` column, add nullable `updated_by_id`/`updated_by_type`
- [ ] T006 [US2] Update `ContactMessageService::updateStatus()` to write the polymorphic pair based on the resolved guard (`admin-api` → `Admin::class`, `tenant-api` → `TenantAdmin::class`)
- [ ] T007 [US2] Feature test: Tenant Admin status update succeeds with correct polymorphic `updated_by`, in `Modules/ContactMessage/tests/Feature/ContactMessageStatusUpdateTest.php` (depends on T005-T006)

**Checkpoint**: US2 complete — both Critical bugs fixed.

---

## Phase 4: US3 — Rate Limiting (HIGH)

- [ ] T008 [US3] Add `throttle` middleware to `POST /contact-messages` in `routes/user-api.php`
- [ ] T009 [P] [US3] Add `throttle` middleware to the Admin/Tenant export routes
- [ ] T010 [US3] Feature test: rapid repeated submissions/exports return 429 beyond threshold, in `Modules/ContactMessage/tests/Feature/ContactMessageRateLimitTest.php` (depends on T008-T009)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Guest Access Resolution (MEDIUM)

- [ ] T011 [US4] Update `documentation/modules/contact-message.md` to correctly describe submission as requiring an authenticated customer, not a guest

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Assignment Semantics Fix (MEDIUM)

- [ ] T012 [US5] Reconcile `assigned_to_id` validation in `UpdateContactStatusRequest.php` with actual assignment semantics (Admin vs. Tenant Admin) and add a tenant-relationship check
- [ ] T013 [US5] Feature test: assignment to an unrelated-tenant admin is rejected (depends on T012)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Dead Code Cleanup (LOW)

- [ ] T014 [US6] Remove `Modules/ContactMessage/App/Filters/ContactMessageReplyFilter.php`

**Checkpoint**: US6 complete.

---

## Phase 8: US7 — Test Coverage (MEDIUM)

- [ ] T015 [P] [US7] Write `Modules/ContactMessage/tests/Feature/ContactMessageControllerTest.php` covering submission and Admin/Tenant CRUD (401/403/422/200/201/404)
- [ ] T016 [US7] Add `getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()` to `ContactMessageStatus` and cover with a unit test

**Checkpoint**: US7 complete.

---

## Phase 9: Polish & Cross-Cutting Concerns

- [ ] T017 [P] Run `./vendor/bin/pint` against all modified/new `Modules/ContactMessage` files
- [ ] T018 Run `specs/041-contact-message-audit/quickstart.md` scenarios 1–5 end-to-end
- [ ] T019 Update `specs/SPEC-KIT-BACKLOG.md` row for `041-contact-message-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — Critical, land first.
- **US2 (Phase 3)**: No dependency on other stories — Critical, land first alongside US1.
- **US3 (Phase 4)**: Independent.
- **US4 (Phase 5)**: Independent.
- **US5 (Phase 6)**: Independent.
- **US6 (Phase 7)**: Independent.
- **US7 (Phase 8)**: Depends on T002 and benefits from US1-US3's test tasks being written first.
- **Polish (Phase 9)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 + US2 (crash fix, FK fix) — the two Critical correctness bugs.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3/US4/US5/US6/US7 — High/Medium/Low, can proceed in any order once US1/US2 are verified.
