# Platform Tenancy: Adopt stancl/tenancy as the Canonical Single-Database Tenancy Layer

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Cross-cutting platform infrastructure (spans every roadmap phase; not a single `documentation/ecommerce-roadmap.md` phase)
> **Feature ID**: 077
> **Module**: Cross-cutting — `app/`, `bootstrap/`, `config/`, and every `Modules/<Name>/` that owns tenant data

## Overview

The platform's central security invariant — that one tenant can never see another tenant's data — is currently enforced by hand. Every repository, service, and controller that touches tenant-owned data must remember to filter by tenant, and there is no automatic safety net when someone forgets. This specification replaces that convention-based discipline with an enforced, platform-wide tenant scope built on `stancl/tenancy` in single-shared-database mode, so that isolation becomes a property of the platform rather than a property of each developer's attention.

The business outcome is a marketplace where tenant isolation is provably enforced rather than assumed, where a suspended tenant is genuinely locked out, where background and scheduled work cannot silently operate on the wrong tenant's records, and where onboarding a new commerce module no longer carries the risk of introducing a cross-tenant data leak by omission.

## Problem / Current State

`stancl/tenancy` is already installed and auto-discovered, but the application layer does not use it. There is no published tenancy configuration, the tenant record is a plain model, and no tenant-initialization step or automatic tenant scope exists. Isolation today is achieved by manual per-query tenant filtering inside repositories and services, supplemented by a shared context-resolution helper and, for vendors, middleware validating an `X-Tenant-ID` header against an approved vendor–tenant relationship.

This produces five categories of live business risk:

1. **No safety net.** Any query written without an explicit tenant predicate returns every tenant's rows. Around 50 modules and several hundred data-access methods each depend on a developer remembering.
2. **Known enforcement gaps.** Some vendor route groups — notably Category and Tax — do not mount the vendor workspace middleware, and their controllers read a tenant attribute that does not exist on the vendor admin record. Those surfaces are scoped incorrectly today.
3. **Suspension is not a real control.** Tenant active status is applied by a filter that is skipped whenever a platform admin or tenant admin is authenticated. A suspended tenant's own administrators therefore continue to operate normally.
4. **Background work is unscoped.** Roughly half of the platform's queued jobs sweep globally rather than per tenant, and no unit of work carries or restores tenant context. A worker processing tenant A's job followed by tenant B's has no mechanism preventing state leaking between them.
5. **Validation and raw data access bypass isolation.** Several uniqueness and existence checks are evaluated platform-wide rather than per tenant, and a number of reporting and recommendation routines use raw table access that carries tenant predicates only by convention.

The package is also not inert. Because no configuration has been published, the package's own per-tenant-database defaults are the live configuration: a public asset route is registered and background-work listeners are attached at boot. Closing that surface is part of adoption.

Full technical evidence — verified against the installed package source rather than its documentation — lives in `stancl-tenancy-package-sage-plan.md`, the authoritative research artifact for this specification.

## Outcome

When this specification is fully implemented:

- Every tenant-owned record is scoped automatically at the data-access layer, not by convention.
- A request that cannot establish a valid tenant context on a tenant-facing surface is refused, and a request for another tenant's record is indistinguishable from a request for a record that does not exist.
- A suspended tenant cannot transact on any surface, and can reach only a named set of billing and reactivation endpoints.
- Background and scheduled work runs against exactly one named tenant at a time, and cannot leak context between consecutive units of work.
- Platform administrators retain deliberate, permissioned, audited cross-tenant access.
- The platform never uses per-tenant databases; one shared schema remains the only storage model.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Cross-tenant administration, reporting, tenant lifecycle, deliberate act-as-tenant operations | Cross-tenant by default; no tenant context established automatically |
| Tenant Admin | `tenant-api` | Full management of their own tenant's storefront, catalogue, orders, and staff | Exactly one tenant, from their authenticated identity |
| Vendor Admin | `vendor-api` | Sell through one or more tenants; manage own products, orders, and payouts within a selected tenant workspace | Dual-scoped: own vendor identity AND the selected, approved tenant workspace |
| Customer | `user-api` | Browse and purchase within their home tenant | Exactly one tenant, from their authenticated identity |
| Guest / storefront visitor | none | Browse a public storefront | Exactly one tenant, resolved from the storefront address or an explicit tenant selector |
| Background worker | none | Execute queued and scheduled work | Exactly one named tenant per unit of work, or explicitly platform-wide |

