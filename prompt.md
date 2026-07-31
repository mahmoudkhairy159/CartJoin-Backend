# Implement `039-faqs-audit` (Faqs Module — Compliance Audit)

## Goal

Implement the already-issued Faqs **AUDIT** spec at `specs/039-faqs-audit/`
using GitHub Spec Kit, merge the work into `master`, then sync
`documentation/` and `specs/SPEC-KIT-BACKLOG.md` so the rollout tracker
reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are complete
(status: `issued`, GitHub issues #414–#432, backlog row ~line 64).

Like `038-banner-audit`, this is an **AUDIT**, not a from-scratch IMPLEMENT.
`Modules/Faqs/` is a fully implemented, four-surface
Controller→Service→Repository→Model stack (Admin + Tenant CRUD with reorder /
export / toggle, Vendor read-only, User read-only, translations via
`astrotomic/laravel-translatable`). `documentation/modules/faqs.md` is already
accurate about status — do **not** rebuild the module. Close the compliance
gaps in `spec.md` with **zero behavior regression** to working CRUD, reorder,
export, and translation behavior.

Two things this audit differs on versus `038`:

1. It **does** ship a new migration (additive `updated_by` morph columns) —
   that was decided in Clarifications and is in scope.
2. Ground truth below records **two live findings the spec did not capture**.
   Both must be fixed, because REQ-039-003's and REQ-039-004's acceptance
   criteria are literally unreachable without them. Record them as documented
   deviations in the backlog note.

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`,
   `vendor/bin/phpunit`, `composer test`, or any filtered/single-file test
   command. Do not treat a failing or missing test run as a merge blocker.
   You may still **write** the test files listed in `tasks.md` (T005, T012,
   T015, T016) — but **do not execute them**. Quickstart Scenario 5 step 1
   ("run `php artisan test Modules/Faqs`") and every "validate with
   quickstart" checkpoint become code walkthroughs, not test runs. Compensate
   by re-reading every assertion you write against the code it exercises.
2. **NEVER run migrations or any DB command.** Do not run
   `php artisan migrate`, `module:migrate`, `module:migrate-fresh-ordered`,
   `migrate:fresh`, or a seeder. Write the migration file; do not apply it.
3. **NEVER implement repository interfaces.** No `*RepositoryInterface`
   contracts, no repository-interface bindings, no services type-hinting
   repository interfaces. `FaqService` / `FaqCategoryService` already inject
   the concrete `FaqRepository` / `FaqCategoryRepository` — keep it that way.
   `FaqServiceInterface` / `FaqCategoryServiceInterface` stay; do not invent
   repository contracts.
4. **Install no packages.** `composer.json` / `composer.lock` must be
   untouched.
5. **Do not commit `prompt.md`.** It is the instruction file for this session
   and is already dirty in the working tree — leave it out of every commit.
6. **Do not expand scope into IMPLEMENT features.** No vendor write surface,
   no FAQ search/voting/analytics, no guest (unauthenticated) storefront
   rewrite, no adjacency-list category redesign, no global tenant scope
   trait, no refactor of the duplicated `resolvedTenantId()` helpers into a
   shared trait beyond the surgical fix in §2.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes every other
   doc. Principle I (tenant isolation, 404-not-403), Principle IV (no
   endpoint ships without a guard **and** a permission check), Principle V
   (migration discipline — additive, working `down()`), Principle VII
   (observability + tests written, not run this session).
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/039-faqs-audit/spec.md`
   - `specs/039-faqs-audit/plan.md`
   - `specs/039-faqs-audit/research.md`
   - `specs/039-faqs-audit/data-model.md`
   - `specs/039-faqs-audit/contracts/api-contracts.md`
   - `specs/039-faqs-audit/tasks.md`
   - `specs/039-faqs-audit/quickstart.md`
   - `specs/039-faqs-audit/checklists/requirements.md`
5. Module docs: `documentation/modules/faqs.md` (mostly accurate — needs
   targeted updates, not a rewrite), plus `documentation/api-reference.md`,
   `documentation/multitenancy.md`, `documentation/business-rules.md` only if
   stale after the module doc fix.
6. Live precedents in `master` (reuse — do not reinvent):
   - **`Modules/Category/App/Http/Requests/Tenant/Category/{Store,Update}CategoryRequest.php`**
     — the exact `Rule::exists(...)->where('tenant_id', $tenantId)` fix
     pattern for REQ-039-001 (from `033-category-audit`). Copy the *rule*
     shape, **not** its `resolvedTenantId()` helper (see §2).
   - **`Modules/Brand/`** — the complete vendor-surface reference:
     `App/Providers/RouteServiceProvider::mapVendorApiRoutes()` mounting
     `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware`,
     `App/Http/Controllers/Vendor/BrandController.php` (lazy
     `tenantId()` read from the middleware-merged request value + `Log::error`
     + 404/500 split), `config/vendor_acl.php`, and
     `BrandServiceProvider::registerConfig()` merging it into the
     `vendor-acl` key.
   - **`Modules/Core/App/Http/Controllers/Vendor/ColorController.php`** —
     canonical `$this->middleware(['vendorPermission:<key>'])->only([...])`
     wiring.
   - **`Modules/Brand/tests/Feature/BrandControllerTest.php`** — fixture
     style for Admin/Tenant CRUD audits (`Tenant::create()`, `Admin::create()`
     + `Role::PERMISSION_TYPE_ALL`, `TenantAdmin::create()` +
     `TenantRole::PERMISSION_TYPE_ALL`, model `::create()` + translation rows
     — **not** raw `DB::table()`).
   - **`Modules/Brand/tests/Feature/BrandVendorDualScopingTest.php`** —
     fixture style for the vendor surface (`Vendor` + `VendorRole` +
     `VendorAdmin` + `TenantVendor` with `TenantVendorStatus::APPROVED`, and
     the `X-Tenant-ID` header).
   - Completed AUDIT rows in `specs/SPEC-KIT-BACKLOG.md` (`030`, `033`–`036`,
     `038`) for backlog-note shape.

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before relying on framework behavior. Use Context7 with those
versions if verification is needed; if Context7 fails, stop and report — do
not guess.

---

## Ground truth: verified against the code on 2026-07-31

Re-verify before editing; **the code is authoritative if it has moved**.
Where this section contradicts `spec.md` / `data-model.md` / `contracts/`,
this section wins and you must record the deviation.

### 1. The module is fully implemented — do not scaffold

| Area | Reality |
|---|---|
| Models | `Faq`, `FaqCategory` (both `Translatable` + `Filterable` + `HasActiveScope` + **`TracksUserActionsTrait`**), `FaqTranslation`, `FaqCategoryTranslation` |
| Services | `FaqService`, `FaqCategoryService` extend `BaseService`, implement their interfaces, inject the **concrete** repositories |
| Repositories | `FaqRepository`, `FaqCategoryRepository` extend `CustomBaseRepository`; no repository interfaces (keep it that way) |
| Controllers | Admin (2), Tenant (2) extend `BaseController`; Vendor (2), User (2) extend plain `Controller` + `ApiResponseTrait` |
| Requests | Admin + Tenant `Store`/`Update` (+ `Reorder`) extend `BaseFormRequest` (which supplies `authorize()` and the mandatory `failedValidation()`) |
| Resources | `Admin/`, `Tenant/`, `Vendor/`, `User/` — note the lowercase `App/resources/` directory |
| Routes | `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`, `web.php` — all mapped by `RouteServiceProvider` |
| Config / ACL | `config/config.php`, `acl.php`, `tenant_acl.php` — **no** `vendor_acl.php` (REQ-039-003 creates it) |
| Lang | `lang/{en,ar}/app.php` already contain `faqs.show` and `faq-categories.show` keys — reuse them in `vendor_acl.php`, do not invent new ones |
| Migrations | 4 create-table migrations, all with working `down()` |
| Tests | `tests/Feature/.gitkeep` + `tests/Unit/.gitkeep` only; **no** `Faqs` suite in `phpunit.xml` (suites currently end at `Banner`) |

`Tenant/FaqController` already does the right things: `tenantPermission:`
middleware per action, `indexFilters()` force-merging `tenantId`,
`requireTenantOwnership()` throwing so it maps to **404**, and a reorder
ownership pre-check. Do not churn any of it.

### 2. Finding NOT in the spec — `vendor-api` in the service tenant fallback (fix it)

`FaqService::resolvedTenantId()` (≈ line 102) and
`FaqCategoryService::resolvedTenantId()` (≈ line 89) both contain:

```php
foreach (['tenant-api', 'user-api', 'vendor-api'] as $guard) {
    if (Auth::guard($guard)->check()) {
        return (int) Auth::guard($guard)->user()->tenant_id;
    }
}
```

This is the rollout's recurring `VendorAdmin.tenant_id` bug (fixed in Vendor
`030`, Brand `034`, Product `035`, Pricing `036`, Banner `038`) —
`vendor_admins` has **no** `tenant_id` column, so the vendor branch would
stamp `0`. It is unreachable today only because the Vendor surface is
read-only.

