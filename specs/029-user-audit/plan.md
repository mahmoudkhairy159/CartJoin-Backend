# Implementation Plan: User Module — Compliance Audit

**Branch**: `029-user-audit` | **Date**: 2026-07-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/029-user-audit/spec.md`

## Summary

User's account CRUD and tenant scoping are exemplary — the best-implemented tenant isolation found in this tier. This plan adds the missing `UserAddress` API surface (CRUD + default-selection, self-service only, per Clarifications), resolves the unroutable `setFcmToken()` dead code, and establishes baseline test coverage. No change to the already-correct account CRUD, tenant scoping, or the intentionally-global email/phone/username uniqueness rule.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` — no new dependency.

**Storage**: MySQL/MariaDB via existing `users`, `user_addresses`, `o_t_ps`, `fcm_tokens`, `user_auth_providers` tables — no schema change (the `user_addresses` table and `default_shipping_address_id`/`default_billing_address_id` pointers already exist).

**Testing**: PHPUnit feature tests under `Modules/User/tests/Feature`, registered in `phpunit.xml`; includes owner-scoping assertions for the new Address endpoints (a customer cannot access another customer's address).

**Target Platform**: Existing Laravel API, primarily the `user-api` (self-service) surface for the new endpoints.

**Project Type**: Web service module (`Modules/User`).

**Performance Goals**: No performance targets change.

**Constraints**: Zero behavior regression for User CRUD/tenant-scoping/export-import across all three guards; the new Address endpoints must follow the exact owner-scoping pattern already proven correct for `User` itself.

**Scale/Scope**: Single module, 5 requirements (2 High, 1 Medium, 2 coverage/consistency), no schema migration (table/columns already exist), new Controller/Service methods/Requests/Resources for `UserAddress`.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — PASS today, and the new Address endpoints (REQ-029-001/002) must replicate the existing `User` ownership pattern exactly: an address belongs to one user (and that user's tenant); a customer accessing another user's address must get 404. This is a design requirement carried into Phase 2 tasks, not a gate violation being fixed.
- **Principle II (Module-First Architecture)** — PASS; new Address endpoints will follow `Controller → ServiceInterface → Service → Repository → Model`, adding methods to the existing `UserServiceInterface`/`UserService`/`UserRepository` (or a new dedicated `UserAddressService`/Repository — decided in Phase 0 research against the reference modules) rather than bypassing any layer.
- **Principle III (Convention Over Invention)** — PASS. REQ-029-001/002 reuse the existing `setAsDefaultShipping()`/`setAsDefaultBilling()` model methods and the existing pointer-column default mechanism rather than inventing a new one; Clarifications explicitly rejected inventing a delete-block rule or a tenant-admin-visibility feature not called for anywhere.
- **Principle IV (Layered Guards and RBAC)** — PASS; new endpoints use `auth:user-api` only (self-service, acting on one's own account — no separate resource-permission concept, consistent with `specs/026-auth-audit`'s finding that self-service endpoints correctly use guard-only auth).
- **Principle V (Migration Discipline)** — N/A; no new migration, the `user_addresses` table and pointer columns already exist.
- **Principle VI (API Surface Consistency)** — New routes will follow `user-api.me.addresses.*` naming, consistent with the existing `user-api.users.*` prefix convention already used for `/me/*` self-service routes.
- **Principle VII (Observability and Testability)** — REQ-029-004 brings this into compliance; zero existing coverage today.

No violations requiring Complexity Tracking justification — this plan adds a missing, already-scoped-correctly-by-design feature and closes a coverage gap; no gate concern exists to resolve.

## Project Structure

### Documentation (this feature)

```text
specs/029-user-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/User/
├── App/
│   ├── Http/
│   │   ├── Controllers/User/UserAddressController.php          # NEW — CRUD + set-default endpoints (REQ-029-001, 002)
│   │   ├── Controllers/User/UserController.php                  # MODIFIED — resolve setFcmToken() dead code (REQ-029-003)
│   │   ├── Requests/User/UserAddress/{Store,Update}UserAddressRequest.php  # NEW
│   │   └── resources/User/UserAddress/{UserAddressResource,BaseUserAddressResource,UserAddressCollection}.php  # NEW
│   ├── Contracts/UserAddressServiceInterface.php                # NEW (or added to UserServiceInterface — decided in research.md)
│   ├── Services/UserAddressService.php                          # NEW
│   ├── Repositories/UserAddressRepository.php                   # NEW
│   ├── Filters/UserAddressFilter.php                             # NEW
│   ├── Models/{User,UserAddress,OTP,FcmToken,UserAuthProvider}.php  # MODIFIED — add strict_types (REQ-029-005)
│   └── (21 files total)                                          # MODIFIED — add strict_types (REQ-029-005)
├── routes/user-api.php                                           # MODIFIED — add /me/addresses/* routes; wire or remove setFcmToken route
└── tests/Feature/                                                # NEW — UserControllerTest, UserAddressControllerTest
```

**Structure Decision**: One new sub-resource (Address) added following the module's existing per-surface Controller/Request/Resource layout, scoped to `user-api` only. `UserServiceInterface`/`UserService`/`UserRepository` gain no changes beyond what `setFcmToken()`'s resolution requires; a new dedicated Address service/repository/filter set is added rather than overloading the existing `User` ones, since `UserAddress` is independently CRUD-addressable (unlike `BranchAddress`/`TenantAdminAddress`, which are 1:1 satellite records managed inline through their parent entity's service — `UserAddress` is 1:many and needs its own list/show/create/update/delete surface, which is the correct trigger for a dedicated service/repository per the module's standard entity pattern).

## Complexity Tracking

*No Constitution Check violations requiring justification — this plan is purely additive (missing feature + dead-code resolution + test coverage).*
