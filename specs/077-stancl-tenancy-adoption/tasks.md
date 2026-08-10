---

description: "Task list for 077-stancl-tenancy-adoption"
---

# Tasks: Platform Tenancy — Adopt stancl/tenancy as the Canonical Single-Database Tenancy Layer

**Input**: Design documents from `/specs/077-stancl-tenancy-adoption/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/, quickstart.md

**Tests**: Test tasks ARE included — the specification explicitly requires them (REQ-077-001, REQ-077-019, REQ-077-034, SC-003, SC-016, SC-017). Isolation tests are this feature's primary deliverable, not an optional extra.

> **Repository policy**: tests are written and registered but **NEVER executed** without explicit human authorization. Every task that says "write test" means author + register in `phpunit.xml`; running the suite is a separate, human-authorized action (T196).

**Organization**: Tasks are grouped by user story. Requirement groups A–H from spec.md map onto Setup / Foundational / US1–US7 / Polish.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies on incomplete tasks)
- **[Story]**: US1–US7, mapping to the user stories in spec.md
- Exact file paths included in every task

## Path Conventions

Modular monolith. Root `app/` holds tenancy infrastructure only; business logic stays in `Modules/<Name>/`. See plan.md → Project Structure.

---

## Phase 1: Setup (Baseline & Audit — spec Group A)

**Purpose**: Capture the current state as evidence before anything changes. Nothing here modifies runtime behavior.

- [x] T001 Record the live package surface before-state to `specs/077-stancl-tenancy-adoption/baseline/package-surface.md` — output of `php artisan route:list --name=stancl`, `config('tenancy.bootstrappers')`, `config('tenancy.routes')`, `config('tenancy.id_generator')`, `config('tenancy.tenant_model')` (REQ-077-003)
- [x] T002 [P] Create `tests/Support/Tenancy/TenantTestCase.php` — base case creating ≥2 tenants with overlapping codes/slugs, one vendor approved on both, one pending and one rejected (spec §16.2 fixture rule)
- [x] T003 [P] Create `tests/Support/Tenancy/TenantFixtures.php` — helpers returning active-and-other-tenant fixtures, never inactive ones (contract model-scoping M-5)
- [x] T004 Register `tests/Feature/Tenancy` as a `Tenancy` testsuite in `phpunit.xml` (research F-06 — suites are NOT auto-discovered)
- [x] T005 [P] Write baseline cross-tenant isolation tests in `tests/Feature/Tenancy/BaselineIsolationTest.php` covering read/update/delete for one representative entity per guard; mark known-failing cases with `markTestIncomplete()` referencing the defect (REQ-077-001)
- [x] T006 [P] Create `app/Console/Commands/Tenancy/AuditTenantScopingCommand.php` — read-only inventory of every model's `tenant_id` nullability, trait usage, and repository predicate presence
- [x] T007 Run the audit command and record the ownership classification of all ~200 tables to `specs/077-stancl-tenancy-adoption/baseline/ownership-inventory.md`, reconciling against data-model.md §3 (REQ-077-004)
- [x] T008 [P] Inventory every raw data-access path (`DB::table`, `DB::statement`, raw updates) to `specs/077-stancl-tenancy-adoption/baseline/raw-query-inventory.md` with a disposition per path (REQ-077-025)
- [x] T009 [P] Inventory tenant-sensitive constructor work across all `Modules/*/App/Http/Controllers`, `Services`, `Repositories`, `Filters`, and middleware to `specs/077-stancl-tenancy-adoption/baseline/constructor-audit.md` (REQ-077-002)
- [x] T010 [P] Classify all ~50 queued jobs and every scheduled entry as tenant-scoped / platform-wide / fan-out to `specs/077-stancl-tenancy-adoption/baseline/job-classification.md` (REQ-077-029)
- [x] T011 [P] Record the nullable-`tenant_id` disposition decisions (backfill vs deliberately hybrid) to `specs/077-stancl-tenancy-adoption/baseline/nullable-tenant-decisions.md`, resolving `loyalty_tiers` intent (data-model.md §3)

**Checkpoint**: Current behavior is documented and evidenced. No code changed.

---

## Phase 2: Foundational (Install, Harden, Context — spec Groups B & C)

**Purpose**: The tenancy layer itself. **BLOCKS every user story.**

**⚠️ CRITICAL**: No user story work can begin until this phase completes and its gate passes.

### Controlled installation (Group B)

- [x] T012 Pin the dependency: `composer require "stancl/tenancy:^3.10" --no-update` then `composer update --lock`, then verify `composer validate --no-check-publish` passes (REQ-077-005)
- [x] T013 Run `php artisan tenancy:install` exactly once (REQ-077-006)
- [x] T014 Delete `database/migrations/2019_09_15_000010_create_tenants_table.php`, `database/migrations/2019_09_15_000020_create_domains_table.php`, the empty `database/migrations/tenant/` directory, and `routes/tenant.php` — **before any migration command runs** (REQ-077-006)
- [x] T015 Rewrite `config/tenancy.php`: `bootstrappers => []`, `routes => false`, `id_generator => null`, `features => []`, `database.central_connection => env('DB_CONNECTION')` (REQ-077-007, REQ-077-008)
- [x] T016 Harden `app/Providers/TenancyServiceProvider.php`: empty all database-lifecycle event pipelines; retain only `BootstrapTenancy` and `RevertToCentralContext`; **delete `mapRoutes()` and `makeTenancyMiddlewareHighestPriority()`** (REQ-077-007, plan D-07)
- [x] T017 Register `App\Providers\TenancyServiceProvider` in `bootstrap/providers.php` after `AppServiceProvider`
- [x] T018 [P] Write the Phase 1 gate assertions in `tests/Feature/Tenancy/PackageHardeningTest.php` — bootstrappers empty, routes false, id_generator null, no `stancl.tenancy.*` route, no `routes/tenant.php`, no domains migration (REQ-077-008)
- [x] T019 Verify the live surface is measurably smaller than the T001 snapshot and record the delta in `specs/077-stancl-tenancy-adoption/baseline/package-surface.md`

### Tenant identity (Group C)

- [x] T020 [P] Create `app/Enums/Tenancy/Surface.php` — backed tinyInteger enum, first value 1, with the standard helper set (data-model.md §1)
- [x] T021 [P] Create `app/Enums/Tenancy/Origin.php` — backed tinyInteger enum with the standard helper set
- [x] T022 Make `Modules/Tenant/App/Models/Tenant.php` implement `Stancl\Tenancy\Contracts\Tenant` — `getTenantKeyName()`, `getTenantKey()`, `getInternal()`/`setInternal()` over a non-persisted array, and a `try`/`finally` `run()`; add `HasScopedValidationRules`; do NOT add `GeneratesIds`, `HasDataColumn`, `HasDomains`, `HasInternalKeys`, or `TenantRun` (REQ-077-011)
- [x] T023 Point `config/tenancy.php` `tenant_model` at `Modules\Tenant\App\Models\Tenant` in the same commit as T022 (plan §5.3 item 7)
- [x] T024 [P] Write `Modules/Tenant/tests/Feature/TenantContractTest.php` — `getTenantKey()` returns int; `run()` restores previous tenant when the callback throws; `run()` ends tenancy when previous context was central; `internalKeys` absent from `toArray()`; every existing Tenant endpoint payload unchanged (REQ-077-011)

### Tenant context (Group C)

- [x] T025 [P] Create `app/Contracts/Tenancy/TenantContextInterface.php` per contracts/tenant-context.md
- [x] T026 [P] Create `app/Contracts/Tenancy/TenantStatusPolicyInterface.php`
- [x] T027 [P] Create `app/Exceptions/Tenancy/TenantNotResolvable.php` and `app/Exceptions/Tenancy/TenantContextMissing.php`
- [x] T028 Create `app/Services/Tenancy/SuspendedTenantAllowlist.php` — the three enumerated capabilities as a named route-name list, default-deny (REQ-077-015a)
- [x] T029 Create `app/Services/Tenancy/TenantStatusPolicy.php` implementing the surface × status matrix in data-model.md §2 (REQ-077-014, REQ-077-015)
- [x] T030 Create `app/Services/Tenancy/TenantContext.php` — resolves via `Tenant::withoutActiveScope()`, applies the status policy, passes a **model instance** to `tenancy()->initialize()`, memoises for the request, and wraps `run()`/`central()` in `try`/`finally` (REQ-077-012, REQ-077-014, contracts C-1..C-6)
- [x] T031 Bind `TenantContextInterface` and `TenantStatusPolicyInterface` in `app/Providers/TenancyServiceProvider.php`
- [x] T032 Rewrite `app/Traits/ResolvesTenantContext.php` so `resolvedTenantId()` delegates to `TenantContextInterface` — one source of truth, no second resolution path (REQ-077-012)
- [x] T033 [P] Write `tests/Feature/Tenancy/TenantContextTest.php` — instance-only initialize; identical resolution under all four guards and under none; `finally` restoration on throw; nested `run()` unwind; idempotent `end()`; ≤1 `tenants` query per request (contracts C-1..C-6, plan D-08)
- [x] T034 [P] Write `tests/Feature/Tenancy/TenancyArchitectureTest.php` — no scalar passed to `initialize()`; `Tenancy::find` and `runForMultiple` absent outside `vendor/`; no `Stancl\*` import outside the allowed infrastructure files (research F-05, contract C-6)

### Request pipeline (Group C)

- [x] T035 Create `app/Http/Middleware/InitializeCurrentTenant.php` — resolves per surface, fails closed to `TenantNotResolvable` (REQ-077-013, REQ-077-016)
- [x] T036 Create `app/Http/Middleware/EndTenancyAfterResponse.php` — terminable, unconditional `TenantContext::end()` including on the exception path (REQ-077-017, REQ-077-017a)
- [x] T037 Declare the explicit middleware `priority()` array in `bootstrap/app.php`, copied verbatim from the locked Laravel 12.58.0 `Kernel::$middlewarePriority` with `InitializeCurrentTenant` inserted between `Authenticate` and `SubstituteBindings`; register the middleware aliases. **Ship as an isolated commit with the flag off** (REQ-077-013, plan D-07)
- [x] T038 Render `TenantNotResolvable` as the uniform 404 envelope in `bootstrap/app.php`'s `withExceptions()`, byte-identical across all seven failure causes (REQ-077-016)
- [x] T039 Unify the storefront resolver: replace `Modules/Cms/App/Support/StorefrontTenantResolver.php` and `Modules/Seo/App/Support/SeoTenantResolver.php` with one implementation calling `TenantContext` (research F-02, contracts §2)
- [x] T040 Add the `TENANCY_PACKAGE_ENABLED` shadow-mode flag; when shadow, `InitializeCurrentTenant` resolves and logs but does not enforce (REQ-077-018)
- [x] T041 [P] Write `tests/Feature/Tenancy/MiddlewareOrderTest.php` — proves `InitializeCurrentTenant` runs after `auth:{guard}` and before `SubstituteBindings` on a representative route per surface (REQ-077-013, spec test 35)
- [x] T042 [P] Write `tests/Feature/Tenancy/UniformFailureEnvelopeTest.php` — byte-identical body and status across missing / malformed / unknown / suspended / non-member / unapproved-vendor / claim-mismatch (REQ-077-016)
- [x] T043 [P] Write `tests/Feature/Tenancy/ShadowModeParityTest.php` — resolved tenant identical to the legacy mechanism on every surface, zero request-outcome changes (REQ-077-018)

### Model scoping primitive (Group D prerequisite)

- [x] T044 Create `app/Models/Concerns/BelongsToCurrentTenant.php` — wraps `BelongsToTenant`, converts a missing `tenant_id` on create into `TenantContextMissing` (contracts model-scoping M-1)
- [x] T045 Create `app/Models/Concerns/ImmutableTenantAssignment.php` — blocks `tenant_id` mutation on update, for `T-FIN` models (REQ-077-023, M-4)
- [x] T046 [P] Write `tests/Feature/Tenancy/ScopingPrimitiveTest.php` — create without context raises the typed exception not a 500; `withoutTenancy()` and `withoutActiveScope()` are independent; scope applies no predicate when uninitialized (M-1, M-2, M-6)

**Checkpoint**: Tenancy layer exists, flag off, zero behavior change. Phase 1 gate in quickstart.md passes. User stories may begin.

---

## Phase 3: User Story 1 — Tenant data isolation proven end-to-end (Priority: P1) 🎯 MVP

**Goal**: A tenant admin has provable certainty that no other tenant can see their data, demonstrated end-to-end on one module across all four guards.

**Independent Test**: On `Faqs`, tenant A cannot read, update, or delete tenant B's FAQ on any guard; route-model binding 404s cross-tenant; per-tenant uniqueness holds; and disabling the global scope still yields zero cross-tenant reads.

### Tests for User Story 1

- [x] T047 [P] [US1] Write `Modules/Faqs/tests/Feature/FaqsTenantIsolationTest.php` — cross-tenant read/update/delete → 404 on admin, tenant, user, and vendor guards, using **active-and-other-tenant** fixtures (REQ-077-019, M-5)
- [x] T048 [P] [US1] Write `Modules/Faqs/tests/Feature/FaqsRouteBindingIsolationTest.php` — cross-tenant route-model binding returns 404 before the controller runs
- [x] T049 [P] [US1] Write `Modules/Faqs/tests/Feature/FaqsScopedValidationTest.php` — two tenants may reuse the same category identifiers; `exists:` never confirms another tenant's row (REQ-077-022)
- [x] T050 [P] [US1] Write `Modules/Faqs/tests/Feature/FaqsDefenceInDepthTest.php` — with the global scope disabled, cross-tenant reads remain zero (SC-016)
- [x] T051 [P] [US1] Write `Modules/Faqs/tests/Feature/FaqsResponseShapeTest.php` — `store` response shape unchanged, no `tenant` object leaks in (M-10, research F-04)

### Implementation for User Story 1

- [x] T052 [US1] Add `BelongsToCurrentTenant` to `Modules/Faqs/App/Models/Faq.php` and `FaqCategory.php`; leave `FaqTranslation` and `FaqCategoryTranslation` untrait'd (`P→T`)
- [x] T053 [US1] Fix the fail-open path: make `$tenantId` non-nullable in `Modules/Faqs/App/Repositories/FaqRepository::toggleIsActive()` and its `FaqServiceInterface`/controller call sites (research F-02)
- [x] T054 [US1] Retain and route the centralized predicate in `Modules/Faqs/App/Repositories/FaqRepository.php` and `FaqCategoryRepository.php` through `TenantContext::id()` (REQ-077-038, REQ-077-038a)
- [x] T055 [P] [US1] Scope `unique:`/`exists:` rules in all `Modules/Faqs/App/Http/Requests/**` including `ReorderFaqsRequest` (Admin and Tenant variants) (REQ-077-022)
- [x] T056 [US1] Enable the flag for `Faqs` and verify the ten-point per-module gate in contracts/model-scoping.md §7
- [x] T057 [US1] Register the `Faqs` isolation tests in `phpunit.xml` and update `documentation/modules/faqs.md`

**Checkpoint**: The mechanism is proven end-to-end on a real module. This is the MVP — stop here and validate before scaling.

---

## Phase 4: User Story 2 — Tenant suspension is a real control (Priority: P2)

**Goal**: A platform admin can suspend a tenant and be confident they cannot transact anywhere, while still being able to get themselves reinstated.

**Independent Test**: With a tenant suspended, every storefront, customer, vendor, console, and non-allowlisted tenant-admin request is refused identically; the three allowlisted capabilities still work and clearly convey suspension.

### Tests for User Story 2

- [x] T058 [P] [US2] Write `tests/Feature/Tenancy/SuspendedTenantSurfaceTest.php` — suspended tenant refused on storefront, `user-api`, `vendor-api`, and non-allowlisted `tenant-api` (REQ-077-015)
- [x] T059 [P] [US2] Write `tests/Feature/Tenancy/SuspendedTenantAllowlistTest.php` — the three capabilities remain reachable and only those; response conveys suspension and the reactivation path (REQ-077-015a, REQ-077-015b)
- [x] T060 [P] [US2] Write `tests/Feature/Tenancy/SuspendedTenantGuardIndependenceTest.php` — resolution is identical under `tenant-api` and `admin-api` as under no guard, proving `ActiveScope` no longer decides (REQ-077-014, research F-01/§6.1)
- [x] T061 [P] [US2] Write `tests/Feature/Tenancy/AllowlistDefaultDenyTest.php` — a newly added tenant-api route is refused for suspended tenants unless explicitly named (REQ-077-015c)

### Implementation for User Story 2

- [x] T062 [US2] Enumerate the allowlist route names in `app/Services/Tenancy/SuspendedTenantAllowlist.php` — auth (login/refresh/logout), own-profile + suspension state, billing/subscription/reactivation
- [x] T063 [US2] Add the suspension-state read endpoint to `Modules/Tenant` (or extend the existing tenant-self endpoint) returning status, reason, and remediation (REQ-077-015b)
- [x] T064 [US2] Wire route-aware allowlist evaluation into `app/Services/Tenancy/TenantStatusPolicy.php`
- [x] T065 [US2] Add the architecture check that fails when a route joins the allowlist without being named (REQ-077-015c)
- [x] T066 [US2] Document the suspension contract in `documentation/workflows/tenant-management.md` and `documentation/multitenancy.md`

**Checkpoint**: Suspension is enforceable and testable. US1 still passes.

---

## Phase 5: User Story 3 — Vendor workspace respected everywhere (Priority: P3)

**Goal**: A vendor selling on several tenants never sees or modifies the wrong tenant's data, on any route group.

**Independent Test**: A vendor approved on tenant A gets 404 for every tenant B resource on all seven previously-unmounted route groups; pending/suspended/rejected/absent relationships are indistinguishable from each other.

### Tests for User Story 3

- [x] T067 [P] [US3] Write `tests/Feature/Tenancy/VendorDualScopeMatrixTest.php` — approved 200; wrong tenant, other vendor's resource, and every non-approved relationship state → identical 404 (REQ-077-027, REQ-077-028)
- [x] T068 [P] [US3] Write `tests/Feature/Tenancy/VendorRouteCoverageTest.php` — every `Modules/*/routes/vendor-api.php` with real routes either mounts the workspace middleware or appears on the named intentionally-unscoped list (REQ-077-026)

### Implementation for User Story 3

- [x] T069 [P] [US3] Mount `ResolveVendorTenantMiddleware` on the vendor route group in `Modules/Category/App/Providers/RouteServiceProvider.php` (research F-01)
- [x] T070 [P] [US3] Mount `ResolveVendorTenantMiddleware` on the vendor route group in `Modules/Tax/App/Providers/RouteServiceProvider.php`
- [x] T071 [P] [US3] Mount `ResolveVendorTenantMiddleware` on the vendor route group in `Modules/Reports/App/Providers/RouteServiceProvider.php` — **newly found; highest severity of the four** (research F-01)
- [x] T072 [US3] Classify `Modules/Notification` vendor routes (global topics vs per-actor subscriptions), then mount or annotate accordingly (research F-01)
- [x] T073 [P] [US3] Annotate `Modules/Area`, `Modules/Currency`, and `Modules/Auth` vendor route groups as intentionally unscoped, and add them to the named list consumed by T068 (research F-01)
- [x] T074 [US3] Remove any remaining reads of a non-existent `tenant_id` attribute on `VendorAdmin` in Category and Tax controllers, routing through the resolved workspace instead (spec §3.3 defect 1)
- [x] T075 [US3] Update `documentation/modules/vendor.md` and `documentation/api-reference.md` with the corrected vendor surface coverage

**Checkpoint**: Vendor dual-scoping is complete and provably covered. US1–US2 still pass.

---

## Phase 6: User Story 4 — Commerce modules scoped module-by-module (Priority: P4)

**Goal**: Every tenant-owned commerce record is automatically scoped, adopted one module per pull request with independent reversibility.

**Independent Test**: For each module, the ten-point gate in contracts/model-scoping.md §7 passes, including the scope-disabled defense-in-depth check.

> Each task below = one module = one PR, following the per-module runbook in quickstart.md. Tier order follows `documentation/dependency-map.md`.

### Tests for User Story 4

- [x] T076 [P] [US4] Write the reusable isolation-test trait `tests/Support/Tenancy/AssertsTenantIsolation.php` so each module's suite is a short subclass rather than copy-paste
- [x] T077 [P] [US4] Write `tests/Feature/Tenancy/CrossModuleIsolationTest.php` — a cross-tenant journey spanning catalogue → cart → order stays scoped end-to-end

### Foundation-tier modules

- [x] T078 [P] [US4] Adopt scoping in `Modules/Core` (`import_jobs`, `import_row_errors`, `export_jobs`; leave `upload_sessions` as `T?`)
- [x] T079 [P] [US4] Adopt scoping in `Modules/User` (`users`, `user_addresses`)
- [x] T080 [P] [US4] Adopt scoping in `Modules/TenantAdmin` (`tenant_admins`, `tenant_roles`, `tenant_admin_addresses`)
- [x] T081 [P] [US4] Adopt scoping in `Modules/Tenant` sub-entities (`tenant_settings`, `tenant_branches`, `branch_addresses`; `branch_vendor_access` stays PIVOT)
- [x] T082 [P] [US4] Adopt scoping in `Modules/Settings` (`feature_flags` stays `T?` — never trait it)

### Catalogue-tier modules

- [x] T083 [P] [US4] Adopt scoping in `Modules/Category`
- [x] T084 [P] [US4] Adopt scoping in `Modules/Brand`
- [x] T085 [P] [US4] Adopt scoping in `Modules/Product` (`attribute_groups`, `attributes`, `products`, `product_variants`)
- [x] T086 [P] [US4] Adopt scoping in `Modules/Pricing` (`product_prices`)
- [x] T087 [P] [US4] Adopt scoping in `Modules/PriceList` (`user_groups`, `price_lists`)
- [x] T088 [P] [US4] Adopt scoping in `Modules/Inventory` (locations, balances, reservations, movements, adjustments)
- [x] T089 [P] [US4] Adopt scoping in `Modules/Tax`
- [x] T090 [P] [US4] Adopt scoping in `Modules/Banner`
- [x] T091 [P] [US4] Adopt scoping in `Modules/Cms` (pages, navigation menus, content blocks)
- [x] T092 [P] [US4] Adopt scoping in `Modules/Seo` (`seo_redirects`, `seo_meta_overrides`)
- [x] T093 [P] [US4] Adopt scoping in `Modules/Storefront` (`storefront_settings`)
- [x] T094 [P] [US4] Adopt scoping in `Modules/Search` (`search_query_logs`)

### Commerce-tier modules

- [x] T095 [P] [US4] Adopt scoping in `Modules/Cart` (`carts`, `cart_items`)
- [x] T096 [P] [US4] Adopt scoping in `Modules/Wishlist` and remove the query-parameter `tenant_id` acceptance (spec §3.3 defect 2)
- [x] T097 [P] [US4] Adopt scoping in `Modules/Coupon` (`coupons`, `coupon_redemptions`)
- [x] T098 [P] [US4] Adopt scoping in `Modules/Promotion`
- [x] T099 [P] [US4] Adopt scoping in `Modules/FlashSale`
- [x] T100 [P] [US4] Adopt scoping in `Modules/Order` (orders, items, addresses, status history, notes)
- [x] T101 [P] [US4] Adopt scoping in `Modules/OrderReturn`
- [x] T102 [P] [US4] Adopt scoping in `Modules/Shipping` (zones, methods, rates, shipments, events)
- [x] T103 [P] [US4] Adopt scoping in `Modules/ShippingProvider` (tenant providers, quotes, labels; global catalogue untouched)
- [x] T104 [P] [US4] Adopt scoping in `Modules/Review`
- [x] T105 [P] [US4] Adopt scoping in `Modules/ContactMessage`
- [x] T106 [P] [US4] Adopt scoping in `Modules/RecommendationEngine` (relations, exclusions, rankings, metrics)
- [x] T107 [P] [US4] Adopt scoping in `Modules/Webhook` (`tenant_webhooks`, deliveries, attempts)
- [x] T108 [P] [US4] Adopt scoping in `Modules/Faqs` — verify only; already adopted in US1

### Cross-cutting for User Story 4

- [x] T109 [US4] Add composite `(tenant_id, …)` indexes identified during adoption, one module-scoped migration per module, each with a working `down()` (REQ-077-024 §4.2)
- [x] T110 [US4] Convert global unique constraints to `(tenant_id, …)` where product intent is per-tenant — `taxes.code`, Cms slugs, User uniqueness set — confirming each against product intent first (REQ-077-022)
- [x] T111 [US4] Fix every raw-query path from the T008 inventory to carry an explicit tenant predicate or an intentional-platform-wide annotation (REQ-077-025)
- [x] T112 [US4] Explicitly exclude and document every `T?` table from scoping in `documentation/multitenancy.md` (REQ-077-021)

**Checkpoint**: Commerce surface is scoped. US1–US3 still pass.

---

## Phase 7: User Story 5 — Financial records immutably bound to one tenant (Priority: P5)

**Goal**: A finance admin can trust that settlement, commission, and payout figures cannot cross tenants and cannot be reassigned.

**Independent Test**: Every financial model rejects a `tenant_id` change after creation; cross-tenant financial reads return 404; backfills reconcile with zero deletions.

### Tests for User Story 5

- [x] T113 [P] [US5] Write `tests/Feature/Tenancy/FinancialImmutabilityTest.php` — reassigning `tenant_id` fails on every `T-FIN` model (REQ-077-023, SC-011)
- [x] T114 [P] [US5] Write `tests/Feature/Tenancy/FinancialIsolationTest.php` — cross-tenant access to orders, payments, refunds, commissions, settlements, payouts, wallet, gift cards, loyalty all 404
- [x] T115 [P] [US5] Write `tests/Feature/Tenancy/BackfillReconciliationTest.php` — dry-run produces counts, apply deletes nothing, before/after totals reconcile (REQ-077-024, SC-013)

### Implementation for User Story 5

- [x] T116 [US5] Create `app/Console/Commands/Tenancy/BackfillTenantIdCommand.php` — `--dry-run`, `--report`, chunk size, resume cursor, checksum comparison, never deletes (REQ-077-024)
- [x] T117 [US5] Backfill `order_gift_card_redemptions.tenant_id` from `orders.tenant_id`, then a migration tightening it to NOT NULL with a working `down()`
- [x] T118 [US5] Resolve `loyalty_tiers.tenant_id` per the T011 decision — backfill and tighten, or document as permanently `T?`
- [x] T119 [P] [US5] Adopt scoping + immutability in `Modules/Payment` (`payment_gateways`, `payment_intents`, `payments`; `payment_events` stays `T?` quarantine)
- [x] T120 [P] [US5] Adopt scoping + immutability in `Modules/Refund` (refunds, events, history)
- [x] T121 [P] [US5] Adopt scoping + immutability in `Modules/Commission` (rules, order-item commissions, adjustments)
- [x] T122 [P] [US5] Adopt scoping + immutability in `Modules/SettlementPayout` (settlements, lines, payouts, events)
- [x] T123 [P] [US5] Adopt scoping + immutability in `Modules/Wallet` (all `wallet_*` and `order_wallet_*` tables)
- [x] T124 [P] [US5] Adopt scoping + immutability in `Modules/GiftCard` (cards, transactions, reservations, policies, cart applications)
- [x] T125 [P] [US5] Adopt scoping + immutability in `Modules/Loyalty` (programs, accounts, transactions, point lots, reservations, allocations, tier histories, adjustments, exports, risk alerts, audit events)
- [x] T126 [US5] Apply `ImmutableTenantAssignment` to every `T-FIN` model and register the observer guards

**Checkpoint**: Financial isolation is enforced and immutable. US1–US4 still pass.

---

## Phase 8: User Story 6 — Background work runs for exactly one tenant (Priority: P6)

**Goal**: An engineer can trust that queued and scheduled work never operates on the wrong tenant and never leaks between units of work.

**Independent Test**: Consecutive jobs for tenants A then B on one worker show zero leakage; removing the job middleware makes the suite fail; a suspended tenant's queued work is held and auto-resumes.

### Tests for User Story 6

- [x] T127 [P] [US6] Write `tests/Feature/Tenancy/JobSequentialLeakageTest.php` — tenant A job then tenant B job on the same worker, on the `sync`/`database` connection, **never** `Queue::fake()` (REQ-077-031, contract J-4/J-5)
- [x] T128 [P] [US6] Write `tests/Feature/Tenancy/JobMutationCheckTest.php` — documented procedure proving the suite FAILS when `InitializeTenancyForJob` is removed (REQ-077-034)
- [x] T129 [P] [US6] Write `tests/Feature/Tenancy/JobClassificationTest.php` — every job declares either tenant middleware or the platform-wide marker; none is ambiguous (REQ-077-031a, REQ-077-033)
- [x] T130 [P] [US6] Write `tests/Feature/Tenancy/HeldWorkLifecycleTest.php` — suspension holds work, reactivation auto-resumes it, max hold spills to quarantine, nothing is lost or executed while suspended (REQ-077-032, SC-015)

### Implementation for User Story 6

- [x] T131 [US6] Create `app/Jobs/Middleware/InitializeTenancyForJob.php` — resolves through `TenantContext::run()`, status-policy aware, `finally`-guarded (REQ-077-031)
- [x] T132 [US6] Create `app/Contracts/Tenancy/RunsWithoutTenancy.php` marker interface for positively-declared platform-wide work (REQ-077-033)
- [x] T133 [US6] Create the `held_background_work` migration in `Modules/Core/Database/migrations/` per data-model.md §4.4, with a working `down()`
- [x] T134 [US6] Implement hold, delayed release, auto-resume on reactivation, and max-hold quarantine in `InitializeTenancyForJob` (REQ-077-032, REQ-077-032a)
- [x] T135 [US6] Add an operator-facing held-work summary endpoint or console command showing held volume and age per tenant (REQ-077-032b)
- [x] T136 [US6] Add the architecture check making a missing declaration a build failure (REQ-077-031a)
- [x] T137 [P] [US6] Convert the ~8 global-sweep jobs to fan-out dispatcher + tenant-scoped child — `ExpireCartsJob`, `ActivateScheduledFlashSalesJob`, `EndExpiredFlashSalesJob`, `ReleaseExpiredReservationsJob`, `CleanOldReportSnapshotsJob`, `PurgeAuditLogsJob`, `DiscoverDueSettlementPeriodsJob`, `RetryFailedWebhookDeliveriesJob` (REQ-077-030)
- [x] T138 [P] [US6] Convert the ~13 `optional-all` jobs (nullable `tenantId` meaning "all tenants") to fan-out + child — GiftCard expiry ×2, Loyalty ×5, Reports export, TenantAdmin/User imports, Wallet ×3 (REQ-077-030, contract J-2)
- [x] T139 [P] [US6] Add `InitializeTenancyForJob` to the ~15 jobs that already carry `tenantId`
- [x] T140 [P] [US6] Add the `RunsWithoutTenancy` marker to the ~9 platform jobs
- [x] T141 [US6] Resolve webhook jobs' tenant from trusted DB mappings only, quarantining unmappable events — `ProcessPaymentWebhookJob`, `RetryFailedPaymentWebhooksJob`, `DeliverWebhookJob` (contract J-2)
- [x] T142 [US6] Convert every scheduled entry in module service providers and `bootstrap/app.php` to platform-wide or fan-out; none may be tenant-scoped directly (contract J-5)
- [x] T143 [US6] Add `--tenant=` requirement to tenant-scoped console commands, exiting non-zero when absent (contract J-4 §4)

**Checkpoint**: Background work is tenant-correct and leak-free. US1–US5 still pass.

---

## Phase 9: User Story 7 — Central access is deliberate and audited (Priority: P7)

**Goal**: A platform admin retains cross-tenant reach, but every use is explicit, permissioned, and attributable.

**Independent Test**: Admin cross-tenant listing works with permission and fails without; acting for one tenant writes an audit record naming admin, tenant, and reason.

### Tests for User Story 7

- [x] T144 [P] [US7] Write `tests/Feature/Tenancy/CentralAccessTest.php` — no tenant context never widens access; cross-tenant access requires an explicit permission (REQ-077-035)
- [x] T145 [P] [US7] Write `tests/Feature/Tenancy/ActAsTenantAuditTest.php` — acting for a tenant establishes context, ends it afterwards, and records admin + tenant + reason (REQ-077-036)

### Implementation for User Story 7

- [x] T146 [US7] Create `app/Services/Tenancy/CentralTenantService.php` — `forTenant($id, $callback)` and `withoutTenancy($callback)`, both `finally`-guarded and audited (REQ-077-036)
- [x] T147 [US7] Ensure every admin cross-tenant query calls **both** `withoutTenancy()` and `withoutActiveScope()` where required, auditing the combinations (contract M-6)
- [x] T148 [US7] Add the ACL permission keys gating cross-tenant access to the relevant module `config/acl.php` files (REQ-077-035)
- [x] T149 [US7] Emit audit records for act-as-tenant through `Modules/AuditLog` (REQ-077-036)

**Checkpoint**: All seven user stories are independently functional.

---

## Phase 10: Polish & Cross-Cutting Concerns (spec Group H + Octane gate)

**Purpose**: Observability, cleanup, documentation, and the production gate.

### Octane gate — blocks production enablement

- [x] T150 Add `Stancl\Tenancy\Tenancy::class` to the `flush` array in `config/octane.php` (REQ-077-017a, plan D-09)
- [x] T151 Enumerate every resettable tenant-aware piece of state and its reset point in `specs/077-stancl-tenancy-adoption/octane-state-checklist.md` (REQ-077-017c)
- [x] T152 Write `tests/Feature/Tenancy/OctaneSameWorkerIsolationTest.php` — tenant A request then tenant B request on one worker with no restart, including a request that throws; B sees none of A's context (REQ-077-017b, SC-017)
- [x] T153 Write a sustained alternating-tenant soak check in `tests/Feature/Tenancy/OctaneSoakTest.php` (SC-017)

### Cleanup

- [x] T154 [P] Consolidate scattered inline tenant filtering from controllers, services, and validators into each module's centralized data-access layer, one reviewable change per module (REQ-077-038b)
- [x] T155 [P] Verify the retained centralized predicate reads `TenantContext` everywhere and never an independent path (REQ-077-038a)
- [x] T156 Remove the shadow-mode flag branch once all modules are adopted, leaving a single enforcement path

### Observability

- [x] T157 [P] Add structured `tenant_id` / `guard` / `vendor_id` to request and job log context, excluding other tenants' data and PII (REQ-077-039)
- [x] T158 [P] Add an isolation-violation alert triggered by a cross-tenant success in synthetic checks (REQ-077-039)
- [x] T159 [P] Store backfill report artifacts centrally and document their retention (REQ-077-024)

### Documentation

- [x] T160 [P] Rewrite `documentation/multitenancy.md` for the implemented mechanism — remove all per-tenant-database, `HasDomains`, and domain-identification references (REQ-077-041)
- [x] T161 [P] Update `documentation/architecture.md` and `documentation/database.md` with the two-layer enforcement model
- [x] T162 [P] Update `documentation/ai-context.md` and `AGENTS.md` with the tenancy guardrails and the "no `Stancl\*` outside infrastructure" rule
- [x] T163 [P] Update `documentation/ecommerce-roadmap.md` to reflect that the tenancy gap is closed
- [x] T164 [P] Update every `documentation/modules/<name>.md` touched by adoption with its ownership classification

### Rollout

- [x] T165 Document the staged production enablement plan with a single-step disable in `specs/077-stancl-tenancy-adoption/rollout.md` (REQ-077-040)
- [ ] T166 Demonstrate rollback once per phase in a pre-production environment and record the evidence (SC-014)
- [ ] T167 Verify the full `quickstart.md` runbook end to end
- [ ] T168 **Human-authorized test execution**: request explicit approval, then run the full suite and record results (repository policy — do not run without approval)

---

## Dependencies & Execution Order

### Phase dependencies

- **Setup (Phase 1)**: no dependencies — start immediately
- **Foundational (Phase 2)**: depends on Setup — **BLOCKS all user stories**
- **US1 (Phase 3)**: depends on Foundational. The MVP
- **US2 (Phase 4)**: depends on Foundational. Independent of US1
- **US3 (Phase 5)**: depends on Foundational. Independent of US1/US2
- **US4 (Phase 6)**: depends on Foundational + US1 (the pilot proves the pattern each module copies)
- **US5 (Phase 7)**: depends on US4 for shared commerce entities (orders precede payments)
- **US6 (Phase 8)**: depends on Foundational; job conversion for a module is easiest after that module is scoped
- **US7 (Phase 9)**: depends on Foundational. Independent of US1–US6
- **Polish (Phase 10)**: depends on all desired stories. **T150–T153 gate production enablement and cannot be waived**

### Critical path

```
Setup → Foundational → US1 (pilot) → US4 (commerce) → US5 (financial) → Polish/Octane gate
                    ↘ US2, US3, US6, US7 in parallel ↗
