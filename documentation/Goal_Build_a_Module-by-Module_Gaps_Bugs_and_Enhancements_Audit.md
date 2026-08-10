# Goal: Build a Module-by-Module Gaps, Bugs, and Enhancements Audit

Act as a **Senior Laravel Software Architect, Code Reviewer, QA Engineer, Security Reviewer, and Product/Business Analyst**.

Perform a **deep, evidence-backed audit of this Laravel modular monolith** and produce a structured backlog of:

bugs · functional gaps · missing business requirements · security issues · authorization/permission issues · multitenancy isolation risks · data-integrity problems · validation gaps · architectural/convention violations · performance problems · missing tests · incomplete workflows · API inconsistencies · documentation-vs-implementation mismatches · maintainability improvements · recommended enhancements

**Do not implement or fix anything in this task.** Your job is to inspect, verify, document, and organize findings into actionable issue files.

---

# Project Context (verified — do not re-derive, but do re-verify anything you cite)

**Laravel 12 / PHP 8.2 modular monolith** (`nwidart/laravel-modules`) — a multitenant e-commerce marketplace on a **single shared database**.

## Actors and guards

Four JWT guards (`config/auth.php`, driver `jwt` via `php-open-source-saver/jwt-auth`):

| Guard | Actor | Model | URL prefix |
|---|---|---|---|
| `admin-api` | Platform Admin | `Admin` | `api/admin/v1/...` |
| `tenant-api` | Tenant Admin | `TenantAdmin` | `api/tenant/v1/...` |
| `vendor-api` | Vendor Admin | `VendorAdmin` | `api/vendor/v1/...` |
| `user-api` | Customer (default guard) | `User` | `api/user/v1/...` |

## Authorization

RBAC is **custom** — not `spatie/laravel-permission`, and **not Laravel Policies/Gates** for admin-surface resources. Do not file findings that assume Policies should exist.

- Each module ships `config/acl.php` (admin keys), `config/tenant_acl.php` (tenant keys), `config/vendor_acl.php` (vendor keys), merged into `config('acl')` in the module `ServiceProvider::registerConfig()`.
- Middleware: `auth:<guard>` then `permission:<key>` / `tenantPermission:<key>` — **one permission per middleware entry**, checked via `Admin::hasPermission()` and equivalents.
- Permission keys are `{kebab-resource}.{action}`, actions `show|create|update|destroy|export` or custom.
- Multiple `permission:` middleware entries covering the same method are **ANDed** — a classic source of read-requires-write bugs. Check every controller constructor for this.

## Tenancy — read this carefully before filing any TENANCY finding

