# Phase 0 Research: Platform Tenancy Adoption

**Feature**: 077-stancl-tenancy-adoption · **Date**: 2026-08-08

> The bulk of package research was completed in the root artifact `stancl-tenancy-package-sage-plan.md`, which was verified line-by-line against `vendor/stancl/tenancy` v3.10.1 rather than against documentation. This file records the **decisions** taken for this plan, plus **new findings and corrections** discovered during planning that the root artifact does not contain.

---

## Part 1 — Decisions

### D-01: Package scope of adoption

**Decision**: Adopt exactly four things from the package — the `Tenant` contract, `BelongsToTenant`/`TenantScope`, `HasScopedValidationRules`, and the tenancy lifecycle events. Reject everything else.

**Rationale**: Each rejected component is either architecturally wrong here or unsafe against existing code. The database bootstrapper and lifecycle jobs assume per-tenant databases. The identification middleware resolves identity but not membership, which is insufficient for four guards plus vendor dual-scoping. The queue bootstrapper re-resolves tenants through a path that collides with `ActiveScope` (see F-01). `HasInternalKeys` maps to `tenancy_*` columns that do not exist. `TenantRun` and `Tenancy::central()` lack `try`/`finally`.

**Alternatives considered**: (a) Full package adoption including domains and bootstrappers — rejected, requires a `domains` table with a string FK incompatible with the bigint `tenants.id`, and multi-database features are permanently out of scope. (b) No package, hand-rolled global scope — rejected, the constitution explicitly names `stancl/tenancy` single-DB mode as the target, and `TenantScope` plus the validation helpers are exactly the parts worth not writing twice.

---

### D-02: Context establishment always passes a model instance

**Decision**: `TenantContext::initialize()` resolves the `Tenant` model itself and passes the **instance** to `tenancy()->initialize()`. Passing a scalar id is forbidden and enforced by an architecture test.

**Rationale**: `Tenancy::initialize()` accepts `Tenant|int|string`; for a scalar it calls `Tenancy::find()`, which is a plain Eloquent query subject to every global scope on the model — including the guard-conditional `ActiveScope`. Passing an instance makes tenant resolution deterministic and keeps the status decision in one auditable place.

**Alternatives considered**: Removing `HasActiveScope` from the `Tenant` model so `find()` becomes safe — rejected, it changes read behavior on every existing admin and tenant endpoint that lists or shows tenants, a far larger blast radius than confining the fix to the context layer.

---

### D-03: Status policy is explicit, surface-aware, and default-deny

**Decision**: A `TenantStatusPolicy` decides whether a resolved tenant may be entered, given the surface and the route. Suspended tenants are denied everywhere except an explicitly enumerated allowlist of three capabilities on `tenant-api` (authentication; own-profile and suspension state; billing/subscription/reactivation).

**Rationale**: REQ-077-014/015a. Today the decision is an emergent side effect of which guard is authenticated, which is neither intentional nor testable. An enumerated allowlist cannot silently grow when a module adds a route, unlike a pattern such as "all read operations".

**Alternatives considered**: Pattern-based allowlist ("all GETs") — rejected at clarification; it grows implicitly and is unenumerable. Full lockout including reactivation — rejected; it forces every reinstatement through platform support.

---

### D-04: Background work uses application-owned job middleware

**Decision**: `QueueTenancyBootstrapper` is never listed in `tenancy.bootstrappers`. Each tenant-aware job carries an explicit tenant id and declares `InitializeTenancyForJob` middleware resolving through `TenantContext`. An architecture test fails the build if a job declaring a tenant omits the middleware.

**Rationale**: Clarification Decision B. The bootstrapper's `initializeTenancyForQueue()` calls `tenancy()->find()` unguarded on a surface with no authenticated guard, so `ActiveScope` applies and a suspended tenant's entire queued backlog throws. Listing the class in config also attaches four global queue listeners at provider-register time, which no application feature flag can gate.

**Alternatives considered**: Enable the bootstrapper and remove `HasActiveScope` from `Tenant` — rejected, same blast-radius objection as D-02.

---

### D-05: Suspended tenants' queued work is held and auto-resumed

**Decision**: Work for a suspended tenant is released back with a delay rather than executed or failed, becomes eligible automatically on reactivation, and spills to an observable quarantine after a bounded maximum hold period.

