# Phase 0 Research: User Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each fix.

## Decision: New dedicated `UserAddressService`/`UserAddressRepository`/`UserAddressFilter`, not methods bolted onto `UserService`

- **Rationale**: `UserAddress` is a 1:many, independently CRUD-addressable entity (list/show/create/update/delete, each with its own identity) — this is exactly the shape the module's standard per-entity Service/Repository/Filter pattern is for (as already used for `User` itself). Bolting address methods onto `UserService` would mix two entities' concerns in one class, contrary to the single-responsibility layering the constitution expects.
- **Alternatives considered**: Add address methods directly to `UserService` (rejected — mixes entity concerns, and `UserService` is already large); a nested-only pattern like `BranchAddress`/`TenantAdminAddress` (rejected — those are 1:1 satellite records with no independent list/CRUD surface; `UserAddress` is 1:many and genuinely needs one).

## Decision: Ownership scoping via `user_id` matching the authenticated user, mirroring `User`'s own `requireTenantOwnership()` pattern

- **Rationale**: The existing `Tenant/UserController::requireTenantOwnership()` establishes the exact pattern this codebase uses for "verify the record belongs to the caller, else 404" — the new `UserAddressController` reuses the identical shape, just keyed on `user_id` instead of `tenant_id`.
- **Alternatives considered**: None — direct within-codebase pattern reuse.

## Decision: Clearing the default pointer on delete (REQ-029-001's edge case)

- Per Clarifications: set `default_shipping_address_id`/`default_billing_address_id` to `null` on the owning `User` when the pointed-to address is deleted, inside the same delete transaction.
- **Alternatives considered**: Block the delete (rejected — no such restriction pattern exists anywhere else in the codebase's address-adjacent modules); leave dangling (rejected — risks null-relation errors downstream).

## Decision: Self-service (`user-api`) only — no Admin/Tenant address-management surface

- Per Clarifications: no documentation or business-requirements source calls for tenant-admin visibility into a customer's addresses; adding it would be scope creep beyond the confirmed gap.
- **Alternatives considered**: Add Tenant-guard read-only address visibility "just in case" (rejected — Convention Over Invention; ship the confirmed-needed surface only).

## Decision: `setFcmToken()` — resolve as dead code removal, not route addition

- **Rationale**: `documentation/modules/user.md` explicitly states FCM tokens are handled via the Auth module's surface — the `User` module's `setFcmToken()` method, `UpdateFcmTokenRequest`, and the underlying `UserService::setFcmToken()`/`UserRepository::setFcmToken()` (if present) are leftover from before that ownership decision was made. Removing them (rather than wiring a new, now-redundant route) keeps a single source of truth for FCM-token registration, consistent with the documented design and avoiding two competing endpoints doing the same thing on two different guards.
- **Alternatives considered**: Wire a `/me/fcm-token` route (rejected — would create a duplicate, competing FCM-registration path against whatever Auth's surface already does, contradicting the module's own documented boundary).

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **Global `username`/`email`/`phone`/`normalized_phone` uniqueness** — confirmed intentional, matches `documentation/modules/user.md`'s explicitly documented "Unique: username, email, phone, normalized_phone" schema note. Not a per-tenant scoping bug.
- **Tenant scoping across all `User` CRUD** — confirmed already fully compliant; the best-implemented example found in this tier. No further research needed.