## User Stories

- As a **Platform Admin**, I want cross-tenant access to remain deliberate and permissioned, so that routine administration cannot silently become an isolation breach.
- As a **Platform Admin**, I want to suspend a tenant and be confident they can no longer transact, so that suspension is a real commercial and compliance control.
- As a **Tenant Admin**, I want certainty that no other tenant can see my catalogue, customers, orders, or financial records, so that I can operate on a shared platform without commercial exposure.
- As a **Vendor Admin** selling on several tenants, I want my workspace selection respected everywhere, so that I never see or modify the wrong tenant's inventory or payouts.
- As a **Customer**, I want my account, cart, orders, wallet, and loyalty balance to belong to my home tenant only, so that my data cannot appear in another business's records.
- As an **Engineer**, I want tenant scoping enforced by the platform rather than remembered per query, so that adding a new module cannot introduce a cross-tenant leak by omission.
- As a **Finance Admin**, I want financial records immutably bound to one tenant, so that settlement, commission, and payout figures can be trusted and audited.

## Functional Requirements

### Group A — Baseline and audit (Phase 0)

**REQ-077-001**: Before any package integration, the platform's current isolation behavior is captured as an executable baseline.
- Acceptance: A named test suite covers cross-tenant read, update, and delete attempts for at least one representative entity per guard. Tests documenting existing defects are recorded as expected-to-fail with the defect referenced, never deleted or silently skipped.

**REQ-077-002**: Every place where tenant-sensitive work happens before a request's tenant context can exist is identified and remediated.
- Acceptance: A written inventory covers all controller, service, repository, policy, validator, and middleware construction. Any construction step that queries tenant data, retains a prepared query, or reads tenant context is listed with a remediation task. None remains when its module receives automatic scoping.

**REQ-077-003**: The already-live, unconfigured package surface is measured and recorded as the before-state.
- Acceptance: A recorded snapshot names every package-registered route, the effective feature list, and the effective route-registration setting, so the reduction achieved in Group B is demonstrable rather than asserted.

**REQ-077-004**: Data that cannot be automatically scoped is inventoried before any scoping is enabled.
- Acceptance: Every table with an optional tenant reference, every hybrid platform-or-tenant table, and every raw data-access path is listed with an explicit disposition — backfill to mandatory, retain as deliberately hybrid, or rewrite.

### Group B — Controlled adoption and hardening (Phase 1)

**REQ-077-005**: The tenancy dependency is pinned to an approved version and the dependency lock remains internally consistent.
- Acceptance: The declared constraint is an explicit bounded range rather than a wildcard, dependency validation passes, and a clean install succeeds with no lock-file warnings.

**REQ-077-006**: The package's own setup process is followed, and every artifact it generates that assumes per-tenant databases is removed before any schema command runs.
- Acceptance: No generated tenant or domain schema definition is executable, no per-tenant migration location is in use, the existing tenant table definition is untouched, and no schema command has been run as part of adoption.

**REQ-077-007**: All per-tenant database creation, migration, seeding, and deletion behavior is disabled and unreachable.
- Acceptance: The tenant lifecycle performs no database provisioning of any kind. Creating or deleting a tenant changes rows in the shared schema and nothing else.

**REQ-077-008**: The package's live surface is reduced relative to the Group A snapshot.
- Acceptance: The package-registered public asset route no longer exists, no package feature is active, and no demonstration route is reachable. The application boots and the pre-existing test suite passes unchanged.

**REQ-077-009**: Automatic tenant selection from a query parameter is impossible, and the only accepted explicit tenant selector is the `X-Tenant-ID` header.
- Acceptance: Supplying a tenant identifier as a query parameter or request-body field never changes which tenant's data is returned, on any surface.

**REQ-077-010**: Adoption is reversible at every stage.
- Acceptance: Each phase documents a rollback restoring previous behavior without data loss, and rollback of the adoption phase never modifies tenant records.

### Group C — Tenant identity and context (Phases 2–3)

**REQ-077-011**: The existing tenant record remains the single tenant master, with its existing identifier, translations, relationships, and administrative endpoints unchanged.
- Acceptance: No identifier migration occurs. Every existing tenant-management endpoint returns the same payload shape as before this change.

