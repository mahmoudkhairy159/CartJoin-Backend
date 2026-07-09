# User Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Foundation (Tier 2, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 029
> **Module**: `Modules/User/`

## Overview

`User` owns the customer account (profile, lifecycle, addresses) across admin, tenant, and self-service (`user-api`) surfaces; authentication/OTP/social-login are correctly owned by `Modules/Auth`. Confirmed via full code read: tenant scoping is exemplary here — every tenant-guard read/write is force-scoped via `indexFilters()`/`requireTenantOwnership()`, and cross-tenant access correctly returns 404, never 403. The real findings are functional gaps, not security holes: the fully-modeled `UserAddress` address book (migration, model, enum, default-pointer logic) has **zero exposed API** — no controller, routes, requests, or resources — so a customer cannot manage their own addresses at all; a `setFcmToken()` controller method exists but is unroutable; and the module has zero test coverage.

## Problem / Current State

- **Entities**: `User` (JWT actor, `tenant_id` FK, globally-unique `username`/`email`/`phone`/`normalized_phone` — confirmed intentional per `documentation/modules/user.md`'s documented schema, not a bug), `UserAddress` (normalized address book, `type` cast to `UserAddressType` enum, default-shipping/billing selected via pointer columns on `User`), `OTP`, `FcmToken`, `UserAuthProvider`.
- **Tenant scoping is correctly implemented throughout**: `Tenant/UserController::indexFilters()` force-merges `tenantId`, `requireTenantOwnership()` gates show/update/toggle/destroy and maps ownership failures to 404 via the existing `handleNotFoundException` pattern, `exportFilters()` scopes exports, and `UserFilter::tenantId()` is a real, consumed filter method (unlike the equivalent gap found in `specs/028-tenant-admin-audit`).
- **`UserAddress` has no API surface**: the model, migration (`2026_06_20_010100_create_user_addresses_table.php`), and enum (`UserAddressType`) are fully built, and `UserAddress::setAsDefaultShipping()`/`setAsDefaultBilling()` exist as callable business logic — but no `AddressController` exists anywhere in the module, no route (`grep`-confirmed zero address routes in any of `Modules/User/routes/*.php`), no `UserAddressServiceInterface`/methods on `UserService`, no Form Requests, no API Resources. A customer today has no way to add, list, update, or delete an address, nor set a default shipping/billing address, despite the entire data model existing for it.
- **`setFcmToken()` is dead code**: `Modules/User/App/Http/Controllers/User/UserController.php:124` implements `setFcmToken(UpdateFcmTokenRequest $request)` and calls `$this->userService->setFcmToken($data)`, but `Modules/User/routes/user-api.php` never registers a route to it — the method is unreachable. `documentation/modules/user.md` states "account self-delete + FCM tokens are handled via the Auth module," which is inconsistent with this unreachable method still existing in User.
- **Zero test coverage**: no `Modules/User/tests/` directory exists at all (not even `.gitkeep`), and the module has no entry in `phpunit.xml`.
- **21 of the module's PHP files are missing `declare(strict_types=1)`**, including the `User`/`UserAddress`/`OTP`/`FcmToken`/`UserAuthProvider` models, both repositories, both service providers, `UserFilter`, the self-service `User/UserController`, `UserAddressType` enum, and most API Resources.
- **Layering, envelope, Form Requests, ACL/tenant_acl config, filters, translatable N/A (no translated fields here), migrations' `down()`, soft-delete pattern (`deleted_by_user_at`), audit-trail morphs, and queued import/export** — all confirmed compliant, no further gaps found.

## Outcome

`UserAddress` gains a full, tenant-scoped API surface (CRUD + default-selection) on the `user-api` self-service surface; `setFcmToken()` is either wired to a real route or removed as confirmed dead code; baseline test coverage is established — zero behavior regression for the already-excellent tenant-scoping and account CRUD behavior.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full User CRUD across all tenants, restore soft-deleted accounts | Cross-tenant (platform-wide, by design) |
| Tenant Admin | `tenant-api` | Manage own tenant's customer accounts | Own tenant only (confirmed correct) |
| Customer | `user-api` | Manage own profile, image, language, preferences; (should) manage own addresses | Own account only |

## User Stories

- As a **Customer**, I want **to add, list, update, and delete my own addresses, and pick a default shipping/billing address**, so that I can check out without re-entering address details every time.
- As a **maintainer**, I want **`setFcmToken()` to either be reachable via a real route or removed**, so that dead code doesn't sit unrouted and undocumented in the module.
- As a **maintainer**, I want **the User module covered by feature tests**, so that its currently-excellent tenant-isolation behavior has a regression safety net.

## Functional Requirements

### Address Book API Surface

**REQ-029-001**: The `user-api` surface must expose CRUD endpoints for a customer's own addresses (`user_addresses`), following the existing `Controller → ServiceInterface → Service → Repository → Model` pattern and the module's existing FormRequest/Resource conventions.
- Acceptance: A customer can create, list, view, update, and delete their own addresses via `/me/addresses` endpoints; a customer cannot access another customer's address (owner-scoped, 404 for a foreign address ID).

**REQ-029-002**: The `user-api` surface must expose an endpoint to set a given address as the default shipping and/or default billing address, using the existing `UserAddress::setAsDefaultShipping()`/`setAsDefaultBilling()` methods.
- Acceptance: Calling the endpoint updates `User.default_shipping_address_id`/`default_billing_address_id` to point at the specified address; the "exactly one default" invariant remains structural (single pointer column), unchanged from the existing design.

### Dead Code Resolution

**REQ-029-003**: `UserController::setFcmToken()` must either be wired to a real route on the `user-api` surface, or removed along with its now-unused `UpdateFcmTokenRequest`/service method, based on which one accurately reflects the intended ownership of FCM-token management (User module vs. Auth module, per Clarifications).
- Acceptance: No controller method in the module is unreachable by any registered route; `documentation/modules/user.md` accurately states which module owns FCM-token registration.

### Test Coverage

**REQ-029-004**: The User module must have a `Modules/User/tests/Feature` suite registered in `phpunit.xml`, covering: User CRUD across all three guards (401/403/422/200/201/404), tenant-scoping enforcement (cross-tenant access returns 404), and the new Address endpoints (REQ-029-001/002).
- Acceptance: `php artisan test Modules/User` runs and passes.

### Code Consistency

**REQ-029-005**: The 21 identified files missing `declare(strict_types=1)` must be updated.
- Acceptance: No `.php` file under `Modules/User/App/` lacks the declaration.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `UserAddress` has a full data model but zero API surface — customers cannot manage addresses | Functional completeness vs. `documentation/modules/user.md`'s documented design | High |
| `setFcmToken()` controller method exists but is unroutable (no registered route) | Documentation accuracy + dead-code hygiene | Medium |
| Zero test coverage; module absent from `phpunit.xml` | Constitution Principle VII | High |
| 21 files missing `declare(strict_types=1)` | CLAUDE.md Conventions | Low |

## Success Criteria

- A customer can fully manage their own address book (create/list/update/delete/set-default) via the `user-api` surface.
- No controller method in the module is unreachable by any route.
- `php artisan test Modules/User` exists and passes.
- No behavior change to any already-working User CRUD, profile, image, language, preferences, export/import, or tenant-scoping/ownership-check behavior across any guard.

## Tenant Isolation Rules

- `tenant_id` for `User` records is already correctly resolved from guard context (`Auth::guard('tenant-api')->user()->tenant_id`), never the request body, and cross-tenant access already correctly returns 404 — this audit found no isolation gap in the existing `User` account surface.
- New `UserAddress` endpoints (REQ-029-001/002) must follow the identical ownership pattern already used for `User` itself: an address belongs to exactly one user, and that user's `tenant_id` — a customer (or tenant admin, if exposed there) must never be able to view/modify another user's address, cross-tenant or same-tenant.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| User (`users`) | Customer account | Yes (correct today) |
| UserAddress (`user_addresses`) | Address book entry, currently unexposed via API | Yes (via user; to be exposed by this spec) |
| OTP, FcmToken, UserAuthProvider | Satellite models | Yes (via user) |

## Reference Modules

- `Modules/Wishlist`, `Modules/Cart` — reference for a simple owner-scoped (not tenant-admin-managed) CRUD resource on the `user-api` surface, the closest existing pattern for the new Address endpoints.
- `Modules/Tenant`'s `BranchAddress` (specs/027-tenant-audit) — a structurally similar "address as a sub-resource" pattern already in the codebase, useful as a Request/Resource layout reference.

## Documentation Sources

- `documentation/modules/user.md` (documents the `UserAddress` data model and default-pointer design in detail, but its endpoint listing has no address routes — confirming this is a genuine gap, not a doc-vs-code mismatch)
- `documentation/business-requirements/customer.md`, `documentation/workflows/customer-management.md`
- `documentation/business-rules.md`, `documentation/api-reference.md`
- `.specify/memory/constitution.md`

## Edge Cases

- What happens to a user's `default_shipping_address_id`/`default_billing_address_id` pointer if the pointed-to address is deleted via the new DELETE endpoint (REQ-029-001)? → Resolved in Clarifications.
- Should Tenant Admins (not just the customer themselves) be able to view/manage a customer's addresses, e.g. for support purposes? → Resolved in Clarifications (kept out of scope for this spec).

## Assumptions

- REQ-029-001/002 only add the `user-api` (self-service) surface — no Admin or Tenant surface for addresses is added by this spec, since neither `documentation/modules/user.md`'s endpoint listing nor any business-requirements doc calls for one; if tenant-admin/support address visibility is wanted later, it's a separate, explicitly-scoped addition.

## Dependencies

- **Requires**: Admin (025), Auth (026), Tenant (027), TenantAdmin (028) — all audited earlier this tier; User's account model depends on Tenant's resolution mechanism and Auth's login/OTP flows.
- **Enables**: Order/Checkout (later IMPLEMENT-tier modules) depend on `user_addresses` existing and being manageable, per `documentation/modules/user.md`'s note that Order snapshots `UserAddress` into an immutable `order_addresses` record.

## Out of Scope

- No change to global email/phone/username uniqueness — confirmed intentional, documented business rule, not a gap.
- No Admin or Tenant-surface address management — self-service only, per Assumptions.
- No change to Auth-owned OTP/social-login/password-reset flows.
- No redesign of the default-address pointer mechanism (single-column pointers on `User`) — the existing structural-invariant design is reused as-is by the new endpoints.

## Clarifications

### Session 2026-07-07

- Q: If a customer deletes an address that is currently their default shipping or billing address (REQ-029-001's DELETE endpoint), should the corresponding `default_*_address_id` pointer be cleared (set to null), left dangling, or should the delete be blocked? → A: Clear the pointer (set to null) as part of the same delete operation. Rationale: leaving a dangling pointer to a deleted row risks null-relation errors anywhere `defaultShippingAddress()`/`defaultBillingAddress()` is eager-loaded or displayed; blocking the delete would require inventing a new "can't delete while referenced" business rule that doesn't exist anywhere else in this codebase's address-adjacent modules (e.g. `Modules/Tenant`'s `BranchAddress` has no such restriction either). Clearing is the simplest, most consistent behavior and matches how the pointer columns are documented as "soft references... no FK constraint."
- Q: Should Tenant Admins be able to view or manage a customer's addresses (e.g. for order-support purposes), or is this strictly a customer-only, self-service feature for this spec? → A: Strictly self-service (`user-api` only) for this spec. Rationale: no business-requirements doc (`customer.md`, `tenant-admin.md`) or the module's own documentation calls for tenant-admin address visibility, and adding it now would be scope creep beyond closing the confirmed "zero API surface" gap — Convention Over Invention favors shipping the minimal, clearly-needed surface (self-service) first; a support-visibility feature can get its own spec later if a real business need is confirmed.

## Notes

- Two design decisions above (dangling-pointer handling, self-service-only scope) were resolved using existing codebase precedent and the audit's own scope boundary (close confirmed gaps, don't invent new capabilities beyond what's needed). All other requirements are directly determined by comparing code to the constitution and to the module's own documentation.
