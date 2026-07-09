# Phase 0 Research: ContactMessage Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain. This document records the pattern research behind each fix.

## Decision: `ContactMessageReportController` fixed via correct base class / own error handling

- **Rationale**: `internalServerErrorResponse()` only exists on `BaseController`; the mechanical fix is to extend it (matching every other Admin report/export controller in the codebase) rather than reimplement equivalent logic locally.
- **Alternatives considered**: Add a local `internalServerErrorResponse()` implementation (rejected — duplicates logic that already exists in the shared base class for no reason).

## Decision: `updated_by` converted to a polymorphic pair (third instance of this exact fix this rollout)

- **Rationale**: Faqs' own audit (039, this same tier) found and fixed the identical `created_by`/`updated_by`-morph-column gap pattern. ContactMessage's version is worse (an active FK constraint that actively breaks a real code path, not just a dormant schema-drift risk), but the fix shape is the same: convert to `updated_by_id`/`updated_by_type`, matching `TracksUserActionsTrait`.
- **Alternatives considered**: Drop the FK constraint but keep a single `admins.id`-shaped column (rejected — doesn't actually fix the semantic problem, since `tenant_admins.id` values would still be stored in a column that can't distinguish which actor table it references); Query lookup at read-time via a computed relation (rejected — more complex than the standard morph pattern for no added benefit).

## Decision: Rate limiting via Laravel's built-in `throttle` middleware

- **Rationale**: No new dependency needed; this is the same tool the Auth audit (026) is expected to apply platform-wide. Using the same mechanism keeps rate-limit configuration consistent and discoverable.
- **Alternatives considered**: A custom rate-limiting middleware (rejected — `throttle` is the standard Laravel primitive and sufficient here).

## Decision: Correct documentation rather than build guest access

- **Rationale**: Per Clarifications, the authenticated-only design is intentional (ties submissions to a customer account for reply-threading and abuse prevention). Building genuine guest access is a net-new feature, out of scope for an AUDIT spec that closes gaps against already-expected behavior.
- **Alternatives considered**: Build a guest-accessible submission path (rejected per Clarifications — scope creep beyond AUDIT boundaries).

## Decision: Remove dead `ContactMessageReplyFilter`, leave `ContactMessageReply` model/migration in place

- **Rationale**: Per Clarifications, wiring up the full reply feature is a net-new feature (deferred), but the standalone dead filter class serves no purpose and should be cleaned up regardless of that larger decision.
- **Alternatives considered**: Wire up the reply feature now (rejected per Clarifications — AUDIT scope boundary); delete the model/migration too (rejected — they represent already-laid, reusable groundwork for a real future feature, unlike the filter which has zero future value on its own).

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **Submission's `tenant_id` handling** — confirmed correct: stripped from request body, resolved from `Auth::guard('user-api')`.
- **Response envelope** — confirmed correct outside the crashing report controller.