**REQ-077-012**: A single application-owned tenant context is the only way tenant context is established, read, or ended anywhere in the platform.
- Acceptance: No module outside the thin tenancy infrastructure layer establishes tenant context directly. Two competing sources of "current tenant" cannot exist at once.

**REQ-077-013**: Tenant context is established only after the actor has been authenticated and their membership of that tenant verified.
- Acceptance: For each surface, an authenticated actor with no valid claim to the requested tenant never reaches a controller. Ordering is enforced by configuration, not by the order entries happen to appear on a route.

**REQ-077-014**: Establishing tenant context always resolves the tenant record explicitly and applies a documented, surface-specific status policy.
- Acceptance: Whether a tenant can be entered never depends on which guard happens to be authenticated. The decision is one code path with one documented rule set.

**REQ-077-015**: A suspended tenant cannot enter tenant context on any surface, except on a named allowlist of tenant-administration endpoints.
- Acceptance: With a tenant suspended, every storefront, customer, vendor, background, and command-line path is refused. Tenant administrators reach only the allowlisted endpoints; every other tenant-administration endpoint is refused.

**REQ-077-015a**: The suspended-tenant allowlist is exactly three capabilities and is enumerated explicitly, not derived from a pattern.
- Acceptance: The allowlist admits only (a) authentication — sign in, refresh, sign out; (b) viewing the tenant's own profile and its suspension state, including why it was suspended and what is required to restore it; and (c) the billing, subscription, and reactivation actions needed to restore service. It is a named list of specific endpoints, not a rule such as "all read operations", so it cannot silently grow when a module is added.

**REQ-077-015b**: A suspended tenant's administrator can determine what to do about it.
- Acceptance: A suspended tenant administrator who signs in receives an unambiguous indication that the tenant is suspended and can reach the reactivation path, rather than an undifferentiated refusal.

**REQ-077-015c**: Adding a new tenant-administration endpoint does not accidentally admit suspended tenants.
- Acceptance: Endpoints default to refused for suspended tenants. An automated check fails if a route joins the allowlist without being named in it.

**REQ-077-016**: Failure to establish tenant context on a tenant-facing surface produces a single, indistinguishable refusal.
- Acceptance: Missing, malformed, unknown, suspended, and unauthorized tenant selections are externally identical — same status, same body — so tenant existence cannot be probed.

**REQ-077-017**: Tenant context is always ended, including when a request or unit of work fails.
- Acceptance: After any request or job, successful or failed, the process holds no tenant context. Long-lived worker processes cannot carry context from one unit of work into the next.

**REQ-077-017a**: Because the application is served by long-lived worker processes that persist state between requests, tenant context must be destroyed at the boundary of every request, not merely at the end of successful handling.
- Acceptance: A request that throws, times out, or is aborted leaves the worker holding no tenant context. The next request served by that same worker starts from a clean state regardless of how the previous one ended.

**REQ-077-017b**: Same-worker cross-request isolation is proven, not assumed.
- Acceptance: A test drives tenant A's request and then tenant B's request through the *same* worker process with no restart between them, and observes none of tenant A's context, data, or derived state in tenant B's response. This test is a hard gate on production enablement.

**REQ-077-017c**: Any state made tenant-aware must be reset at the same boundary as tenant context itself.
- Acceptance: For every piece of resettable state the tenancy layer touches, the reset happens at the request boundary. A checklist enumerates them, and adding a new tenant-aware piece of state without adding its reset fails the same-worker isolation test.

**REQ-077-018**: Context is introduced first in a non-enforcing shadow mode.
- Acceptance: With shadow mode active, the tenant resolved by the new mechanism matches the tenant resolved by the existing mechanism on every surface, and no request outcome changes.

### Group D — Automatic scoping rollout (Phases 4–5, 8)

**REQ-077-019**: A single pilot module proves the end-to-end mechanism before any other module adopts it.
- Acceptance: The pilot enforces isolation automatically on every guard on which it exposes routes, with per-tenant uniqueness and existence validation, and a full isolation test suite passing.

**REQ-077-020**: Automatic scoping is adopted module by module, never platform-wide in one step.
- Acceptance: Each module's adoption is independently reversible and independently verified against a fixed per-module checklist before the next module begins.

