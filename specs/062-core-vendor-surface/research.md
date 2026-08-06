# Research: Core Vendor Surface Hardening

## Decision: All Core vendor routes require approved workspace resolution

- **Rationale**: The constitution, product memory, and vendor-admin business requirements now state that every vendor action is dual-scoped. Feature 030 delivered `ResolveVendorTenantMiddleware`; keeping Core exempt because its rows are platform-wide confuses row ownership with actor authorization.
- **Alternatives considered**: Exempt read-only/global endpoints (rejected: violates the every-action invariant and lets unapproved vendors use marketplace capabilities); copy approval logic into Core (rejected: duplication and inconsistent 404 behavior).

## Decision: Mount the shared middleware through an application alias

- **Rationale**: Group-level mounting guarantees future Core vendor routes inherit the invariant. The alias is registered in framework wiring and resolves the Vendor-owned implementation without making base-infrastructure Core import a higher-level module, which `documentation/dependency-map.md` forbids.
- **Alternatives considered**: Directly import the Vendor middleware as commerce modules do (rejected for Core because it reverses the dependency direction); per-controller middleware (rejected: easy to omit); duplicate resolver logic in Core (rejected: inconsistent authorization behavior).

## Decision: Keep Core reference rows platform-wide

- **Rationale**: Color, Tag, and CoreConfig contain shared platform data and have no `tenant_id`. Workspace middleware authorizes the vendor's marketplace context; it does not imply repository filtering where no tenant ownership exists.
- **Alternatives considered**: Add `tenant_id` to Core tables (rejected: changes product semantics and requires migrations with no documented requirement).

## Decision: Preserve the existing presigned-upload key shape

- **Rationale**: The current service signs temporary model-directory keys and performs no persistence. Workspace authorization closes the present access gap. Object-key ownership and media-session persistence belong to MediaUpload hardening.
- **Alternatives considered**: Prefix keys with vendor/tenant IDs in this feature (rejected: changes a shared contract and requires lifecycle/cleanup decisions not defined here).

## Decision: Use a reusable approved-workspace test concern

- **Rationale**: All three Core vendor feature suites need the same valid Vendor → VendorAdmin → TenantVendor → Tenant graph. A local test concern avoids divergent fixtures while leaving production architecture untouched.
- **Alternatives considered**: Duplicate fixtures in each test file (rejected: drift); introduce production factories solely for this audit (rejected: unnecessary scope).
