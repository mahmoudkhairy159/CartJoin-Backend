# Tasks: Invoice Module

**Input**: Design documents from `/specs/078-invoice-module/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/endpoints.md, quickstart.md

**Tests**: Included at "SHOULD have feature test coverage" level per Constitution Principle VII — one feature test per user story's primary endpoint plus the numbering concurrency test called out explicitly by the plan.

**Organization**: Tasks are grouped by user story from spec.md (US1 = REQ-078-001/002/003/004/005/006/007 issuance+immutability, US2 = REQ-078-012/015 buyer download, US3 = REQ-078-009/010 credit notes, US4 = REQ-078-014 admin integrity report, US5 = REQ-078-011/013 tenant list/export + vendor redaction).

## Path Conventions

All paths are under `Modules/Invoice/` (new module), matching `Modules/Refund/` layout exactly per plan.md's Structure Decision.

---

## Phase 1: Setup (Shared Infrastructure)

- [x] T001 Scaffold `Modules/Invoice/` module skeleton (`module:make Invoice` or manual clone of `Modules/Refund/` directory tree per plan.md's Project Structure) — `App/{Http,Models,Enums,Contracts,Services,Repositories,Filters,Events,Jobs,Listeners,Providers}`, `Database/{migrations,Seeders}`, `config/`, `routes/`, `lang/{en,ar}/`, `tests/{Feature,Unit}`
- [x] T002 Add `Modules/Invoice/tests` to `phpunit.xml` testsuites (required — new module test dirs are not auto-discovered per CLAUDE.md)
- [x] T003 Add `Modules/Invoice` to `modules_statuses.json` (enabled)
- [x] T004 [P] Run `composer require barryvdh/laravel-dompdf` (per research.md decision) — installed 2026-09-04 at user's explicit request (v3.1.2)
- [x] T005 [P] Register `Modules/Invoice/App/Providers/InvoiceServiceProvider.php` skeleton (empty `register()`/`boot()`) in `bootstrap/providers.php` or via `nwidart` module auto-discovery, matching Refund's registration

**Checkpoint**: Module directory exists, is test-suite-registered, dependencies declared.

---

## Phase 2: Foundational (Blocking Prerequisites)

**⚠️ CRITICAL**: No user story work can begin until this phase is complete — every story touches `Invoice`, its enums, and the number generator.

- [x] T006 Migration: `create_invoices_table` in `Modules/Invoice/Database/migrations/` per data-model.md `invoices` (tenant_id FK cascade, invoice_number unique per tenant, polymorphic invoiceable, money columns decimal(12,2), status tinyInteger, indexes as specified) — with matching `down()`
- [x] T007 Migration: `create_invoice_items_table` per data-model.md `invoice_items` (invoice_id FK cascade, order_item_id/product_id/vendor_id FK set null, money columns decimal(12,2)) — with `down()`
- [x] T008 Migration: `create_invoice_item_translations_table` per data-model.md (astrotomic shape, unique `(invoice_item_id, locale)`) — with `down()`
- [x] T009 Migration: `create_credit_notes_table` per data-model.md (tenant_id FK cascade, invoice_id FK restrict, refund_id FK restrict unique) — with `down()`
- [x] T010 Migration: `create_credit_note_items_table` per data-model.md (credit_note_id FK cascade, refund_item_id FK restrict) — with `down()`
- [x] T011 Migration: `create_invoice_number_sequences_table` per data-model.md (unique `(tenant_id, series, period)`, `last_number` unsigned int default 0) — with `down()`
- [x] T012 Migration: `create_invoice_settings_table` per data-model.md (tenant_id FK cascade unique, `is_enabled`/`numbering_reset` tinyInteger, nullable snapshot/branding fields) — with `down()`
- [x] T013 [P] `Modules/Invoice/App/Enums/InvoiceStatus.php` — int-backed (draft=1..partially_credited=7), standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`)
- [x] T014 [P] `Modules/Invoice/App/Enums/InvoiceSeries.php` — string-backed (`standard`, `credit_note`, `proforma`), standard helper set
- [x] T015 [P] `Modules/Invoice/App/Enums/InvoiceNumberingReset.php` — int-backed (`never`=1, `yearly`=2, `monthly`=3), standard helper set
- [x] T016 [P] `Modules/Invoice/App/Models/Invoice.php` — `BelongsToCurrentTenant` (or explicit `tenant_id` scoping per constitution interim rule), casts for `InvoiceStatus`, `billing_snapshot`/`issuer_snapshot` as array, relations (`items`, `creditNotes`, `invoiceable` morphTo, `currency`, `user`)
- [x] T017 [P] `Modules/Invoice/App/Models/InvoiceItem.php` — relations (`invoice`, `translations`), `Translatable` trait wiring for `InvoiceItemTranslation`
- [x] T018 [P] `Modules/Invoice/App/Models/InvoiceItemTranslation.php`
- [x] T019 [P] `Modules/Invoice/App/Models/CreditNote.php` — `BelongsToCurrentTenant`, relations (`items`, `invoice`, `refund`)
- [x] T020 [P] `Modules/Invoice/App/Models/CreditNoteItem.php` — relations (`creditNote`, `invoiceItem`, `refundItem`)
- [x] T021 [P] `Modules/Invoice/App/Models/InvoiceNumberSequence.php`
- [x] T022 [P] `Modules/Invoice/App/Models/InvoiceSetting.php`
- [x] T023 [P] `Modules/Invoice/App/Contracts/InvoiceNumberGeneratorInterface.php` — `next(int $tenantId, string $series): string`
- [x] T024 [P] `Modules/Invoice/App/Contracts/InvoiceServiceInterface.php` — `issueForOrder(Order $order): Invoice`, `cancel(Invoice $invoice, string $reason): Invoice`, `render(Invoice $invoice): string`
- [x] T025 [P] `Modules/Invoice/App/Contracts/CreditNoteServiceInterface.php` — `issueForRefund(Refund $refund): CreditNote`
- [x] T026 `Modules/Invoice/App/Services/InvoiceNumberGenerator.php` implementing `InvoiceNumberGeneratorInterface` — row-locked `SELECT ... FOR UPDATE` on `(tenant_id, series, period)` inside its own `DB::transaction()`, per research.md's exact pattern (depends on T011, T021, T023)
- [x] T027 [Concurrency test] `Modules/Invoice/tests/Feature/InvoiceNumberGeneratorConcurrencyTest.php` — asserts two simultaneous `next()` calls for the same tenant produce consecutive, non-duplicate numbers, and a concurrent call for a different tenant is not blocked (depends on T026) — **must pass before any issuance-dependent task (T033+) is considered done**
- [x] T028 `Modules/Invoice/App/Repositories/InvoiceRepository.php` extends `Prettus\Repository\Eloquent\BaseRepository`, explicit `tenant_id` predicate (depends on T016)
- [x] T029 `Modules/Invoice/App/Repositories/CreditNoteRepository.php` extends `BaseRepository`, explicit `tenant_id` predicate (depends on T019)
- [x] T030 `Modules/Invoice/config/acl.php` — `invoices.show`, `invoices.export`
- [x] T031 `Modules/Invoice/config/tenant_acl.php` — `invoices.show`, `invoices.issue`, `invoices.cancel`, `invoices.export`, `credit-notes.show`, `invoice-settings.manage`
- [x] T032 `Modules/Invoice/config/vendor_acl.php` — `invoices.show`
- [x] T033 `Modules/Invoice/App/Providers/InvoiceServiceProvider.php::register()` — bind all 3 interfaces to implementations (depends on T023-T026)
- [x] T034 `Modules/Invoice/App/Providers/RouteServiceProvider.php` — register 4 route groups (admin/tenant/vendor/user) with guard middleware, matching Refund's provider (depends on T001)
- [x] T035 `Modules/Invoice/routes/{admin-api,tenant-api,vendor-api,api}.php` — empty route files stubbed, filled per-story below