**REQ-077-021**: Only records belonging to exactly one tenant are automatically scoped.
- Acceptance: Records that are deliberately platform-wide, deliberately shared, or deliberately hybrid are never automatically scoped. Child records are protected through their parent rather than by duplicating ownership.

**REQ-077-022**: Uniqueness and existence checks on tenant-owned data are evaluated within one tenant.
- Acceptance: Two tenants can independently use the same code, slug, or identifier where the business intends that. A validation check never confirms or denies the existence of another tenant's record.

**REQ-077-023**: Financial records cannot cross tenants and cannot be reassigned between tenants.
- Acceptance: Orders, payments, refunds, commissions, settlements, payouts, wallet entries, gift cards, and loyalty balances are readable and writable only within their owning tenant, and their tenant assignment is immutable after creation.

**REQ-077-024**: Commerce and financial records with an optional tenant reference are made mandatory where the business intends single-tenant ownership.
- Acceptance: Backfill offers a preview mode, runs in resumable batches, deletes nothing, produces a verifiable before-and-after record count, and only then is the mandatory constraint applied.

**REQ-077-025**: Data-access paths that bypass the ordinary model layer carry explicit tenant predicates.
- Acceptance: Every inventoried raw-access path either carries an explicit tenant predicate or is documented as deliberately platform-wide, and is covered by a test.

### Group E — Vendor dual scope (Phase 6)

**REQ-077-026**: Every vendor-facing route group enforces the vendor workspace before automatic scoping is enabled for that module.
- Acceptance: No vendor route group reaches a controller without a verified, approved vendor–tenant relationship. The known unmounted route groups are remediated and covered by tests.

**REQ-077-027**: Vendor access is always evaluated on both dimensions.
- Acceptance: A vendor approved on tenant A cannot act in tenant B; and within tenant A, a vendor cannot reach another vendor's records. Both failures are refused identically to a non-existent record.

**REQ-077-028**: A vendor's relationship to a tenant must be in an approved state at the time of the request.
- Acceptance: Pending, suspended, rejected, and absent relationships are all refused identically.

### Group F — Background and scheduled work (Phase 7)

**REQ-077-029**: Every unit of background work is classified as belonging to exactly one tenant or as deliberately platform-wide.
- Acceptance: A complete classification exists for every queued job and every scheduled entry. No unit of work is ambiguous, and none depends on an absent tenant reference meaning "all tenants".

**REQ-077-030**: Work intended to run for many tenants is dispatched per tenant rather than sweeping globally.
- Acceptance: Each identified global-sweep job is converted so one unit of work handles one tenant, dispatched from an explicit, filtered tenant list.

**REQ-077-031**: A tenant-scoped unit of work establishes and ends its tenant context reliably, through the same application-owned context used by requests.
- Acceptance: The tenant a job runs for is carried explicitly on the unit of work itself, is auditable, and is resolved through the single context of REQ-077-012 — never re-derived by an independent mechanism with different status rules. Context is restored and cleared even when the work fails, and consecutive units of work for different tenants on one worker demonstrably do not leak state.

**REQ-077-031a**: No tenant-aware unit of work can silently omit its context handling.
- Acceptance: An automated check fails if any unit of work that declares a tenant does not also declare the context handling of REQ-077-031. Forgetting is a build failure, not a silent fallback to platform-wide execution.

**REQ-077-032**: Suspending a tenant holds that tenant's queued work rather than destroying or executing it.
- Acceptance: Work already queued for a tenant that is subsequently suspended is deferred, not executed and not failed. It becomes eligible to run again automatically once the tenant is reactivated, with no manual replay step. Nothing is lost, and nothing runs while the tenant is suspended.

**REQ-077-032a**: Held work cannot accumulate indefinitely.
- Acceptance: Work held for longer than a defined maximum hold period moves to an observable quarantine recording its tenant, its age, and the reason, and raises an operational signal. It is never discarded silently and never executed after the tenant's state has diverged beyond that period.

**REQ-077-032b**: Held and quarantined work is visible to operators.
- Acceptance: For any suspended tenant, an operator can see how much work is held and how long it has been held, before deciding to reactivate.

