# ContactMessage Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Promotions & Content (Tier 4, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 041
> **Module**: `Modules/ContactMessage/`

## Overview

`ContactMessage` handles inbound "contact us" submissions and an Admin/Tenant reply-and-triage inbox. Confirmed via full code read: the module correctly derives `tenant_id` from the authenticated guard (not the body) on submission, but has a fatal bug in the Admin reports controller (calls a method that doesn't exist on its parent class), a broken foreign-key assumption that will throw a DB integrity error the first time a Tenant Admin updates a message's status, zero rate-limiting (repeating the Auth module's already-flagged gap), and a doc-vs-code mismatch about whether submission is guest-accessible.

## Problem / Current State

- **Entities**: `ContactMessage` (`contact_messages`, `tenant_id`, `status`, `assigned_to_id`, `updated_by`), `ContactMessageReply` (modeled and migrated but entirely unwired — no controller, no routes).
- **Fatal method-not-found bug**: `Admin/Reports/ContactMessageReportController.php` calls `$this->internalServerErrorResponse($e)` in both `index()` and `export()`, but the controller extends plain `App\Http\Controllers\Controller` + `ApiResponseTrait`, not `BaseController` (the only class that actually defines that method). Any exception thrown inside either action crashes with an undefined-method fatal error instead of a graceful error response.
- **Broken FK assumption on tenant status updates**: `ContactMessageService::updateStatus()` sets `updated_by = Auth::guard('admin-api')->id() ?? Auth::guard('tenant-api')->id()`, but the `updated_by` column is FK-constrained to `admins.id`, while `tenant-api` authenticates `TenantAdmin` (a separate `tenant_admins` table). A Tenant Admin updating a message's status writes a `tenant_admins.id` value into a column that expects `admins.id` — this throws a database integrity-constraint violation for any tenant admin whose ID has no matching row in `admins`, which is the normal case. Tenant status updates are effectively broken today.
- **Zero rate limiting**: No `throttle` middleware exists anywhere in the module or its routes — repeats the exact gap the Auth module audit (026) already flagged platform-wide. An authenticated user can flood the inbox/export pipeline with unlimited submissions.
- **Doc-vs-code mismatch on guest access**: `documentation/modules/contact-message.md` describes the submission endpoint as a "storefront contact form" (implying guest/anonymous access), but the actual route requires `auth:user-api` — submission requires an authenticated customer, not a guest. This may be a missing-feature gap (no real guest contact form exists) rather than a security bug, since the service correctly strips any body-supplied `tenant_id` either way.
- **Unclear `assigned_to_id` semantics**: validated against `exists:admins,id`, but the migration's own comment describes it as "a soft reference to tenant_admins to avoid cross-module FK" — the validation rule and the migration's stated intent directly contradict each other, and there's no tenant-relationship check on the assigned admin at all.
- **Dead code**: `ContactMessageReplyFilter` exists but `ContactMessageReply` has no controller/routes — confirmed dead, matching the module's own documentation which flags reply endpoints as unwired.
- **Enum convention deviation**: `ContactMessageStatus` implements only ad hoc `values()`/`labels()`, not the project's standard helper set.
- **Zero test coverage**; no `tests/` directory exists at all, and the module is absent from root `phpunit.xml`.
- **Confirmed compliant**: submission's `tenant_id` handling (correctly stripped from body, resolved from the authenticated `user-api` guard); response envelope.

## Outcome

`ContactMessageReportController` extends the correct base class (or gains its own error-response handling) so exceptions don't crash; `updated_by`'s FK mismatch is resolved so Tenant Admin status updates work; rate limiting is added to the submission and reply/export endpoints; the guest-access doc-vs-code question is resolved (either the doc is corrected, or a real guest submission path is added, decided in Clarifications); `assigned_to_id`'s validation and migration intent are reconciled; the dead `ContactMessageReplyFilter` is removed or the reply feature is explicitly scoped as future work; the enum gains the standard helper set; baseline test coverage exists — zero behavior regression to already-working submission and triage functionality.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | View/reply/assign/export all contact messages | Cross-tenant (platform-wide) |
| Tenant Admin | `tenant-api` | View/reply/assign/update-status for own tenant's messages | Own tenant only |
| Customer | `user-api` | Submit a contact message | Own tenant (auto-scoped from guard) |

## User Stories

- As a **Tenant Admin**, I want **to update a contact message's status without the request crashing on a database constraint error**, so that I can actually triage my tenant's inbox.
- As a **maintainer**, I want **the Admin reports controller to handle exceptions gracefully**, so that a transient error returns a proper API response instead of a fatal crash.
- As a **maintainer**, I want **the submission endpoint rate-limited**, so that the inbox and export pipeline can't be flooded.
- As a **Product Owner**, I want **the guest-vs-authenticated submission question resolved one way or the other**, so that the documented "storefront contact form" either matches reality or the documentation is corrected to avoid confusing future audits.

## Functional Requirements

### Crash Fix

**REQ-041-001**: `Admin/Reports/ContactMessageReportController` must not call a method that doesn't exist on its parent class; it must either extend `BaseController` or implement its own equivalent error-response handling.
- Acceptance: An exception thrown inside `index()` or `export()` returns a graceful API error response, not a fatal PHP error.

### Foreign Key Fix

**REQ-041-002**: `ContactMessageService::updateStatus()`'s `updated_by` assignment must not write a `tenant_admins.id` value into a column FK-constrained to `admins.id`. Either the column becomes a polymorphic `updated_by_id`/`updated_by_type` pair (matching the project's `TracksUserActionsTrait` convention), or the FK constraint is removed in favor of application-level tracking, decided in Clarifications.
- Acceptance: A Tenant Admin can update a contact message's status without triggering a database integrity-constraint violation.

### Rate Limiting

**REQ-041-003**: The submission endpoint (`POST /contact-messages`) and the Admin/Tenant export endpoint must have route-level rate limiting.
- Acceptance: Repeated rapid submissions or exports from the same account are throttled with a 429 response beyond a reasonable threshold.

### Guest Access Resolution

**REQ-041-004**: The mismatch between the documented "storefront contact form" (implying guest access) and the actual `auth:user-api`-gated submission endpoint must be resolved — either the documentation is corrected to state submission requires an authenticated customer, or a genuinely guest-accessible submission path is added, decided in Clarifications.
- Acceptance: `documentation/modules/contact-message.md` accurately describes the actual (or newly added) access model.

### Assignment Semantics Fix

**REQ-041-005**: `assigned_to_id`'s validation and the actual assignment semantics (assign to a Platform Admin vs. a Tenant Admin) must be made consistent with each other and with the tenant scope of the message being assigned.
- Acceptance: An admin cannot be assigned a message from a tenant they have no relationship to; the validation rule matches the actual actor type being referenced.

### Dead Code Cleanup

**REQ-041-006**: `ContactMessageReplyFilter` and the `ContactMessageReply` model/migration must either be wired up with real controller/routes, or the dead filter class removed, decided in Clarifications.
- Acceptance: No filter class exists for a feature with zero wired-up controller/routes.

### Test Coverage

**REQ-041-007**: The ContactMessage module must have a `Modules/ContactMessage/tests/Feature` suite registered in `phpunit.xml`, covering: submission (including tenant-scoping), Admin/Tenant status update (including REQ-041-002's fix), rate limiting (REQ-041-003), and the reports/export endpoint's error handling (REQ-041-001).
- Acceptance: `php artisan test Modules/ContactMessage` runs and passes.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `ContactMessageReportController` calls a nonexistent method — fatal crash on any exception | Correctness / Constitution Principle III (response envelope) | Critical |
| `updated_by` FK mismatch breaks Tenant Admin status updates | Constitution Principle V (migration/schema discipline) | Critical |
| Zero rate limiting on submission/export endpoints | Constitution convention; repeats Auth module's (026) already-flagged gap | High |
| Documented "storefront contact form" contradicts actual `auth:user-api`-gated endpoint | Documentation accuracy | Medium |
| `assigned_to_id` validation contradicts migration's own stated intent; no tenant-relationship check | Constitution Principle I (tenant isolation, indirectly) | Medium |
| Dead `ContactMessageReplyFilter` for an unwired feature | Code hygiene | Low |
| `ContactMessageStatus` enum missing standard helper set | Constitution Principle III | Low |
| No `tests/` directory at all; module absent from `phpunit.xml` | Constitution Principle VII | Medium |

## Success Criteria

- No code path in the module can crash with an undefined-method fatal error.
- Tenant Admin status updates succeed without a database integrity-constraint violation.
- Submission and export endpoints are rate-limited.
- Documentation accurately describes the submission access model.
- `assigned_to_id` validation matches actual assignment semantics and respects tenant scope.
- No dead filter class remains for an unwired feature.
- `php artisan test Modules/ContactMessage` exists and passes.
- No behavior change to already-working submission and triage functionality.

## Tenant Isolation Rules

- Every `ContactMessage` record belongs to exactly one tenant, invisible to other tenants except via Admin's cross-tenant view.
- `tenant_id` is never read from the request body for the User (submission) guard — already correctly resolved from the authenticated guard.
- `assigned_to_id` must respect tenant scope once REQ-041-005 lands (an admin cannot be assigned a message from an unrelated tenant).

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| ContactMessage (`contact_messages`) | Inbound submission with status/assignment | Yes |
| ContactMessageReply | Modeled but unwired reply thread | Yes (via `contact_message_id`), out of scope until REQ-041-006 resolves its fate |

## Reference Modules

- `Modules/Auth` (specs/026-auth-audit) — direct precedent for the rate-limiting gap; this audit found the exact same "zero rate-limiting anywhere" pattern repeated here.
- `Modules/User` — `TracksUserActionsTrait` pattern, the likely fix shape for REQ-041-002's `updated_by` polymorphic conversion.

## Documentation Sources

- `documentation/modules/contact-message.md`
- `documentation/business-rules.md`, `documentation/api-reference.md`
- `.specify/memory/constitution.md` Principles I, III, V, VII
- `specs/026-auth-audit/spec.md` (rate-limiting precedent)

## Edge Cases

- Should `updated_by` become a polymorphic pair, or should the FK constraint simply be dropped in favor of unconstrained application-level tracking? → Resolved in Clarifications.
- Should the submission endpoint gain real guest access, or should the documentation be corrected to match the authenticated-only reality? → Resolved in Clarifications.
- Should `ContactMessageReply` be wired up now or explicitly deferred? → Resolved in Clarifications.

## Assumptions

- REQ-041-001's fix follows whatever `BaseController` pattern other Admin report/export controllers in already-audited modules use (e.g. Core's or Admin's own reporting, if any) rather than inventing a new error-handling shape.
- REQ-041-003's rate limits use Laravel's standard `throttle` middleware with reasonable defaults (e.g. 10/minute for submission, 5/minute for export), consistent with what the Auth audit (026) is expected to establish platform-wide.

## Dependencies

- **Requires**: None strictly, though REQ-041-003 should ideally follow the same rate-limit values/pattern Auth's audit (026) establishes, if that plan has landed by the time this one is implemented.
- **Enables**: None directly.

## Out of Scope

- No redesign of the Admin/Tenant triage workflow beyond the specific bugs listed.
- No new notification/email integration for replies (that's `ContactMessageReply`'s eventual scope if REQ-041-006 decides to build it, not this audit's).
- No change to Admin's cross-tenant read/reply capability — confirmed intentional.

## Clarifications

### Session 2026-07-08

- Q: Should `updated_by` become a polymorphic `updated_by_id`/`updated_by_type` pair, or should the FK constraint simply be dropped? → A: Convert to a polymorphic pair, matching `TracksUserActionsTrait`'s convention already used elsewhere (e.g. `User`, and per Faqs' (039) own audit this same tier choosing the identical fix for its own `updated_by` gap) — this is now the third module in this rollout needing this exact fix shape, reinforcing it as the correct platform-wide pattern rather than a one-off. Rationale: Convention Over Invention.
- Q: Should the submission endpoint gain real guest access, or should the doc be corrected? → A: Correct the documentation — the current authenticated-only design is intentional (submissions are tied to a customer account for reply-threading and abuse prevention purposes, consistent with how the rest of the platform ties activity to an authenticated `user-api` account), and building a genuine guest-accessible path is a net-new feature request, not a compliance gap an AUDIT spec should introduce. Rationale: matches this rollout's consistent AUDIT-vs-IMPLEMENT scope boundary.
- Q: Should `ContactMessageReply` be wired up now or deferred? → A: Deferred — remove the dead `ContactMessageReplyFilter` class only; leave the `ContactMessageReply` model/migration in place as already-laid groundwork for a future feature, consistent with the AUDIT-scope boundary (this spec closes gaps against already-documented/expected behavior, it doesn't build new features).

## Notes

- The `updated_by` decision is now a confirmed cross-module pattern (Faqs, this tier) — future modules with the same `created_by`/`updated_by` polymorphic gap should default to this fix without re-litigating it.