**Rationale**: REQ-077-032. Settlement, payout, refund and webhook work is frequently already queued when suspension occurs; failing it creates a reconciliation problem suspension was never intended to cause, and running it contradicts the suspension control itself.

**Alternatives considered**: Immediate quarantine with manual replay — rejected, makes every suspension an operational chore. Per-job-class policy — rejected as premature; a uniform rule is testable now and can be specialised later if a concrete need appears.

---

### D-06: Two permanent enforcement layers

**Decision**: `TenantScope` is primary; the centralized repository-level tenant predicate is retained permanently. Both derive the tenant from the same `TenantContext`.

**Rationale**: REQ-077-038. `TenantScope::apply()` returns early when tenancy is uninitialized, adding no predicate — so a single-layer design fails *open*. Retaining the manual layer means an initialization defect degrades to today's correct behavior.

**Alternatives considered**: Single-layer cleanup — rejected by user decision. Per-module choice — rejected; two conventions with no single checkable rule.

---

### D-07: Middleware ordering is declared explicitly, not inherited

**Decision**: Delete the generated provider's `makeTenancyMiddlewareHighestPriority()`. Declare a full `priority()` array in `bootstrap/app.php`, copied from the locked framework default with `InitializeCurrentTenant` inserted between `Authenticate` and `SubstituteBindings`.

**Rationale**: The stub prepends identification middleware *above* `Authenticate`, inverting the required auth → membership → initialize order. `bootstrap/app.php` currently declares no priority array at all, so a partial list would silently drop unlisted classes out of the sort.

**Alternatives considered**: Rely on route-array ordering — rejected; ordering would be implicit and could regress silently when a route group is edited.

---

### D-08: Performance budget

**Decision**: The resolved `Tenant` is memoised in `TenantContext` for the request lifetime — at most **one** additional query per request. Resource classes must not lazily load the `tenant` relation. A query-count assertion guards both.

**Rationale**: The spec set no budget. Without memoisation, every `TenantContext::tenant()` call is a query; with it, tenancy costs one lookup. The N+1 clause exists because `BelongsToTenant` pre-loads the `tenant` relation on create (F-04), which makes it easy to start serialising it unintentionally.

---

### D-09: Octane teardown

**Decision**: Add `Stancl\Tenancy\Tenancy::class` to `config/octane.php`'s `flush` array, and register a terminable middleware calling `TenantContext::end()` unconditionally including on the exception path. A same-worker A→B isolation test gates production enablement.

**Rationale**: Confirmed at clarification that Octane (RoadRunner) serves production. `Tenancy` is a container singleton with mutable `$tenant`/`$initialized`. `octane.flush` is currently empty. Flushing alone is insufficient because bootstrapper `revert()` side effects only run via the `TenancyEnded` event.

---

## Part 2 — New findings and corrections to the root plan

### F-01: The vendor middleware gap is wider than the root plan recorded — **corrects §3.3**

The root plan named "e.g. Category, Tax". A full sweep of all 47 `Modules/*/routes/vendor-api.php` files against their `RouteServiceProvider`s found **seven** route groups with real vendor routes and no workspace middleware:

| Module | Vendor routes | Classification |
|---|---|---|
| **Category** | `index`, `tree`, `show` | **Real gap** — `categories` is tenant-owned (`tenant_id` NOT NULL) |
| **Tax** | `index`, `show` | **Real gap** — `taxes` is tenant-owned (`tenant_id` NOT NULL) |
| **Reports** | `reports/{type}`, export, export-status | **Real gap, newly found — likely the most severe.** `commerce_report_snapshots` carries a nullable `tenant_id`; a vendor reading reports without a resolved workspace is a plausible cross-tenant aggregate disclosure. Not in the root plan. |
| **Notification** | topics, subscriptions, subscribe/unsubscribe, mark-all-read | **Needs classification, newly found.** Topics and system notifications are global per the ownership matrix, but subscriptions are per-actor. Requires a decision, not an assumption. |
| Area | countries/states/cities reads | **Intentional** — global reference data, no tenant dimension |
| Currency | `index`, `show` | **Intentional** — global reference data |
| Auth | login, logout, refresh, profile | **Intentional and required** — a workspace cannot be selected before authenticating |

**Impact**: Group E gains two modules (Reports, Notification) over the root plan's estimate, and three modules (Area, Currency, Auth) need an explicit "intentionally unmounted" annotation so a future audit does not re-flag them. Task generation must cover all seven, not two.