**REQ-077-033**: Platform-wide work never acquires tenant context by accident.
- Acceptance: Work classified as platform-wide runs with no tenant context and is verifiably marked as such by a positive declaration, rather than by the absence of a value. Because tenant context is attached explicitly per unit of work rather than inherited from whatever context happened to be active at dispatch, work dispatched from inside a tenant request does not silently become tenant-scoped.

**REQ-077-034**: Isolation tests for background work exercise the real queue mechanism.
- Acceptance: Queue isolation tests are demonstrated to fail when the isolation mechanism is removed, proving they are not passing vacuously.

### Group G — Platform-wide services and central access (all phases)

**REQ-077-035**: Absence of tenant context is never treated as authorization.
- Acceptance: No surface grants broader access merely because no tenant was established. Cross-tenant access always requires an explicit platform permission.

**REQ-077-036**: Platform administrators access cross-tenant data through explicit, audited operations.
- Acceptance: Acting on behalf of one tenant is an explicit operation that establishes context, ends it afterwards, and records who did it, for which tenant, and why where a reason is required.

**REQ-077-037**: Shared infrastructure is made tenant-aware only once its prerequisites are met.
- Acceptance: Caching, file storage, and key-value separation are each enabled only after a documented inventory and prerequisite check. Until then existing conventions remain, and any newly written keys are explicitly tenant-qualified.

### Group H — Cleanup, verification, and rollout (Phases 9–10)

**REQ-077-038**: Centralized manual tenant filtering is retained as a second, independent layer of enforcement.
- Acceptance: Automatic scoping is the primary guarantee, but the centralized tenant predicate in each module's data-access layer remains. Disabling automatic scoping in a test demonstrably still prevents cross-tenant reads, proving the second layer is real and not decorative.

**REQ-077-038a**: The two layers must not disagree.
- Acceptance: The manual layer derives its tenant from the same single context of REQ-077-012, never from an independent resolution path. A test asserts the two layers select the same tenant on every surface.

**REQ-077-038b**: Only scattered, ad-hoc tenant filtering is removed.
- Acceptance: Tenant filtering written inline in controllers, services, validators, or one-off queries — rather than in the module's centralized data-access layer — is consolidated into that layer or deleted. Removal is a separate, reviewable change per module, and the module's isolation tests pass both before and after.

**REQ-077-039**: The platform is observable for isolation failures.
- Acceptance: Request and job logs carry tenant, guard, and vendor identifiers without exposing another tenant's data, and a cross-tenant success in synthetic checks raises an alert.

**REQ-077-040**: Production enablement is staged and reversible.
- Acceptance: Each stage is deployed with enforcement disabled, verified in a pre-production environment, enabled gradually, and monitored, with a documented single-step disable.

**REQ-077-040a**: Production enablement is blocked until same-worker cross-request isolation is proven.
- Acceptance: The REQ-077-017b test passes in an environment configured identically to production before enforcement is enabled anywhere in production. Because production serves requests from long-lived worker processes, this is the single highest-severity gate in the rollout and cannot be waived or deferred.

**REQ-077-041**: Documentation reflects the implemented mechanism.
- Acceptance: The multitenancy, architecture, and affected module documents describe the enforced mechanism, and no document continues to describe per-tenant databases, domain-record-based identification, or the superseded manual-only approach.

## Success Criteria

- **SC-001**: A request for another tenant's record is indistinguishable from a request for a record that does not exist, on every surface, for every tenant-owned entity.
- **SC-002**: A tenant-facing request that cannot establish a valid tenant context is refused before any tenant-owned data is read.
- **SC-003**: Zero cross-tenant reads or writes occur in the isolation test suite across all four actor types, including the deliberately adversarial cases.
- **SC-004**: A suspended tenant completes zero transactions on any surface, and its administrators reach only the agreed billing and reactivation endpoints.
- **SC-005**: A vendor approved on one tenant performs zero successful operations in a tenant they are not approved on.
- **SC-006**: Two tenants can independently use the same business identifiers — codes, slugs, product identifiers — wherever the business intends, with no collision and no cross-tenant disclosure.
- **SC-007**: Consecutive background units of work for different tenants on the same worker produce zero instances of state carried between them.
- **SC-008**: Every background and scheduled unit of work is attributable to exactly one tenant or explicitly recorded as platform-wide; zero remain ambiguous.
- **SC-009**: Platform-wide administrative access to another tenant's data is always attributable to a named administrator and a recorded reason where required.
- **SC-010**: The number of per-tenant databases created remains zero throughout.
- **SC-011**: Zero financial records change tenant ownership after creation.
- **SC-012**: Existing tenant-management, catalogue, checkout, and reporting behavior is unchanged for correctly-scoped requests; the pre-existing test suite passes at every phase boundary.
- **SC-013**: Backfilling optional tenant references deletes zero records and produces a reconcilable before-and-after count.
- **SC-014**: Each phase can be reverted to previous behavior without data loss, demonstrated at least once per phase in a pre-production environment.
- **SC-015**: Suspending and then reactivating a tenant results in zero units of work lost, zero executed while suspended, and zero requiring manual replay.
- **SC-016**: With automatic scoping deliberately disabled, cross-tenant reads remain zero — the second enforcement layer holds on its own.
- **SC-017**: Across a sustained run of alternating tenant requests served by the same long-lived worker, zero responses contain another tenant's context or data — including after requests that error or abort.

