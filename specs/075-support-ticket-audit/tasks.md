# Tasks: SupportTicket Module — Audit

**Input**: Design documents from `/specs/075-support-ticket-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII.

**Organization**: US1 = Tenant Context Resolution on Submission, US2 = Threaded Messaging.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `075-support-ticket-audit` and working tree is clean (`git status`)
- [ ] T002 Confirm whether `Modules/SupportTicket/tests` is registered in `phpunit.xml`; add the testsuite entry if absent

---

## Phase 2: US1 — Tenant Context Resolution on Submission

**Goal**: Every customer-submitted ticket is visible to the correct tenant.

- [ ] T003 [US1] Modify `Modules/SupportTicket/App/Http/Controllers/User/SupportTicketController.php::store()`: resolve `tenant_id` from `$request->header('X-Tenant-Id') ?? $request->query('tenant_id')`, reject with a clear error if unresolvable, and merge into the data passed to `createOne()`
- [ ] T004 [US1] Feature test: a ticket submitted with a valid `X-Tenant-Id` header is immediately visible in that tenant's `Tenant\SupportTicketController::index()`; a ticket submitted with no resolvable tenant context is rejected, not silently created with `tenant_id = NULL`, in `Modules/SupportTicket/tests/Feature/TicketTenantResolutionTest.php` (depends on T003)

**Checkpoint**: US1 complete — the Critical defect is closed.

---

## Phase 3: US2 — Threaded Messaging

**Goal**: A ticket supports an actual multi-message conversation with correct visibility enforcement.

- [ ] T005 [US2] Add `addMessage(int $ticketId, string $authorType, int $authorId, string $body, SupportTicketVisibility $visibility): SupportTicketMessage` to `Modules/SupportTicket/App/Contracts/SupportTicketServiceInterface.php`
- [ ] T006 [US2] Create `Modules/SupportTicket/App/Repositories/SupportTicketMessageRepository.php` extending `CustomBaseRepository`
- [ ] T007 [US2] Implement `SupportTicketService::addMessage()` — writes a `SupportTicketMessage` scoped to the parent ticket's `tenant_id`
- [ ] T008 [US2] Create `Modules/SupportTicket/App/Http/Controllers/{Admin,Tenant,User}/SupportTicketMessageController.php` (index/store, nested under the ticket resource; User surface forces `visibility = public` on create and filters to `public` on read)
- [ ] T009 [US2] Create `Modules/SupportTicket/App/Http/Requests/{Admin,Tenant,User}/SupportTicketMessages/StoreSupportTicketMessageRequest.php` with `failedValidation()` overrides
- [ ] T010 [US2] Create `Modules/SupportTicket/App/resources/{Admin,Tenant,User}/SupportTicketMessage/SupportTicketMessageResource.php`
- [ ] T011 [US2] Wire message routes into `Modules/SupportTicket/routes/{admin,tenant,user}-api.php`, nested under the existing ticket routes
- [ ] T012 [US2] Feature test: an internal-visibility message created by a Tenant Admin never appears in the User surface's message list; a User's own message is always `visibility = public` regardless of any submitted value and is visible to both the User and the reviewing Tenant/Admin, in `Modules/SupportTicket/tests/Feature/MessageThreadTest.php` (depends on T005-T011)

**Checkpoint**: US2 complete.

---

## Phase 4: Polish & Cross-Cutting Concerns

- [ ] T013 [P] Run `./vendor/bin/pint` against all new/modified `Modules/SupportTicket` files
- [ ] T014 Run `specs/075-support-ticket-audit/quickstart.md` scenarios end-to-end
- [ ] T015 Correct `documentation/modules/support-ticket.md`: note that the "threaded workflow" is now actually implemented (messages); note attachments/links remain schema-only, deferred
- [ ] T016 Update `specs/SPEC-KIT-BACKLOG.md` row for `075-support-ticket-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Independent, highest priority (Critical severity) — fix first.
- **US2 (Phase 3)**: Independent of US1, can be built in parallel, but validated after since it's lower severity.
- **Polish (Phase 4)**: Depends on both stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (tenant resolution fix) — the single highest-priority fix in this spec; ship this alone if time-constrained.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US2 (threaded messaging) — validate with quickstart.md scenario 2; this closes out the SupportTicket audit.