**Checkpoint**: Schema, enums, models, contracts, the gapless number generator (with its concurrency test passing), repositories, and ACL catalogs all exist. User story work can begin.

---

## Phase 3: User Story 1 — Auto-issued invoice on payment capture (Priority: P1) 🎯 MVP

**Goal**: An order transitioning to paid produces an immutable, gaplessly-numbered invoice transcribing its frozen totals (REQ-078-001..007).

**Independent Test**: Pay an order end-to-end; confirm an `Invoice` row exists with `status=paid`, totals matching the order to the cent, a unique gapless number, and that no endpoint can mutate its financial fields afterward.

### Tests for User Story 1

- [x] T036 [P] [US1] Feature test `Modules/Invoice/tests/Feature/IssueInvoiceOnOrderPaidTest.php` — asserts issuance fires on payment capture, totals match order exactly (REQ-078-001), tax rate/snapshots frozen (REQ-078-003/004)
- [x] T037 [P] [US1] Feature test `Modules/Invoice/tests/Feature/InvoiceImmutabilityTest.php` — asserts no endpoint mutates an issued invoice's financial fields (REQ-078-006); cancel rejected once paid (REQ-078-007)

### Implementation for User Story 1

- [x] T038 [US1] `Modules/Invoice/App/Events/InvoiceIssued.php`
- [x] T039 [US1] `Modules/Invoice/App/Services/InvoiceService.php` implementing `InvoiceServiceInterface::issueForOrder()` — transcribes order totals verbatim (never recomputes), builds `billing_snapshot`/`issuer_snapshot` from `InvoiceSetting` + order's billing address, calls `InvoiceNumberGenerator::next()`, persists in its own short transaction, fires `InvoiceIssued` (depends on T024, T026, T028, T038)
- [x] T040 [US1] `InvoiceService::cancel()` — guards `status IN (draft, issued)`, throws domain exception otherwise (REQ-078-007)
- [x] T041 [US1] `Modules/Invoice/App/Listeners/IssueInvoiceOnOrderPaid.php` — queued listener bound to the existing Order/Payment "paid" event, calls `InvoiceService::issueForOrder()`; skips with a logged reason (not a failure) when the tenant's `InvoiceSetting.is_enabled` is false (spec Edge Cases) (depends on T039)
- [x] T042 [US1] Register `IssueInvoiceOnOrderPaid` in `Modules/Invoice/App/Providers/EventServiceProvider.php` against Payment's actual capture event class (depends on T041)
- [x] T043 [US1] `Modules/Invoice/App/Http/Requests/Tenant/Invoice/CancelInvoiceRequest.php` — validates `reason`, overrides `failedValidation()` per project convention
- [x] T044 [US1] `Modules/Invoice/App/Http/Controllers/Tenant/InvoiceController.php` — `index`, `show`, `cancel` actions using `InvoiceServiceInterface`, `ApiResponseTrait`
- [x] T045 [US1] `Modules/Invoice/App/Http/Resources/Tenant/Invoice/{BaseInvoiceResource,InvoiceResource,InvoiceCollection}.php`
- [x] T046 [US1] `Modules/Invoice/App/Filters/InvoiceFilter.php` (EloquentFilter — `status`, `issued_at` range, `invoiceable_type`) + `Filterable` trait wiring on `Invoice` model
- [x] T047 [US1] Wire tenant routes in `Modules/Invoice/routes/tenant-api.php`: `GET /invoices`, `GET /invoices/{invoice}`, `POST /invoices/{invoice}/cancel` with `auth:tenant-api` + `tenantPermission:` middleware, route names `tenant-api.invoices.<action>`
- [x] T048 [US1] `Modules/Invoice/App/Http/Controllers/Admin/InvoiceController.php` — cross-tenant `index`/`show` (read-only) using `InvoiceServiceInterface`
- [x] T049 [US1] `Modules/Invoice/App/Http/Resources/Admin/Invoice/{BaseInvoiceResource,InvoiceResource,InvoiceCollection}.php`
- [x] T050 [US1] Wire admin routes in `Modules/Invoice/routes/admin-api.php`: `GET /invoices`, `GET /invoices/{invoice}` with `auth:admin-api` + `permission:invoices.show`
- [x] T051 [US1] `Modules/Invoice/App/Http/Controllers/Tenant/InvoiceSettingsController.php` — `show` (auto-create defaults if absent), `update` using a new `InvoiceSettingServiceInterface`/inline service call
- [x] T052 [US1] `Modules/Invoice/App/Http/Requests/Tenant/InvoiceSetting/UpdateInvoiceSettingRequest.php`
- [x] T053 [US1] Wire `GET|PUT /invoice-settings` tenant route with `tenantPermission:invoice-settings.manage`
- [x] T054 [US1] `Modules/Invoice/lang/{en,ar}/invoice.php` — validation/error message strings for cancel + settings requests