## Tenant Isolation Rules

- Every tenant-owned record belongs to exactly one tenant and is invisible to all others.
- The tenant is always derived from resolved context — an authenticated claim, the storefront address, or a validated `X-Tenant-ID` header. It is never taken from a request body or query parameter.
- Requesting another tenant's record returns **404**, never 403, so tenant existence cannot be enumerated. Missing, malformed, unknown, suspended, and unauthorized tenant selections are externally identical.
- Absence of tenant context is never authorization. Tenant-facing surfaces refuse; only the platform-admin surface operates without tenant context, and then only with an explicit permission.
- Vendor access is always dual-scoped: the vendor's own identity **and** an approved relationship to the currently selected tenant workspace.
- Business identifiers — codes, slugs, product identifiers, coupon codes — are unique within a tenant, not across the platform.
- Financial records are bound immutably to their tenant at creation.
- Records that are deliberately platform-wide, deliberately shared, or deliberately hybrid are explicitly excluded from automatic scoping and individually justified.
- One shared database is the only storage model. Per-tenant databases are never created.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Tenant | The tenant master record; the root of all scoping | Root — is the scope |
| Tenant context | The resolved current tenant for a request, job, or command | Root — defines the scope |
| Tenant Admin | Staff of exactly one tenant | Yes |
| Customer | A buyer belonging to exactly one home tenant | Yes |
| Vendor | A global selling organization, approved onto one or more tenants | No — global organization |
| Vendor–Tenant relationship | The approval link permitting a vendor to trade within a tenant | Dual (vendor + tenant) |
| Vendor Admin | Staff of a vendor; selects an active tenant workspace per request | Dual (vendor + tenant) |
| Commerce records | Catalogue, pricing, cart, order, shipping, inventory, promotion records | Yes |
| Financial records | Payment, refund, commission, settlement, payout, wallet, gift card, loyalty records | Yes, and immutable |
| Hybrid platform-or-tenant records | Records that may be platform-level or tenant-level — feature flags, support tickets, audit entries | Deliberately hybrid — excluded from automatic scoping |
| Platform reference data | Countries, currencies, shipping-provider catalogue, platform settings | No |
| Background unit of work | A queued job or scheduled entry, classified as single-tenant or platform-wide | Classified per unit |

## Reference Modules

> Read these before `/speckit.plan`.

- **`Faqs`** — the designated pilot. Small, translated, tenant-owned, with routes on multiple guards. Everything the rollout mechanism must prove, at minimum blast radius.
- **`Vendor`** — `ResolveVendorTenantMiddleware` is the existing, correct dual-scope enforcement pattern the new context layer must call rather than replace.
- **`Tenant` / `TenantAdmin`** — the tenant master record, its lifecycle, and the claim-based resolution the context layer must preserve.
- **`Wallet`, `GiftCard`, `Loyalty`** — existing tenant-scoped repository concerns; the closest thing to a house pattern for scoped data access, and the highest-risk adopters.
- **`Cms` / `Seo`** — the two competing storefront tenant resolvers this work must unify.

## Documentation Sources

> Read these before `/speckit.plan`. The constitution wins on engineering rules.

