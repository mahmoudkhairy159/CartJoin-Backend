# Implement `034-brand-audit` (Brand Module Compliance Audit)

## Goal

Implement the already-issued Brand compliance audit at `specs/034-brand-audit/`
using GitHub Spec Kit, merge the work into `master`, then sync `documentation/`
and `specs/SPEC-KIT-BACKLOG.md` so the rollout tracker reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are already complete
(status: `issued`, GitHub issues #281–#301).

This audit carries the rollout's **third Critical / NON-NEGOTIABLE Principle IV
finding**: the Vendor Brand surface is not merely insecure, it is *non-functional*
today — it resolves tenant scope from `VendorAdmin.tenant_id`, an attribute that
does not exist, so `index()` returns an empty list and `show()` 404s for every
record. REQ-034-001 is the mandatory task; nothing merges without it.

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file test command. Do not treat a
   failing or missing test run as a merge blocker. You may still **write** the
   feature test files listed in `tasks.md` and register `Modules/Brand/tests` in
   `phpunit.xml`, but **do not execute them**. Any task whose only purpose is
   “run tests and confirm they pass” (T020 / quickstart Scenario 5 step 1)
   becomes a code walkthrough, not a test run.
2. **NEVER implement interfaces for repositories.** Do not create
   `*RepositoryInterface` contracts, do not bind repository interfaces in the
   ServiceProvider, and do not refactor services to type-hint repository
   interfaces. Concrete repositories stay as they are (**service** interfaces
   only) — matching post-`024` reality and every audit since. If a task or issue
   implies repository interfaces, **skip it** and note the skip in the backlog.

Extending the concrete `BrandRepository` or the `BrandServiceInterface` service
contract is allowed and may be required.

**Read the `030-vendor-audit` post-merge review note in
`specs/SPEC-KIT-BACKLOG.md` (line ~54) before writing any Vendor-surface code.**
Running that module's never-executed suite later surfaced four real bugs the
“tests written but not run” override had hidden. Two of them are directly
relevant here and are called out in REQ-034-001 below. Treat the no-test override
as a reason for *more* care in code review, not less.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes other docs on
   conflict. Principle IV (Layered Guards and RBAC, **NON-NEGOTIABLE**) is the
   primary driver; Principle I (Tenant Isolation) drives REQ-034-002.
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/034-brand-audit/spec.md`
   - `specs/034-brand-audit/plan.md`
   - `specs/034-brand-audit/research.md`
   - `specs/034-brand-audit/data-model.md`
   - `specs/034-brand-audit/contracts/api-contracts.md`
   - `specs/034-brand-audit/tasks.md`
   - `specs/034-brand-audit/quickstart.md`
   - `specs/034-brand-audit/checklists/requirements.md` (all items already `[x]`)
5. Module docs: `documentation/modules/brand.md`,
   `documentation/multitenancy.md` (“Vendor Multi-Tenancy Special Case”)
6. Live precedents in `master` (reuse — do not reinvent):
   - **`Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php`**
     — already merged (`030-vendor-audit`, commit `c64ccff`). This is the fix.
   - **`Modules/Settings/App/Providers/RouteServiceProvider.php`** — shows exactly
     how a non-Vendor module mounts that middleware on its `vendor-api` group.
   - **`Modules/Settings/App/Http/Controllers/Vendor/SettingController.php`** —
     shows the correct lazy `tenantId()` / `vendorId()` accessor shape.
   - **`Modules/Category/App/resources/BaseCategoryResource.php`** +
     `Admin/Category/CategoryResource.php` — the `baseFields()` + `array_merge()`
     shared-base pattern merged last session by `033-category-audit`.
   - `Modules/Vendor/tests/Feature/VendorPortalDualScopingTest.php`,
     `Modules/Settings/tests/Feature/VendorSettingsControllerTest.php` — the
     dual-scoping test shape to mirror.
   - Completed AUDIT merge rows in `specs/SPEC-KIT-BACKLOG.md` (`025`–`033`)

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before changing behavior. Use Context7 with those versions if
framework behavior needs verification (particularly
`cviebrock/eloquent-sluggable ^12.0` for REQ-034-002). If Context7 fails, stop
and report — do not guess.

---

## Ground truth: what `Modules/Brand` actually looks like today

Verify each before editing; the code is authoritative if it has moved.

**Layering (identical to Category):**

- `BrandRepository extends Modules\BaseModule\App\Repositories\CustomBaseRepository`
- `BrandService extends BaseService implements BrandServiceInterface`
- `BrandServiceInterface extends Modules\BaseModule\App\Contracts\BaseServiceInterface`
- Admin/Tenant controllers extend BaseModule's `BaseController`; **Vendor and
  User controllers are plain `App\Http\Controllers\Controller` + `ApiResponseTrait`**.
- Resource namespace casing is lowercase `resources`:
  `Modules\Brand\App\resources\{Admin,Tenant,Vendor,User}\Brand\BrandResource`.
  Existing resource files have **no** `declare(strict_types=1);` — match the file
  you are editing; new files follow the sibling they mirror.

**The Critical bug, verbatim** (`App/Http/Controllers/Vendor/BrandController.php`):

```php
protected function resolvedTenantId(): int
{
    $tenantId = Auth::guard($this->guard)->user()?->tenant_id;   // VendorAdmin has no tenant_id
    abort_if($tenantId === null, 401);
    return (int) $tenantId;
}
```

`index()` filters on that value; `show()` compares
`(int) $brand->tenant_id !== $this->resolvedTenantId()`. Both are dead ends today.
`Modules/Brand/App/Providers/RouteServiceProvider.php::mapVendorApiRoutes()`
currently mounts only `'api'` — no tenant middleware.

**Slug generation — read this before touching REQ-034-002:**

- **No surface ever accepts a `slug` input.** `{Admin,Tenant}/Brand/{Store,Update}BrandRequest`
  validate `{locale}.name` and `{locale}.description` only.
- `BrandTranslation` uses `cviebrock/eloquent-sluggable` with
  `'source' => ['name', 'id']`. At create time `id` is still null, so the slug
  derives from `name` alone.
- Root `config/sluggable.php` defaults: **`'unique' => true`** (globally, across
  the whole `brand_translations` table) and **`'onUpdate' => false`**.
- Net effect today: a same-tenant duplicate slug is silently suffixed (`acme-2`)
  rather than rejected, **and a different tenant also cannot reuse `acme`** — the
  inverse of the constitution's per-tenant rule. Slugs are never regenerated on
  update.
- `brand_translations` has `unique(['brand_id','locale'])`, an index on `locale`
  and on `brand_id`, and **no `tenant_id` column** — tenant lives on `brands`.

**Vendor ACL:** `Modules/Brand/config/vendor_acl.php` declares `brands.show`, but
`Vendor\BrandController` applies **no** `vendorPermission:` middleware — a
declared-but-unenforced key. See “Observed, out of scope unless you confirm”.

**Tests:** `Modules/Brand/tests/{Feature,Unit}` contain only `.gitkeep`. There is
**no** `Modules/Brand/Database/Factories/BrandFactory.php`. `phpunit.xml`
registers suites through `Category` (added last session) — no `Brand` suite.

**Working tree:** clean at `d56774c` (the `033-category-audit` docs commit).

---

## Scope (do exactly this — nothing more)

Admin/Tenant/User surfaces are correctly layered and scoped; `tenant_id` is never
trusted from the body on scoped guards; cross-tenant access already 404s via
`requireTenantOwnership()`; FormRequests correctly override `failedValidation()`
through `BaseFormRequest`; ACL registries match routes; migrations have working
`down()`s; translations are eager-loaded.

| REQ | Severity | Work |
|-----|---|------|
| **REQ-034-001** | **CRITICAL** | Vendor Brand surface dual-scopes via `X-Tenant-ID` + `approved` `tenant_vendors`, using the **existing shared middleware**. Missing/invalid/non-approved → **404** |
| **REQ-034-002** | HIGH | Brand slugs unique per `(tenant_id, locale, slug)`; the same slug must remain **allowed** across different tenants |
| **REQ-034-003** | LOW | `BaseBrandResource` shared by the four surface `BrandResource` classes; response shape unchanged |
| **REQ-034-004** | LOW | `Vendor\BrandController::show()` stops collapsing genuine errors into 404 |
| **REQ-034-005** | MEDIUM | Feature tests + `Brand` suite in `phpunit.xml` — **write only, never run** |

### Clarifications already resolved (do not reopen)

- A vendor omitting `X-Tenant-ID` gets **404**, not a default-tenant guess.
- Non-approved / pending / suspended / rejected / nonexistent relationships are
  **indistinguishable** from each other and from “no such brand” (anti-enumeration).
- No `tenant_id` column is added to `VendorAdmin` — a vendor admin's active tenant
  is a per-request workspace choice, not a stored attribute.
- No `tenant_id` denormalization onto `brand_translations`.
- No fix to the shared `app/Traits/ResolvesTenantContext.php` (same root-cause bug
  affecting Shipping/Inventory/Pricing) — separately flagged, out of scope here.
- Admin/Tenant/User scoping is already correct — do not touch it.

### Hard constraints (do not violate)

- **Zero behavior regression** for Admin/Tenant/User CRUD, dropdown, export, and
  toggle-active. The Vendor surface has no working behavior to preserve.
- `tenant_id` never from the request body on any scoped guard.
- Cross-tenant / unapproved-workspace access → **404, never 403**.
- Keep layering: `Controller → ServiceInterface → Service → Repository → Model`
  (concrete repositories; **no** repository interfaces; controllers never touch a
  repository directly).
- Module conventions: `ApiResponseTrait`, `BaseFormRequest`, API Resources,
  eloquentfilter, `declare(strict_types=1)` on new PHP files.
- Any new user-facing string needs a key in **both** `Modules/Brand/lang/en/app.php`
  and `Modules/Brand/lang/ar/app.php`.
- Do not modify unrelated modules (`Modules/Vendor`'s middleware is **consumed**,
  not edited), do not overwrite unrelated WIP, do not commit secrets, do not
  force-push `master` or rewrite unrelated history.

### Out of scope

- `app/Traits/ResolvesTenantContext.php` and its Shipping/Inventory/Pricing callers
- Any change to Admin/Tenant/User tenant scoping
- Schema changes (no migration for this audit)
- Redesigning the sluggable/translation mechanism beyond scoping its uniqueness
- Product module work (035) — only leave Brand's vendor-resolution pattern clean
  for it to cite as precedent

---

## Phase A — Branch & active feature setup

1. `git status`. The tree was clean at `d56774c`; preserve any WIP you find, and
   stop for human guidance if it cannot be isolated safely. Never discard or
   reset unrelated work.
2. Branch from up-to-date `master`:

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 034-brand-audit 2>/dev/null || git checkout -b 034-brand-audit
   # if the branch exists but is behind master:
   git merge master
   ```

3. Point the active feature at this spec:

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/034-brand-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (Git Bash / WSL is fine on Windows. If unavailable, manually confirm `tasks.md`
   exists and FEATURE_DIR = `specs/034-brand-audit`.)

5. `specs/034-brand-audit/checklists/requirements.md` is already fully checked —
   confirm, don't re-derive.

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` (per `.claude/commands/speckit.implement.md` /
`.cursor/commands/speckit.implement.md`) against `specs/034-brand-audit/tasks.md`.
Mark each task `[X]` as you finish it. **US1 lands first** — it is the
NON-NEGOTIABLE fix and the only one that restores a dead endpoint.

Order: Setup (T001–T002) → **US1 (T003–T006)** → US2 (T007–T009) →
US3 (T010–T015) → US4 (T016) → US5 (T017–T018) → Polish (T019–T021).
T015's “snapshot test” becomes a field-by-field code diff of old vs new
`toArray()` per surface. T021 is already satisfied (`issued`, #281–#301);
Phase D flips the backlog to `merged` — do **not** recreate GitHub issues.

---

### REQ-034-001 — Vendor tenant resolution (T003–T006) — CRITICAL

**Override to `tasks.md` T003: do NOT create a Brand-local middleware.**
`tasks.md` and the spec's Clarifications were written on 2026-07-08, before
`030-vendor-audit` merged. As of commit `c64ccff` the middleware exists and is
already reused by two later modules:

- `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php` — reads
  `X-Tenant-ID`, rejects non-numeric/absent values, verifies an
  `approved` (`TenantVendorStatus::APPROVED`) `tenant_vendors` row for the exact
  `(auth.vendor_id, tenant_id)` pair, 404s with the anti-enumeration body, and
  merges the resolved `tenant_id` into the request once.
- `Modules/VendorAdmin` (031) and `Modules/Settings` (032) **import and mount it**
  rather than reimplementing — spec 032's research.md records that decision.

Duplicating it into `Modules/Brand` now would create a third divergent copy of a
NON-NEGOTIABLE security check. **Reuse it**, and record the deviation from
`tasks.md` T003 in the backlog note and module doc. If you find the middleware
missing or materially different from the description above, stop and ask.

**T004 — mount it** in `Modules/Brand/App/Providers/RouteServiceProvider.php`,
copying `Modules/Settings`' `mapVendorApiRoutes()` verbatim in shape:

```php
Route::prefix('api/vendor')
    ->middleware(['api', ResolveVendorTenantMiddleware::class])
    ->group(module_path($this->name, '/routes/vendor-api.php'));
```

Keep the explanatory docblock (why the middleware is there, that it is reused not
reimplemented, and that it 404s before any Brand controller runs). Note Brand's
`RouteServiceProvider` currently lacks `declare(strict_types=1);` — Settings' has
it; adding it is fine, but don't reformat unrelated lines.

**T005 — rewrite `Vendor\BrandController`'s tenant resolution:**

- Delete the `Auth::guard(...)->user()?->tenant_id` lookup and its
  `abort_if(..., 401)`. The middleware already 404s an unresolvable workspace.
- **Resolve lazily, per action — never in the constructor.** This controller uses
  legacy `$this->middleware(...)` calls in `__construct()`, which makes Laravel
  instantiate it once *before* the route middleware pipeline runs and reuse that
  instance for dispatch. A `tenant_id` captured in the constructor is always
  `null`. This exact bug shipped in `030` and caused a `TypeError`/500 on every
  payout-account call. Mirror Settings' shape:

  ```php
  protected function tenantId(): ?int
  {
      return (int) request()->input('tenant_id') ?: null;
  }
  ```

- `index()` and `show()` return the 404 `errorResponse` if `tenantId()` is null
  (defense in depth — the middleware should have caught it).
- Preserve the existing behavior otherwise: `isActive => 1` filter, `translations`
  eager-load, the same `selected` columns, `sort_order asc`, `per_page` handling,
  and the `BrandCollection` / `BrandResource` wrappers.
- Keep the `is_active` gate in `show()` (inactive brand → 404 for vendors).

**T006 — write** `Modules/Brand/tests/Feature/BrandVendorDualScopingTest.php`
mirroring `Modules/Vendor/tests/Feature/VendorPortalDualScopingTest.php`:
approved workspace → 200 with that tenant's brands; missing header, non-numeric
header, nonexistent tenant, pending/suspended/rejected relationship → 404 with
**identical bodies** (assert the anti-enumeration parity, not just the status);
a Tenant B brand is invisible under a Tenant A workspace. Write it; do not run it.

### REQ-034-002 — Per-tenant slug uniqueness (T007–T009) — HIGH

**Read the slug ground-truth block above first — `tasks.md` T007/T008 understate
this.** A FormRequest rule alone does not satisfy the acceptance criteria,
because:

1. **No slug is ever submitted.** A validation rule must derive the candidate slug
   from the submitted `{locale}.name` *exactly the way sluggable will*, or
   validation and persistence will disagree.
2. **Sluggable's `unique => true` is global.** Today a same-tenant collision is
   silently suffixed (`acme-2`) instead of rejected, and — the part the spec calls
   out as the actual Principle I violation — **a different tenant cannot reuse
   `acme` either**. Scenario 2 step 3 of `quickstart.md` (“same slug in a
   different tenant → success”) only passes today in the weak sense that a
   *mutated* slug is stored.
3. **`onUpdate => false`.** Slugs are never regenerated on update, so applying a
   uniqueness rule to `UpdateBrandRequest` (T008) is a no-op against the current
   persistence behavior.

Required approach:

- **Scope sluggable's uniqueness to the tenant** on `BrandTranslation` — constrain
  the uniqueness query to sibling translations whose parent `brands.tenant_id`
  matches this translation's brand's tenant (sluggable exposes a `scopeSlug()` /
  unique-query hook for this; confirm the exact hook name against the pinned
  `cviebrock/eloquent-sluggable ^12.0` via Context7 rather than guessing). Result:
  `acme` is reusable across tenants; a within-tenant collision is what gets caught.
- **Add the FormRequest rule** to `Admin/Brand/{Store,Update}BrandRequest` and
  `Tenant/Brand/{Store,Update}BrandRequest` so a within-tenant collision returns a
  clean **422** instead of a surprise suffix. Query `brand_translations` joined to
  `brands` on `tenant_id` + `locale` + derived slug, excluding the brand being
  updated. Tenant source per surface: Admin reads the validated `tenant_id` body
  field on Store; on Update, and on both Tenant-surface requests, resolve it from
  the brand being updated / the authenticated guard — **never** from the body on
  the Tenant surface.
- If `onUpdate` stays `false`, the Update-request rule only fires when a slug
  would actually change; say so in a comment rather than leaving a silently dead
  rule.
- Add the rejection message to `lang/en/app.php` **and** `lang/ar/app.php`.
- Pre-existing duplicate data: per the spec's Assumptions, a duplicate-slug audit
  query before enforcing is a **human** step — do not run destructive data fixes.
  Include the query in the final report for the human to run.

**Stop and ask** if scoping sluggable per tenant turns out to require changing the
`source => ['name','id']` config or a migration — either would exceed this audit's
“no schema change” boundary.

**T009 — write** `Modules/Brand/tests/Feature/BrandSlugUniquenessTest.php`:
duplicate name→slug within the same tenant+locale → 422; the same name in a
different tenant → 201 **with the identical unsuffixed slug** (this assertion is
the one that proves the per-tenant scoping actually works).

### REQ-034-003 — `BaseBrandResource` (T010–T015) — LOW

Mirror the pattern `033-category-audit` just merged — do not invent a variant:

- `Modules/Brand/App/resources/BaseBrandResource.php`, namespace
  `Modules\Brand\App\resources`, extending `JsonResource`, exposing a
  `protected function baseFields(): array`.
- Each surface `BrandResource extends BaseBrandResource` and returns
  `array_merge($this->baseFields(), [ ...surface extras ]);`.
- Shared fields (intersection of the four surfaces): `id`, `image_url`,
  `website_url`, `name`, `slug`, `description`, `sort_order`.
- Surface extras stay put: Admin/Tenant add `tenant_id`, `image`, `is_active`,
  ISO-8601 `created_at`/`updated_at`, `tenant`, `created_by`, `updated_by`, and
  `translations`; Vendor/User keep their reduced sets.
- Carry over Category's docblock noting this deviates from the per-surface
  `Base{Entity}Resource` precedent in Faqs/Tenant/Currency/Settings.
- Acceptance is field-for-field output equivalence per surface; preserve key order
  where it costs nothing. `BrandCollection` / `BrandDropdownResource` are untouched.

### REQ-034-004 — Vendor `show()` error handling (T016) — LOW

- Catch `ModelNotFoundException` (and the cross-tenant / inactive cases) → the
  existing 404 `errorResponse` with `brand::app.brands.not-found`.
- Let anything else propagate, or log it and return a 500 — do not collapse it
  into a 404. Match how the module's other controllers distinguish the two.
- Consider the same treatment for `index()`, which today swallows everything into
  a generic 500 — in scope only as a logging addition; do not change its status
  code.

### REQ-034-005 — Tests (write only) (T002, T006, T009, T017–T018)

- Add `<testsuite name="Brand"><directory>Modules/Brand/tests</directory></testsuite>`
  to `phpunit.xml` after the `Category` entry, matching the existing shape.
- `Modules/Brand/tests/{Feature,Unit}` hold only `.gitkeep` — keep the `.gitkeep`
  in `Unit/`.
- There is **no** `BrandFactory`. Either add
  `Modules/Brand/Database/Factories/BrandFactory.php` (handling the translations
  relation and sluggable) or build fixtures inline; pick whichever matches
  `Modules/Vendor/tests` and `Modules/Settings/tests`, and state which you chose.
- Files: `BrandVendorDualScopingTest.php`, `BrandSlugUniquenessTest.php`,
  `BrandControllerTest.php` (Admin/Tenant CRUD 401/403/422/200/201/404, plus
  toggle-is-active and User read-only coverage per T018).
- **Write them correctly and completely; never execute them.** Given the `030`
  post-merge experience, re-read each assertion against the real controller and
  `BaseFormRequest::failedValidation()`'s `{errors, message, statusCode}` shape —
  it has **no** `success` key.

---

### Observed, out of scope unless you confirm

Report these; do not fix them silently.

- **`brands.show` is declared in `config/vendor_acl.php` but never enforced** —
  `Vendor\BrandController` applies no `vendorPermission:brands.show` middleware
  (Settings' vendor controller does). Adding it would start rejecting vendor
  admins whose roles lack the key, which is a live behavior change beyond this
  audit's Vendor-resolution fix. **Ask before adding it.**
- `Vendor\BrandController::index()` swallows all exceptions into a generic 500
  (REQ-034-004 only names `show()`).
- `Modules/Brand/App/Providers/RouteServiceProvider.php` and the four
  `BrandResource` files lack `declare(strict_types=1);`.

### Validation gates (must pass before merge — tests excluded)

```bash
./vendor/bin/pint --dirty
```

- Confirm by code inspection: quickstart scenarios 1–4; Scenario 5 by reviewing
  Admin/Tenant/User CRUD, dropdown, export, and toggle paths for regressions.
- Brand's `RouteServiceProvider` mounts `Modules\Vendor\...\ResolveVendorTenantMiddleware`
  on the whole `api/vendor` group; **no Brand-local copy of it exists**.
- `Vendor\BrandController` reads `request()->input('tenant_id')` **lazily inside
  each action**, never in `__construct()`, and no longer references
  `user()->tenant_id`.
- Missing/invalid/non-approved `X-Tenant-ID` → 404 with the middleware's
  anti-enumeration body.
- Slug uniqueness is tenant-scoped at generation **and** rejected with 422 at
  validation; the cross-tenant reuse case keeps the unsuffixed slug.
- Four surfaces extend `BaseBrandResource` with unchanged output.
- `show()` no longer masks non-404 errors.
- `phpunit.xml` has a `Brand` suite; the three test files exist.
- New lang keys exist in both `en` and `ar`.
- **Do not** run `php artisan test` or PHPUnit in any form.

### Commit style on the feature branch

Conventional commits, small and focused, explaining why:

- `fix(brand): dual-scope vendor surface via shared ResolveVendorTenantMiddleware`
- `fix(brand): enforce per-tenant slug uniqueness across locales`
- `refactor(brand): extract BaseBrandResource for four surfaces`
- `fix(brand): stop masking server errors as 404 in vendor show`
- `test(brand): add vendor dual-scoping, slug uniqueness, and CRUD coverage`
- `docs(brand): document vendor workspace resolution and slug scoping`

No `Co-Authored-By` trailer. Commit only files belonging to this audit; no secrets.

---

## Phase C — Merge into `master`

After Pint is clean and all requirement tasks are done (tests written, not run):

1. Push the feature branch if a remote is used:

   ```bash
   git push -u origin 034-brand-audit
   ```

2. Merge into `master` (FF preferred; `--no-ff` acceptable to match recent audits):

   ```bash
   git checkout master
   git pull origin master
   git merge --ff-only 034-brand-audit
   # If FF-only fails: merge/rebase the feature onto updated master carefully,
   # re-run Pint only (still no tests), then merge. Do NOT force-push master.
   git push origin master
   ```

3. Optionally delete the remote feature branch after a successful merge.

If a PR workflow is preferred, `gh pr create` targeting `master` and return the URL.

---

## Phase D — Update `documentation/` and backlog (on `master`)

Do this **after** the code merge lands on `master` (same commit or an immediate
follow-up commit).

### 1. `documentation/modules/brand.md`

At minimum, document:

- The Vendor surface is dual-scoped via `X-Tenant-ID` + an `approved`
  `tenant_vendors` row, enforced by `Modules\Vendor`'s shared
  `ResolveVendorTenantMiddleware` (**reused**, not reimplemented — deviating from
  `tasks.md` T003 because `030` merged in the interim), mounted on the whole
  `api/vendor` group; missing/invalid/non-approved → 404 anti-enumeration
- That the pre-fix surface was non-functional (empty list / always-404), so vendor
  clients must now send `X-Tenant-ID`
- Controllers resolve the workspace **lazily per action**, and why
- Slug uniqueness is per `(tenant_id, locale, slug)`; identical slugs are allowed
  across tenants; slugs are auto-generated from `name` and not regenerated on update
- `BaseBrandResource` shared by four surfaces (same deviation note as Category)
- `Vendor\BrandController::show()` no longer masks server errors
- Test suite registered in `phpunit.xml`; tests written but **not yet executed**
- Note spec `034-brand-audit` implemented & merged; bump the code-verified date

### 2. Other `documentation/` touchpoints (only if stale)

Fix **only real contradictions**:

- `documentation/api-reference.md` — Vendor Brand endpoints now require
  `X-Tenant-ID`; document the 404 semantics
- `documentation/multitenancy.md` — add Brand to the list of modules using the
  shared vendor-workspace middleware, if such a list exists
- `documentation/business-rules.md` — per-tenant brand slug uniqueness
- `documentation/README.md` / status matrix — only if Brand notes contradict
- Do not churn planning docs unless they actively mislead implementers

### 3. `specs/SPEC-KIT-BACKLOG.md`

The Brand row is at roughly line 58
(`| Brand | AUDIT | 3 — Catalog | 034-brand-audit | issued | ... |`). Change
`issued` → `merged`, preserve issues #281–#301, and write an accurate note
covering:

- merge commit SHA and merge method (FF / `--no-ff`)
- **Critical (Principle IV, NON-NEGOTIABLE)**: vendor workspace resolution fixed by
  reusing `Modules/Vendor`'s `ResolveVendorTenantMiddleware` — explicitly note the
  deviation from `tasks.md` T003's “create a Brand-local middleware”, and why
  (030 merged; Settings/VendorAdmin already reuse it; a third copy of a security
  check is worse than reuse)
- lazy per-action `tenant_id` resolution, citing the `030` constructor-caching bug
- High: per-tenant slug uniqueness (sluggable scoping + 422 validation), and the
  finding that global sluggable uniqueness was *also* blocking legitimate
  cross-tenant slug reuse
- Low: `BaseBrandResource`; Low: `show()` error masking fixed
- Medium: Feature tests written + `phpunit.xml` `Brand` suite registered
- Explicit: **tests written/registered but not executed** (human direction)
- Explicit: **no repository interfaces added** (human direction)
- Anything left open (e.g. the unenforced `brands.show` vendor ACL key, the
  duplicate-slug pre-migration audit query for the human)
- Branch `034-brand-audit`

Also append a short **Implementation milestone** entry to the Tier checkpoint log,
matching the shape of the `030` and `033` entries.

Mark relevant tasks `[X]` once the backlog update is complete (T021's intent is
satisfied by the existing `issued` issues; Phase D's `merged` status completes it).

---

## Definition of done

- [ ] REQ-034-001 through REQ-034-005 implemented (tests written, not run)
- [ ] Vendor surface dual-scoped via the **shared** middleware; no Brand-local copy
- [ ] `tenant_id` resolved lazily per action, never cached in a constructor
- [ ] Slug uniqueness per tenant + locale; cross-tenant reuse keeps the same slug
- [ ] `BaseBrandResource` landed with byte-equivalent output on four surfaces
- [ ] `show()` no longer masks non-404 errors
- [ ] New lang keys in both `en` and `ar`
- [ ] `Brand` suite registered in `phpunit.xml`; three test files written
- [ ] No repository interfaces created or bound; no controller calls a repository
- [ ] No test runner invoked at any point
- [ ] Pint clean on touched PHP files
- [ ] `034-brand-audit` merged and pushed to `master`
- [ ] `documentation/modules/brand.md` (+ related stale docs) updated
- [ ] `SPEC-KIT-BACKLOG.md` status `merged` with real SHA + overrides noted
- [ ] No unrelated work or secrets included

## Stop conditions

Stop and ask the human if:

- `Modules/Vendor`'s `ResolveVendorTenantMiddleware` is missing or behaves
  differently from this prompt's description;
- scoping sluggable per tenant would require a schema change, a migration, or
  changing `source => ['name','id']`;
- the pinned `cviebrock/eloquent-sluggable ^12.0` hook for a scoped unique query
  cannot be confirmed via Context7 (do not guess an API);
- enforcing 422 on same-tenant slug collisions would break existing seeded/demo
  data, or a duplicate-slug audit is needed before enforcement;
- adding the missing `vendorPermission:brands.show` middleware looks necessary
  (it is a live behavior change — confirm first);
- a single shared `BaseBrandResource` cannot serve all four surfaces without
  inventing a new public contract;
- unrelated dirty work cannot be isolated safely;
- a change would violate Constitution Principles I, II, or IV;
- GitHub authentication or push permission is unavailable, or the merge would
  require destructive Git operations;
- any task appears to require creating a repository interface (skip + confirm).

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary — the Vendor dual-scoping fix first;
3. Pint result only — state explicitly that tests were **not** run;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. skipped items (repository interfaces; every test-execution task; the
   Brand-local middleware from T003 and why);
7. decisions taken on the flagged ambiguities (sluggable scoping mechanism,
   Update-request rule behavior under `onUpdate => false`, factory vs. inline
   fixtures);
8. the duplicate-slug audit query for the human to run before relying on the new
   constraint, plus any remaining risks or blockers.