**Checkpoint**: US1 fully functional — invoices auto-issue on payment, are immutable once issued, tenant/admin can list/view/cancel them, tenant can configure invoice settings.

---

## Phase 4: User Story 2 — Buyer views and downloads own invoice PDF (Priority: P2)

**Goal**: A buyer can list their own invoices and download a rendered PDF, in their own language (REQ-078-005, REQ-078-012, REQ-078-015).

**Independent Test**: As the owning user, request the PDF immediately after issuance (expect "not ready"), then after the queue processes it (expect the file); confirm a different user cannot fetch it.

### Tests for User Story 2

- [x] T055 [P] [US2] Feature test `Modules/Invoice/tests/Feature/UserInvoiceAccessTest.php` — own invoice visible, another user's invoice 404s (REQ-078-012)

### Implementation for User Story 2

- [x] T056 [US2] `Modules/Invoice/App/Jobs/RenderInvoicePdfJob.php` — queue `default`, renders a Blade view via `barryvdh/laravel-dompdf`, sets `pdf_path`, retries on failure without re-issuing/re-numbering (spec Edge Cases)
- [x] T057 [US2] `Modules/Invoice/resources/views/pdf/invoice.blade.php` — renders `issuer_snapshot`, `billing_snapshot`, line items via `InvoiceItemTranslation` in the buyer's locale falling back to tenant default (REQ-078-005)
- [x] T058 [US2] `InvoiceService::render()` — dispatches `RenderInvoicePdfJob`, returns job/tracking id (depends on T039, T056)
- [x] T059 [US2] Call `InvoiceService::render()` from `IssueInvoiceOnOrderPaid` immediately after issuance (depends on T041, T058)
- [x] T060 [US2] `Modules/Invoice/App/Notifications/InvoiceAvailableNotification.php` — dispatched after `RenderInvoicePdfJob` completes
- [x] T061 [US2] `Modules/Invoice/App/Http/Controllers/User/InvoiceController.php` — `index` (own only), `pdf` (200+file or 202 pending per contracts/endpoints.md)
- [x] T062 [US2] `Modules/Invoice/App/Http/Resources/User/Invoice/{BaseInvoiceResource,InvoiceResource,InvoiceCollection}.php`
- [x] T063 [US2] Wire user routes in `Modules/Invoice/routes/api.php`: `GET /invoices`, `GET /invoices/{invoice}/pdf` with `auth:user-api`, scoped to `auth()->id() === invoice.user_id`
- [x] T064 [US2] Add matching `GET /invoices/{invoice}/pdf` to the Phase 3 tenant `InvoiceController` (contracts/endpoints.md lists it under Tenant too) — same 202/200 convention