- `stancl-tenancy-package-sage-plan.md` — **primary research artifact**, source-verified against the installed package. Sections 2.2 (verified package behavior), 3.5 (live surface today), 6.1 (status-scope interaction), 9.2 (execution ordering), 12.4 (background work), 13.1 (long-lived worker state) are authoritative for technical detail.
- `.specify/memory/constitution.md` — Principle I and the Tenant Isolation Mandate.
- `documentation/multitenancy.md` — known to be out of date; corrected under REQ-077-041.
- `documentation/architecture.md`, `documentation/database.md`, `documentation/business-rules.md`
- `documentation/api-reference.md` — the surface contract that must not change for correctly-scoped requests.
- `documentation/dependency-map.md` — module adoption ordering.
- `documentation/planning/04-auth-authorization.md`, `documentation/planning/10-events-jobs-queues.md`
- `documentation/workflows/tenant-management.md`
- Per-module documents under `documentation/modules/` for each adopting module.

## Edge Cases

- A tenant is suspended while requests are in flight, and while jobs are already queued — queued work is held and auto-resumes on reactivation (REQ-077-032).
- A tenant is suspended and never reactivated, so held work exceeds the maximum hold period.
- A tenant is reactivated after a long suspension and a large volume of held work becomes eligible at once.
- A customer's token is replayed with a different tenant selector than their home tenant.
- A vendor's approval is revoked between authentication and the next request.
- A vendor approved on two tenants switches workspace between consecutive requests.
- A platform administrator legitimately needs to read across all tenants while a tenant context happens to be established.
- A record is created on the platform-admin surface, where no tenant context exists, on a table that requires a tenant.
- A parent record and its children are requested where only the parent carries the tenant reference.
- A scheduled sweep runs while a tenant is mid-suspension.
- A job fails and is retried later, when the tenant's status has changed.
- Two tenants legitimately use the same product code, category slug, or coupon code.
- A hybrid platform-or-tenant record is accessed from a tenant-facing surface.
- A translated record is read where the translation table carries no tenant reference of its own.
- A storefront request arrives with both an address-derived tenant and a conflicting explicit tenant selector.
- A long-lived worker process handles tenant A then tenant B with no restart between them.
- Adoption is rolled back for one module while neighbouring modules remain adopted.

## Assumptions

- **A-1**: The platform remains a single shared database. Per-tenant databases are never introduced.
- **A-2**: The existing tenant identifier is preserved. No identifier format migration occurs.
- **A-3**: Customers belong to exactly one tenant. No customer-to-tenant many-to-many relationship is introduced.
- **A-4**: `X-Tenant-ID` is the single canonical header name for explicit tenant selection. Header names remain case-insensitive in transport.
- **A-5**: Custom storefront domains are out of scope; storefront resolution continues to use the existing address-to-tenant-code mapping.
- **A-6**: `Faqs` is the pilot module.
- **A-7**: The refusal for a missing or unauthorized tenant context is 404, consistent with the constitution's anti-enumeration rule, and not 401 or 403.
- **A-8**: Tenant active status is the suspension mechanism. A richer tenant lifecycle is out of scope.
- **A-9**: Cache, file-storage, and key-value tenant separation are deferred behind explicit prerequisites and are not required for the isolation guarantees in Success Criteria. Note this interacts with A-15: any tenant-aware shared infrastructure adopted later must also be reset at the request boundary.
- **A-10**: The pre-existing test suite is the regression baseline. Tests are written throughout, but running them requires explicit human authorization per repository instructions.
- **A-11**: Modules adopt automatic scoping in dependency order — foundation, then commerce, then financial.
- **A-12**: Platform administrators keep cross-tenant reach; this work makes that reach explicit and audited rather than removing it.
- **A-13**: Background work carries its tenant explicitly on the unit of work and resolves context through the same application-owned mechanism as requests. The tenancy package's own queue-context mechanism is not used, because it re-resolves tenants under different status rules than the request path. Confirmed 2026-08-08.
- **A-14**: Two independent enforcement layers are the intended permanent end state, not a transitional stage. The platform accepts the cost of keeping them consistent in exchange for automatic scoping's failure mode — silently returning every tenant's rows when context is absent — never being reachable in production. Confirmed 2026-08-08.
- **A-15**: Production serves requests from long-lived worker processes that retain application state between requests. Tenant context is therefore treated as process state that must be explicitly destroyed at every request boundary, not as request-lifetime state that disappears on its own. Confirmed 2026-08-08. This raises the severity of REQ-077-017 from a correctness concern to the rollout's primary production risk.