- `tenant_id` MUST come from resolved context (auth claim, domain/subdomain, or validated `X-Tenant-ID` header) — **never** from the request body. See `app/Traits/ResolvesTenantContext.php`.
- Cross-tenant resource access must return **404, not 403** (prevents tenant enumeration).
- Slugs, SKUs, coupon codes etc. are unique **per tenant** (composite unique with `tenant_id`), never globally.
- **`stancl/tenancy` ^3.10 is installed in `composer.json`, but automatic tenant scoping is NOT live.** Today, tenant filtering is manual and per-query, centralized in repositories where done well (see `Modules/Wallet/App/Repositories/Concerns/TenantScopedRepository.php` and the Loyalty equivalent for the intended pattern).
- The platform-wide adoption of `stancl/tenancy` is **already specced and issued** as `specs/077-stancl-tenancy-adoption` (168 tasks, GitHub issues #1468–#1635). **Do not file a finding that merely restates "there is no global tenant scope"** — that is known, tracked, and out of scope for this audit. File only *module-specific* isolation defects that would survive or be missed by that rollout, and cross-reference `specs/077-stancl-tenancy-adoption/spec.md`.
- Known trap worth checking for module-level fallout: `app/Scopes/ActiveScope.php` is **guard-conditional** — it short-circuits for `admin-api` and `tenant-api`, so `is_active` filtering silently does not apply to those guards, and applies unconditionally in queued/CLI context where no guard is authenticated.
- Vendors are **global organizations** approved onto one or more tenants via `tenant_vendors` (many-to-many). Vendor requests are **dual-scoped**: `vendor_id = auth.vendor_id AND tenant_id = active workspace`, and the link must be `approved`. Vendor admins pick the workspace with `X-Tenant-ID`.
- **Octane is in production.** Any static/singleton/container state that leaks between requests on the same worker is a real, high-severity finding — not theoretical.

## Mandatory project conventions (violations of these are legitimate findings)

- Request flow is always `Controller → Service (Interface) → Repository (Interface) → Model`. Controllers must never touch a Repository or Model directly. Every Service/Repository is bound to its interface in the module `ServiceProvider::register()`.
- Every controller responds through `App\Traits\ApiResponseTrait` → `{data, success, statusCode, message}`.
- Every FormRequest **must override `failedValidation()`** to throw `HttpResponseException` returning `{errors, message, statusCode: 422}`. A missing override is a real bug (wrong error envelope), not a style nit.
- Filtering via `tucker-eric/eloquentfilter`; standard signature `list(array $filters = [], array $with = [], array $selected = ['*'], array $withCount = [], int $perPage = 15)`.
- Enums: PHP 8.1+ **integer-backed** enums in `Enums/` with the standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`). Persisted as `tinyInteger`; first value is `1`, `0` is never an enum value. **Database-native `enum` columns are forbidden.**
- Booleans persisted as `tinyInteger` restricted to `0`/`1`. **Database `boolean` column declarations are forbidden** (model casts are fine).
- Money: `DECIMAL(10,2)` + bcmath, **never floats**.
- Soft deletes are not the default — the preferred soft-removal pattern for actor records is a nullable `deleted_by_user_at` timestamp (see `User`).
- Every migration needs a working `down()`. Tenant-owned tables declare `foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete()`.
- `declare(strict_types=1);` in every PHP file.
- Long-running work (exports, imports, webhook retries, reindex) goes through a queued Job on a named queue (`critical`, `default`, `exports`, `imports`, `maintenance`) — never synchronously in a request.
- Route names `<surface>-api.<entity>.<action>`.
- Translations: `astrotomic/laravel-translatable` for content, `mcamara/laravel-localization` for locale, `lang/{en,ar}` (RTL-aware). Missing `ar` keys are a real gap.
- Root `app/` holds **no business logic** — only shared traits, `Scopes/ActiveScope.php`, `Helpers/Global.php`. Business logic there is an ARCH finding.
- Tests are PHPUnit (**not Pest**). `phpunit.xml` registers module suites **explicitly** — a module whose `tests/` directory is not listed in `phpunit.xml` is silently never run. **Check every module for this**; it is a high-value, easily verified TEST finding.

## Authoritative sources, in precedence order

1. **`.specify/memory/constitution.md`** — non-negotiable engineering rulebook; supersedes all other docs.
2. **The codebase** — source of truth for what is *currently implemented*.
3. **`documentation/`** — source of truth for *intended* business behavior: `architecture.md`, `business-rules.md`, `multitenancy.md`, `api-reference.md`, `database.md`, `dependency-map.md`, `ai-context.md`, `modules/<name>.md`, `business-requirements/<actor>.md`, `workflows/`, `planning/`.
4. **`specs/NNN-<slug>/`** — per-module spec-kit artifacts. Many modules have **already been audited** here (`specs/022-core-audit` … `specs/075-support-ticket-audit`, plus implement-bucket specs). `specs/SPEC-KIT-BACKLOG.md` is the live stage tracker.

**Before filing any finding, check whether the relevant `specs/` folder already documents it.** If it does and it is still unresolved in code, you may still file it — but say so explicitly and link the spec. Never file something already fixed.

Note that `documentation/README.md`'s module status matrix and `modules_statuses.json` both **lag reality**. A module listed as complete may be a scaffold; verify against `Modules/<Name>/`.

## Modules in scope (50, verified from `Modules/`)

```
Admin  Area  AuditLog  Auth  Banner  BaseModule  Brand  Cart  Category  Cms
Commission  ContactMessage  Core  Coupon  Currency  Dashboard  Faqs  FlashSale
GiftCard  Inventory  Loyalty  Notification  Order  OrderReturn  Payment
PriceList  Pricing  Product  Promotion  RecommendationEngine  Refund  Reports
Review  Search  Seo  Settings  SettlementPayout  Shipping  ShippingProvider
Storefront  SupportTicket  Tax  Tenant  TenantAdmin  User  Vendor  VendorAdmin
Wallet  Webhook  Wishlist
```

Re-list `Modules/` at the start of the run and reconcile — if the directory has changed, the directory wins.

---

# Output Location and Structure

Write everything under the **existing, currently empty** directory:

```text
documentation/gaps-enhancements-bugs/
```

One directory per module, named exactly as under `Modules/`:

```text
documentation/gaps-enhancements-bugs/
├── README.md                 ← audit index (see below)
├── Admin/
│   ├── README.md             ← module index (mandatory, even if no findings)
│   ├── AUTH-001-show-requires-update-permission.md
│   └── TEST-001-missing-permission-boundary-tests.md
├── Order/
└── ...
```

If a module yields no confirmed findings, still create `<Module>/README.md` stating that no confirmed issues were identified, **and listing exactly which areas were reviewed** so the coverage is auditable.

## One finding = one file

Never put multiple independently actionable findings in one file. Never put all of a module's findings in one document.

Prefixes — use the **most specific** applicable:

```text
BUG  GAP  ENH  SEC  TENANCY  PERF  DATA  AUTH  TEST  DOC  ARCH  API
```

Number **within each module and category**, from `001`. Descriptive part in lowercase kebab-case.

---

# Required Finding Format

````md
# [AUTH] AdminsController::show requires both admins.show AND admins.update

**Module:** Admin
**Category:** auth
**Severity:** medium
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Http/Controllers/Admin/AdminsController.php:41-44`

**Related code:**
- `app/Http/Middleware/CheckPermission.php`
- `Modules/Admin/App/Models/Admin.php`

**Related documentation:**
- `documentation/modules/admin.md`
- `documentation/business-requirements/platform-admin.md`

**Related specs:**
- `specs/025-admin-audit/spec.md` — or `None identified`

## Description
Explain precisely what is wrong, including the code behavior, conditions, and
interactions. Never write "permission issue exists" — explain the mechanism.

## Evidence
Quote or cite the exact controller / service / repository / request / middleware /
migration / model / route / listener / job / resource / test / doc that proves it.
**Do not invent evidence.** Every path and line you cite must exist.

## Expected behavior
Per (1) `.specify/memory/constitution.md`, (2) business requirements, (3) module
documentation, (4) API conventions, (5) surrounding implementation patterns.

## Actual behavior
What the current implementation does.

## Why it matters
Concrete consequences: cross-tenant leakage, wrong permissions, corrupted data,
broken workflow, unexpected 403/500, wrong money, bad API contract, perf
degradation, maintainability risk, and which actor is impacted.

## Root cause
The likely technical root cause. Where the code does not prove it, say
"The most likely cause is…" — do not fake certainty.

## Reproduction / Failure scenario
A concrete numbered scenario (request, state, expected vs actual). For data,
concurrency, tenancy, queue, or async problems give the equivalent technical
scenario (interleaving, worker reuse, retry, etc.).

## Suggested direction
The recommended approach. No full implementation — a tiny fragment only if it is
necessary to make the recommendation intelligible.

## Tests required
Specific tests to add/update, phrased as assertions.

## Affected modules
Only for cross-module findings. Otherwise omit.

## Dependencies / Related findings
Relative links, e.g. `../Tenant/TENANCY-003-vendor-query-not-scoped.md`.
Use `None identified` when there are none.

## Open questions
Only questions that genuinely cannot be answered by reading the repository.
Never a substitute for investigation.

## Recommendation
One of: Fix immediately · Fix before production · Schedule for next release ·
Technical debt · Consider later — with a one-line why.

## Acceptance criteria
Explicit, checkable conditions that mean the issue is resolved.
````

---

# Classification Rules

## Status

Normally `open` — this is an audit and you change nothing. Use `fixed` only when the current code or git history **proves** the issue was already resolved, and only when documenting it has regression or documentation value. Prefer not to file already-fixed findings.

## Severity — do not inflate

- **critical** — cross-tenant data exposure; authn/authz bypass; payment/wallet/ledger corruption; destructive data loss; privilege escalation; Octane cross-request state leak of tenant or auth context.
- **high** — major business workflow broken; tenant isolation fails under specific conditions; incorrect order/payment state; serious concurrency race; incorrect monetary calculation; a module's tests never execute because it is absent from `phpunit.xml`.
- **medium** — permission inconsistency; incomplete validation; broken secondary workflow; API inconsistency affecting consumers; scoped data-integrity problem; missing `failedValidation()` override.
- **low** — maintainability; naming inconsistency; minor doc mismatch; small optimization.

## Priority

```text
P0 = production blocker / immediate security or data-loss risk
P1 = fix before release
P2 = important, non-blocking
P3 = improvement / technical debt
```

## Confidence

- **high** — the code plainly proves it.
- **medium** — evidence strongly indicates it; runtime or business assumptions remain.
- **low** — worth investigating, not currently provable. Use sparingly; do not pad the audit with these.

## Bug vs Gap vs Enhancement

- **BUG** — existing behavior is incorrect relative to intended behavior.
- **GAP** — required functionality is missing or incomplete.
- **ENH** — works, but could be meaningfully improved.

Refactoring preferences are not bugs.

---

# Methodology

Do not do a superficial controller scan. For every module inspect, where present:

```text
App/Models  App/Http/Controllers/{Admin,Tenant,Api,Vendor}  App/Http/Requests
App/Http/Resources|resources  App/Http/Middleware  App/Repositories  App/Services
App/Contracts  App/Filters  App/Observers  App/Casts  App/Traits  App/DTOs
App/Jobs  App/Events  App/Listeners  App/Notifications  App/Enums  App/Providers
Database/migrations  Database/Seeders  Database/Factories
routes/{admin-api,tenant-api,api}.php  config/{config,acl,tenant_acl,vendor_acl}.php
lang/{en,ar}  tests/{Feature,Unit}
```

Directory casing is inconsistent in older modules (`Resources/` vs `resources/`, `Database/` vs `database/`) — check the module, do not assume.

Follow real execution paths:

```text
Route → Middleware(auth:guard, permission:key) → FormRequest → Controller
      → Service → Repository → Model/Query → Event → Listener/Job → Resource
```

Never judge a method in isolation when its behavior depends on another layer.

## Phase 1 — Ground yourself

1. `ls Modules/` and reconcile against `modules_statuses.json`.
2. Read `.specify/memory/constitution.md` end to end.
3. Read `documentation/README.md`, `architecture.md`, `multitenancy.md`, `business-rules.md`, `dependency-map.md`, `ai-context.md`.
4. Read `specs/SPEC-KIT-BACKLOG.md` to know which modules were already audited and what was already found.
5. Read `specs/077-stancl-tenancy-adoption/spec.md` so you do not re-file the known global-scope gap.
6. Read `config/auth.php`, `app/Traits/ResolvesTenantContext.php`, `app/Traits/ApiResponseTrait.php`, `app/Scopes/ActiveScope.php`, and the shared permission middleware.
7. Read `phpunit.xml` and record exactly which module test suites are registered.
8. Read `composer.json` for installed packages before asserting any package-driven behavior.

Do not produce findings before this is done.

## Phase 2 — Suggested module order (highest risk first)

1. **Tenancy & identity:** Tenant, TenantAdmin, Vendor, VendorAdmin, User, Admin, Auth, Core
2. **Money:** Payment, Refund, Wallet, Commission, SettlementPayout, GiftCard, Loyalty, Pricing, PriceList, Tax, Currency
3. **Commerce flow:** Cart, Order, OrderReturn, Inventory, Shipping, ShippingProvider, Coupon, Promotion, FlashSale
4. **Catalog & content:** Product, Category, Brand, Search, Storefront, Seo, Cms, Banner, Review, Wishlist, RecommendationEngine
5. **Platform ops:** Webhook, Notification, Reports, Dashboard, AuditLog, Settings, Area, SupportTicket, ContactMessage, Faqs, BaseModule

Finish a module completely — including its `README.md` — before moving on, so a partial run still leaves usable output.

---

# Focus Areas

## Documentation vs code

For each module compare requirements → documentation → routes → controllers → services → schema → authorization → tests, and classify each discrepancy:

- **Documented but missing** → `GAP`.
- **Implemented but undocumented** → `DOC`/`GAP`/`SEC` depending on impact (an undocumented destructive endpoint is not a doc nit).
- **Documentation contradicts implementation** → the appropriate functional/security/tenancy finding, plus note the doc drift.

## Multitenancy (highest priority)

Single shared DB, manual filtering today. Check for:

missing `tenant_id`; inappropriately nullable `tenant_id`; **uniqueness that is global instead of composite with `tenant_id`** (slugs, SKUs, coupon codes, emails-per-tenant); direct model queries without tenant scoping; `find($id)` / `where('id', $id)` on tenant-owned models without ownership validation; repository methods that bypass the module's own tenant-scoped base; relationships returning other tenants' rows; route-model binding without tenant restriction; jobs/listeners/scheduled commands running without tenant context or restoring the wrong one; models serialized across tenant context; cache keys missing tenant identity; tenant-unaware Redis keys, filesystem paths, exports/imports, notifications, dashboards, reports; cross-tenant aggregates; **authorization trusting a request-body tenant id**; mass assignment of `tenant_id`; context not restored after switching; `withoutGlobalScopes()` usage; raw SQL and joins missing tenant conditions; **cross-tenant access returning 403 instead of 404**.

Use `TENANCY-xxx`; use `SEC-xxx` when it is an exploitable vulnerability and say "tenancy" explicitly in the title.

## Vendor ↔ tenant many-to-many

The rule is `Tenant ↔ Vendor = many-to-many` via `tenant_vendors` with an approval state. Do **not** assume a vendor has a single `tenant_id`. Audit vendor assignment, the pivot, vendor queries, products, orders, warehouses, branches, inventory, payouts, reports, dashboard, and vendor admins. Verify every query distinguishes **vendor identity** from **vendor + tenant context**, and that the link is `approved`.

## Vendor admin boundaries

Verify a vendor admin cannot reach: another vendor; another tenant; the same vendor under an unauthorized/unapproved tenant; products, orders, inventory, customers, payouts, reports, or promotions outside the active vendor+tenant context. Authentication is never sufficient — every resource access must re-enforce the relationship. Check that `X-Tenant-ID` is validated against the caller's approved workspaces on every request, not just at login.

## Authorization / RBAC

Per guard, look for: missing `permission:` middleware; **duplicate/ANDed permission middleware covering the same method** (read requiring write); wrong or misspelled permission keys; keys absent from the module's `acl.php`/`tenant_acl.php`/`vendor_acl.php`; wrong guard name in `auth:`; authorization enforced in the controller but the service callable unguarded; IDOR; privilege escalation; unauthorized relationship modification; mass assignment of ownership fields; delete guarded by the wrong key; bulk/export/import endpoints bypassing normal permissions; dashboard/report endpoints exposing unauthorized records. Use `AUTH-xxx`, or `SEC-xxx` when exploitable.

## Validation

Review every FormRequest and any inline controller validation for: missing `failedValidation()` override; missing validation entirely; **`exists:products,id` without tenant/vendor ownership** (existence is not ownership); invalid enum handling (remember: integer-backed, starts at 1, `0` never valid); missing state-transition rules; missing cross-field rules; wrong date constraints; wrong price/amount precision; negative quantities; currency mismatch; missing stock constraints; missing per-tenant uniqueness; duplicate relations; unexpected nullables; status fields directly writable when transitions should be controlled; client-controlled ownership fields (`tenant_id`, `vendor_id`, `user_id`); **client-supplied calculated totals**.

## Database & data integrity

Compare migrations ↔ models ↔ requests ↔ services ↔ business rules. Inspect foreign keys; indexes; unique constraints; **composite tenant-aware uniqueness**; decimal precision and money storage (`DECIMAL(10,2)`); soft-delete usage vs the `deleted_by_user_at` convention; cascade behavior; nullability; status/enum column types (**`tinyInteger` required — flag DB-native `enum` or `boolean` columns**); pivot uniqueness; duplicate-row exposure; missing `down()`; race protection; transaction boundaries; invariants that have no DB constraint. Use `DATA-xxx`.

## Transactions

For order placement, payment, refunds, inventory reservation and deduction, wallet operations, settlement, payout, coupon redemption, promotion usage, cancellation, returns, vendor onboarding, and bulk imports: verify operations that must be atomic are inside `DB::transaction()` (per convention, in the Service layer). Identify concrete partial-write scenarios. Flag jobs/events dispatched **before** commit.

## Concurrency

Races around inventory, wallet balances, coupon usage limits, limited promotions, flash sales, checkout, payment callbacks, refund requests, payouts, settlement, counters, sequence/reference numbers, and reservations. Check for `lockForUpdate`, atomic `increment`/`decrement`, unique constraints, and idempotency keys where appropriate.

## Money

Treat as high importance: unit price, subtotal, discount, tax, shipping, fees, commission, vendor earnings, marketplace earnings, refunds, wallet credit/debit, settlement, payout. Look for **float arithmetic instead of bcmath**; trusting client totals; inconsistent rounding; currency mismatch; recomputing historical order values from *current* product prices; negative values; refund exceeding payment; double refund; double settlement; balances corrupted by races.

## State machines

For Order, Payment, Shipment, Refund, OrderReturn, Payout, Settlement, Vendor, Product, Import, Export: verify transitions are enforced. Flag impossible transitions (`cancelled → paid`, `refunded → processing`, `completed → pending`) unless explicitly allowed. Where transitions are scattered raw assignments instead of enum-guarded, file an `ARCH` finding when the risk is real.

## API consistency

Route conflicts; inconsistent verbs and status codes; **responses not using `ApiResponseTrait`'s envelope**; inconsistent resource shapes (`{Entity}Resource` / `Base{Entity}Resource` / `{Entity}Collection`); wrong pagination; inconsistent filters; undocumented request fields; internal fields leaked in resources (`tenant_id` leakage to the wrong surface, password hashes, internal notes); N+1 triggered inside Resources; inconsistent error format; missing `ar` localization; destructive actions on GET; duplicate endpoints; route names not matching `<surface>-api.<entity>.<action>`; drift from `documentation/api-reference.md` and the Postman collections.

## Performance

N+1; queries in loops; unbounded collection loads; missing eager loading; repeated aggregates; repeated permission lookups per request; expensive accessors; unnecessary joins; missing indexes on columns actually filtered/sorted; synchronous large exports/imports (a convention violation — these must be queued); heavy notification loops; expensive dashboard/report queries; missing pagination; wrong caching strategy. **No generic "add caching" findings** — name the concrete workload.

## Queue / async

Jobs, Events, Listeners, Notifications, Imports, Exports, Webhooks. Look for tenant context loss; jobs not carrying their tenant explicitly; missing retry/backoff config; non-idempotent or unsafely retried jobs; duplicate processing; large payload serialization; models serialized across tenant context; missing `failed()` handling; swallowed exceptions; dispatch before commit; expensive work run synchronously; work not placed on the correct named queue.

## Cache

Verify keys include, as applicable: tenant, vendor, user, locale, currency, role/permissions, filters. `Cache::remember('dashboard_stats', …)` for tenant-specific stats is a real cross-tenant leak. Do not prescribe an exact key format beyond what `app/Traits/CacheTrait.php` and existing conventions support.

## Files / media

Uploads, media, exports, imports, downloadables, signed URLs, storage paths (`app/Traits/UploadFileTrait.php`, `HandlesUploadsTrait`, `HandlesImageAttachmentsTrait`, `HandlesExcelImport`). Look for cross-tenant file exposure, predictable URLs, missing authorization on download, weak MIME validation, unrestricted types, oversized uploads, unsafe filenames, private resources on public disk.

## Cross-module workflows

Trace end to end rather than per module:

- **Product:** vendor → category → product → variant → price → inventory → publish
- **Checkout:** cart → validation → stock → promotion/coupon → shipping → tax → payment → order → notification
- **Order:** order → vendor orders → inventory → payment → shipment → delivery → settlement
- **Cancellation/refund:** cancellation → inventory restoration → payment refund → wallet/store credit → vendor balance → settlement adjustment → notification
- **Settlement:** order payment → marketplace commission → vendor earnings → settlement → payout

File the finding in the module that **owns** the defective behavior, and list `## Affected modules`. Do not duplicate the same issue into several folders.

## Tests

Check whether meaningful risk areas have: happy path, authorization per guard, tenant isolation (including the 404-not-403 rule), invalid state transitions, validation, concurrency where practical, payment webhook handling, refund idempotency, wallet ledger correctness, settlement correctness. **Also verify each module's `tests/` directory is registered in `phpunit.xml`** — unregistered suites never run and that is a high-severity coverage finding, not a low one. Do not file an issue per trivial missing test; file `TEST` findings for meaningful uncovered risk.

---

# Avoiding False Positives — mandatory

Before writing any finding:

1. Trace the full call chain.
2. Search for protection elsewhere: middleware, traits, global/local scopes, observers, model `boot()`, service abstractions, repository base classes, DB constraints, tests, docs, spec artifacts.
3. Search the **whole repository** before claiming something is missing — e.g. refund logic absent from one controller may live in another module's service.
4. Check `composer.json`, config, and service providers before asserting package-driven behavior.
5. Follow relationships (`$order->vendor`) and helper methods (`$user->canManageVendor($vendor)`) into their definitions before judging authorization.
6. Check whether `specs/NNN-*/` already documents it and whether it was since resolved.

Never write "the controller does not filter by tenant" until you have confirmed it is not enforced by the repository, a trait, middleware, or a scope.

**Every finding must be evidence-backed with real file paths and real line numbers.**

---

# Noise Control

Do not file: variable renames, tiny method extractions, comment requests, formatting, import order, personal style. Focus on correctness, security, tenant isolation, business behavior, data integrity, API behavior, performance, maintainability, testability, operability.

**20 strongly verified findings beat 100 speculative ones.**

---

# Do Not Modify Anything Outside the Audit Folder

You may create or update files **only** under:

```text
documentation/gaps-enhancements-bugs/
```

Do **not** modify: `Modules/`, `app/`, `routes/`, `config/`, `database/`, `tests/`, `specs/`, `.specify/`, the rest of `documentation/`, `composer.json`, `phpunit.xml`, `modules_statuses.json`, or any other source file.

Do **not** run `/speckit.implement`, `/speckit.converge`, migrations, seeders, or the test suite. Do not create GitHub issues. This task is analysis and documentation only.

---

# Indexes

## Root index — `documentation/gaps-enhancements-bugs/README.md`

```md
# Project Gaps, Bugs & Enhancements Audit

**Audit date:** YYYY-MM-DD
**Commit audited:** <short sha>
**Modules audited:** N of 50

## Summary

| Module | Critical | High | Medium | Low | Total |
|--------|---------:|-----:|-------:|----:|------:|

## Findings by type

| Type | Count |
|------|------:|
| SEC | |
| TENANCY | |
| AUTH | |
| BUG | |
| DATA | |
| API | |
| PERF | |
| ARCH | |
| GAP | |
| ENH | |
| TEST | |
| DOC | |

## Highest priority findings
1. …

## Cross-module risks
Architectural issues affecting more than one module.

## Coverage notes
Modules reviewed with no confirmed findings, and any area deliberately not covered.
```

Counts must be generated from the files you actually created — not estimated.

## Module index — `<Module>/README.md`

```md
# <Module> Module Audit

**Reviewed:** routes, controllers, requests, services, repositories, models,
migrations, jobs/events, config/acl, tests

## Summary
- Critical: 0 · High: 1 · Medium: 4 · Low: 2 · **Total: 7**

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [AUTH-001](AUTH-001-show-requires-update-permission.md) | show requires update permission | auth | medium | P1 | open |
```

Every row links to its file.

---

# Final Verification Pass

After all modules:

1. Re-read every generated issue file.
2. Verify every referenced path exists; verify line references where practical.
3. Verify classifications and prefixes.
4. Remove duplicates; merge findings sharing one root cause.
5. Verify cross-module links resolve.
6. Verify severities are not inflated — especially that nothing is `critical` without proof.
7. Verify tenancy, vendor↔tenant, vendor-admin, and permission boundaries were each explicitly covered.
8. Verify no finding merely restates the known `specs/077` global-scope gap.
9. Verify every module under `Modules/` has a directory with a `README.md`.
10. Recalculate all README statistics from the actual files.
11. Confirm no production code changed.

Then run:

```bash
git status
git diff --stat
```

Confirm all changes are confined to `documentation/gaps-enhancements-bugs/`. **The working tree already contains unrelated pre-existing changes** (tenancy scaffolding, spec 077 baseline, `phpunit.xml`, `composer.json`, `Modules/AuditLog`). Do not revert, modify, or claim them as your work — note them and move on.

---

# Definition of Done

- `documentation/gaps-enhancements-bugs/` is populated.
- Every module under `Modules/` has a directory containing a `README.md`.
- Every confirmed finding is its own Markdown file in the required format.
- Every finding cites real paths and real evidence; no invented references.
- Categories are correctly distinguished and severities are honest.
- Tenant isolation, vendor↔tenant many-to-many, vendor-admin boundaries, and per-guard permission boundaries were each explicitly audited.
- Cross-module commerce workflows were traced end to end.
- Root `README.md` statistics match the files on disk.
- Duplicates and speculative findings removed.
- No production code modified; `git diff` confirms it.

Begin with Phase 1 grounding, then audit module-by-module in the risk order above.
