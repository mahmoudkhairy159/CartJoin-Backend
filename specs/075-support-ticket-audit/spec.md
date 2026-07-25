# SupportTicket Module — Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Operations & Platform (Tier 9, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 062
> **Module**: `Modules/SupportTicket/`

## Overview

SupportTicket tracks support requests from customers, tenant staff, and
platform operators — orders, returns, payments, vendor onboarding, catalog
moderation, or technical incidents. Its own documentation claims
"Status: Active — code-verified," but reading the actual code surfaces a
critical, previously-unverified defect that breaks the entire
customer-to-tenant support workflow.

## Problem / Current State

`Modules/SupportTicket/` has a real Controller→Service→Repository→Contract
stack, ACL configs for Admin and Tenant guards, backed enums
(`SupportTicketStatus`, `SupportTicketPriority`, `SupportTicketVisibility`),
and an export class. This is a mature, functioning module for the core
single-ticket workflow (submit → review → respond → resolve).

**Confirmed Critical defect — customer tickets are invisible to every
tenant.** `User\SupportTicketController::store()` calls
`SupportTicketService::createOne($request->validated())` using only
`StoreSupportTicketRequest`'s fields (`subject`, `description`, `priority`,
`image`). `SupportTicketService::createOne()` correctly injects
`creator_type`/`creator_id` from the authenticated user, but **never sets
`tenant_id` anywhere** — and `StoreSupportTicketRequest` has no
`prepareForValidation()` merging one in either. `support_tickets.tenant_id`
is nullable, so every customer-submitted ticket is created with
`tenant_id = NULL`. Meanwhile, `Tenant\SupportTicketController` force-scopes
every `index`/`show` query to the authenticated Tenant Admin's own resolved
`tenant_id` (`indexFilters()` → `resolvedTenantId()`,
`requireTenantOwnership()`). A `NULL` `tenant_id` never matches any real
tenant's ID — **a Tenant Admin can never see a single ticket any customer
has ever submitted.** The doc's "code-verified" status banner did not catch
this, since the single-ticket workflow it likely tested (Admin/Tenant
reviewing and responding to a manually-seeded ticket) never exercises the
User-submission code path that's actually broken.

`Modules\Cart\App\Http\Controllers\User\CartController` establishes the
correct, already-proven pattern for this exact situation: resolving
`tenant_id` from the `X-Tenant-Id` header (falling back to a `tenant_id`
query parameter) on every storefront-facing action. SupportTicket's User
controller does none of this.

**Confirmed defect — dead threaded-messaging subsystem.**
`SupportTicketMessage`, `SupportTicketAttachment`, and `SupportTicketLink`
all have real migrations, Eloquent models, and `EloquentFilter` classes;
`SupportTicket`'s own `showWith()` eager-loads `messages`/`attachments` for
display. But there is no Contract method, Service method, Controller, or
route anywhere for *creating* a message, attachment, or link — the doc
describes "Messages, attachments, and links provide a threaded workflow" as
if implemented, but only the single `response`/`status`/`priority` fields on
the ticket itself are ever actually written to. The threaded sub-system is
fully-migrated, fully-modeled, dead schema.

Vendor guard is correctly absent — the doc's own "Guards" line lists only
`admin-api`/`tenant-api`/`user-api`, matching the empty `vendor-api.php`
route file. Not a gap.

## Outcome

- Ticket submission resolves `tenant_id` from the `X-Tenant-Id` header (or
  `tenant_id` query parameter fallback), mirroring Cart's already-proven
  pattern, before calling `createOne()` — every customer-submitted ticket
  is now visible to the correct tenant's support staff.
- `SupportTicketMessageServiceInterface` (or an addition to
  `SupportTicketServiceInterface`) exposes a minimal message-creation
  capability across Admin/Tenant/User surfaces, making the doc's
  already-claimed "threaded workflow" actually real: a ticket's response
  history becomes a sequence of visibility-scoped messages instead of a
  single overwritable `response` field.
- Attachments and links remain schema-ready but out of scope for this
  audit's minimal fix (see Out of Scope) — the message thread itself is the
  load-bearing gap this spec closes.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full ticket read/update/export, cross-tenant | All tenants |
| Tenant Admin | `tenant-api` | Read/respond to own tenant's tickets | Own tenant |
| Customer | `user-api` | Submit + read own tickets | Own tickets |

## User Stories

- As a **Customer**, I want my support ticket to actually reach my tenant's support staff, so that submitting one isn't a dead end.
- As a **Tenant Admin**, I want to see every ticket my own customers have submitted, so that I can actually do the job the module exists for.
- As a **Customer**, I want a back-and-forth conversation on my ticket, not a single overwritable response field, so that a multi-step resolution is possible.

## Functional Requirements

### Tenant Context Resolution on Submission

