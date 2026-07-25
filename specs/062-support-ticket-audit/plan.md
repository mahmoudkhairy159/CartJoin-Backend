# Implementation Plan: SupportTicket Module — Audit

**Branch**: `062-support-ticket-audit` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/062-support-ticket-audit/spec.md`

## Summary

SupportTicket's single-ticket workflow (submit/review/respond) is real and
functioning, but its own "code-verified" status missed a Critical defect:
customer-submitted tickets are created with `tenant_id = NULL` (never
resolved from context), making them permanently invisible to the
tenant-scoped Tenant Admin surface. This plan fixes ticket submission to
resolve `tenant_id` from the `X-Tenant-Id` header, mirroring Cart's
established pattern, and adds a minimal messaging capability so the doc's
already-claimed "threaded workflow" becomes real for the first time.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filters already exist) — no new dependency.

**Storage**: MySQL/MariaDB. No new migration — `support_tickets.tenant_id` and `support_ticket_messages` already exist with the correct columns; this is a logic-layer fix plus a new Service/Controller layer for the already-migrated `SupportTicketMessage` model.

**Testing**: PHPUnit feature tests under `Modules/SupportTicket/tests/Feature` (registered in `phpunit.xml` if not already present).

**Target Platform**: Existing Laravel API — modifies the User submission surface; adds message endpoints across Admin/Tenant/User.

**Performance Goals**: None targeted.

**Constraints**: Zero behavior change to the existing single-ticket review/respond flow (Admin/Tenant `update()` and its `reviewed_by`/`reviewed_at` stamping). The tenant-resolution fix must not affect Admin's own cross-tenant ticket creation path (Admin doesn't submit tickets via the User surface).

**Scale/Scope**: One controller/service fix (tenant resolution), one new Contract method + its three-surface controller wiring (messaging), no new migrations.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-062-001 directly closes a Critical gap: `tenant_id` was never resolved from context on ticket submission, breaking the tenant-scoping the Tenant Admin surface already correctly enforces. This plan does not proceed without it, per Governance's rule that plans violating a NON-NEGOTIABLE principle are rejected.
- **Principle II (Module-First Architecture)** — REQ-062-002 adds `addMessage()` to the existing `SupportTicketServiceInterface` (or a small sibling interface), keeping the Controller→Service→Repository layering already established by the module.
- **Principle III (Convention Over Invention)** — No new enum needed; `SupportTicketVisibility` (already exists, already has the standard helper set per the doc) is reused for message-level visibility filtering.
- **Principle IV (Layered Guards and RBAC)** — Message endpoints reuse the ticket's own existing `support-tickets.show`/`support-tickets.update` permission keys (Admin/Tenant) plus the User guard's existing ownership check — no new ACL keys needed for this minimal addition.
- **Principle V (Migration Discipline)** — N/A; no migration in this plan.
- **Principle VI (API Surface Consistency)** — New message routes follow the existing `<surface>-api.support-tickets.*` naming convention, nested under the ticket resource.
- **Principle VII (Observability and Testability)** — Both fixes get feature-test coverage; this is the module's first `tests/Feature` coverage if not already present (confirm during Setup task).

No violations requiring Complexity Tracking justification — REQ-062-001 (Critical, Principle I) is a mandatory, non-optional task per Governance.

## Project Structure

### Documentation (this feature)

```text
specs/062-support-ticket-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/SupportTicket/App/Http/Controllers/User/
└── SupportTicketController.php   # MODIFIED — store() resolves tenant_id from X-Tenant-Id header/query fallback (REQ-062-001)

Modules/SupportTicket/App/Contracts/
└── SupportTicketServiceInterface.php   # MODIFIED — add addMessage() (REQ-062-002)

Modules/SupportTicket/App/Services/
└── SupportTicketService.php   # MODIFIED — implement addMessage(), visibility-aware

Modules/SupportTicket/App/Repositories/
└── SupportTicketMessageRepository.php   # NEW — extends CustomBaseRepository

Modules/SupportTicket/App/Http/Controllers/{Admin,Tenant,User}/
└── SupportTicketMessageController.php   # NEW (3 files) — nested under ticket resource, User restricted to visibility=public

Modules/SupportTicket/App/Http/Requests/{Admin,Tenant,User}/SupportTicketMessages/
└── StoreSupportTicketMessageRequest.php   # NEW, with failedValidation() override

Modules/SupportTicket/App/resources/{Admin,Tenant,User}/SupportTicketMessage/
└── SupportTicketMessageResource.php   # NEW

Modules/SupportTicket/routes/{admin,tenant,user}-api.php   # MODIFIED — add message routes

Modules/SupportTicket/tests/Feature/   # NEW (or MODIFIED if present) — TicketTenantResolutionTest, MessageThreadTest
```

**Structure Decision**: No new migrations. One controller fix (tenant
resolution), one new Service method plus its Repository/Controllers/Requests/
Resources for messaging (using an already-migrated table). `Modules/SupportTicket/tests`
must be added to `phpunit.xml` if not already registered (confirm during
Setup task).

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-062-001 resolves the sole NON-NEGOTIABLE Principle I gate concern identified in Compliance Gaps.*
