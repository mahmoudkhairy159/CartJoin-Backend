# Implement `037-search` (Search Module — Phase-1 MVP)

## Goal

Implement the already-issued Search module spec at `specs/037-search/` using
GitHub Spec Kit, merge the work into `master`, then sync `documentation/` and
`specs/SPEC-KIT-BACKLOG.md` so the rollout tracker reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are complete
(status: `issued`, GitHub issues #349–#374, backlog row ~line 61).

Unlike `035`/`036`, this is an **IMPLEMENT** spec, not an audit:
`Modules/Search/` is 100% generator scaffold and you are building the Phase-1
MVP from scratch — a tenant-scoped, guest-accessible, DB-level product search
endpoint reusing Product's filter machinery, plus asynchronous query logging
and tenant/admin query-log visibility. **Scout/Meilisearch is explicitly
deferred** — do not install any package.

Two traps make this run harder than it looks:

- the spec pack repeats a **factually wrong tenant-resolution story**
  ("domain/subdomain context") that `035-product-audit` already deviated from —
  the real, merged pattern is a validated `X-Tenant-ID` header; and
- the reference implementation you are told to mirror
  (`Modules/Product/App/Http/Controllers/User/ProductController.php`) contains
  a **shipped fatal typo** on its guest path that the "tests written but never
  run" policy hid. Copy it verbatim and Search's guest search 500s on day one.

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file test command. Do not treat a
   failing or missing test run as a merge blocker. You may still **write** the
   test files listed in `tasks.md` (T013, T016, T021, T022) — but **do not
   execute them**. Quickstart Scenario 5 step 2 ("run `php artisan test
   Modules/Search`") and every "validate with quickstart" checkpoint become
   code walkthroughs, not test runs. Remember what this policy did to `030`
   (four real bugs hidden, one a constructor-cached `tenant_id`) and to `035`
   (the `$request()` fatal below) — compensate by re-reading every assertion
   you write against the code it exercises.
2. **NEVER implement repository interfaces.** No `*RepositoryInterface`
   contracts, no repository-interface bindings, no services type-hinting
   repository interfaces. `tasks.md` already complies (T005 is a **service**
   interface; T006 is a concrete repository) — keep it that way. Service
   interfaces (`SearchServiceInterface`, and consuming Product's existing
   `ProductServiceInterface`) are required and untouched by this rule.
3. **Install no packages.** No Scout, Meilisearch, Typesense, Elasticsearch,
   or anything else. `composer.json` / `composer.lock` must be untouched.
4. **Do not commit `prompt.md`.** It is the instruction file for this session
   and is already dirty in the working tree — leave it out of every commit.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes every other
   doc. Principle I (tenant isolation) governs all three surfaces; Principle II
   (Module-First, NON-NEGOTIABLE) governs how Search reads Product; Principle IV
   governs the tenant/admin ACL surfaces; Principle V the new migration;
   Principle VII the queued logging job and day-one tests.
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/037-search/spec.md`
   - `specs/037-search/plan.md`
   - `specs/037-search/research.md`
   - `specs/037-search/data-model.md`
   - `specs/037-search/contracts/api-contracts.md`
   - `specs/037-search/tasks.md`
   - `specs/037-search/quickstart.md`
   - `specs/037-search/checklists/requirements.md` (already fully `[x]` —
     confirm, don't re-derive)
5. Module docs: `documentation/modules/search.md` (describes the *deferred*
   Scout target design — the spec's Clarifications deliberately scope below
   it), `documentation/planning/19-customer-retention-search.md`,
   `documentation/api-reference.md`, `documentation/dependency-map.md`
6. Live precedents in `master` (reuse — do not reinvent):
   - **`Modules/Product/App/Http/Controllers/User/ProductController.php`** —
     the storefront guest-access + `resolvedTenantId()` pattern (REQ-035-004),
     including its docblock explaining the recorded deviation from
     "domain/subdomain". **Contains the fatal typo described in §2 — mirror
     the pattern, not the bug.**
   - **`Modules/Product/App/Filters/ProductFilter.php`** — `search()`,
     `published()`, `categoryId()`, `brandId()`, `minPrice()`, `maxPrice()`,
     `inStock()`, `sort()` — the exact filter vocabulary Search forwards.
   - **`Modules/Settings/`** (`032`, merged) — the closest prior from-scratch
     IMPLEMENT module: its `SettingsServiceProvider` (interface bindings,
     `registerConfig()` merging `acl`/`tenant_acl`, `registerTranslations()`),
     its `config/{acl,tenant_acl}.php` shape, and its Tenant
     `SettingController` constructor (`Auth::setDefaultDriver`,
     `auth:tenant-api` + `tenantPermission:` middleware per action).
   - **`Modules/Product/tests/Feature/ProductStorefrontGuestAccessTest.php`** —
     fixture style (`Tenant::create()` / `Product::create()` model factories-by-hand,
     **not** Pricing's raw `DB::table()` style) and the guest/header test matrix
     to mirror.
   - Completed rows in `specs/SPEC-KIT-BACKLOG.md` (`025`–`036`) for note shape.

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before relying on framework behavior (`whereLike`,
`whereTranslationLike` come from Laravel 12 + `astrotomic/laravel-translatable`).
Use Context7 with those versions if verification is needed; if Context7 fails,
stop and report — do not guess.

---

## Ground truth: verified against the code on 2026-07-31

Re-verify before editing; **the code is authoritative if it has moved**.
Several facts below contradict `spec.md`/`plan.md`/`tasks.md`/`contracts/` —
where they do, this section wins and you must record the deviation.

### 1. The scaffold is thinner than `tasks.md` believes

- The only controller is the stub
  `App/Http/Controllers/User/SearchController.php` (returns Blade views).
  **`Tenant/` and `Admin/` controller directories contain only `.gitkeep`** —
  T018/T019 say "replace the stub Tenant/Admin SearchController"; there is no
  stub. You are *creating* those controllers.
- `routes/user-api.php` registers `apiResource('searches', ...)` **behind
  `auth:user-api`** — that middleware must go away entirely for REQ-037-001's
  guest access. Replace the whole group with a public
  `GET v1/search/products` route (name `user-api.search.products`).
- `routes/tenant-api.php` and `routes/admin-api.php` are `<?php` only.
  `routes/vendor-api.php` and `routes/web.php` stubs exist — **leave
  vendor-api empty** (Search has no vendor surface in this MVP; do not create
  `vendor_acl.php` and do not mount `ResolveVendorTenantMiddleware`).
- `App/Providers/RouteServiceProvider.php` already maps all five surfaces with
  the correct prefixes (`api/admin`, `api/tenant`, `api/vendor`, `api/user`) —
  no structural change needed. Adding `declare(strict_types=1);` is fine.
- `App/Providers/SearchServiceProvider.php` is the **newer nwidart scaffold**
  (`extends Nwidart\Modules\Support\ModuleServiceProvider`, `$providers`
  array) — a different shape from Settings' hand-written provider. **Rewrite it
  following `SettingsServiceProvider`'s shape**: `register()` registering the
  Event/Route providers + `registerServices()` binding
  `SearchServiceInterface::class => SearchService::class`; `boot()` calling
  `registerConfig()` (merging `config/config.php` under `search`, `acl.php`
  into `'acl'`, `tenant_acl.php` into `'tenant_acl'`), `registerTranslations()`,
  and `loadMigrationsFrom(...)`. Do not merge a `vendor-acl` key. If you
  instead keep the `ModuleServiceProvider` base, you must verify it performs
  every one of those merges with the same global keys — if in doubt, mirror
  Settings.
- **No `lang/` directory exists.** Create `lang/en/app.php` and
  `lang/ar/app.php` — the ACL trees and every user-facing message need keys in
  both.
- **`phpunit.xml` has no `Search` testsuite** (suites end at `Product`). T002
  stands: add a `<testsuite name="Search">` entry pointing at
  `Modules/Search/tests`, matching the existing entries' shape. Without it the
  new tests are invisible to `php artisan test` (which you are not running —
  but the humans will).
- `config/config.php` has only `'name' => 'Search'`. `module.json`,
  `composer.json` scaffolds are fine as-is.

### 2. Tenant resolution: the spec's "domain/subdomain" story is wrong, and the reference has a fatal bug

`spec.md`, `plan.md`, `tasks.md` (T009) and `contracts/api-contracts.md` all
say the guest tenant is resolved "via domain/subdomain context". **No such
mechanism exists** — no `tenants.domain` column, no subdomain middleware.
`035-product-audit` hit exactly this and recorded the deviation in
`ProductController`'s docblock: the merged, constitution-sanctioned pattern is:

1. if a scoped guard (`user-api`, `tenant-api`, `vendor-api`) is
   authenticated, prefer that user's `tenant_id`;
2. else read the public `X-Tenant-ID` header, require `ctype_digit`, `> 0`,
   and an existing row in `tenants` with `is_active = 1`;
3. unresolvable → `null` → the action returns **404** via `errorResponse`
   (anti-enumeration; never 401, never 403).

Implement Search's `User/SearchController` with this exact pattern —
override T009's "domain/subdomain" wording and say so in the backlog note.

**The fatal bug:** `Modules/Product/App/Http/Controllers/User/ProductController.php:144`
reads

```php
$raw = $request()->header('X-Tenant-ID');
```

`$request` is an undefined variable invoked as a callable — a PHP `Error` on
every pure-guest request that reaches the header fallback, and the
surrounding `catch (\Exception $e)` does **not** catch `Error`, so guests get
an unhandled 500 on both storefront `index` and `show`. The intended behavior
is documented in the docblock and asserted in
`ProductStorefrontGuestAccessTest` (which was written but never executed —
this is precisely the failure mode the no-test-run policy breeds).

- In **Search's** controller, write `request()->header('X-Tenant-ID')` (the
  helper), not the broken form.
- **Companion fix (authorized, in scope):** correct that one line in
  `ProductController` to `request()->header('X-Tenant-ID')` in its own commit
  (`fix(product): ...`). Change nothing else in the file. Record it in the
  backlog note and final report as a pre-existing `035` bug found while
  mirroring the pattern. If on inspection the line has already been fixed,
  skip and note it.

Duplicating `resolvedTenantId()` into Search (rather than extracting a shared
helper) matches current codebase reality — there is no shared storefront
tenant-context helper yet. Note the duplication in the module doc as a
candidate for future centralization; do **not** invent a shared trait now.

### 3. `ProductFilter::search()` does not match descriptions — REQ-037-001/003 assume it does

Verified body of `search()`: it matches `sku` (LIKE), `slug` (LIKE),
translated `name`, translated `slug`, and the owning tenant's translated
name/code. **There is no description matching anywhere in the filter.** Yet:

- REQ-037-001's acceptance says keyword matching covers "translated name,
  description, SKU, and slug";
- REQ-037-003's entire ranking requirement is "name/slug matches rank above
  **description-only** matches".

A plain reuse of `search()` (what plan.md's constraint literally demands)
cannot satisfy either. The constraint that actually matters is **zero behavior
change to Product's own surfaces**, which share this filter class — so you may
not widen `search()` itself (Admin/Tenant/Vendor product lists would suddenly
match on descriptions).

**Decision to take — additive sibling methods on `ProductFilter`, used only by
Search's filter payload:**

- `searchContent($term)`: one `where(function ($q) ...)` closure matching
  everything `search()` matches **plus** `orWhereTranslationLike('description', ...)`
  (confirm the actual translated description column name on
  `ProductTranslation` before writing it — check the model/migration; if
  description is not translatable, use the appropriate plain `orWhereLike`).
  Search forwards the `q` param under the `searchContent` key; the existing
  `search()` method is untouched, byte-identical.
- `relevance($term)`: adds the REQ-037-003 ordering — an `orderByRaw`/`orderBy`
  `CASE` (or equivalent subquery expression) scoring name/slug matches above
  description-only matches. Translated `name` lives on the
  `product_translations` table, so the scoring expression needs an
  `EXISTS`-style subquery against it — verify the table/FK names from
  `Modules/Product/Database/migrations` before writing SQL. Keep it
  pagination-safe (it must compose with `LengthAwarePaginator`).

Both methods are **additive**: no existing `ProductFilter` method changes, no
existing Product endpoint's results change (nothing passes `searchContent`/
`relevance` today). This is a recorded deviation from plan.md's "reuses
`ProductFilter::search()` as-is" constraint, forced by the requirement text
itself; state it in the backlog note and module doc. **Stop and ask** if the
human would rather drop description matching and rank name-vs-sku/slug only —
that shrinks REQ-037-001 and is their call.

Also verified quirks to respect, not fix:

- `inStock($value = true)` **ignores its argument** — any call (even
  `inStock=0`) filters to products with an active variant, per its "Inventory
  module owns stock" comment. Search should forward `inStock` only when the
  request value is truthy, and the module doc must state the current
  semantics ("in stock" = has an active variant, until Inventory lands).
  Do not change Product's method.
- `published(true)` already requires status ACTIVE + `published_at <= now()`
  + an active variant with `price > 0`. Search **always** forces
  `'published' => true` and never exposes it as a client param.

### 4. The "filter-forwarding method" is `getAll()` — exact wiring

`ProductServiceInterface extends BaseServiceInterface`
(`Modules/BaseModule/App/Contracts/BaseServiceInterface.php`), whose
`getAll(array $filters, array $with, array $selected, ?string $sortBy,
string $sortDirection, $perPage, array $withCount): LengthAwarePaginator` is
the method T010 calls "the filter-forwarding method". Mirror the storefront
controller's call exactly:

| Request param (contract) | Forwarded filter key | Notes |
|---|---|---|
| `q` (required) | `searchContent` + `relevance` | §3 — both get the same term |
| `categoryId` | `categoryId` | existing filter method |
| `brandId` | `brandId` | existing filter method |
| `minPrice` / `maxPrice` | `minPrice` / `maxPrice` | variant-price whereHas |
| `inStock` | `inStock` (only when truthy) | §3 quirk |
| — (forced) | `tenantId` => resolved tenant | never client-supplied |
| — (forced) | `published` => `true` | storefront invariant |
| `per_page` | `getAll(perPage: ...)` | default 12, matching Product |

`with`: `['translations', 'brand', 'categories', 'images', 'variants']` —
same eager-load list as Product's storefront `index`, since the response
reuses `Modules\Product\App\resources\User\Product\ProductCollection`
(lowercase `resources` — verified casing) per `contracts/api-contracts.md`.
Search introduces **no** product resource of its own.

`SearchService` receives `ProductServiceInterface` by constructor injection —
never imports `Modules\Product\App\Models\Product` (Principle II; this module
is supposed to demonstrate the post-`036` pattern, not violate it). The
binding already exists in Product's provider; verify, don't rebind.

Validation: a `SearchProductsRequest` FormRequest (extends
`Modules\BaseModule\App\Http\Requests\BaseFormRequest`, which owns the
mandatory `failedValidation()` behavior — verify before assuming) requiring
`q` (string, sensible max length) and typing the optional filters. This is a
new endpoint, so 422 on garbage input breaks nobody.

### 5. `SearchQueryLog` — model, migration, job

Per `data-model.md`, all confirmed sensible against conventions:

- Migration `create_search_query_logs_table`: `id`;
  `foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete()`;
  `query` varchar; `result_count` unsigned integer; `filters_json` nullable
  json; `created_at` timestamp **only** (no `updated_at` — rows are
  immutable); indexes on `tenant_id` and `(tenant_id, result_count)`; working
  `down()`.
- Model: `const UPDATED_AT = null;` (or `$timestamps = false` with explicit
  `created_at` handling — pick the cleaner one and be consistent), casts
  `filters_json` to array, `Filterable` + `SearchQueryLogFilter`
  (`tenantId`, `zeroResultsOnly` → `result_count = 0`, `dateRange`), belongsTo
  Tenant.
- `LogSearchQueryJob`: `implements ShouldQueue`, queue **`default`**, payload
  `tenant_id`, `query`, `result_count`, `filters` array. Dispatched from
  `SearchService::searchProducts()` *after* the paginator is computed
  (`$paginator->total()` is the result count). Idempotency is not required —
  each dispatch is one log row by design.
- `SearchQueryLogRepository extends
  Modules\BaseModule\App\Repositories\CustomBaseRepository` — concrete, no
  interface (Hard override 2).
- Note for your tests: `phpunit.xml` sets the queue to `sync`, so an
  end-to-end feature test would write the row inline. To honor T016's "response
  does not wait on the log write" intent, assert dispatch via `Queue::fake()`
  / `Bus::fake()` in one test and the row contents via a direct job `handle()`
  call (or sync dispatch) in another.

### 6. Tenant/Admin query-log surfaces — mirror Settings

- **Tenant** `SearchController` (new file, `Tenant/`): constructor sets
  `Auth::setDefaultDriver('tenant-api')`, `$this->middleware('auth:tenant-api')`,
  `$this->middleware(['tenantPermission:search-query-log.show'])->only(['queryLog'])`
  — exactly the Settings Tenant controller shape. `queryLog()` scopes to the
  authenticated admin's `tenant_id` from the guard. If the request supplies a
  tenant filter naming a *different* tenant, return **404** (not a silently
  filtered-empty 200, and never 403) — spec's Tenant Isolation Rules say so
  explicitly.
- **Admin** `SearchController` (new file, `Admin/`): `auth:admin-api` +
  `permission:search-query-log.show`; optional **`tenantId`** filter param
  (contracts/api-contracts.md uses camelCase `tenantId`; spec.md's acceptance
  line says `tenant_id` — follow the contract, which matches the platform's
  filter-key convention, and note the discrepancy). Omitted → all tenants.
- Both return paginated `SearchQueryLogCollection`; resources live at
  `App/resources/Tenant/SearchQueryLog/` and `App/resources/Admin/SearchQueryLog/`
  (+ a `SearchQueryLogResource` each, or a shared Base resource if a sibling
  precedent supports it — check how Settings splits per-surface resources and
  match). Layer through `SearchServiceInterface` →
  `SearchQueryLogRepository` — controllers never touch the repository or
  model directly.
- `config/acl.php` and `config/tenant_acl.php`: one `search-query-log` group,
  key `search-query-log.show`, name keys pointing into `search::app...` lang
  entries (both `en` and `ar`). Mirror Settings' array shape (`name`, `sort`,
  `permissions` list).

### 7. Tests (write only — never execute)

Fixture style: **model `::create()` calls** as in
`ProductStorefrontGuestAccessTest` (Tenant, Product, ProductTranslation,
variant rows) — not Pricing's raw `DB::table()` style. Files per tasks.md:

- `tests/Feature/SearchControllerTest.php` (T013 + T021): guest search with
  valid `X-Tenant-ID` → 200 tenant-scoped published-only results; missing /
  non-numeric / nonexistent / inactive-tenant header → 404 with matching
  bodies; authenticated customer gets the same results; unpublished and
  cross-tenant products never appear; ranking assertion (name-match above
  description-only match, same keyword); tenant-admin queryLog sees own rows
  only, cross-tenant filter → 404; admin sees any/all.
- `tests/Feature/SearchFilterTest.php` (T022): each filter dimension in
  isolation + combined (`categoryId`, `brandId`, `minPrice`, `maxPrice`,
  `inStock` truthy), all under one tenant with a decoy tenant seeded.
- `tests/Feature/SearchQueryLogTest.php` (T016): dispatch assertion via
  `Queue::fake()`; row-content assertion (query, `result_count`, zero-result
  case, `filters_json`) via direct job execution; immutability is structural
  (no update path exists) — no test needed for it.

Re-read every assertion against your implementation before committing —
that is the entire safety net in a no-test-run session.

**Working tree:** `master` at `92bfa00`, only `prompt.md` modified (leave it
uncommitted). `036-pricing-audit` is merged; all its precedents are live.

---

## Scope (do exactly this — nothing more)

| REQ | Priority | Work |
|-----|---|------|
| **REQ-037-001** | P1 | Public guest/customer product search, tenant-scoped via the §2 pattern, published-only, keyword across sku/slug/name(+description per §3 decision) |
| **REQ-037-002** | P1 | Category/brand/price/in-stock filters composable with `q` (§4 mapping) |
| **REQ-037-003** | P1 | Name/slug-above-description relevance ordering via the additive `relevance` filter (§3) |
| **REQ-037-004** | P2 | Async query logging: `search_query_logs` migration + model + repository + queued `LogSearchQueryJob` (§5) |
| **REQ-037-005** | P2 | Tenant queryLog (own tenant, 404 cross-tenant) + Admin queryLog (any/all tenants) with ACL keys (§6) |
| — (companion) | fix | The one-line `$request()` → `request()` fix in Product's storefront controller (§2) |

### Clarifications already resolved (do not reopen)

- **DB-level search only** — no search-engine package, no new infrastructure.
- **No CMS/FAQ indexing**, no autocomplete, no synonyms, no "did you mean",
  no suggested-categories zero-result fallback — all future specs.
- Index-per-tenant vs single-index: moot, deferred with the engine decision.
- Zero results → empty, correctly-paginated result set.
- Vendor-approval logic is **not** re-implemented — `published` filtering is
  Product's responsibility and Search inherits it as-is.
- Query logging is a new Search-owned table, not a `Modules/AuditLog`
  dependency.

### Hard constraints (do not violate)

- `tenant_id` never from the request body on any surface; guest scope only
  via the validated `X-Tenant-ID` pattern (§2).
- Cross-tenant / unresolvable-tenant access → **404, never 403/401** on the
  public and tenant surfaces.
- Layering: `Controller → SearchServiceInterface → SearchService →
  SearchQueryLogRepository → SearchQueryLog`; Product data only through
  `ProductServiceInterface` — **zero `Modules\Product\App\Models` imports
  anywhere in `Modules/Search`**.
- **Zero behavior change to any existing Product endpoint.** The only Product
  edits allowed: the two additive `ProductFilter` methods (§3) and the
  one-line §2 fix. `search()`, `published()`, `inStock()` and everything else
  stay byte-identical.
- Module conventions: `ApiResponseTrait` envelope, `BaseFormRequest`-derived
  FormRequests, API Resources per surface, eloquentfilter, backed-enum rules
  n/a (no enums needed — don't invent one), `declare(strict_types=1);` in
  every new PHP file.
- Every user-facing string keyed in **both** `lang/en/app.php` and
  `lang/ar/app.php`.
- Money-ish params (`minPrice`/`maxPrice`) validated numeric; no float
  arithmetic introduced anywhere.
- Do not overwrite unrelated WIP, do not commit secrets or `prompt.md`, do
  not force-push `master`.

### Out of scope

- Any Scout/engine adoption, index naming, or sync jobs from
  `documentation/modules/search.md`'s target design.
- Vendor surface, `vendor_acl.php`, vendor middleware.
- Fixing `inStock()`'s ignored argument or any other Product behavior beyond
  the §2 typo.
- `Modules/{Category,Brand}` — read only through Product's existing filter
  relations; no edits.
- Analytics aggregation/reporting beyond the raw paginated query log
  (zero-result *reporting* UI is future work; `zeroResultsOnly` filter is in).
- A shared tenant-context helper/trait (§2 — note it, don't build it).

---

## Phase A — Branch & active feature setup

1. `git status`. Expect `master` at `92bfa00` with only `prompt.md` dirty;
   preserve any other WIP you find, and stop for guidance if it cannot be
   isolated safely.
2. Branch from up-to-date `master`:

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 037-search 2>/dev/null || git checkout -b 037-search
   # if the branch exists but is behind master:
   git merge master
   ```

3. Point the active feature at this spec:

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/037-search" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (If unavailable, manually confirm `tasks.md` exists and FEATURE_DIR =
   `specs/037-search`.)

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` against `specs/037-search/tasks.md`, marking each
task `[X]` as you finish. Order: Setup (T001–T008) → US1 (T009–T013) →
US2 (T014–T016) → US3 (T017–T021) → US4 (T022–T023) → Polish (T024–T026).

Task-level overrides (beyond the Hard overrides):

- **T003–T004** — migration/model per §5 (immutable rows, both indexes).
- **T007** — `SearchService` injects `ProductServiceInterface` (§4); its
  `searchProducts()` builds the filter payload from the §4 table, calls
  `getAll()`, dispatches `LogSearchQueryJob` (T015) after computing the
  paginator, returns the paginator.
- **T008** — provider rewrite per §1 (Settings shape: bindings + config/acl
  merges + translations). This is more than "bind one interface" — the
  scaffold provider does none of the required merges in the required shape.
- **T009** — the controller mirrors Product's storefront controller
  (`BaseController`, `Auth::setDefaultDriver('user-api')`, no auth
  middleware, lazy per-action tenant resolution — **never cache tenant_id in
  the constructor**, the `030` lesson) with the §2 pattern and the **fixed**
  `request()` helper. "Domain/subdomain" in the task text is overridden by §2.
- **T010–T011** — via the additive `searchContent`/`relevance` filter methods
  (§3), not by modifying `search()` and not with a Search-local query builder.
- **T012** — replace the stub route group entirely (§1): public
  `GET v1/search/products`, no `auth:user-api`.
- **T017** — ACL configs per §6, plus the lang keys in `en` **and** `ar`.
- **T018–T019** — *create* (not "replace") the Tenant/Admin controllers per
  §6, middleware in the constructor per the Settings precedent.
- **T020** — wire `tenant-api.php`/`admin-api.php` with the platform's
  `Route::prefix('v1')->name('tenant-api.')...` shape (see Settings' route
  files); leave `vendor-api.php` untouched.
- **T013/T016/T021/T022/T023** — write per §7; **never execute**.
- **T024** — `./vendor/bin/pint --dirty` (all new/changed files).
- **T025** — quickstart scenarios become code walkthroughs; Scenario 5 step 1
  ("no regression to Product") is verified by diff review: only the two
  additive filter methods and the one-line typo fix touch Product.
- **T026** — already satisfied (`issued`, #349–#374); Phase D flips the row to
  `merged`. Do **not** create new GitHub issues.

The companion `fix(product)` commit (§2) happens alongside US1 — it is not in
`tasks.md`; record it as an added task in your notes and the backlog.

### Validation gates (must pass before merge — tests excluded)

```bash
./vendor/bin/pint --dirty
```

- `grep -rn "Modules\\\\Product\\\\App\\\\Models" Modules/Search/` → nothing.
- `grep -rn "auth:user-api" Modules/Search/routes/user-api.php` → nothing.
- `git diff master -- Modules/Product/` shows **only** the two additive
  `ProductFilter` methods and the one-line controller fix.
- `phpunit.xml` has the `Search` suite; `composer.json`/`composer.lock`
  untouched.
- Migration has a working `down()`; model writes no `updated_at`.
- ACL keys exist in both config files and both lang files (`en`, `ar`).
- Tenant controller: constructor middleware per §6; cross-tenant queryLog
  filter → 404 path present.
- No repository interfaces; no controller imports a Repository or Model of
  another module; every new file has `declare(strict_types=1);`.
- Quickstart scenarios 1–4 verified by code walkthrough; every written test
  assertion re-read against the implementation.
- **No test runner invoked at any point. No packages installed.**

### Commit style on the feature branch

Conventional commits, small and focused, no `Co-Authored-By` trailer:

- `fix(product): call the request() helper in storefront tenant resolution`
- `feat(search): scaffold service, repository, query-log model and migration`
- `feat(product): add additive searchContent and relevance filters for Search`
- `feat(search): public tenant-scoped product search with filters and ranking`
- `feat(search): log every search query asynchronously`
- `feat(search): tenant and admin query-log visibility with ACL keys`
- `test(search): cover guest search, filters, ranking, and query logging`
- `chore(test): register the Search suite in phpunit.xml`

---

## Phase C — Merge into `master`

After Pint is clean and all requirement tasks are done (tests written, not
run):

```bash
git push -u origin 037-search
git checkout master
git pull origin master
git merge --ff-only 037-search
# If FF-only fails: merge/rebase the feature onto updated master carefully,
# re-run Pint only (still no tests), then merge. Do NOT force-push master.
git push origin master
```

If a PR workflow is preferred, `gh pr create` targeting `master` and return
the URL.

---

## Phase D — Update `documentation/` and backlog (on `master`)

### 1. `documentation/modules/search.md`

The doc currently describes the deferred Scout/Meilisearch target design with
status "Scaffolded". Update it to reflect reality without deleting the target
design (it remains the documented future direction):

- Status → implemented (Phase-1 DB-level MVP, spec `037-search`, merged); keep
  the Scout material clearly marked as the deferred Phase-2 target.
- Document what shipped: public `GET /api/user/v1/search/products` (validated
  `X-Tenant-ID` guest pattern — **not** domain/subdomain; note the deviation
  and why), filters, additive `searchContent`/`relevance` `ProductFilter`
  methods (and why `search()` was not widened), async `LogSearchQueryJob`,
  `search_query_logs` schema, tenant/admin query-log endpoints + ACL key
  `search-query-log.show`.
- State the `inStock` semantics ("has an active variant, until Inventory").
- Note the duplicated `resolvedTenantId()` as a future-centralization
  candidate, and that the three "Open decisions" were resolved by
  `specs/037-search` Clarifications.
- Note tests written but not executed this session.

### 2. Other `documentation/` touchpoints (only if stale)

- `documentation/README.md` module status matrix — Search row: scaffolded →
  implemented (Phase-1 MVP).
- `documentation/api-reference.md` — add the three new endpoints with the
  `X-Tenant-ID` guest semantics and 404 behavior.
- `documentation/dependency-map.md` — Search's row/edges should reflect real
  imports after this build: Search → Product (contract), Tenant (FK).
  The doc currently claims Search → Product, Category, Brand, CMS — Category/
  Brand are reached only *through* Product's filter and CMS not at all;
  correct per the file's existing conventions and note the correction.
- Do not churn planning docs.

### 3. `specs/SPEC-KIT-BACKLOG.md`

Row ~line 61 (`| Search | IMPLEMENT | 3 — Catalog | 037-search | issued |
...`): change `issued` → `merged`, preserve issues #349–#374, and write a note
covering:

- merge commit SHA and method;
- what shipped (one line per REQ);
- **deviations**: X-Tenant-ID pattern over the spec pack's "domain/subdomain"
  (with the 035 precedent); additive `searchContent`/`relevance` methods over
  plan.md's "reuse `search()` as-is" (forced by REQ-037-001/003's description
  wording); Tenant/Admin controllers *created*, not "replaced" (no stubs
  existed); `tenantId` param naming per the contract over spec.md's
  `tenant_id`;
- the companion `fix(product)` one-liner and the fact it was a live guest-500
  shipped by the no-test-run policy — flagged for the humans as another datum
  on that policy's cost;
- explicit: tests written but not executed (human direction); no repository
  interfaces (human direction); no packages installed;
- anything left open (the `inStock` ignored-argument quirk; the duplicated
  `resolvedTenantId()`; zero-result *reporting* UX deferred);
- branch `037-search`.

Append an **Implementation milestone** entry to the Tier checkpoint log
matching the shape of the `030`/`032`/`034`–`036` entries. Then mark the
remaining tasks `[X]` in `specs/037-search/tasks.md`.

---

## Definition of done

- [ ] REQ-037-001 … REQ-037-005 implemented (tests written, not run)
- [ ] Guest search works via validated `X-Tenant-ID`; unresolvable → 404;
      no auth middleware on the public route
- [ ] Tenant resolution lazy per action — never cached in a constructor
- [ ] Zero `Modules\Product\App\Models` imports in `Modules/Search`
- [ ] Product diff = two additive filter methods + the one-line typo fix, only
- [ ] `search_query_logs` migration (FK, indexes, `down()`, no `updated_at`)
- [ ] `LogSearchQueryJob` queued on `default`, dispatched post-computation
- [ ] Tenant queryLog own-tenant-only with 404 cross-tenant; Admin any/all
- [ ] ACL keys in `acl.php` + `tenant_acl.php` with `en` + `ar` lang keys
- [ ] Provider merges config/acl/tenant_acl and binds
      `SearchServiceInterface`; no vendor surface artifacts
- [ ] `Search` testsuite registered in `phpunit.xml`
- [ ] Three test files written per §7; assertions re-read against the code
- [ ] No repository interfaces; no packages installed; no test runner invoked
- [ ] Pint clean on touched files; `prompt.md` uncommitted
- [ ] `037-search` merged and pushed to `master`
- [ ] `documentation/modules/search.md`, README matrix, api-reference,
      dependency-map updated
- [ ] `SPEC-KIT-BACKLOG.md` row `merged` with real SHA + all deviations noted

## Stop conditions

Stop and ask the human if:

- they would rather **drop description matching** (and simplify the ranking)
  than add the two additive `ProductFilter` methods — this is the single
  biggest judgment call in this run; surface it early;
- `ProductController`'s `$request()` line is already fixed differently than
  described, or the fix would collide with unmerged work;
- `ProductServiceInterface`'s binding or `getAll()` behavior differs from §4
  in a way that breaks the forwarding design;
- `ProductTranslation` has no description column at all (changes the §3
  design rather than just the column name);
- the `ModuleServiceProvider` scaffold base turns out to already perform the
  §1 merges and rewriting the provider would duplicate them ambiguously;
- the relevance `CASE` ordering cannot be made pagination-safe without
  restructuring `CustomBaseRepository`/`BaseService` internals;
- any task appears to require a repository interface, a new package, or
  running tests (skip + confirm);
- unrelated dirty work cannot be isolated safely, GitHub auth/push is
  unavailable, or the merge would require destructive Git operations;
- a change would violate Constitution Principles I or II.

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary — the public search surface first, then
   logging, then tenant/admin visibility, then the Product-side edits (two
   additive methods + typo fix) listed explicitly;
3. Pint result only — state explicitly that tests were written but **not**
   run, and how each written assertion was verified by reading;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. skipped/overridden items (every test-execution step; T009's
   domain/subdomain wording; T018/T019's "replace the stub"; T026's issue
   creation; repository interfaces; package installation);
7. decisions taken on the flagged ambiguities (description matching + the
   additive-methods design, the `tenantId` vs `tenant_id` param, the provider
   rewrite, the `inStock` forwarding rule);
8. remaining risks and observed-but-unfixed items (the `inStock` ignored
   argument, the duplicated `resolvedTenantId()`, anything new you find).