## Dependencies

- **Requires**:
  - `027-tenant-audit` (tenant record, lifecycle, claim-based resolution) — merged.
  - `030-vendor-audit` and `031-vendor-admin-audit` (the vendor workspace middleware this work builds on) — merged.
  - The blocking decisions in `stancl-tenancy-package-sage-plan.md` §20 — all four (A suspension policy, B background-work mechanism, C worker deployment, D manual-filter posture) resolved 2026-08-08 and recorded in Clarifications below. No decision remains outstanding.
- **Enables**:
  - Safe delivery of every remaining commerce and platform module without per-module isolation risk.
  - Provable tenant isolation for security review, customer due diligence, and compliance.
  - Genuine tenant suspension as a commercial control.
  - Future custom storefront domains, tenant-aware caching and file storage, and tenant-scoped rate limiting, each as separate follow-on work.

## Out of Scope

- Per-tenant databases, per-tenant schemas, and any database-switching behavior — permanently excluded.
- Migrating the tenant identifier to a different format.
- Custom per-tenant storefront domains and domain-record-based tenant identification.
- Placing a tenant identifier in the URL path; existing route contracts and published API collections are preserved.
- A customer-to-tenant many-to-many relationship.
- Tenant-aware caching, file storage, and key-value separation — deferred behind prerequisites; only the decision framework is in scope.
- User impersonation.
- A tenant lifecycle beyond the existing active/suspended status.
- Replacing the existing authentication guards, permission system, or repository layering.
- Rewriting business logic in adopting modules; adoption changes how data is scoped, not what a module does.
- Building continuous-integration infrastructure to run the isolation suite automatically.

## Clarifications

> Populated by `/speckit.clarify`. Do not plan until ambiguities here are resolved.

### Session 2026-08-08 (pre-recorded from user decisions)

- **Q: Scope of this specification?** → All eleven phases of `stancl-tenancy-package-sage-plan.md` in one specification, rather than splitting foundation phases from rollout phases.
- **Q: May a suspended tenant establish tenant context?** → No, on every surface, except a named allowlist of tenant-administration billing and reactivation endpoints. Recorded as REQ-077-015.

### Session 2026-08-08 (clarification)

- Q: How should tenant context be attached to background work (plan §12.4 Decision B)? → A: Option A — application-owned unit-of-work context handling. The package's own queue mechanism is not enabled; each tenant-aware unit of work carries its tenant explicitly and resolves context through the single application-owned context, with an automated check that none can omit it. Recorded as REQ-077-031, REQ-077-031a, REQ-077-033 and A-13.
- Q: What happens to work already queued for a tenant that is then suspended? → A: Hold and auto-resume. Work is deferred, never executed while suspended and never failed, and becomes eligible again automatically on reactivation; a bounded maximum hold period moves stale work to an observable quarantine. Recorded as REQ-077-032, REQ-077-032a, REQ-077-032b and SC-015.
- Q: Which tenant-administration endpoints stay reachable for a suspended tenant? → A: Exactly three capabilities — authentication; viewing the tenant's own profile and suspension state; and billing/subscription/reactivation actions. Enumerated explicitly as named endpoints, default-deny, never a pattern such as "all reads". Recorded as REQ-077-015a, REQ-077-015b, REQ-077-015c.
- Q: Should manual tenant filtering be removed once automatic scoping is proven (Phase 9)? → A: No — retain centralized manual filtering as defense in depth, because automatic scoping is inert when context is absent. Only scattered ad-hoc filtering is consolidated or removed. Recorded as REQ-077-038, REQ-077-038a, REQ-077-038b, SC-016 and A-14.
- Q: Is the application served by long-lived worker processes in production (plan §13.1 Decision C)? → A: Yes — Octane is in production today. Cross-request state leakage on a shared worker is therefore a live risk, not a theoretical one. Recorded as REQ-077-017a, REQ-077-017b, REQ-077-017c, REQ-077-040a, SC-017 and A-15. This supersedes the research plan's §13.1 default of "treat as unused".

### Open

_All previously open decisions are now resolved. No blocking ambiguities remain._