---

### F-02: `Faqs` is a better pilot than the root plan justified — **confirms §17 Phase 4**

Verified layout: controllers on **all four** guards (`Admin`, `Tenant`, `User`, `Vendor`), all three ACL configs (`acl.php`, `tenant_acl.php`, `vendor_acl.php`), `astrotomic` translations on both entities, `HasActiveScope` on `Faq`, an existing partial manual-scoping pattern (`FaqRepository::findOneByIdForTenant()`, and `toggleIsActive()` taking a **nullable** `$tenantId`), and a registered `Faqs` testsuite.

**Impact**: the pilot exercises every mechanism the rollout needs — four-guard resolution, translations under scope, `ActiveScope`×`TenantScope` interaction, per-tenant validation, and the two-layer rule — at minimum blast radius. The nullable `$tenantId` in `toggleIsActive()` is itself a fail-open path to fix during the pilot, making it a realistic rather than a toy first adopter.

---

### F-03: `ActiveScope` and `TenantScope` will co-exist on most adopting models — **extends §6.1**

Both are global scopes. `Faq`, `Tenant`, and most commerce models already use `HasActiveScope`. Consequences the root plan did not spell out:

- A missing row after adoption has **two** possible causes. Isolation tests must distinguish "wrong tenant" from "inactive" by asserting against a row that is active-but-other-tenant, otherwise a green test proves nothing.
- `ActiveScope` skips filtering for `admin-api` and `tenant-api`. Combined with `TenantScope`, a tenant admin sees their own inactive rows — correct and unchanged — but the *reason* is now split across two scopes, which must be documented per module.
- `HasActiveScope::withoutActiveScope()` and the `withoutTenancy()` builder macro are independent. Admin cross-tenant queries generally need **both**, and calling only one is a silent partial bypass.

---

### F-04: `BelongsToTenant` pre-loads the `tenant` relation on create — **extends §2.2**

`bootBelongsToTenant()` calls `setRelation('tenant', tenant())` alongside stamping the id. Any `{Entity}Resource` using `whenLoaded('tenant')` therefore begins emitting a full Tenant payload — including the `image_url` append, which performs URL generation — on `store` responses only, not on `index`/`show`. This is an asymmetric, easy-to-miss response-shape change and belongs on the per-module checklist (quickstart.md).

---

### F-05: `Tenancy::find()` is unreachable by design under this plan — **new invariant**

Given D-02 and D-04, no live code path passes a scalar to `initialize()` and the queue bootstrapper is never enabled. `Tenancy::find()` therefore never executes in production. This is worth asserting as an architecture test rather than leaving as an emergent property, because a single future `tenancy()->initialize($id)` call site would silently re-introduce the entire `ActiveScope` hazard class described in root-plan §6.1.

---

### F-06: `phpunit.xml` registration is a real task, not a footnote

51 testsuites are registered explicitly; module test directories are **not** auto-discovered. Every new test location introduced by this work — `tests/Feature/Tenancy/` and any newly-created module `tests/` directory — needs an explicit `<testsuite>` entry or it silently never runs. Given that this feature's entire value proposition is its test suite, a silently unregistered suite would be a particularly costly failure.

---

## Part 3 — Resolved unknowns

| Unknown | Resolution | Source |
|---|---|---|
| Octane in use? | Yes — production, RoadRunner (`config/octane.php` default) | Clarification Q5 + config |
| Background-work mechanism | Application-owned job middleware (D-04) | Clarification Q1 |
| Suspended-tenant allowlist | Three enumerated capabilities (D-03) | Clarification Q3 |
| Phase 9 posture | Retain manual layer permanently (D-06) | Clarification Q4 |
| Performance budget | ≤1 extra query/request, memoised (D-08) | This research |
| Central queue connection needed? | **No** — `queue.connections.*.central` is only consulted by `QueueTenancyBootstrapper`, which D-04 never enables. `config/queue.php` is unchanged. | `QueueTenancyBootstrapper::getPayload()` |
| Effective DB / cache / queue drivers | `mysql` / `database` / `database`; `REDIS_CLIENT=phpredis` present but unused for cache | `.env` |
| Test queue driver for isolation tests | `sync` or `database` — **never** `Queue::fake()`, which disables payload stamping | root plan §12.4d |

**No NEEDS CLARIFICATION markers remain.**