```

### Within each user story

- Tests written and registered before implementation
- Enums and contracts before services
- Services before middleware
- Middleware before per-module adoption
- One module fully complete before the next begins

### Parallel opportunities

- T002, T003, T005, T006, T008–T011 (Setup inventories — different files)
- T020, T021, T025, T026, T027 (Foundational contracts and enums)
- T033, T034, T041, T042, T043, T046 (Foundational tests)
- T047–T051 (US1 tests)
- T069, T070, T071, T073 (US3 route mounts — different providers)
- **T078–T108 (US4 module adoption — 31 independent modules, the largest parallel opportunity)**
- T119–T125 (US5 financial modules)
- T137–T140 (US6 job conversions)
- T157–T164 (Polish)

---

## Parallel Example: User Story 4

```bash
# Catalogue tier — one developer per module, one PR each:
Task: "Adopt scoping in Modules/Category"
Task: "Adopt scoping in Modules/Brand"
Task: "Adopt scoping in Modules/Product"
Task: "Adopt scoping in Modules/Pricing"
Task: "Adopt scoping in Modules/Inventory"
```

---

## Implementation Strategy

### MVP first (through User Story 1)

1. Phase 1 Setup — evidence captured
2. Phase 2 Foundational — tenancy layer exists, flag off, zero behavior change
3. Phase 3 US1 — `Faqs` scoped end-to-end across four guards
4. **STOP and VALIDATE** — this is the smallest thing that proves the whole approach
5. Do not scale to 30 modules until the pilot's ten-point gate passes

### Incremental delivery

Each user story is independently deployable behind the flag. Recommended order after the MVP: US2 (suspension — highest security value, smallest change), US3 (vendor gaps — closes four known live defects), then US4 → US5 (the bulk), with US6 and US7 in parallel.

### Risk-ordered notes

- **T071 (Reports vendor mount)** closes a newly-discovered, likely cross-tenant aggregate disclosure. Consider pulling it forward ahead of the rest of US3.
- **T150–T153 (Octane)** are the single hard gate on production. Octane is live today, so nothing ships to production until the same-worker test passes.
- **T037 (middleware priority)** must be its own commit — it re-sorts existing permission middleware and any regression must be attributable.
- **T110 (unique constraints)** requires product confirmation per constraint; some global uniques are deliberate.

---

## Notes

- `[P]` = different files, no dependencies on incomplete tasks
- `[Story]` maps each task to a user story for traceability
- Every module adoption task = one PR, following quickstart.md's per-module runbook and gated by contracts/model-scoping.md §7
- Tests are written and registered but **never executed** without explicit human authorization (T168)
- Commit after each task or logical group; stop at any checkpoint to validate
- Never use `Queue::fake()` in tenancy tests — it silently disables payload stamping
- Never use inactive fixtures in isolation tests — they pass for the wrong reason