**REQ-062-001**: `User\SupportTicketController::store()` resolves `tenant_id` from the `X-Tenant-Id` header (falling back to a `tenant_id` query parameter, mirroring Cart's established pattern) and passes it into `createOne()`'s data before creation.
- Acceptance: A ticket submitted with a valid `X-Tenant-Id` header is immediately visible in that tenant's `Tenant\SupportTicketController::index()` listing; a ticket submitted with no resolvable tenant context is rejected with a clear error rather than silently created with `tenant_id = NULL`.

### Threaded Messaging

**REQ-062-002**: `SupportTicketServiceInterface` gains a message-creation capability (`addMessage(int $ticketId, $author, string $body, SupportTicketVisibility $visibility): SupportTicketMessage`) exposed across Admin/Tenant/User surfaces (User surface restricted to `visibility = public`), so a ticket accumulates a real, ordered conversation instead of a single overwritable `response` field.
- Acceptance: A Tenant Admin's internal-visibility message is never returned to the Customer's own ticket view; a Customer's message is visible to both the Customer and the reviewing Tenant/Admin.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Every customer-submitted ticket has `tenant_id = NULL`, making it permanently invisible to the Tenant Admin surface that force-scopes by tenant | Constitution Principle I (Tenant Isolation) — `tenant_id` must be resolved from context on every write | **Critical** |
| `SupportTicketMessage`/`SupportTicketAttachment`/`SupportTicketLink` are fully migrated/modeled/filtered with zero write-path anywhere, contradicting the doc's own claim of a working "threaded workflow" | Documentation drift + Module-First Architecture (schema without a Service/Controller layer to use it) | High |
| Doc's own "Status: Active — code-verified" banner did not catch either gap above | Documentation drift | Medium |

## Success Criteria

- A customer-submitted ticket is always visible to the correct tenant's support staff.
- A ticket supports an actual multi-message conversation, not just one overwritable field.
- Internal-visibility messages never leak to the customer-facing surface.

## Tenant Isolation Rules

- `support_tickets.tenant_id` MUST be resolved from context (the `X-Tenant-Id`
  header on the User-facing submission surface) — never left unset, and
  never trusted from the request body.
- `support_ticket_messages`/`support_ticket_attachments`/
  `support_ticket_links` inherit their tenant scope from their parent
  `SupportTicket`, consistent with every other parent/child pattern in this
  rollout.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `SupportTicket` | A support request from a customer, tenant staff, or platform operator | Yes (currently broken — see Problem/Current State) |
| `SupportTicketMessage` | A threaded reply within a ticket's conversation | Yes (via parent) |
| `SupportTicketAttachment` | A file attached to a specific message | Yes (via parent) |
| `SupportTicketLink` | A polymorphic link from a ticket to a related entity (order, return, etc.) | Yes (via parent) |

## Reference Modules

- `Cart` (`Modules/Cart/App/Http/Controllers/User/CartController.php`) — the `X-Tenant-Id`-header tenant-resolution pattern this spec's REQ-062-001 fix reuses directly.

## Documentation Sources

- `documentation/modules/support-ticket.md`
- `.specify/memory/constitution.md`
- `Modules/Cart/App/Http/Controllers/User/CartController.php` (the reference tenant-resolution pattern)

## Edge Cases

- A ticket submitted without any resolvable `X-Tenant-Id` (e.g. a
  platform-level issue unrelated to any specific tenant, matching the
  doc's own "technical incidents" ticket category) — per Clarifications,
  this MVP requires a resolvable tenant context for the User-facing
  submission surface; a genuinely tenant-less platform ticket is out of
  scope for this fix (Platform Admin already has a separate, cross-tenant
  view via the Admin surface for anything not tied to a specific tenant).
- An internal-visibility message on a ticket a customer views — the User
  surface's message list must filter to `visibility = public` only,
  consistent with the doc's own existing rule for the ticket-level
  `internal` visibility concept.

## Assumptions

- Existing tickets already created with `tenant_id = NULL` (if any exist in
  seeded/test data) are not backfilled by this spec — this is a forward-fix
  for new submissions; a data-migration/backfill decision is a separate,
  smaller follow-up outside this audit's scope.
- Attachments and links remain unbuilt in this pass — per Clarifications,
  the message thread itself is the load-bearing gap; attachments/links are
  smaller, independently addable follow-ups once messaging itself works.

## Dependencies

- **Requires**: None.
- **Enables**: A functioning Tenant Admin support workflow — currently zero customer tickets are visible to any tenant.

## Out of Scope

- Building out `SupportTicketAttachment` (file-per-message uploads) and `SupportTicketLink` (polymorphic linkage to orders/returns/etc.) write paths — deferred; the message thread itself is this audit's fix, per Clarifications.
- Backfilling existing `tenant_id = NULL` tickets — a separate, smaller data-migration decision, not part of this forward-looking fix.
- A genuinely tenant-less "platform ticket" concept for issues unrelated to any specific tenant — the Admin cross-tenant surface already covers this need without requiring a new ticket-level concept.

## Clarifications

### Session 2026-07-10

- Q: Given that Attachments and Links are also fully-migrated dead schema alongside Messages, should this audit (A) build write paths for all three (messages, attachments, links) in one pass, or (B) fix the tenant_id bug and build only the message thread, leaving attachments/links as a smaller follow-up? → A: (B) Fix tenant_id and build messaging only; the tenant_id bug is the load-bearing, business-critical defect (nothing works without it), and messaging is the doc's own primary "threaded workflow" claim — attachments/links are additive capabilities that don't block the core conversation flow and can be added independently once messaging itself is proven out, consistent with this rollout's smallest-correct-scope philosophy.