**Required:** drop `'vendor-api'` from both loops (Banner `038` precedent —
removal, not dual-scoping, since Faqs' vendor surface never writes). After
the change, `rg -n "vendor-api" Modules/Faqs/App` must show **zero** reads of
`->tenant_id` off a vendor-guard user; mentions in
`RouteServiceProvider`/controllers/config are fine.

**Do not** add a `resolvedTenantId()` helper that loops `vendor-api` into the
new Tenant FormRequest code from §4 — resolve from `tenant-api` only there.
Category's own copy still loops `vendor-api`; that sibling drift is **out of
scope** (note it in the backlog only).

### 3. Finding NOT in the spec — the Vendor surface is dead, not just ungated

`Vendor/FaqController::resolvedTenantId()` and
`Vendor/FaqCategoryController::resolvedTenantId()` do:

```php
$tenantId = Auth::guard('vendor-api')->user()?->tenant_id;
abort_if($tenantId === null, 401);
```

`vendor_admins` has no `tenant_id` column (confirmed: no such column in any
`Modules/VendorAdmin/Database/migrations/*`), so `$tenantId` is always
`null` → `abort(401)` → the surrounding `catch (\Exception $e)` swallows the
`HttpException` → `index()` returns **500** and `show()` returns **404**, for
every vendor request. Adding `vendorPermission:` middleware on top of this
would gate an endpoint that can never succeed, and REQ-039-003's acceptance
criterion ("one with the key succeeds") would be untestable.

**Required (REQ-039-003 scope, extended):** adopt the Brand (`034`) pattern
verbatim —

- `Modules/Faqs/App/Providers/RouteServiceProvider::mapVendorApiRoutes()`
  mounts `['api', ResolveVendorTenantMiddleware::class]` (imported from
  `Modules\Vendor\App\Http\Middleware`), with the same explanatory docblock
  Brand carries.
- Both Vendor controllers replace `resolvedTenantId()` with Brand's **lazy**
  `tenantId(): ?int` reading `request()->input('tenant_id')` — never captured
  in the constructor (Laravel builds controllers once for middleware
  gathering, before the pipeline runs; a constructor-captured value is always
  null — see the 030 post-merge review note in Brand's docblock).
- A null resolved tenant → **404** with the standard not-found body
  (anti-enumeration), never 401/500.

This is a bug fix that makes the surface work as documented; it is **not** a
new capability. The surface stays read-only (`index`/`show` only).

### 4. REQ-039-001 — the Critical fix, exact shape

`Tenant/Faq/StoreFaqRequest.php` and `Tenant/Faq/UpdateFaqRequest.php` both
have:

```php
$rules['faq_category_id'] = ['nullable', 'exists:faq_categories,id'];
```

Replace with Category's proven shape:

```php
$rules['faq_category_id'] = [
    'nullable',
    'integer',
    Rule::exists('faq_categories', 'id')->where(function ($query) use ($tenantId) {
        $query->where('tenant_id', $tenantId);
    }),
];
```

where `$tenantId` comes from a local `protected function resolvedTenantId(): ?int`
reading **`Auth::guard('tenant-api')->user()?->tenant_id`** only (§2). If the
tenant cannot be resolved, the rule must **fail closed** (reject the
`faq_category_id`), never silently pass. Result: cross-tenant
`faq_category_id` → **422**, same-tenant → success. No change to the Admin
requests' `faq_category_id` rule (see Stop conditions).

### 5. REQ-039-002 — schema drift is live, not latent

Both models `use TracksUserActionsTrait`, whose `creating`/`updating` hooks
call `$model->updatedBy()->associate(Auth::user())` — so every authenticated
create/update **already** tries to write `updated_by_id`/`updated_by_type`,
which do **not** exist on `faqs` or `faq_categories`. `faq_categories`
additionally has **no `created_by` morph pair at all** (only `faqs` has
`nullableMorphs('created_by')`), while `FaqCategory::$fillable` lists
`created_by_id`/`created_by_type`.

Correct `spec.md`/`data-model.md`'s "add `updated_by` to both" to the real
delta. New migration
`Modules/Faqs/Database/migrations/<ts>_add_user_action_columns_to_faqs_and_faq_categories_tables.php`:

- `faqs`: add nullable `updated_by` morph pair.
- `faq_categories`: add nullable `created_by` **and** `updated_by` morph
  pairs.
- Working `down()` dropping exactly what `up()` added, on both tables, in
  reverse order (drop the morph index before the columns — use
  `dropMorphs()` where it applies).
- Timestamp must sort **after** `2026_06_20_120200`; use a current-date
  prefix consistent with recent migrations elsewhere in the repo.
- Additive only. No data backfill, no column drops, no `$fillable` removals.

Then verify (by reading, not running) that `$fillable` on both models exactly
matches the post-migration schema.

### 6. REQ-039-003 — vendor ACL + permission gating

- New `Modules/Faqs/config/vendor_acl.php`, shaped like
  `Modules/Brand/config/vendor_acl.php`: two groups, `faqs` (key
  `faqs.show`, name `faqs::app.faqs.faqs` / `faqs::app.faqs.show`) and
  `faq-categories` (key `faq-categories.show`), read-only, with a docblock
  saying the vendor surface is read-only so only `show` is exposed. Reuse the
  **existing** lang keys — do not add new ones.
- `FaqsServiceProvider::registerConfig()` gains a third `mergeConfigFrom`
  into the **`vendor-acl`** key (exact key name — `vendorPermission`'s
  `CheckPermission` resolves against the vendor role, and the config tree
  feeds the permission catalog).
- `Vendor/FaqController`: `$this->middleware(['vendorPermission:faqs.show'])->only(['index', 'show']);`
- `Vendor/FaqCategoryController`: `$this->middleware(['vendorPermission:faq-categories.show'])->only(['index', 'show']);`
- `Modules\VendorAdmin\App\Http\Middleware\CheckPermission` returns **403**
  (both HTTP status and envelope `statusCode`) for an authenticated vendor
  admin lacking the key — assert 403, not 401, in tests.

### 7. REQ-039-004 — error handling

In both Vendor controllers, replace `catch (\Exception $e)` with Brand's
split:

- `catch (ModelNotFoundException $e)` (and the explicit tenant-mismatch
  branch already present) → **404** with the module's not-found message.
- `catch (\Exception $e)` → `Log::error('Faq vendor <action> error: '.$e->getMessage());`
  then **500** with `basemodule::app.something-went-wrong`.

Do not wrap `abort()`-style control flow in the generic catch. Leave the
Admin/Tenant/User controllers' error handling alone (out of scope) — but if
you notice the same pattern on the User surface, note it in the backlog
rather than fixing it.

### 8. Tests (write only — never execute)

Register `<testsuite name="Faqs">` in `phpunit.xml` pointing at
`Modules/Faqs/tests`, adjacent to the existing `Banner` entry (T002).

Files per `tasks.md`:

- `tests/Feature/FaqTenantScopingTest.php` (T005) — Tenant store/update with
  a foreign-tenant `faq_category_id` → **422**; own-tenant category → 2xx;
  Tenant show/update/destroy/toggle on a foreign FAQ → **404** (not 403);
  index never returns another tenant's FAQs; reorder with a foreign id →
  404.
- `tests/Feature/FaqVendorPermissionTest.php` (T012) — vendor admin with an
  approved `tenant_vendors` row + `X-Tenant-ID`: without the permission key →
  **403**; with `VendorRole::PERMISSION_TYPE_ALL` (or the explicit key) →
  **200**; missing/invalid/non-approved `X-Tenant-ID` → **404** with an
  identical body (anti-enumeration). Fixture style: `BrandVendorDualScopingTest`.
- `tests/Feature/FaqControllerTest.php` (T015) — Admin/Tenant CRUD matrix:
  401 unauthenticated, 403 without permission, 422 validation, 200/201 happy
  path, 404 missing. Admin store **with** body `tenant_id`; Tenant store
  **ignoring** a client-supplied `tenant_id` (stamped from the guard).
- Consolidated coverage (T016) — reorder success + `sort_order` rewrite, and
  User-surface read-only scoping (active-only, own tenant only).

Every new test file gets `declare(strict_types=1);` and namespace
`Modules\Faqs\Tests\Feature`. Re-read every assertion against the
implementation before committing.

**Working tree caution:** `master` may carry unrelated dirty files from a
prior session. Preserve them — do **not** commit them onto `039-faqs-audit`.
Stash, leave unstaged, or stop for guidance if they cannot be isolated
safely. `prompt.md` stays uncommitted always.

---

## Scope (do exactly this — nothing more)

| REQ | Priority | Work |
|-----|---|------|
| **REQ-039-001** | P1 (Critical) | Tenant-scope `faq_category_id` validation in Tenant `Store`/`Update` FaqRequest (§4) |
| **REQ-039-002** | P1 (High) | New additive migration for the `updated_by` (and `faq_categories.created_by`) morph columns; `$fillable` verified against schema (§5) |
| **REQ-039-003** | P1 (High) | `config/vendor_acl.php` + provider merge + `vendorPermission:` middleware, **and** the working `ResolveVendorTenantMiddleware` tenant resolution the gating depends on (§3, §6) |
| **REQ-039-004** | P2 (Low) | Vendor-surface 404 vs. logged-500 split (§7) |
| **REQ-039-005** | P2 (Medium) | Write Feature tests + register the `Faqs` suite in `phpunit.xml` (§8) — write only, never run |
| **(deviation)** | P1 (Critical-latent) | Remove the `vendor-api` branch from both services' `resolvedTenantId()` (§2) |

### Clarifications already resolved (do not reopen)

- `updated_by` columns are **added via migration**, not removed from
  `$fillable` — platform-wide `TracksUserActionsTrait` convention.
- `vendor_acl.php` defines **distinct vendor-scoped read-only keys**
  (`faqs.show`, `faq-categories.show`), not reused tenant keys.
- Vendor surface stays **read-only**; it gains gating, not capability.
- Admin cross-tenant capability **unchanged**.

### Hard constraints (do not violate)

- `tenant_id` never from the request body on Tenant/Vendor/User surfaces;
  Admin's validated body `tenant_id` stays.
- Cross-tenant single-record access → **404, never 403**; missing/unapproved
  vendor workspace → **404** with an identical body.
- Missing vendor permission key → **403** (status and envelope agree).
- Layering unchanged: `Controller → *ServiceInterface → *Service →
  *Repository → Model`. Controllers never touch a repository/model directly
  — except the existing `Faq::query()` ownership pre-check in
  `Tenant/FaqController::reorder()`, which is pre-existing and **stays as
  is**.
- **Zero behavior change** to Admin/Tenant CRUD, reorder semantics, export,
  toggle, translations, filters, resources, or route URIs/names — except the
  intentional fixes above.
- Migration is additive with a working `down()`; no other schema change.
- No new packages, no repository interfaces, no new route files.
- `declare(strict_types=1);` on every new PHP file (config files follow the
  existing `config/acl.php` style — no `declare` there, match siblings).
- Do not overwrite unrelated WIP, do not commit secrets or `prompt.md`, do
  not force-push `master`.

### Out of scope

- Vendor write capability, FAQ voting/analytics/search.
- Guest (unauthenticated) storefront access — User surface stays
  `auth:user-api`; note guest/`X-Tenant-ID` alignment with Product/Search as
  a **future** item only.
- Centralizing the duplicated `resolvedTenantId()` helpers into a shared
  trait/scope.
- Fixing sibling modules that still loop `vendor-api` in their own
  `resolvedTenantId()` (Category's Tenant FormRequests still do) — mention in
  the backlog note only.
- Category-relationship redesign; route/resource/response-shape changes.

---

## Phase A — Branch & active feature setup

1. `git status`. Expect possible unrelated dirty files and/or `prompt.md`.
   **Preserve** unrelated WIP (stash with a clear message, or leave unstaged
   on `master` and never add it). Stop for guidance if it cannot be isolated
   safely.
2. Branch from up-to-date `master`:

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 039-faqs-audit 2>/dev/null || git checkout -b 039-faqs-audit
   # if the branch exists but is behind master:
   git merge master
   ```

3. Point the active feature at this spec (it currently points at `038`):

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/039-faqs-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (If unavailable, manually confirm `tasks.md` exists and FEATURE_DIR =
   `specs/039-faqs-audit`.)

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` against `specs/039-faqs-audit/tasks.md`, marking
each task `[X]` as you finish. Order: Setup (T001–T002) → US1 (T003–T005) →
US2 (T006–T007) → US3 (T008–T012) → US4 (T013–T014) → US5 (T015–T016) →
Polish (T017–T019).

Task-level overrides (beyond the Hard overrides):

- **T001** — branch clean of *Faqs* work; unrelated WIP must not travel with
  you.
- **T002** — add `<testsuite name="Faqs">` after the `Banner` entry in
  `phpunit.xml`.
- **T003–T004** — exact rule shape per §4; tenant resolved from `tenant-api`
  only; fail closed.
- **T005, T012, T015, T016** — write per §8; never execute.
- **T006** — migration per §5 (note: `faq_categories` also needs
  `created_by`, which the spec missed). Write it; do not run it.
- **T007** — verification is a **read-through** of `$fillable` vs. the
  post-migration schema plus `TracksUserActionsTrait`'s hooks. No observer
  needs to be created — the trait already handles stamping.
- **T008–T009** — `vendor_acl.php` + `mergeConfigFrom(..., 'vendor-acl')`.
- **T010–T011** — `vendorPermission:` middleware **plus** the
  `ResolveVendorTenantMiddleware` mount and lazy `tenantId()` refactor from
  §3; without it the acceptance criterion cannot hold.
- **T013–T014** — §7; both Vendor controllers.
- **T017** — `./vendor/bin/pint --dirty` (Faqs-touched files only if
  possible; do not "fix" unrelated dirty files).
- **T018** — quickstart scenarios 1–4 are grep/read walkthroughs; scenario 5
  is assertion re-read plus a diff review arguing that CRUD/reorder/export/
  translation paths are untouched. **No test runner, no migrate.**
- **T019** — backlog is **already** `issued` (#414–#432). Do **not** create
  new GitHub issues. Phase D flips the row to `merged`. Mark T019 `[X]` with
  a note that issue creation was previously completed.

### Validation gates (must pass before merge — tests and migrations excluded)

```bash
./vendor/bin/pint --dirty
```

- `rg -n "vendor-api" Modules/Faqs/App` → no `resolvedTenantId()` loop
  includes it; no `->tenant_id` read off a vendor-guard user anywhere.
- `rg -n "vendorPermission" Modules/Faqs/App/Http/Controllers/Vendor` → both
  controllers gated.
- `Modules/Faqs/config/vendor_acl.php` exists and is merged into
  `'vendor-acl'` by `FaqsServiceProvider::registerConfig()`.
- The new migration is additive, has a working `down()`, and sorts after the
  create-table migrations.
- `git diff master -- Modules/Faqs/` shows **only**: the tenant-scoped
  `faq_category_id` rules, the service `vendor-api` removal, the vendor
  middleware/tenant-resolution/permission/error-handling changes, the new
  migration, the new `vendor_acl.php`, and new tests — no route/resource/
  response-shape churn.
- `phpunit.xml` has the `Faqs` suite; `composer.json`/`composer.lock`
  untouched.
- No repository interfaces introduced; every new PHP class file has
  `declare(strict_types=1);`.
- Quickstart 1–4 verified by read/grep; every written test assertion re-read
  against the implementation.
- **No test runner invoked, no migration executed, no packages installed.**

### Commit style on the feature branch

Conventional commits, small and focused, no `Co-Authored-By` trailer:

- `fix(faqs): reject cross-tenant faq_category_id on the tenant surface`
- `fix(faqs): remove dead vendor-api tenant resolution fallback`
- `feat(faqs): add updated_by/created_by morph columns migration`
- `fix(faqs): resolve vendor tenant via ResolveVendorTenantMiddleware`
- `feat(faqs): add vendor acl and gate the vendor surface on permissions`
- `fix(faqs): split vendor-surface 404 from logged 500`
- `test(faqs): cover tenant scoping, vendor gating, and CRUD`
- `chore(test): register the Faqs suite in phpunit.xml`

(Combine adjacent vendor-surface commits if cleaner; do not combine the
Critical tenant-scoping fix with anything else.)

---

## Phase C — Merge into `master`

After Pint is clean and all requirement tasks are done (tests written, not
run; migration written, not applied):

```bash
git push -u origin 039-faqs-audit
git checkout master
git pull origin master
git merge --ff-only 039-faqs-audit
# If FF-only fails: merge/rebase the feature onto updated master carefully,
# re-run Pint only (still no tests), then merge. Do NOT force-push master.
git push origin master
```

If a PR workflow is preferred, `gh pr create` targeting `master` and return
the URL. Restore any stashed unrelated WIP onto `master` afterwards without
committing it unless the human asks.

---

## Phase D — Update `documentation/` and backlog (on `master`)

### 1. `documentation/modules/faqs.md`

Targeted edits (the doc is otherwise accurate — do not rewrite it):

- **Business Rules**: state that a FAQ's `faq_category_id` must belong to the
  same tenant on the Tenant surface (422 otherwise), citing `039-faqs-audit`.
- **Vendor section**: replace "scoped to the vendor's resolved `tenant_id`"
  with the real mechanism — `ResolveVendorTenantMiddleware` validating
  `X-Tenant-ID` against an **approved** `tenant_vendors` row, 404 on
  missing/invalid/unapproved — and add the `vendorPermission:faqs.show` /
  `vendorPermission:faq-categories.show` gating to the Vendor endpoint block.
- **ACL section**: add a `Vendor ACL (config/vendor_acl.php)` block.
- **Database Tables**: add `updated_by_id`/`updated_by_type` to `faqs`, and
  `created_by_*` + `updated_by_*` to `faq_categories`.
- Note that tests are written but were not executed this session.
- Note as **future** (not shipped): guest/`X-Tenant-ID` storefront alignment
  with Product/Search.

### 2. Other `documentation/` touchpoints (only if stale)

- `documentation/README.md` module status matrix — Faqs row, only if wrong.
- `documentation/api-reference.md` — Faqs vendor endpoints: add the
  `X-Tenant-ID` requirement and permission keys if it describes them
  incorrectly. Do not invent endpoints.
- Do not churn planning docs.

### 3. `specs/SPEC-KIT-BACKLOG.md`

Row ~line 64 (`| Faqs | AUDIT | 4 — Promotions & Content | 039-faqs-audit |
issued | ...`): change `issued` → `merged`, preserve issues #414–#432, and
write a note covering:

- merge commit SHA and method;
- what shipped (one line per REQ);
- **deviations / confirmations**: (a) the spec missed that both services'
  `resolvedTenantId()` still looped `vendor-api` — removed, matching Banner
  `038`; (b) the spec framed the Vendor surface as "guarded but ungated"
  when it was in fact **non-functional** (`VendorAdmin.tenant_id` doesn't
  exist), so REQ-039-003 also adopted Brand's `ResolveVendorTenantMiddleware`
  + lazy `tenantId()`; (c) the migration also had to add
  `faq_categories.created_by`, which `data-model.md` omitted; (d) the
  `TracksUserActionsTrait` drift was **live**, not latent;
- explicit: tests written but not executed, migration written but not
  applied (human direction); no repository interfaces; no packages; no route
  or response-shape changes;
- anything left open (Category's Tenant FormRequests still loop `vendor-api`;
  duplicated `resolvedTenantId()` helpers not centralized; Admin-surface
  `faq_category_id` not validated against the submitted `tenant_id`; guest
  storefront alignment);
- branch `039-faqs-audit`.

Append an **Implementation milestone** entry to the Tier checkpoint log
matching the shape of the `030`/`034`–`038` entries. Then mark the remaining
tasks `[X]` in `specs/039-faqs-audit/tasks.md`.

---

## Definition of done

- [ ] REQ-039-001 … REQ-039-005 implemented (tests written not run; migration
      written not applied)
- [ ] Cross-tenant `faq_category_id` rejected with 422 on Tenant store and
      update, failing closed when the tenant can't be resolved
- [ ] No `Modules/Faqs` code path reads `tenant_id` off a vendor-guard user
- [ ] Vendor routes mount `ResolveVendorTenantMiddleware`; both Vendor
      controllers use the lazy `tenantId()` read and 404 on an unresolved
      workspace
- [ ] `config/vendor_acl.php` exists, merged into `vendor-acl`, and both
      Vendor controllers gate on `vendorPermission:`
- [ ] Vendor 404 vs. logged 500 split in place
- [ ] Additive migration adds `faqs.updated_by` + `faq_categories.{created_by,updated_by}`
      with a working `down()`; `$fillable` matches schema on both models
- [ ] `Faqs` testsuite registered in `phpunit.xml`; test files written per §8
      with assertions re-read against the code
- [ ] No repository interfaces; no packages; no route/response-shape churn;
      no test runner or migration executed
- [ ] Pint clean on touched files; `prompt.md` uncommitted; unrelated WIP not
      mixed into Faqs commits
- [ ] `039-faqs-audit` merged and pushed to `master`
- [ ] `documentation/modules/faqs.md` updated per Phase D
- [ ] `SPEC-KIT-BACKLOG.md` row `merged` with real SHA + deviations noted

## Stop conditions

Stop and ask the human if:

- they want the **Admin** surface's `faq_category_id` additionally validated
  against the submitted `tenant_id` (real data-integrity gap, but the spec
  declares the Admin surface out of scope — default: leave it, note in the
  backlog);
- they want the Faqs User surface upgraded to the Product/Search **guest
  `X-Tenant-ID`** pattern (scope expansion beyond the audit);
- `ResolveVendorTenantMiddleware` has moved, changed contract, or is no
  longer the shared pattern in `master`;
- `TracksUserActionsTrait` or the `vendor-acl` config key has changed shape
  such that the prescribed fix would fight a broader in-flight change;
- unrelated dirty work cannot be isolated safely;
- any task appears to require a repository interface, a new package, a
  destructive/data-backfilling migration, running tests, or running
  migrations (skip + confirm);
- GitHub auth/push is unavailable, or the merge would require destructive Git
  operations;
- a change would violate Constitution Principles I, IV, or V.

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary — REQ-039-001 first, then the vendor-surface
   work (tenant resolution → ACL/gating → error handling), then the migration,
   then tests/phpunit;
3. Pint result only — state explicitly that tests were written but **not**
   run and the migration was written but **not** applied, and how each written
   assertion was verified by reading;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. skipped/overridden items (every test-execution and migration step; T019
   issue creation; Admin `faq_category_id` non-expansion; guest storefront
   non-expansion; repository interfaces; packages);
7. decisions taken on flagged ambiguities;
8. remaining risks / observed-but-unfixed items (Category's Tenant
   FormRequests still looping `vendor-api`; duplicated `resolvedTenantId()`
   helpers; Admin category/tenant mismatch; User-surface error handling;
   anything new you find).
