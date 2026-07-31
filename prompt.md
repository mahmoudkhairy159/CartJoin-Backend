# Implement `038-banner-audit` (Banner Module — Compliance Audit)

## Goal

Implement the already-issued Banner **AUDIT** spec at `specs/038-banner-audit/`
using GitHub Spec Kit, merge the work into `master`, then sync
`documentation/` and `specs/SPEC-KIT-BACKLOG.md` so the rollout tracker
reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are complete
(status: `issued`, GitHub issues #375–#392, backlog row ~line 62).

Unlike `037-search`, this is an **AUDIT**, not a from-scratch IMPLEMENT:
`Modules/Banner/` is a fully implemented Controller→Service→Repository→Model
stack (Admin / Tenant CRUD + User storefront-by-placement + caching +
scheduling + `BannerPlacement` enum). `documentation/modules/banner.md` is
stale ("Scaffolded — stubs") and must be corrected — do **not** rebuild the
module. Close the five compliance gaps in `spec.md`, with **zero behavior
regression** to already-working CRUD, scheduling, cache invalidation, and
storefront display.

The Critical-class finding is the same latent `VendorAdmin.tenant_id` bug
already fixed in Vendor (`030`), Brand (`034`), Product (`035`), and Pricing
(`036`) — here it is **non-exploitable today** because `routes/vendor-api.php`
is an empty stub, but the broken resolution code is live. Clarifications
chose **removal** (not dual-scope fix), matching FlashSale's already-correct
empty-stub pattern in this tier.

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file test command. Do not treat a
   failing or missing test run as a merge blocker. You may still **write** the
   test files listed in `tasks.md` (T005, T012, T013, T014, T015) — but **do
   not execute them**. Quickstart Scenario 5 step 1 ("run `php artisan test
   Modules/Banner`") and every "validate with quickstart" checkpoint become
   code walkthroughs, not test runs. Compensate by re-reading every assertion
   you write against the code it exercises.
2. **NEVER implement repository interfaces.** No `*RepositoryInterface`
   contracts, no repository-interface bindings, no services type-hinting
   repository interfaces. Banner already injects the concrete
   `BannerRepository` into `BannerService` — keep it that way.
   `BannerServiceInterface` stays; do not invent a repository contract.
3. **Install no packages.** `composer.json` / `composer.lock` must be
   untouched.
4. **Do not commit `prompt.md`.** It is the instruction file for this session
   and is already dirty in the working tree — leave it out of every commit.
5. **Do not expand scope into Phase-2 / IMPLEMENT features.** No vendor-
   sponsored banners, no click-tracking endpoint, no guest `X-Tenant-ID`
   storefront rewrite, no locale-eager-load performance tweak, no
   centralizing duplicated tenant filters. Audits close documented gaps;
   they do not add net-new business capabilities (Clarifications 2026-07-08).

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes every other
   doc. Principle I (tenant isolation + the Admin carve-out you must
   document), Principle III (enum helpers), Principle IV (no fake vendor
   surface), Principle VII (tests written, not run this session).
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/038-banner-audit/spec.md`
   - `specs/038-banner-audit/plan.md`
   - `specs/038-banner-audit/research.md`
   - `specs/038-banner-audit/data-model.md`
   - `specs/038-banner-audit/contracts/api-contracts.md`
   - `specs/038-banner-audit/tasks.md`
   - `specs/038-banner-audit/quickstart.md`
   - `specs/038-banner-audit/checklists/requirements.md`
5. Module docs: `documentation/modules/banner.md` (to be corrected — it is
   the primary deliverable of REQ-038-002/003), plus
   `documentation/api-reference.md`, `documentation/multitenancy.md`,
   `documentation/business-rules.md` only if stale after the module doc fix.
6. Live precedents in `master` (reuse — do not reinvent):
   - **`Modules/FlashSale/`** — empty `vendor-api.php` stub with **no**
     vendor-guard fallback in service/controller resolution. This is the
     Clarifications-mandated end state for Banner's dead vendor path.
   - **`Modules/Brand/tests/Feature/BrandControllerTest.php`** — fixture
     style for Admin/Tenant CRUD audits (`Tenant::create()`,
     `Admin::create()` + `Role::PERMISSION_TYPE_ALL`,
     `TenantAdmin::create()` + `TenantRole::PERMISSION_TYPE_ALL`,
     model `::create()` + translation rows — **not** raw `DB::table()`).
   - **`Modules/Product/App/Enums/ProductStatus.php`** — the standard helper
     set (`getValues` / `getNames` / `toArray` / `isValidValue` /
     `isValidName` / `label()`) to add **alongside** Banner's existing
     `values()` / `labels()` / `keys()` / `fromKey()` (research.md:
     additive, not replace).
   - Completed AUDIT rows in `specs/SPEC-KIT-BACKLOG.md` (`030`, `034`–
     `036`, and any Tier 4 notes) for backlog-note shape.

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before relying on framework behavior. Use Context7 with
those versions if verification is needed; if Context7 fails, stop and
report — do not guess.

---

## Ground truth: verified against the code on 2026-07-31

Re-verify before editing; **the code is authoritative if it has moved**.
Several facts below contradict `documentation/modules/banner.md` and a few
nuance points in `data-model.md` / `contracts/` — where they do, this
section wins and you must record the deviation.

### 1. The module is fully implemented — do not scaffold

Confirmed present and wired:

| Area | Reality |
|---|---|
| Models | `Banner`, `BannerTranslation` (translatable: `title`, `slug`, `subtitle`, `description` — **no** `cta_text` / `cta_url`) |
| Enum | `BannerPlacement: int` — 6 cases (`HOMEPAGE_HERO`…`SIDEBAR_STICKY`), already has `label()`, `key()`, `fromKey()`, `values()`, `labels()`, `keys()` |
| Service | `BannerService` implements `BannerServiceInterface`; injects concrete `BannerRepository`; cache TTL 10 min; `getActiveBanners` / `clearBannerCache` |
| Repository | `BannerRepository extends CustomBaseRepository` — `getActiveForPlacement`, `toggleIsActive`, `fileFields` — **no** repository interface (keep it that way) |
| Controllers | `Admin/BannerController`, `Tenant/BannerController`, `User/BannerController` — all real |
| Requests | Admin + Tenant `Store`/`Update` FormRequests extend `BaseFormRequest` |
| Resources | `Admin/`, `Tenant/`, `User/` `BannerResource` + `BannerCollection` (lowercase `resources/`) |
| Routes | `admin-api.php`, `tenant-api.php`, `user-api.php` wired; `vendor-api.php` is `<?php` only |
| Config / ACL | `config/config.php`, `acl.php`, `tenant_acl.php` — **no** `vendor_acl.php` (correct; do not create one) |
| Lang | `lang/en/app.php`, `lang/ar/app.php` already exist with placement keys |
| Migrations | `create_banners_table`, `create_banner_translations_table`, `convert_banner_placement_to_tiny_integer` — working `down()`s; **no new migration in this audit** |
| Tests | `tests/Feature/.gitkeep` + `tests/Unit/.gitkeep` only; **no** `Banner` suite in `phpunit.xml` (suites currently end at `Search`) |

`Vendor/` controller directory is `.gitkeep` only — leave it.

### 2. The latent Critical bug — exact lines to delete

`BannerService::resolvedTenantId()` (≈ lines 156–165):

```php
foreach (['tenant-api', 'user-api', 'vendor-api'] as $guard) {
    if (Auth::guard($guard)->check()) {
        return (int) Auth::guard($guard)->user()->tenant_id;
    }
}
```

`User/BannerController::resolvedTenantId()` (≈ lines 41–48):

```php
foreach (['user-api', 'tenant-api', 'vendor-api'] as $guard) {
    if (Auth::guard($guard)->check()) {
        $tenantId = Auth::guard($guard)->user()->tenant_id;
        abort_if($tenantId === null, 401);
        return (int) $tenantId;
    }
}
```

**Required end state (Clarifications):** drop `'vendor-api'` from both loops.
Leave `routes/vendor-api.php` as the empty stub and leave
`RouteServiceProvider::mapVendorApiRoutes()` registered — match FlashSale.
Do **not** introduce `ResolveVendorTenantMiddleware`, dual-scoping, or a
`vendor_acl.php`.

After the change, grep must show **zero** reads of `->tenant_id` off a
vendor-guard user anywhere under `Modules/Banner`. Mentions of `vendor-api`
in `RouteServiceProvider` comments / map method are fine.

Also strip the misleading "Tenant/User/**Vendor** surface" wording in
`BannerService::createOne()`'s comment (≈ line 46) so it no longer implies
a live vendor write path — rewrite to "Tenant/User surface" (or equivalent).

### 3. Admin body-sourced `tenant_id` — document, do not change behavior

Verified:

- `StoreBannerRequest` requires `'tenant_id' => ['required', 'exists:tenants,id']`.
- `BannerService::createOne()` already branches on `currentGuardIsAdmin()` and
  passes `$data` (including `tenant_id`) straight to `parent::createOne($data)`
  for Admin; for non-Admin it `unset`s client `tenant_id` and stamps from
  `resolvedTenantId()`.
- The existing comment on `createOne()` is **too weak** for REQ-038-002 — it
  says Admin must supply a validated `tenant_id` but does not name Constitution
  Principle I or call this the sanctioned platform-admin carve-out.

**Required:** strengthen the Service comment **and** add a matching comment on
`Admin/.../StoreBannerRequest` (and `UpdateBannerRequest` if it also accepts
`tenant_id`) explaining: Admin is the one legitimate cross-tenant writer;
body-sourced `tenant_id` here is a documented Principle I exception, not a
leak. **Do not** change validation rules, stamping logic, or Admin capability.

### 4. User storefront still requires `auth:user-api` — leave it

Verified:

- `User/BannerController` constructor applies `auth:user-api`.
- Docblock still claims "this codebase does not yet have a guest/subdomain
  tenant resolver" and derives tenant only from authenticated guards.
- Route: `GET /api/user/v1/banners/{placement}` (name
  `user-api.banners.showByPlacement`), placement constrained `[a-z_]+`.

Meanwhile `035` / `037` already shipped validated public `X-Tenant-ID` guest
access on Product/Search. **That evolution is out of scope for this AUDIT.**
Do not rewrite Banner's User surface to guest access unless the human
explicitly expands scope (see Stop conditions). When correcting
`documentation/modules/banner.md`, describe the **actual** auth requirement
(authenticated `user-api` customer) — do not claim a public/guest endpoint
that the code does not serve. Note guest/`X-Tenant-ID` alignment with
Product/Search as a **future** follow-up, not as shipped.

`contracts/api-contracts.md`'s path wording
(`GET /banner/banners/by-placement/{placement}`) is a delta sketch, not the
live URI — the live route above is authoritative; no route rename in this
audit.

### 5. `BannerPlacement` — additive standard helpers only

`label()` **already exists**. `data-model.md` saying "Adds … `label()`" is
partially stale — add only the missing standard set:

- `getValues(): array`
- `getNames(): array`
- `toArray(): array` — `[name => value]`
- `isValidValue(int|string $value): bool`
- `isValidName(string $name): bool`

Keep `values()`, `labels()`, `keys()`, `fromKey()`, `key()`, `label()` —
research.md rejected replacing them. Mirror `ProductStatus`'s helper bodies
(cast `isValidValue` through `(int)` like Product does for int-backed enums).
Existing FormRequest `Rule::in(BannerPlacement::values())` and
`BannerService::clearBannerCache` → `BannerPlacement::keys()` stay unchanged.

### 6. Documentation drift — exact corrections for `banner.md`

Current doc claims (wrong) vs code (right):

| Topic | Doc today | Code |
|---|---|---|
| Status | "Scaffolded — stubs" | Fully implemented |
| Placement column | 4-value string enum in schema table | `tinyInteger` + 6-case `BannerPlacement` |
| Placement list | Mixed (identifiers table has 6; schema table has 4 including obsolete `sidebar`) | 6 keys: `homepage_hero`, `homepage_promo`, `category_top`, `product_page_side`, `popup`, `sidebar_sticky` |
| Translations | `title`, `subtitle`, `cta_text` | `title`, `slug`, `subtitle`, `description` |
| Public API | "no auth" / `GET /api/user/banners/{placement}` | Auth required (`auth:user-api`); path is `/api/user/v1/banners/{placement}` |
| Click tracking | MVP acceptance criterion | **Zero** implementation — Clarifications: formally defer to future phase |
| Admin `tenant_id` | Not documented as Principle I exception | Body-sourced on Admin create — must document |

Also refresh Services/Endpoints sections to match real method names
(`createOne` / `updateOne` / `deleteOne` / `getActiveBanners` /
`toggleIsActive` / `clearBannerCache`) without inventing APIs. Keep the
caching section (key `banners:{tenant_id}:{placement}`, TTL 10 minutes,
invalidate on create/update/delete/toggle) — it matches the code.

### 7. Tests (write only — never execute)

Fixture style: **BrandControllerTest** (`Modules/Brand/tests/Feature/`) —
model `::create()` for Tenant / Admin+Role / TenantAdmin+TenantRole /
Banner+BannerTranslation. Files per `tasks.md`:

- `tests/Unit/BannerTenantResolutionTest.php` (T005) — assert
  `resolvedTenantId()` (via reflection or a thin testable seam if needed)
  only considers `tenant-api` / `user-api`; a faked `vendor-api` auth must
  **not** stamp a tenant. Prefer testing through the public User/Tenant
  surfaces if reflection on `protected` is brittle — the acceptance criterion
  is "no code path reads VendorAdmin.tenant_id", which a grep + a feature
  assertion that vendor tokens do not resolve can satisfy together.
- `tests/Unit/BannerPlacementTest.php` (T012) — every new helper + that
  `fromKey` / `keys` / existing `label()` still work.
- `tests/Feature/BannerControllerTest.php` (T013) — Admin/Tenant CRUD matrix
  (401 unauthenticated, 403 without permission if easy to fixture, 422
  validation, 200/201 happy path, 404 missing). Admin store **with**
  body `tenant_id`; Tenant store **without** trusting client `tenant_id`
  (stamp from guard; cross-tenant body value ignored/overwritten).
- `tests/Feature/BannerSchedulingTest.php` (T014) — User
  `showByPlacement`: not-yet-active (`starts_at` future) excluded; expired
  (`ends_at` past) excluded; active window included; ordered by
  `sort_order`. Use `Cache::flush()` or the array cache driver (phpunit
  already sets `CACHE_STORE=array`) so prior cache entries cannot leak.
- `tests/Feature/BannerTenantScopingTest.php` (T015) — User surface never
  returns another tenant's banners; Tenant index/show/update/destroy on a
  foreign banner → **404** (not 403), matching platform convention.

Register `<testsuite name="Banner">` in `phpunit.xml` pointing at
`Modules/Banner/tests` (T002), adjacent to the existing `Search` entry.

Re-read every assertion against your implementation before committing.

**Working tree caution:** `master` may have unrelated dirty Search/Product
files from a prior session. Preserve them — do **not** commit them onto
`038-banner-audit`. Stash, leave unstaged, or stop for guidance if they
cannot be isolated safely. `prompt.md` stays uncommitted always.

---

## Scope (do exactly this — nothing more)

| REQ | Priority | Work |
|-----|---|------|
| **REQ-038-001** | P1 (Critical-latent) | Remove `vendor-api` fallback from `BannerService::resolvedTenantId()` and `User/BannerController::resolvedTenantId()`; keep empty `vendor-api.php` stub (§2) |
| **REQ-038-002** | P1 (High) | Document Admin body-sourced `tenant_id` as sanctioned Principle I exception in Service + Admin FormRequest(s) + module doc (§3, §6) |
| **REQ-038-003** | P1 (High) | Correct `documentation/modules/banner.md` status, placement enum, translations, auth reality, defer click-tracking (§6) |
| **REQ-038-004** | P2 (Medium) | Add standard enum helpers to `BannerPlacement` alongside existing custom methods (§5) |
| **REQ-038-005** | P2 (Medium) | Write Feature/Unit tests + register `Banner` suite in `phpunit.xml` (§7) — write only, never run |

### Clarifications already resolved (do not reopen)

- Dead vendor fallback **removed**; empty `vendor-api.php` stub **kept**
  (FlashSale pattern).
- Click-tracking **formally deferred** — documentation gap only, not built.
- Admin cross-tenant write capability **unchanged** — documentation only.
- Enum helpers are **additive**; do not churn call sites off `values()` /
  `keys()` / `fromKey()`.

### Hard constraints (do not violate)

- `tenant_id` never from the request body on Tenant/User surfaces; Admin
  body-sourced `tenant_id` stays and is documented.
- Cross-tenant Tenant-surface access → **404, never 403**.
- Layering unchanged: `Controller → BannerServiceInterface → BannerService →
  BannerRepository → Banner`. Controllers never touch the repository/model
  directly (they already don't — keep it).
- **Zero behavior change** to CRUD, scheduling windows, placement validation,
  cache key/TTL/invalidation, or User `showByPlacement` response shape —
  except the intentional removal of the dead vendor resolution branch (which
  no live route exercised).
- No new migration, no new package, no `vendor_acl.php`, no click endpoint,
  no guest `X-Tenant-ID` rewrite.
- No repository interfaces.
- `declare(strict_types=1);` on every new PHP file.
- Do not overwrite unrelated WIP, do not commit secrets or `prompt.md`, do
  not force-push `master`.

### Out of scope

- Phase-2 vendor-sponsored banner slots / dual-scoping.
- Click / impression tracking.
- Guest storefront via `X-Tenant-ID` (note as future; Product/Search already
  have the pattern).
- Locale-scoped eager load on `getActiveForPlacement()` (Low severity in
  spec — leave the all-locales `with(['translations'])` as-is).
- Centralizing duplicated tenant filtering into a shared trait/scope.
- Fixing sibling modules that still loop `vendor-api` in their own
  `resolvedTenantId()` (Brand/Product still do in places) — out of this
  module's blast radius; mention in the backlog note only.
- Rewriting route URIs or resource field shapes.

---

## Phase A — Branch & active feature setup

1. `git status`. Expect dirty unrelated Search/Product work and/or
   `prompt.md`. **Preserve** unrelated WIP (stash with a clear message, or
   leave unstaged on `master` and never add it). Stop for guidance if it
   cannot be isolated safely.
2. Branch from up-to-date `master`:

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 038-banner-audit 2>/dev/null || git checkout -b 038-banner-audit
   # if the branch exists but is behind master:
   git merge master
   ```

3. Point the active feature at this spec:

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/038-banner-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (If unavailable, manually confirm `tasks.md` exists and FEATURE_DIR =
   `specs/038-banner-audit`.)

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` against `specs/038-banner-audit/tasks.md`,
marking each task `[X]` as you finish. Order: Setup (T001–T002) → US1
(T003–T005) → US2 (T006) → US3 (T007–T010) → US4 (T011–T012) → US5
(T013–T015) → Polish (T016–T018).

Task-level overrides (beyond the Hard overrides):

- **T001** — branch clean of *Banner* work; unrelated Search WIP must not
  travel with you.
- **T002** — add `<testsuite name="Banner">` after the `Search` entry in
  `phpunit.xml`.
- **T003–T004** — exact removal per §2; also fix the createOne comment that
  still says "Vendor surface".
- **T005** — write per §7; never execute. Prefer assertions that survive
  without relying on a real VendorAdmin `tenant_id` column existing.
- **T006** — Principle I carve-out language in Service **and** Admin
  Store (and Update if applicable) FormRequest — §3.
- **T007–T010** — single coordinated edit of
  `documentation/modules/banner.md` per §6 (status, placements,
  translations, auth reality, click-tracking deferred, Admin exception
  note). Update README matrix Banner row only if it still says scaffolded.
- **T011** — additive helpers only (§5); `label()` already present — do not
  duplicate it.
- **T012–T015** — write per §7; never execute.
- **T016** — `./vendor/bin/pint --dirty` (Banner-touched files only if
  possible; do not "fix" unrelated dirty Search files with Pint unless
  they were already part of this branch — they should not be).
- **T017** — quickstart scenarios 1–4 are grep/read walkthroughs; scenario
  5 is assertion re-read + manual reasoning that CRUD/scheduling paths are
  untouched (diff review). **No test runner.**
- **T018** — backlog is **already** `issued` (#375–#392). Do **not** create
  new GitHub issues. Phase D flips the row to `merged`. Mark T018 `[X]`
  with a note that issue creation was previously completed.

### Validation gates (must pass before merge — tests excluded)

```bash
./vendor/bin/pint --dirty
```

- `rg -n "vendor-api" Modules/Banner/App` → no `resolvedTenantId` loop still
  includes it; no `->tenant_id` read off a vendor-guard user.
- `Modules/Banner/routes/vendor-api.php` still exists and is effectively
  empty; `RouteServiceProvider` still maps it.
- `git diff master -- Modules/Banner/` shows **only**: vendor-fallback
  removal, Admin-exception comments, enum helper additions, new tests —
  no route/resource/migration/behavior churn.
- `phpunit.xml` has the `Banner` suite; `composer.json`/`composer.lock`
  untouched.
- `documentation/modules/banner.md` status ≠ Scaffolded; placements = 6
  int-backed keys; click-tracking = future; Admin exception noted; User
  auth described accurately.
- No repository interfaces introduced; every new file has
  `declare(strict_types=1);`.
- Quickstart 1–4 verified by read/grep; every written test assertion
  re-read against the implementation.
- **No test runner invoked at any point. No packages installed.**

### Commit style on the feature branch

Conventional commits, small and focused, no `Co-Authored-By` trailer:

- `fix(banner): remove dead vendor-api tenant resolution fallback`
- `docs(banner): document admin body-sourced tenant_id as principle I exception`
- `docs(banner): correct module status, placements, and deferred click-tracking`
- `refactor(banner): add standard helpers to BannerPlacement enum`
- `test(banner): cover tenant resolution, CRUD, scheduling, and scoping`
- `chore(test): register the Banner suite in phpunit.xml`

(Combine docs commits if cleaner; do not combine the Critical fix with
unrelated doc-only work.)

---

## Phase C — Merge into `master`

After Pint is clean and all requirement tasks are done (tests written, not
run):

```bash
git push -u origin 038-banner-audit
git checkout master
git pull origin master
git merge --ff-only 038-banner-audit
# If FF-only fails: merge/rebase the feature onto updated master carefully,
# re-run Pint only (still no tests), then merge. Do NOT force-push master.
git push origin master
```

If a PR workflow is preferred, `gh pr create` targeting `master` and return
the URL. Restore any stashed unrelated Search WIP onto `master` afterwards
without committing it unless the human asks.

---

## Phase D — Update `documentation/` and backlog (on `master`)

### 1. `documentation/modules/banner.md`

Primary REQ-038-002/003 deliverable — must already be updated on the feature
branch; verify on `master` after merge:

- Status → implemented (audit `038-banner-audit`, merged).
- Real 6-value `BannerPlacement` (int-backed) + machine keys.
- Real translated attributes (`title`/`slug`/`subtitle`/`description`).
- Admin Principle I exception note.
- User surface auth reality (`auth:user-api`); note guest/`X-Tenant-ID` as
  future alignment with Product/Search.
- Click-tracking moved to a documented future-phase item.
- Note tests written but not executed this session; vendor fallback removed
  while empty stub retained.

### 2. Other `documentation/` touchpoints (only if stale)

- `documentation/README.md` module status matrix — Banner row: scaffolded →
  implemented (if still wrong).
- `documentation/api-reference.md` — only if it still describes Banner as
  stub/public-unauthenticated incorrectly; fix Auth + path/`v1` prefix to
  match live routes. Do not invent click endpoints.
- Do not churn planning docs.

### 3. `specs/SPEC-KIT-BACKLOG.md`

Row ~line 62 (`| Banner | AUDIT | 4 — Promotions & Content | 038-banner-audit |
issued | ...`): change `issued` → `merged`, preserve issues #375–#392, and
write a note covering:

- merge commit SHA and method;
- what shipped (one line per REQ);
- **deviations / confirmations**: vendor fallback removed (not dual-scoped)
  per Clarifications; `label()` already existed so only five helpers were
  added; User surface left behind `auth:user-api` (guest/`X-Tenant-ID` not
  in audit scope despite Product/Search precedent); doc corrected away from
  false "public/no auth" and false `cta_text` fields; click-tracking
  deferred not built;
- explicit: tests written but not executed (human direction); no repository
  interfaces; no packages; no schema change;
- anything left open (guest storefront alignment; locale over-fetch; sibling
  modules that still loop `vendor-api`; Phase-2 vendor banners);
- branch `038-banner-audit`.

Append an **Implementation milestone** entry to the Tier checkpoint log
matching the shape of the `030`/`034`–`037` entries. Then mark the remaining
tasks `[X]` in `specs/038-banner-audit/tasks.md`.

---

## Definition of done

- [ ] REQ-038-001 … REQ-038-005 implemented (tests written, not run)
- [ ] No `Modules/Banner` code path reads `tenant_id` off a vendor-guard user
- [ ] Empty `vendor-api.php` stub retained; no `vendor_acl.php` created
- [ ] Admin body-sourced `tenant_id` behavior unchanged and documented
      (Service + FormRequest + module doc)
- [ ] `documentation/modules/banner.md` matches reality (status, 6 placements,
      translations, auth, deferred click-tracking)
- [ ] `BannerPlacement` exposes standard helpers; existing custom methods kept
- [ ] `Banner` testsuite registered in `phpunit.xml`
- [ ] Five test files written per §7; assertions re-read against the code
- [ ] No repository interfaces; no packages; no migrations; no test runner
- [ ] Pint clean on touched files; `prompt.md` uncommitted; unrelated Search
      WIP not mixed into Banner commits
- [ ] `038-banner-audit` merged and pushed to `master`
- [ ] `SPEC-KIT-BACKLOG.md` row `merged` with real SHA + deviations noted

## Stop conditions

Stop and ask the human if:

- they want Banner's User surface upgraded to the Product/Search
  **guest `X-Tenant-ID`** pattern as part of this run (scope expansion
  beyond the audit);
- `resolvedTenantId()` has already been fixed differently (e.g. shared
  trait) and local removal would fight a broader in-flight change;
- Admin `UpdateBannerRequest` turns out to allow changing `tenant_id`
  across tenants in a way that needs an explicit product decision (document
  vs restrict) — default is document-only, same as create;
- unrelated dirty Search/Product work cannot be isolated safely;
- any task appears to require a repository interface, a new package, a new
  migration, click-tracking, or running tests (skip + confirm);
- GitHub auth/push is unavailable, or the merge would require destructive
  Git operations;
- a change would violate Constitution Principles I or IV (e.g. inventing a
  vendor banner surface "while we're here").

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary — vendor-fallback removal first, then
   documentation/Admin-exception notes, then enum helpers, then tests/
   phpunit;
3. Pint result only — state explicitly that tests were written but **not**
   run, and how each written assertion was verified by reading;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. skipped/overridden items (every test-execution step; T018 issue creation;
   guest `X-Tenant-ID` non-expansion; repository interfaces; packages;
   click-tracking);
7. decisions taken on flagged ambiguities (if any);
8. remaining risks / observed-but-unfixed items (guest storefront drift vs
   Product/Search; locale over-fetch; siblings still looping `vendor-api`;
   Phase-2 vendor banners; anything new you find).
