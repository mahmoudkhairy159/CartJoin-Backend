# Implementation Plan: Invoice Module

**Branch**: `078-invoice-module` (spec-only; this repo does not cut a git branch per feature — work lands on `master`) | **Date**: 2026-09-03 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/078-invoice-module/spec.md`

## Summary

Build `Modules/Invoice/` as a new `nwidart/laravel-modules` module owning
`Invoice`, `InvoiceItem`, `InvoiceItemTranslation`, `CreditNote`,
`CreditNoteItem`, `InvoiceNumberSequence`. It transcribes Order's frozen
totals into an immutable, gaplessly-numbered document on payment capture,
issues one credit note per settled refund, and renders PDFs asynchronously.
Numbering uses a per-`(tenant_id, series, period)` row-locked sequence table,
issued in its own short transaction outside of checkout/payment/refund flows
so a sequence lock never becomes a checkout-latency dependency.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12, `nwidart/laravel-modules`

**Primary Dependencies**: `prettus/laravel-repository` (BaseRepository),
`tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable`,
`php-open-source-saver/jwt-auth` (guards), `barryvdh/laravel-dompdf` or
equivalent PDF renderer already used elsewhere in the codebase (confirm in
research — reuse, do not introduce a second PDF library), Laravel queues
(`default`, `exports` named queues per convention).

**Storage**: MySQL/MariaDB (project's shared single DB), `DECIMAL(12,2)` +
bcmath for all money columns.

**Testing**: PHPUnit via `php artisan test`, module test dir registered in
`phpunit.xml` (`Modules/Invoice/tests`).

**Target Platform**: Existing Laravel API backend (four JWT guards:
`admin-api`, `tenant-api`, `vendor-api`, `user-api`).

**Project Type**: Web service module (backend only — no separate
frontend/mobile artifact in this repo; consuming Angular admin dashboard is a
different repository and out of scope for this plan).

**Performance Goals**: Invoice issuance (sequence allocation + row insert)
completes in a short, isolated transaction — target well under 100ms under
normal load; concurrent issuance for the same tenant must not deadlock or
starve under the `SELECT ... FOR UPDATE` row lock.

**Constraints**: Gapless numbering is non-negotiable (legal requirement, see
spec REQ-078-002); issuance must never block on or be blocked by checkout,
payment capture, or refund settlement transactions — the sequence lock is
acquired in its own transaction, entered only after the triggering event
(payment captured / refund settled) has itself committed.

**Scale/Scope**: One module, 4 route surfaces (admin/tenant/vendor/user), 6
tables, 2 enums, 3 service contracts, PDF rendering as a queued job.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Check | Status |
|---|---|---|
| I. Tenant Isolation | `invoices`/`credit_notes`/`invoice_number_sequences` all carry `tenant_id` FK, cascade delete; repositories filter explicitly; cross-tenant → 404 | PASS |
| II. Module-First Architecture | New `Modules/Invoice/` module; `Controller → ServiceInterface → Service → Repository → Model`; no logic in root `app/` | PASS |
| III. Convention Over Invention | Reuses `ApiResponseTrait`, `failedValidation()` FormRequest override, `{Admin,Tenant,Vendor,User}` resource split, `EloquentFilter`, `astrotomic/laravel-translatable` for `InvoiceItemTranslation` | PASS |
| IV. Layered Guards and RBAC | 4 guards on 4 route files; `config/acl.php`, `config/tenant_acl.php`, `config/vendor_acl.php` per spec's ACL keys; vendor surface dual-scoped (`vendor_id` via product join + `tenant_id` + `approved` tenant_vendors link) | PASS |
| V. Migration Discipline | All 6 migrations additive, tenant-owned tables declare `tenant_id` FK cascade, every migration has `down()`, money columns `DECIMAL(12,2)`, status as tinyInteger-backed enum (not DB enum) | PASS |
| VI. API Surface Consistency | Routes under `api/{admin,tenant,vendor,user}/v1/...`; route names `<surface>-api.invoices.<action>` / `<surface>-api.credit-notes.<action>` | PASS |
| VII. Observability and Testability | PDF rendering (`RenderInvoicePdfJob`) and export (`ExportInvoicesJob`) are queued, not synchronous; feature tests planned per REQ | PASS |

No violations requiring the Complexity Tracking table.

## Project Structure

### Documentation (this feature)

```text
specs/078-invoice-module/
├── plan.md              # This file
├── research.md          # Phase 0 output
├── data-model.md         # Phase 1 output
├── quickstart.md        # Phase 1 output
├── contracts/           # Phase 1 output (endpoint contracts per surface)
└── tasks.md             # Phase 2 output (/speckit.tasks — not created here)
```

### Source Code (repository root)

```text
Modules/Invoice/
  App/
    Http/
      Controllers/{Admin,Tenant,Vendor,User}/
        InvoiceController.php
        CreditNoteController.php          # Tenant, User (Admin/Vendor read via InvoiceController lines)
        InvoiceSequenceController.php     # Admin only — integrity report
        InvoiceSettingsController.php     # Tenant only
      Requests/{Tenant}/InvoiceSetting/
        UpdateInvoiceSettingRequest.php
      Requests/{Tenant}/Invoice/
        CancelInvoiceRequest.php
      Resources/{Admin,Tenant,Vendor,User}/Invoice/
        InvoiceResource.php, BaseInvoiceResource.php, InvoiceCollection.php
      Resources/{Tenant,User}/CreditNote/
        CreditNoteResource.php, BaseCreditNoteResource.php, CreditNoteCollection.php
    Models/
      Invoice.php, InvoiceItem.php, InvoiceItemTranslation.php,
      CreditNote.php, CreditNoteItem.php, InvoiceNumberSequence.php,
      InvoiceSetting.php
    Enums/
      InvoiceStatus.php, InvoiceSeries.php
    Contracts/
      InvoiceServiceInterface.php, CreditNoteServiceInterface.php,
      InvoiceNumberGeneratorInterface.php
    Services/
      InvoiceService.php, CreditNoteService.php, InvoiceNumberGenerator.php,
      InvoiceRenderer.php
    Repositories/
      InvoiceRepository.php, CreditNoteRepository.php
    Filters/
      InvoiceFilter.php, CreditNoteFilter.php
    Events/
      InvoiceIssued.php, CreditNoteIssued.php
    Jobs/
      RenderInvoicePdfJob.php, ExportInvoicesJob.php
    Listeners/
      IssueInvoiceOnOrderPaid.php, IssueCreditNoteOnRefundSettled.php
    Notifications/
      InvoiceAvailableNotification.php
    Providers/
      InvoiceServiceProvider.php, RouteServiceProvider.php, EventServiceProvider.php
  Database/
    migrations/  (6 files — see data-model.md)
    Seeders/InvoiceDatabaseSeeder.php
  config/
    config.php, acl.php, tenant_acl.php, vendor_acl.php
  routes/
    admin-api.php, tenant-api.php, vendor-api.php, api.php (user)
  lang/{en,ar}/invoice.php
  tests/Feature/, tests/Unit/
```

**Structure Decision**: Standard single-module structure mirroring `Refund`
and `Payment` exactly (`App/Http/{Controllers,Requests,Resources}/{Admin,
Tenant,Vendor,User}`, `App/{Models,Enums,Contracts,Services,Repositories,
Filters,Events,Jobs,Listeners,Providers}`). No new architectural pattern
introduced — the module is a consumer of `Order`/`Payment`/`Refund` domain
events, not a producer of new cross-module infrastructure.

## Complexity Tracking

*No Constitution Check violations — table intentionally empty.*
