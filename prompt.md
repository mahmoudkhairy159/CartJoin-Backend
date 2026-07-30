# Implement `033-category-audit` (Category Module Compliance Audit)

## Goal

Implement the already-issued Category compliance audit at
`specs/033-category-audit/` using GitHub Spec Kit, merge the work into
`master`, then sync `documentation/` and `specs/SPEC-KIT-BACKLOG.md` so the
rollout tracker reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are already complete
(status: `issued`, GitHub issues #253–#280).

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file test command. Do not treat a
   failing or missing test run as a merge blocker. You may still **write** the
   feature test files listed in `tasks.md` (so the suite exists for a later
   human run) and register `Modules/Category/tests` in `phpunit.xml`, but
   **do not execute them**. Skip any task whose only purpose is “run tests and
   confirm they pass” (T027 / quickstart Scenario 5 step 1 becomes a code
   walkthrough, not a test run).
2. **NEVER implement interfaces for repositories.** Do not create
   `*RepositoryInterface` contracts, do not bind repository interfaces in the
   ServiceProvider, and do not refactor services to type-hint repository
   interfaces. Concrete repositories stay as they are today (**service**
   interfaces only). This matches the post-`024` codebase reality and the Area
   (`023`) skip of optional repository-interface hardening. If a task or issue
   implies repository interfaces, **skip it** and note the skip in the backlog.

Extending the existing concrete `CategoryRepository` (adding
`findOneByIdForTenant()`, tenant-scoping `toggleIsActive()`, fixing
`listForDropdown()`) is **required** — that is not a repository interface.
Extending `CategoryServiceInterface` (a *service* contract) is also required and
explicitly allowed — see the layering rule in REQ-033-001 below.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes other docs on conflict
   (Principle I Tenant Isolation Mandate + Principle III Convention Over Invention
   are the primary drivers; no Principle IV RBAC gap was found)
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/033-category-audit/spec.md`
   - `specs/033-category-audit/plan.md`
   - `specs/033-category-audit/research.md`
   - `specs/033-category-audit/data-model.md`
   - `specs/033-category-audit/contracts/api-contracts.md`
   - `specs/033-category-audit/tasks.md`
   - `specs/033-category-audit/quickstart.md`
   - `specs/033-category-audit/checklists/requirements.md`
5. Module docs: `documentation/modules/category.md`
6. Sibling precedents (reuse — do not reinvent):
   - `Modules/Shipping` — `findOneForTenant()` / `listForTenant()` / `updateForTenant()`
     naming precedent for tenant-scoped service+repository methods
   - `Modules/Settings` — `findForTenant()` / `createForTenant()` / `updateForTenant()`
     repository precedent (most recently merged module, closest to house style)
   - `specs/027-tenant-audit` — `requireTenantOwnership()` / 404-not-403 contract
     (Category’s Tenant controller already uses this; REQ-033-001 centralizes it)
   - `Modules/Faqs`, `Modules/Currency`, `Modules/Tenant` — `Base{Entity}Resource`
     precedent (note: those are **per-surface** bases; see REQ-033-004 decision)
   - `Modules/Settings/tests`, `Modules/Area/tests` — feature-test shape to mirror
   - Completed AUDIT merge rows in `specs/SPEC-KIT-BACKLOG.md` (`025`–`032`)

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before changing behavior. Use Context7 with those versions if
framework behavior needs verification. If Context7 fails, stop and report —
do not guess.

---

## Ground truth: what the Category module actually looks like today

Verify each of these before editing (they were true at the time this prompt was
written; the code is authoritative if it has moved).

**Layer base classes (BaseModule, not Prettus directly):**

- `CategoryRepository extends Modules\BaseModule\App\Repositories\CustomBaseRepository`
- `CategoryService extends Modules\BaseModule\App\Services\BaseService implements CategoryServiceInterface`
- `CategoryServiceInterface extends Modules\BaseModule\App\Contracts\BaseServiceInterface`
- Base signature to mirror:
  `BaseServiceInterface::findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): Model`

**Controllers are not uniform — this matters:**

| Surface | Class | Base | Single-record path today |
|---|---|---|---|
| Admin | `Http/Controllers/Admin/CategoryController` | `BaseModule\...\BaseController` | `handleShow()` / `handleUpdate()` hooks, no tenant check (platform-wide, correct) |
| Tenant | `Http/Controllers/Tenant/CategoryController` | `BaseModule\...\BaseController` | `requireTenantOwnership($id)` → `findOneById()` + manual `tenant_id` compare, throws `\Exception` → `handleNotFoundException()` |
| Vendor | `Http/Controllers/Vendor/CategoryController` | plain `App\Http\Controllers\Controller` + `ApiResponseTrait` | `show()` does `findOneById()` then `if (! $category->is_active \|\| tenant mismatch) → 404` |
| User | `Http/Controllers/User/CategoryController` | plain `App\Http\Controllers\Controller` + `ApiResponseTrait` | same as Vendor |

**Resource namespace casing is lowercase `resources`** —
`Modules\Category\App\resources\{Admin,Tenant,Vendor,User}\Category\CategoryResource`.
PSR-4 maps `App/`, so keep the exact existing casing. Existing resource files
have **no** `declare(strict_types=1);` — match the file you are editing rather
than churning unrelated lines; new files should follow the sibling they mirror.

**Model facts:** `Category` has **no `depth` column** and no closure table.
Hierarchy is adjacency-list via `parent()` / `children()` /
`childrenRecursive()` / `activeChildrenRecursive()`. Translations via
`astrotomic` (`translations()` HasMany + `$translatedAttributes`).

**Tests:** `Modules/Category/tests/{Feature,Unit}` exist but are **empty**, and
there is **no** `Modules/Category/Database/Factories/CategoryFactory.php`.
`phpunit.xml` currently registers suites up to `Settings` — no `Category` suite.

**Working tree at time of writing:** `CLAUDE.md` and `prompt.md` are modified.
Treat both as unrelated WIP (Phase A).

---

## Scope (do exactly this — nothing more)

Category CRUD, tree, translations, slug uniqueness per `(tenant_id, locale, slug)`,
ACL registries, Vendor/User read-only surfaces, and cross-tenant 404 behavior via
per-controller checks are already correct. This audit closes repository-level
tenant scoping centralization, admin cross-tenant `parent_id` validation, the
unenforced 5-level nesting rule, `BaseCategoryResource` consolidation, dead
`listForDropdown()` cleanup, and baseline coverage.

| REQ | Work |
|-----|------|
| **REQ-033-001** (HIGH) | `CategoryRepository::findOneByIdForTenant()` + tenant-scoped `toggleIsActive()`; exposed on `CategoryServiceInterface`; Tenant/Vendor/User controllers stop doing manual `tenant_id` comparisons. Cross-tenant → **404** |
| **REQ-033-002** (HIGH) | Admin `StoreCategoryRequest` / `UpdateCategoryRequest`: `parent_id` `exists` rule constrained by the owning `tenant_id`. Cross-tenant parent → **422** |
| **REQ-033-003** (MEDIUM) | Enforce max nesting depth **5** in `CategoryService` create/update: reject if `parent_depth + subtree_depth > 5`. Over-limit create or move → **422** |
| **REQ-033-004** (MEDIUM) | Introduce `BaseCategoryResource`; Admin/Tenant/Vendor/User `CategoryResource` extend/compose it. Response shape **unchanged** |
| **REQ-033-005** (LOW) | Fix `listForDropdown()` (eager-load `translations`, select the columns each surface needs) and wire Admin/Tenant `listDropdown()` to it instead of `getAll()` (do **not** remove the method) |
| **REQ-033-006** (MEDIUM) | Write Feature tests + register `Modules/Category/tests` in `phpunit.xml` — **write only, never run** |

### Clarifications already resolved (do not reopen)

- Nesting check on move considers the **deepest descendant** under the moved
  node: `new_parent_depth + subtree_max_depth > 5` → reject (not only the moved
  node’s own depth).
- `listForDropdown()` is **fixed and adopted**, not removed.
- No new migration; no adjacency-list → closure-table rewrite; no `depth` column.
- Vendor/User remain read-only / guard-only (no ACL keys) — confirmed correct.
- Slug uniqueness already correct — do not change.
- Admin is platform-wide: Admin single-record reads and `toggleIsActive` stay
  **unscoped**. Only `tenant-api` / `vendor-api` / `user-api` get tenant scoping.

### Hard constraints (do not violate)

- **Zero behavior regression** for already-correct CRUD, tree, translation,
  export, and toggle-active across Admin/Tenant/Vendor/User
- `tenant_id` never from the request body for Tenant/Vendor/User — resolved
  context only (`Auth::guard($guard)->user()->tenant_id`)
- Cross-tenant category access → **404, not 403**
- Cross-tenant admin `parent_id` → **422**, not silent accept
- Keep layering: `Controller → ServiceInterface → Service → Repository → Model`
  (concrete repositories; **no** repository interfaces; **controllers never
  touch the repository directly**)
- Follow module conventions (`ApiResponseTrait`, Form Requests overriding
  `failedValidation()` via `BaseFormRequest`, API Resources, eloquentfilter,
  `declare(strict_types=1)` on new PHP files)
- Do **not** redesign the hierarchy model (adjacency list stays)
- Do **not** invent ACL keys for Vendor/User surfaces
- Every new user-facing string needs a key in **both** `Modules/Category/lang/en/app.php`
  and `Modules/Category/lang/ar/app.php`
- Do not modify unrelated modules; do not overwrite unrelated WIP
- Do not commit secrets, force-push `master`, or rewrite unrelated history

### Out of scope

- Closure table / nested set migration, or adding a `depth` column
- Changing Vendor/User read-only guard-only design
- Changing slug-uniqueness rules
- Creating or binding any `*RepositoryInterface`
- Brand / Product module work (034 / 035) — only leave Category’s lookup pattern
  clean for them to reuse later

---

## Phase A — Branch & active feature setup

1. Inspect `git status`. `CLAUDE.md` and `prompt.md` are expected to be dirty and
   are **unrelated to this audit** — do not include them in audit commits (stash
   them, or commit only explicitly-listed audit paths). Preserve any other
   unrelated WIP; stop for human guidance if it cannot be isolated safely. Never
   discard or reset unrelated work.
2. Check out / create branch `033-category-audit` from up-to-date `master`:

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 033-category-audit 2>/dev/null || git checkout -b 033-category-audit
   # if branch exists but is behind master:
   git merge master   # prefer FF into the feature branch; resolve carefully
   ```