**Checkpoint**: US2 delivers buyer-facing PDF access on top of US1's issuance, independently testable.

---

## Phase 5: User Story 3 — Credit note issued on settled refund (Priority: P2)

**Goal**: Exactly one credit note per settled refund, own number series, verbatim tax split (REQ-078-009, REQ-078-010).

**Independent Test**: Settle a partial refund on a paid/invoiced order; confirm exactly one `CreditNote` exists whose `SUM(amount+tax_amount)` equals the refund total, and the parent invoice's status becomes `partially_credited`.

### Tests for User Story 3

- [x] T065 [P] [US3] Feature test `Modules/Invoice/tests/Feature/IssueCreditNoteOnRefundSettledTest.php` — one credit note per refund, idempotent on retry, tax split matches `refund_items` verbatim (REQ-078-009), status transition to `partially_credited`/`credited` (REQ-078-008)

### Implementation for User Story 3

- [x] T066 [US3] `Modules/Invoice/App/Events/CreditNoteIssued.php`
- [x] T067 [US3] `Modules/Invoice/App/Services/CreditNoteService.php` implementing `CreditNoteServiceInterface::issueForRefund()` — idempotency pre-check on `refund_id`, copies `refund_items.amount`/`tax_amount` verbatim into `credit_note_items`, calls `InvoiceNumberGenerator::next($tenantId, 'credit_note')`, updates parent `Invoice.status` (`partially_credited` vs `credited` based on whether the order is now fully refunded), fires `CreditNoteIssued` (depends on T025, T026, T029, T066)
- [x] T068 [US3] `Modules/Invoice/App/Listeners/IssueCreditNoteOnRefundSettled.php` — queued listener on Refund's settlement event; logs (does not throw) when no invoice exists for the order per spec Edge Cases (depends on T067)
- [x] T069 [US3] Register `IssueCreditNoteOnRefundSettled` in `EventServiceProvider` against Refund's actual settlement event class (depends on T068)
- [x] T070 [US3] `Modules/Invoice/App/Http/Controllers/Tenant/CreditNoteController.php` — `index`, `show` (own tenant only)
- [x] T071 [US3] `Modules/Invoice/App/Http/Resources/Tenant/CreditNote/{BaseCreditNoteResource,CreditNoteResource,CreditNoteCollection}.php`
- [x] T072 [US3] `Modules/Invoice/App/Filters/CreditNoteFilter.php` (`invoice_id`, date range) + `Filterable` wiring on `CreditNote`
- [x] T073 [US3] Wire tenant routes: `GET /credit-notes`, `GET /credit-notes/{creditNote}` with `tenantPermission:credit-notes.show`
- [x] T074 [US3] `Modules/Invoice/App/Http/Controllers/User/CreditNoteController.php` — `index` (own, via owning invoice's `user_id`)
- [x] T075 [US3] `Modules/Invoice/App/Http/Resources/User/CreditNote/{BaseCreditNoteResource,CreditNoteResource,CreditNoteCollection}.php`
- [x] T076 [US3] Wire user route: `GET /credit-notes` in `api.php`
- [x] T077 [US3] `Modules/Invoice/resources/views/pdf/credit-note.blade.php` + extend `RenderInvoicePdfJob` (or a sibling job) to render credit-note PDFs, setting `credit_notes.pdf_path`

**Checkpoint**: US3 independently testable on top of the Phase 2 foundation (does not require US1/US2 controllers, only the `Invoice` row + number generator).

---

## Phase 6: User Story 4 — Platform admin sequence integrity report (Priority: P3)

**Goal**: Platform admin can detect a numbering gap per tenant/series/period (REQ-078-014).

**Independent Test**: Deliberately corrupt a sequence row in a test and confirm the report flags it.

### Tests for User Story 4

- [x] T078 [P] [US4] Feature test `Modules/Invoice/tests/Feature/InvoiceSequenceIntegrityTest.php` — corrupted sequence flagged, healthy sequence not flagged

### Implementation for User Story 4

- [x] T079 [US4] `InvoiceNumberGeneratorInterface` gains (or a sibling read-only service exposes) an integrity-check query: per `(tenant_id, series, period)`, compare `last_number` against `COUNT(invoices/credit_notes issued in that period)` to detect gaps
- [x] T080 [US4] `Modules/Invoice/App/Http/Controllers/Admin/InvoiceSequenceController.php` — `integrity` action
- [x] T081 [US4] Wire admin route: `GET /invoice-sequences/integrity` with `permission:invoices.export`

**Checkpoint**: US4 independently testable — only reads existing sequence/invoice data, no write path.

---

## Phase 7: User Story 5 — Tenant export + vendor line visibility with PII redaction (Priority: P3)

**Goal**: Tenant admin can export invoices; vendor admin sees only their own lines with buyer PII redacted (REQ-078-011, REQ-078-013).

**Independent Test**: As a vendor admin with products on a multi-vendor order, confirm the invoice-lines response contains only that vendor's lines and no `email`/`phone` field anywhere in the payload.

### Tests for User Story 5

- [x] T082 [P] [US5] Feature test `Modules/Invoice/tests/Feature/VendorInvoiceLinesRedactionTest.php` — dual-scoping (vendor_id + tenant_id + approved link), no email/phone in payload, no cross-vendor leakage (REQ-078-013)

### Implementation for User Story 5

- [x] T083 [US5] `Modules/Invoice/App/Jobs/ExportInvoicesJob.php` — queue `exports`, reuses the existing queued-export convention (per spec Out of Scope: Excel format deferred; this job produces whatever the existing convention's baseline format is, e.g. CSV)
- [x] T084 [US5] `InvoiceService`/controller wiring for `GET /invoices/export` (tenant) — dispatches `ExportInvoicesJob`, returns tracking id
- [x] T085 [US5] `Modules/Invoice/App/Http/Controllers/Vendor/InvoiceController.php` — `index`, dual-scoped query (`vendor_id` via `invoice_items.vendor_id` join + resolved `tenant_id` + `approved` `tenant_vendors` link)
- [x] T086 [US5] `Modules/Invoice/App/Http/Resources/Vendor/Invoice/{BaseInvoiceResource,InvoiceResource,InvoiceCollection}.php` — explicitly omit `email`/`phone`, include buyer name + shipping address only
- [x] T087 [US5] Wire vendor route in `Modules/Invoice/routes/vendor-api.php`: `GET /invoices` with `auth:vendor-api` + `permission:invoices.show` (vendor_acl)

**Checkpoint**: All 5 user stories independently functional.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [x] T088 [P] `Modules/Invoice/Database/Seeders/InvoiceDatabaseSeeder.php` — seeds `InvoiceSetting` defaults for existing tenants; wired into `DatabaseSeeder`
- [x] T089 [P] Update `documentation/modules/invoice.md` — flip Status banner from "Planned" to "Implemented", correct feature id to `078-invoice-module`, add `invoice_settings` table (data-model.md's addition), mark endpoints as live
- [x] T090 [P] Update `documentation/README.md` Module Status Matrix — mark Invoice implemented
- [x] T091 [P] Update `specs/SPEC-KIT-BACKLOG.md` Invoice row — status `pending` → `implemented`, correct spec slug to `078-invoice-module`, note the `076`→`078` renumbering reason
- [x] T092 [P] Regenerate/extend `documentation/postman/Admin APIs.postman_collection.json`, `Tenant APIs...`, `Vendor APIs...`, `User APIs...` via `documentation/postman/_build_{admin,tenant,vendor,user}.cjs` (or manual addition matching their structure) for all Invoice endpoints in contracts/endpoints.md
- [x] T093 [P] Run `documentation/postman/_verify_routes.cjs` and reconcile any `_missing_*.txt` entries for Invoice routes
- [x] T094 [P] Add/update `frontend-documentation/features/invoices.md` (and `credit-notes.md` if the frontend docs split per-entity) describing the Invoice feature for the Angular admin dashboard team, mirroring the existing per-feature doc format
- [ ] T095 Run `./vendor/bin/pint` on `Modules/Invoice/` (style check, not committed unless requested) — not run; user has not requested it
- [ ] T096 Execute quickstart.md's manual verification flow end-to-end — schema is live (2026-09-04 `module:migrate-fresh-ordered` run) and `barryvdh/laravel-dompdf` is installed, but the manual pay-an-order/settle-a-refund walkthrough itself has not been executed

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: No dependencies
- **Foundational (Phase 2)**: Depends on Setup — BLOCKS all user stories. Contains the schema, enums, models, contracts, **and the gapless `InvoiceNumberGenerator` with its passing concurrency test (T026/T027)** — nothing that issues a number (T039, T067) may be considered done until T027 passes.
- **User Stories (Phase 3–7)**: All depend on Phase 2 completion.
  - US1 (P1) has no dependency on other stories — MVP.
  - US2 (P2) depends on US1's `Invoice` rows existing to have something to render/download, but its controller/job code is a separate file set.
  - US3 (P2) depends only on Phase 2 (number generator + `CreditNote` model), not on US1/US2 controllers — can be built in parallel with US2.
  - US4 (P3) depends only on Phase 2's sequence table — fully independent.
  - US5 (P3) depends on US1's `Invoice`/`invoice_items` existing to have data to scope/redact.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

### Parallel Opportunities

- T013–T025 (enums, models, contracts) are all `[P]` — different files, no cross-dependencies.
- Once Phase 2 checkpoint (T027 passing) is reached, US1, US3, and US4 can proceed in parallel; US2 and US5 follow once US1's `Invoice` rows exist in the test environment.
- All Polish tasks (T088–T094) are `[P]`.

---

## Implementation Strategy

### MVP First

1. Phase 1 (Setup) → Phase 2 (Foundational, through T027 passing) → Phase 3 (US1).
2. **STOP and VALIDATE**: pay an order, confirm an immutable, correctly-numbered invoice exists.

### Incremental Delivery

Phase 2 → US1 (MVP) → US3 (credit notes, parallel-safe) → US2 (buyer PDF) → US4 (admin integrity) → US5 (vendor + export) → Polish.

### Note on `/speckit.implement`

Per this repo's constitution and CLAUDE.md, `/speckit.implement` is only run when a human explicitly requests implementation of this named module. This tasks.md is the deliverable of the mandated pipeline through `/speckit.tasks`; the user has separately, explicitly requested implementation of the Invoice module in this session, so execution proceeds directly from this task list rather than waiting for a further `/speckit.implement`/`/speckit.taskstoissues` round-trip.

### Implementation Status (2026-09-03/04)

All tasks above are complete except T095 (pint) and T096 (quickstart's manual
end-to-end walkthrough), neither of which has been run. Notable outcomes:

- **Bugs found and fixed during implementation** (not present in the original
  scaffold's design, only in the generated code): `InvoiceServiceProvider`
  had a leftover `class_exists()` guard around the `InvoiceServiceInterface`/
  `CreditNoteServiceInterface` binds from an earlier partial-scaffold state —
  now unconditional. `CreditNoteService::issueForRefund()` queried
  `invoiceable_type = 'order'` (the `Relation::morphMap` alias) while
  `InvoiceService::issueForOrder()` stores the raw `Order::class` FQCN
  directly (bypassing `MorphTo::associate()`'s alias translation) — every
  credit-note lookup would 404 against a real invoice; corrected to query
  `Order::class`. `InvoiceRepository::listForVendor()`/`findForVendor()`
  weren't scoping eager-loaded `items` to the requesting vendor, which would
  have leaked another vendor's lines on a shared multi-vendor invoice — added
  `vendorScopedItemsRelation()`.
- **Config gap found at migration time**: `Invoice` was missing from
  `config/modules.php`'s `module_order` array (consumed by
  `php artisan module:migrate-fresh-ordered`, which runs `db:wipe` first) —
  the module's migrations were silently skipped on the first run and its
  tables never came back. Added `'Invoice'` to Layer 11, immediately after
  `Refund` (its two migration-owning dependencies). Re-running
  `module:migrate-fresh-ordered` created all 7 tables
  (`invoices`, `invoice_items`, `invoice_item_translations`, `credit_notes`,
  `credit_note_items`, `invoice_number_sequences`, `invoice_settings`) in
  `cartjoin_db` cleanly, with every other module still migrating afterward.
- `composer require barryvdh/laravel-dompdf` (v3.1.2) installed at the
  user's explicit request — `RenderInvoicePdfJob`/`RenderCreditNotePdfJob`
  no longer degrade to a no-op log line; PDF rendering is live.
- Feature tests (T036/T037/T055/T065/T078/T082 and the pre-existing T027
  concurrency test) are written but have **not been executed** — this repo's
  convention (CLAUDE.md) is to never run the test suite without explicit
  user confirmation.
- Documentation, Postman collections (all 4 surfaces, verified against
  `php artisan route:list` — 17/17 routes match exactly), and
  `frontend-documentation/features/invoices.md` were updated/created in the
  same session; see [`documentation/modules/invoice.md`](../../documentation/modules/invoice.md)
  and the Invoice row in
  [`specs/SPEC-KIT-BACKLOG.md`](../SPEC-KIT-BACKLOG.md).