3. Point the active feature at this spec:

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/033-category-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (Git Bash / WSL is fine on Windows. If the script is unavailable, manually
   confirm `tasks.md` exists and FEATURE_DIR = `specs/033-category-audit`.)

5. Read `specs/033-category-audit/checklists/requirements.md`. If incomplete,
   ask whether to proceed; do not invent checklist completions.

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` (follow `.cursor/commands/speckit.implement.md` /
`.claude/commands/speckit.implement.md`) against
`specs/033-category-audit/tasks.md`.

### Task execution order

Follow phases in `tasks.md`. Mark each task `[X]` as you finish it.
**Skip repository-interface work.** **Never run tests.**

1. **Setup** — T001 (branch/tree); T002 (register `Modules/Category/tests` in
   `phpunit.xml` only — do not run the suite)
2. **US1 HIGH** — T003–T007. **Write** T008 `CategoryTenantScopingTest.php`; do not execute.
3. **US2 HIGH** — T009–T010. **Write** T011 cross-tenant parent rejection cases; do not execute.
4. **US3 MEDIUM** — T012–T013 (sequence after US1 to avoid `CategoryService` churn).
   **Write** T014 `CategoryTreeTest.php` depth cases; do not execute.
5. **US4 MEDIUM** — T015–T019. T020 becomes a **field-by-field diff of the old vs
   new `toArray()` output per surface**, done by code inspection — not a test run.
6. **US5 LOW** — T021–T022
7. **US6 MEDIUM** — T023–T025 **write** CRUD/tree/toggle/read-only coverage; do not execute
8. **Polish** — T026 Pint on touched Category files; T027 walk `quickstart.md`
   scenarios 1–5 against the code (no test runner); T028 is already satisfied
   (`issued`, #253–#280) — Phase D flips the backlog to `merged` (do **not**
   recreate GitHub issues)

---

### REQ-033-001 — Repository-level tenant scoping (T003–T008)

**Layering correction to `tasks.md`:** T005–T007 say “controllers use
`findOneByIdForTenant()`”. Controllers must **not** call the repository. Add the
method to the repository **and** surface it through the service:

- `CategoryRepository::findOneByIdForTenant(int $id, int $tenantId, array $with = [], array $selected = [], array $withCount = []): Model`
  — query `where('id', $id)->where('tenant_id', $tenantId)` and `firstOrFail()`
  so a wrong tenant is indistinguishable from a missing record.
- `CategoryService::findOneByIdForTenant(...)` delegating to the repository, and
  the same signature declared on `CategoryServiceInterface`.
- `CategoryRepository::toggleIsActive(int $id, ?int $tenantId = null): bool` —
  when `$tenantId !== null`, resolve via the tenant-scoped query (so cross-tenant
  throws `ModelNotFoundException`); when `null`, current unscoped Admin behavior
  is unchanged. Mirror the optional param on `CategoryService::toggleIsActive()`
  and `CategoryServiceInterface`.

Per surface:

- **Tenant** — reimplement `requireTenantOwnership()` (or replace its call sites)
  in terms of `findOneByIdForTenant()`, keeping the existing
  `\Exception` → `handleNotFoundException()` flow and the
  `category::app.categories.not-found` message so response bodies don’t change.
  `toggleIsActive()` passes the resolved tenant id.
- **Vendor / User** — `show()` uses `findOneByIdForTenant($id, $this->resolvedTenantId(), with: ['translations'])`
  and **keeps the existing `is_active` gate** (inactive category still → 404 for
  these surfaces). Catch `ModelNotFoundException`/`Exception` → existing 404
  `errorResponse` shape.
- **Admin** — unchanged.

Cross-tenant → **404** on every scoped surface; no 403, no 500.

### REQ-033-002 — Cross-tenant `parent_id` (T009–T011)

- `StoreCategoryRequest`: `tenant_id` is a required, validated input and is
  already read into `$tenantId` (currently unused in `rules()`). Change
  `parent_id` to
  `Rule::exists('categories', 'id')->where('tenant_id', $tenantId)`.
- `UpdateCategoryRequest`: **`tenant_id` is not part of the update payload** —
  do not read it from the request. Resolve the owning tenant from the category
  being updated (`$this->route('category')`), and **preserve the existing cycle
  guard**:
  `Rule::exists('categories', 'id')->where('tenant_id', $tenantId)->whereNot('id', $categoryId)`.
  If the category id does not resolve, fail validation rather than silently
  dropping the constraint.
- While you are in `UpdateCategoryRequest`, note that `withValidator()` also
  reads `$this->integer('tenant_id')` for slug uniqueness — same latent problem.
  Fixing it to use the category’s own tenant is **in scope only if it is a
  one-line change consistent with the above**; otherwise report it and leave it.

### REQ-033-003 — Nesting depth 5 (T012–T014)

- Depth semantics: a root category is **level 1**; the deepest allowed leaf is
  **level 5**.
- No `depth` column exists — compute ancestor depth by walking `parent` (bounded
  loop, guard against cycles) and subtree depth from `childrenRecursive()`.
- Rule: `parent_level + 1 + subtree_depth_below_node > 5` → reject. On create,
  `subtree_depth_below_node = 0`. On update/move, use the moved node’s deepest
  descendant.
- Reject by throwing
  `Illuminate\Validation\ValidationException::withMessages(['parent_id' => __('category::app.categories.max-nesting-depth-exceeded')])`
  so the response is a **422 in the project envelope** — not a raw `\Exception`
  (which the base controller would surface as 404/500).
- Add `max-nesting-depth-exceeded` to `lang/en/app.php` **and** `lang/ar/app.php`.

### REQ-033-004 — `BaseCategoryResource` (T015–T020)

**Known conflict, resolved:** every existing `Base{Entity}Resource` in this repo
(Faqs, Currency, Tenant, Settings) is **per-surface**, colocated with that
surface’s resource. `tasks.md` T015 asks instead for a **single shared**
`Modules/Category/App/resources/BaseCategoryResource.php` used by all four
surfaces. **Follow `tasks.md`** (the spec is the newer, deliberate decision) and
record the deviation from the per-surface precedent in
`documentation/modules/category.md`. If implementing it reveals that a single
base cannot serve all four without inventing a new public contract, stop and ask.

- The shared base holds only the genuinely common fields:
  `id`, `parent_id`, `name`, `slug`, `description`, `image_url`, `icon_url`,
  `sort_order`.
- Surface-specific extras stay in the surface resource: Admin/Tenant add
  `tenant_id`, `image`, `icon`, `meta_title`, `meta_description`, `is_active`,
  timestamps, `parent`, `tenant`, `created_by`, `updated_by`, `translations`;
  User/Vendor keep their reduced field set.
- **`children` must stay surface-specific.** Admin/Tenant render
  `childrenRecursive` with an `activeChildrenRecursive` fallback; User/Vendor do
  the inverse. Recursion must resolve to the *surface* resource class, not the
  base — verify `static::collection(...)` still binds to the subclass.
- Field-for-field output equivalence is the acceptance bar (key order is not a
  contract, but preserve it where it costs nothing).

### REQ-033-005 — `listForDropdown()` (T021–T022)

- Current method selects `categories.id, image, icon, sort_order, is_active,
  created_at`, has **no** `->with('translations')`, and is called by nobody.
- Fix: eager-load `translations`, and include the columns the dropdown resources
  actually read — Admin’s `listDropdown()` currently selects `tenant_id` as well.
  Check `resources/{Admin,Tenant}/Category/CategoryDropdownResource.php` and make
  the selected columns a superset of what those resources touch.
- Wire `Admin\CategoryController::listDropdown()` and
  `Tenant\CategoryController::listDropdown()` to call it, preserving the existing
  `AdminDropdown::perPageFromRequestDefault(10)` per-page resolution, the filters
  each surface passes (Tenant forces `tenantId` from the guard), and the
  `CategoryDropdownCollection` response wrapper.

### REQ-033-006 — Tests (write only) (T002, T008, T011, T014, T023–T025)

- Add a `<testsuite name="Category">` entry pointing at `Modules/Category/tests`
  in `phpunit.xml`, matching the existing `Settings` / `Vendor` entries.
- `Modules/Category/tests/{Feature,Unit}` exist but are empty. Mirror the shape of
  `Modules/Settings/tests` and `Modules/Area/tests` (namespacing, `RefreshDatabase`,
  guard/JWT auth helpers, tenant + permission setup).
- There is **no** `CategoryFactory`. Either add
  `Modules/Category/Database/Factories/CategoryFactory.php` (with the
  translations relation handled) or build fixtures inline — pick whichever
  matches the sibling test modules, and state which you chose.
- Files to write: `CategoryTenantScopingTest.php`, `CategoryControllerTest.php`,
  `CategoryTreeTest.php`. Cover 401 / 403 / 422 / 200 / 201 / 404, cross-tenant
  404s, cross-tenant `parent_id` 422, depth 5 accepted / 6 rejected / over-limit
  subtree move rejected, toggle-is-active scoping, and Vendor/User read-only.
- **Write them correctly and completely, but never execute them.**

### Validation gates (must pass before merge — tests excluded)

```bash
./vendor/bin/pint --dirty
```

- Confirm by code inspection: quickstart scenarios 1–4; Scenario 5 by reviewing
  CRUD / tree / export / toggle paths for regressions.
- Tenant/Vendor/User single-record paths go through `findOneByIdForTenant` **via
  the service**, and no controller references `CategoryRepository`.
- `toggleIsActive` is tenant-scoped for scoped guards, unscoped for Admin.
- Admin `parent_id` rules are tenant-constrained on both Store and Update, and
  Update still blocks self-parenting.
- Depth math uses `parent_level + subtree_depth` and raises a 422 via
  `ValidationException`, with `en` + `ar` lang keys present.
- `listForDropdown()` eager-loads `translations`, selects every column the
  dropdown resources read, and is wired on Admin + Tenant.
- Four surfaces compose/extend `BaseCategoryResource` with unchanged fields and
  correct recursive `children` binding.
- `phpunit.xml` has a `Category` suite; test files exist.
- **Do not** run `php artisan test` or PHPUnit in any form.

### Commit style on the feature branch

Conventional commits, small and focused, explaining why:

- `fix(category): centralize tenant-scoped category lookup in repository`
- `fix(category): reject cross-tenant parent_id on admin create/update`
- `fix(category): enforce 5-level nesting depth on create/update`
- `refactor(category): extract BaseCategoryResource for four surfaces`
- `fix(category): eager-load translations in listForDropdown and adopt it`
- `test(category): add tenant scoping, parent, tree, and CRUD coverage`
- `docs(category): document repository scoping and nesting enforcement`

No `Co-Authored-By` trailer. Do not commit secrets (`.env`, credentials) or the
unrelated `CLAUDE.md` / `prompt.md` changes. Obtain human approval before
committing if repository workflow rules require it.

---

## Phase C — Merge into `master`

After Pint is clean and High/Medium/Low implementation tasks are done
(tests written but **not** run):

1. Push the feature branch if a remote is used:

   ```bash
   git push -u origin 033-category-audit
   ```

2. Merge into `master` (FF preferred; `--no-ff` acceptable to match recent
   Tier 2/3 audits):

   ```bash
   git checkout master
   git pull origin master
   git merge --ff-only 033-category-audit
   # If FF-only fails: merge/rebase the feature onto updated master carefully,
   # re-run Pint only (still no tests), then merge. Do NOT force-push master.
   git push origin master
   ```

3. Optionally delete the remote feature branch after a successful merge.

If a PR workflow is preferred, open a PR with `gh pr create` targeting `master`
and return the URL. Do not block on inventing a local test run.

---

## Phase D — Update `documentation/` and backlog (on `master`)

Do this **after** the code merge lands on `master` (same commit or an immediate
follow-up commit on `master`).

### 1. `documentation/modules/category.md`

At minimum, document:

- Single-record reads/toggle for Tenant/Vendor/User are **repository-scoped** via
  `findOneByIdForTenant`, exposed on `CategoryServiceInterface` (controllers still
  never touch the repository); Admin stays platform-wide
- Admin `parent_id` must belong to the same tenant (422 on cross-tenant); Update
  resolves the tenant from the category, not the payload
- Nesting depth max **5** (root = level 1), including deepest-descendant math on
  subtree moves, enforced as a 422 `ValidationException`
- `BaseCategoryResource` shared by four surfaces — and the explicit note that this
  deviates from the per-surface `Base{Entity}Resource` precedent in Faqs/Tenant/Currency
- `listForDropdown()` eager-loads translations and backs Admin/Tenant dropdowns
- Test suite registered in `phpunit.xml`; tests written but not yet executed
- Note spec `033-category-audit` implemented & merged; bump code-verified date

### 2. Other `documentation/` touchpoints (only if stale)

Fix **only real contradictions** introduced or left false by this audit:

- `documentation/business-rules.md` — nesting-depth rule now enforced in code
- `documentation/multitenancy.md` — parent same-tenant / repository scoping if stale
- `documentation/README.md` / matrix — only if Category notes contradict
- `documentation/api-reference.md` — only if parent/depth validation contradicts
  the live surface
- Prefer not to churn planning docs unless they actively mislead implementers

### 3. `specs/SPEC-KIT-BACKLOG.md`

The Category row is at roughly line 57 (`| Category | AUDIT | 3 — Catalog |
033-category-audit | issued | ... |`). Change `issued` → `merged`, preserve
issues #253–#280, and write an accurate note containing:

- merge commit SHA and merge method (FF / `--no-ff`)
- High: repository-level tenant scoping (`findOneByIdForTenant` + scoped toggle)
- High: Admin cross-tenant `parent_id` → 422
- Medium: 5-level nesting enforcement (deepest-descendant math, 422)
- Medium: `BaseCategoryResource` consolidation (+ precedent deviation)
- Medium: Feature tests written + `phpunit.xml` suite registered
- Low: `listForDropdown` fixed + adopted
- Explicit: **tests were written/registered but not executed** (human direction)
- Explicit: **no repository interfaces added** (human direction)
- Branch `033-category-audit`

Also append a short **Implementation milestone** entry to the Tier checkpoint log
(same shape as prior catalog/audit milestones).

Use this shape, replacing placeholders with verified facts:

```text
Implemented & merged to `master` (commit `<sha>`, `<merge-method>`). Closes
REQ-033-001..006 with zero behavior regression for already-correct Category
CRUD / tree / translations / export / toggle. HIGH: Tenant/Vendor/User
single-record paths use `CategoryRepository::findOneByIdForTenant` via
`CategoryServiceInterface` (404 cross-tenant); `toggleIsActive` tenant-scoped
for scoped guards, unscoped for Admin. HIGH: Admin `parent_id` exists rule
constrained by `tenant_id` on Store and Update (422 cross-tenant, self-parent
guard retained). MEDIUM: 5-level nesting enforced via
`parent_level + subtree_depth` as a 422 ValidationException;
`BaseCategoryResource` shared across four surfaces (deviates from per-surface
Base resource precedent, documented); Feature tests written and `phpunit.xml`
`Category` suite registered but **not executed** (human override). LOW:
`listForDropdown` eager-loads translations and is adopted by Admin/Tenant
dropdown endpoints. No repository interfaces added (human override). Branch
`033-category-audit`. Issues #253–#280 retained for history.
```

Mark relevant tasks `[X]` once the backlog update is complete (T028’s intent is
satisfied by the existing `issued` issues; Phase D’s `merged` status completes
the tracker).

---

## Definition of done

- [ ] REQ-033-001 through REQ-033-006 implemented (tests written, not run)
- [ ] No repository interfaces created or bound; no controller calls a repository
- [ ] No test runner invoked at any point
- [ ] Pint clean on touched PHP files
- [ ] Repository tenant scoping + service exposure + parent validation + nesting
      depth (422) + `BaseCategoryResource` + `listForDropdown` adoption landed
- [ ] New lang keys present in both `en` and `ar`
- [ ] `Category` test suite registered in `phpunit.xml`; test files written
- [ ] `033-category-audit` merged and pushed to `master`
- [ ] `documentation/modules/category.md` (+ related stale docs) updated
- [ ] `SPEC-KIT-BACKLOG.md` status `merged` with real SHA + overrides noted
- [ ] No unrelated work (`CLAUDE.md`, `prompt.md`) or secrets included

## Stop conditions

Stop and ask the human if:

- unrelated dirty work cannot be isolated safely;
- a proposed change would violate Constitution Principles I, II, or IV;
- GitHub authentication or push permission is unavailable;
- the merge would require destructive Git operations;
- any task appears to require creating a repository interface (skip + confirm);
- a single shared `BaseCategoryResource` cannot serve all four surfaces without
  inventing a new public contract (per-surface bases would then be the fallback);
- Admin toggle-active or Admin single-record semantics would have to change;
- the depth rule’s root-level convention (root = level 1) contradicts something
  authoritative in `documentation/business-rules.md`.

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary (repository + service scoping and parent
   validation first);
3. Pint result only — state explicitly that tests were **not** run;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. skipped items (repository interfaces; every test-execution task);
7. decisions taken on the flagged ambiguities (`BaseCategoryResource` placement,
   `UpdateCategoryRequest.withValidator` tenant source, factory vs. inline
   fixtures);
8. any remaining risks or blockers.
