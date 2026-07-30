# Implement `035-product-audit` (Product Module Compliance Audit)

## Goal

Implement the already-issued Product compliance audit at `specs/035-product-audit/`
using GitHub Spec Kit, merge the work into `master`, then sync `documentation/`
and `specs/SPEC-KIT-BACKLOG.md` so the rollout tracker reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are already complete
(status: `issued`, GitHub issues #302–#324).

Product carries the **most severe cluster of findings in the whole rollout**:

- the **third** occurrence of the `VendorAdmin.tenant_id` bug (after `030` and
  `034`) — Principle IV, NON-NEGOTIABLE — which makes the entire Vendor Product
  surface non-functional, not merely insecure;
- a **genuine cross-tenant IDOR** on variant and image mutation — Principle I,
  NON-NEGOTIABLE — exploitable today by any tenant admin who owns one product;
- a storefront surface that blocks guest browsing outright;
- and a **pre-existing repo-wide fatal** (`php artisan route:list` dies) that
  `032-settings` traced to this module and explicitly deferred to this audit.

REQ-035-001, REQ-035-002 and REQ-035-003 are the mandatory tasks; nothing merges
without all three.

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file test command. Do not treat a
   failing or missing test run as a merge blocker. You may still **write** the
   feature test files listed in `tasks.md` and register `Modules/Product/tests`
   in `phpunit.xml`, but **do not execute them**. Any task whose only purpose is
   "run tests and confirm they pass" (T022 / quickstart Scenario 5 step 1)
   becomes a code walkthrough, not a test run.
2. **NEVER implement interfaces for repositories.** Do not create
   `*RepositoryInterface` contracts, do not bind repository interfaces in the
   ServiceProvider, and do not refactor services to type-hint repository
   interfaces. Concrete repositories stay as they are (**service** interfaces
   only) — matching post-`024` reality and every audit since. If a task or issue
   implies repository interfaces, **skip it** and note the skip in the backlog.

Changing the **service** contracts (`ProductVariantServiceInterface`,
`ProductMediaServiceInterface`, `ProductServiceInterface`) is allowed and **is
required** here — REQ-035-002/003 change method signatures.

**Read the `030-vendor-audit` post-merge review note in
`specs/SPEC-KIT-BACKLOG.md` before writing any Vendor-surface code.** Running
that module's never-executed suite later surfaced four real bugs the "tests
written but not run" override had hidden — the worst being a `tenant_id` cached
in a controller constructor, which is always `null`. Treat the no-test override
as a reason for *more* care in code review, not less.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes other docs on
   conflict. Principle I (Tenant Isolation) drives REQ-035-002/003; Principle IV
   (Layered Guards and RBAC, **NON-NEGOTIABLE**) drives REQ-035-001/006;
   Principle III drives REQ-035-005/007; Principle VII drives REQ-035-008.
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/035-product-audit/spec.md`
   - `specs/035-product-audit/plan.md`
   - `specs/035-product-audit/research.md`
   - `specs/035-product-audit/data-model.md`
   - `specs/035-product-audit/contracts/api-contracts.md`
   - `specs/035-product-audit/tasks.md`
   - `specs/035-product-audit/quickstart.md`
   - `specs/035-product-audit/checklists/requirements.md` (all items already `[x]`)
5. Module docs: `documentation/modules/product.md`,
   `documentation/multitenancy.md` ("Vendor Multi-Tenancy Special Case"),
   `documentation/business-requirements/guest-user.md` (the guest-browsing
   requirement behind REQ-035-004)
6. Live precedents in `master` (reuse — do not reinvent):
   - **`Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php`**
     — already merged (`030-vendor-audit`, commit `c64ccff`). This is the fix
     for REQ-035-001.
   - **`Modules/Brand/App/Providers/RouteServiceProvider.php::mapVendorApiRoutes()`**
     — merged last session by `034`; shows exactly how a non-Vendor module
     mounts that middleware on its `api/vendor` group.
   - **`Modules/Brand/App/Http/Controllers/Vendor/BrandController.php`** — the
     correct lazy per-action `tenantId()` accessor shape.
   - **`Modules/Brand/tests/Feature/BrandVendorDualScopingTest.php`** and
     `Modules/Vendor/tests/Feature/VendorPortalDualScopingTest.php` — the
     dual-scoping test shape to mirror.
   - **`Modules/Tenant/App/Enums/TenantTypeEnum.php`** — the canonical enum
     helper set for REQ-035-005.
   - Completed AUDIT merge rows in `specs/SPEC-KIT-BACKLOG.md` (`025`–`034`)

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before changing behavior. Use Context7 with those versions if
framework behavior needs verification. If Context7 fails, stop and report — do
not guess.

---

## Ground truth: what `Modules/Product` actually looks like today

Every fact below was verified against the code on 2026-07-31. Re-verify before
editing; **the code is authoritative if it has moved**. Several of these
contradict `spec.md`/`plan.md`/`tasks.md` — where they do, this section wins and
you must record the deviation.

**Layering:** `ProductService`/`ProductVariantService` extend `BaseService` and
implement their interfaces; repositories extend `CustomBaseRepository`;
Admin/Tenant/Vendor/User controllers all extend BaseModule's `BaseController`.
Resource namespace casing is lowercase `resources`:
`Modules\Product\App\resources\{Admin,Tenant,Vendor,User}\...`.
`ProductMediaService` is the odd one out — it implements
`ProductMediaServiceInterface` but extends nothing (see the fatal below).

### 1. The Vendor tenant bug is in **three** places, not one

`spec.md` names only `Vendor/ProductController.php:97`. Fixing only that leaves
create/update broken. All three read `user()->tenant_id`, an attribute
`VendorAdmin` does not have:

- `App/Http/Controllers/Vendor/ProductController.php::resolvedTenantId()` —
  `Auth::guard($this->guard)->user()?->tenant_id` + `abort_if(..., 401)`. Feeds
  `indexFilters()` and `requireVendorOwnership()`.
- `App/Services/ProductService.php::resolvedTenantId()` (~line 236) — the
  guard-loop `['tenant-api','user-api','vendor-api']` version. `createOne()`
  stamps `$data['tenant_id']` from it, so **vendor product creation writes a
  null/0 tenant** (or throws "unauthenticated").
- `App/Http/Requests/Vendor/Product/{Store,Update}ProductRequest::resolvedTenantId()`
  — feeds `Rule::exists('brands', 'id')->where('tenant_id', $tenantId)` and the
  same for `categories`, so **every brand/category reference fails validation**
  for a vendor today.

`App/Services/ProductVariantService.php::resolvedTenantId()` (~line 143) has the
same bug but is **dead code** — nothing calls it; its own docblock says it is
"kept for symmetry". Delete it rather than fixing it.

`App/Providers/RouteServiceProvider.php::mapVendorApiRoutes()` currently mounts
only `'api'` — no tenant middleware. The file also lacks
`declare(strict_types=1);`.

### 2. The variant IDOR

`Tenant/ProductVariantController::update()`/`destroy()` call
`loadOwnedProduct($productId)` (correct — parent ownership) and then:

```php
$variant = $this->variantService->updateVariant($variantId, $request->validated());
$this->variantService->deleteVariant($variantId);
```

`ProductVariantService::updateVariant(int $variantId, array $data)` looks the
variant up by id alone; `deleteVariant(int $variantId)` is a bare
`$this->variantRepository->deleteOne($variantId)`. **Neither takes or checks
`productId` or `tenant_id`.** Any tenant admin owning one product can mutate or
delete any variant in the database.

### 3. The image IDOR

`Tenant/ProductImageController::delete(int $productId, int $imageId)` checks the
parent, then calls `$this->mediaService->delete($imageId)` —
`ProductMediaService::delete()` looks the image up by id alone, unlinks the file
and deletes the row. Same class of hole.

**`reorder()` is NOT vulnerable** — `ProductImageRepository::reorder()` already
scopes each update `->where('product_id', $productId)`. Do not "fix" it.
`upload()` writes `product_id` from the validated parent, also fine.

### 4. `route:list` fatals repo-wide — and it is Product's fault

`BaseController` declares `abstract protected function getService(): BaseServiceInterface;`.
`Tenant/ProductImageController::getService(): ProductMediaServiceInterface`
narrows that return type, but **`ProductMediaServiceInterface` does not extend
`BaseServiceInterface`** — so PHP rejects the override with a fatal
incompatible-return-type error the moment the class is loaded.

Consequence: `php artisan route:list` dies for the **entire repository**, which
is why `032-settings` could not machine-verify its Postman collections. That
note in `SPEC-KIT-BACKLOG.md` ends with "Belongs to `035-product-audit`." This
is **in scope** — treat it as part of REQ-035-003's file.

Recommended fix (least invasive, matches Brand's Vendor/User controllers):
`ProductImageController` never uses a single `BaseController` handler
(`handleIndex`/`handleShow`/…) — it only uses `ApiResponseTrait` helpers. Drop
the `BaseController` inheritance, extend `App\Http\Controllers\Controller` and
`use ApiResponseTrait`, and delete the three stub methods `getService()`,
`resourceClass()` and `collectionClass()` (the latter two currently return
`ProductVariantResource::class` with a `// unused; satisfies base` comment).
If you choose a different fix, it must leave `php artisan route:list` loadable —
but **do not run it as a test-suite proxy**; reason about it statically, or run
`route:list` alone (it is not a test) if you want the confirmation.

### 5. Storefront guest access — the spec's clarification rests on a false premise

`spec.md`'s Clarification and `research.md` both say to "reuse the platform's
existing domain/subdomain tenant-resolution mechanism". **That mechanism does not
exist.** Verified: no middleware anywhere resolves a tenant from `getHost()`, a
domain or a subdomain (`Modules/*/App/Http/Middleware/` holds only three
`CheckPermission` classes and `ResolveVendorTenantMiddleware`), and the
`tenants` table has **no `domain` column** — only `code`, `email`, `phone`, etc.

`User/ProductController::resolvedTenantId()` today loops
`['user-api','tenant-api','vendor-api']` and `abort(401)` if none is
authenticated; the constructor forces `auth:user-api` with a comment admitting
the gap.

**Decision to take (do not invent a third option):** resolve the storefront
tenant from a **public, validated `X-Tenant-ID` header** — the constitution
already names a validated `X-Tenant-ID` header as a first-class tenant-context
source, and it needs no schema change. Specifically:

- Prefer the authenticated user's `tenant_id` when a `user-api` (or other scoped)
  guard is authenticated — identical results to today for logged-in customers.
- Otherwise read `X-Tenant-ID`, reject non-numeric/absent values, and confirm the
  tenant exists and is active before use.
- Unresolvable tenant → **404**, not 401 and not a default-tenant guess
  (anti-enumeration parity with the vendor middleware).
- `tenant_id` still never comes from the request body.

Record this as an explicit deviation from the spec's "domain/subdomain" wording
in the backlog note, the module doc, and the final report. **Stop and ask** if
the human would rather add a `tenants.domain` column — that is a migration and
this audit is explicitly no-schema-change.

### 6. Enums — add, never replace

`App/Enums/{ProductStatus,ProductType,AttributeType,WeightUnit}.php` are backed
enums that already have `label()`, `values()` and `labels()`. Outside the enum
files the only external calls anywhere in `Modules/` are `::values()` and
`::tryFrom()`. So: **add** `getValues`, `getNames`, `toArray`, `isValidValue`,
`isValidName` per `TenantTypeEnum`'s shape and **keep `values()`/`labels()`** —
deleting them breaks the Vendor/Tenant/Admin FormRequests that call
`implode(',', ProductType::values())`.

### 7. ACL and resources

- `config/vendor_acl.php` declares five keys; `Vendor\ProductController` mounts
  four. `vendor.products.submit` is dead — `submitForReview` is gated by
  `vendorPermission:vendor.products.update`.
- `App/resources/Tenant/AttributeValue/` has `AttributeValueResource.php` and
  **no `AttributeValueCollection.php`**. `AttributeValueController::collectionClass()`
  returns `AttributeValueResource::class`, and `byAttribute()` returns
  `AttributeValueResource::collection($values)`. Compare with the sibling
  `Attribute/` and `AttributeGroup/` folders, which both have Collections.

### 8. Tests

`Modules/Product/tests/{Feature,Unit}` contain only `.gitkeep`. There is **no**
`Modules/Product/Database/Factories/` directory at all. `phpunit.xml` registers
suites through `Brand` (added last session) — no `Product` suite.

**Working tree:** `master` at `f533668` ("commit plan"), with an untracked
`.zcode/plans/plan-sess_*.md` — leave that file alone, do not commit it.

---

## Scope (do exactly this — nothing more)

Confirmed already compliant and **not to be touched**: Admin/Tenant layering,
`ApiResponseTrait` envelope, `failedValidation()` overrides via `BaseFormRequest`,
Admin/Tenant ACL key/route parity, `tenant_id` never trusted from the body on
Admin/Tenant, Tenant cross-tenant access already 404s, `ProductAttribute`/
`ProductAttributeGroup` tenant scoping, the variant-generation matrix algorithm,
`ProductImageRepository::reorder()`'s scoping.

| REQ | Severity | Work |
|-----|---|------|
| **REQ-035-001** | **CRITICAL** | Vendor Product surface dual-scopes via `X-Tenant-ID` + `approved` `tenant_vendors`, using the **existing shared middleware**; fix all **three** tenant-resolution sites. Missing/invalid/non-approved → **404** |
| **REQ-035-002** | **CRITICAL** | `updateVariant()`/`deleteVariant()` verify the variant belongs to the claimed `productId`; mismatch → 404 |
| **REQ-035-003** | HIGH | Image delete verifies the image belongs to the claimed `productId`; mismatch → 404. **Plus** the `getService()` fatal in that controller |
| **REQ-035-004** | HIGH | Storefront allows guest browsing, tenant resolved from validated `X-Tenant-ID` (see §5), authenticated behavior unchanged |
| **REQ-035-005** | MEDIUM | All four enums gain the standard helper set (additive) |
| **REQ-035-006** | LOW | Dead `vendor.products.submit` ACL key wired or removed |
| **REQ-035-007** | LOW | `AttributeValueCollection` created and adopted |
| **REQ-035-008** | HIGH | Feature tests + `Product` suite in `phpunit.xml` — **write only, never run** |

### Clarifications already resolved (do not reopen)

- A vendor omitting `X-Tenant-ID` gets **404**, not a default-tenant guess.
- Non-approved / pending / suspended / rejected / nonexistent relationships are
  **indistinguishable** from each other and from "no such product".
- No `tenant_id` column is added to `VendorAdmin`.
- A mismatched parent/child pair returns **404**, never 403 and never a silent
  success.
- REQ-035-002/003 are **additive ownership queries**, not a redesign of the
  variant or media flow.
- Storefront scope is **browsing only** (`index`/`show`) — no guest cart or
  guest checkout work (owned by `Cart`/`Order`).
- Admin's cross-tenant capability is unchanged.

### Hard constraints (do not violate)

- **Zero behavior regression** for Admin/Tenant CRUD, variant generation,
  translations, import/export, and for already-authenticated storefront
  customers. The Vendor surface has no working behavior to preserve.
- `tenant_id` never from the request body on any scoped guard.
- Cross-tenant / unapproved-workspace / mismatched-parent access → **404, never 403**.
- Ownership checks live at the **Service** layer (defense in depth — a future
  job or console command must be protected too), with the controller passing
  `$productId` in. Do not implement the check only in the controller.
- Keep layering: `Controller → ServiceInterface → Service → Repository → Model`
  (concrete repositories; **no** repository interfaces; controllers never touch a
  repository directly).
- Module conventions: `ApiResponseTrait`, `BaseFormRequest`, API Resources,
  eloquentfilter, `declare(strict_types=1)` on new PHP files.
- Any new user-facing string needs a key in **both** `Modules/Product/lang/en/app.php`
  and `Modules/Product/lang/ar/app.php`.
- Do not modify unrelated modules (`Modules/Vendor`'s middleware is **consumed**,
  not edited), do not overwrite unrelated WIP, do not commit secrets, do not
  force-push `master` or rewrite unrelated history.

### Out of scope

- `app/Traits/ResolvesTenantContext.php` and its Shipping/Inventory/Pricing
  callers (the same root-cause bug, separately flagged).
- Any change to Admin/Tenant tenant scoping, or to Admin's cross-tenant view.
- Schema changes — **no migration in this audit**.
- The variant-generation algorithm.
- Price-field float casting in resource output (spec lists it as a Low gap but
  issues **no REQ** for it) — report, do not fix.
- Pricing module work (036) — only leave Product's vendor-resolution pattern
  clean for it to cite as precedent.

---

## Phase A — Branch & active feature setup

1. `git status`. `master` is at `f533668` with one untracked `.zcode/plans/` file;
   preserve any WIP you find, and stop for human guidance if it cannot be
   isolated safely. Never discard or reset unrelated work.
2. Branch from up-to-date `master`:

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 035-product-audit 2>/dev/null || git checkout -b 035-product-audit
   # if the branch exists but is behind master:
   git merge master
   ```

3. Point the active feature at this spec:

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/035-product-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (Git Bash / WSL is fine on Windows. If unavailable, manually confirm `tasks.md`
   exists and FEATURE_DIR = `specs/035-product-audit`.)

5. `specs/035-product-audit/checklists/requirements.md` is already fully checked —
   confirm, don't re-derive.

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` (per `.claude/commands/speckit.implement.md` /
`.cursor/commands/speckit.implement.md`) against `specs/035-product-audit/tasks.md`.
Mark each task `[X]` as you finish it.

Order: Setup (T001–T002) → **US1 (T003–T006)** + **US2 (T007–T010)** →
US3 (T011–T012) → US4 (T013–T015) → US5 (T016) → US6 (T017–T018) →
US7 (T019–T020) → Polish (T021–T023).

US1 and US2 are the two NON-NEGOTIABLE fixes and land first. T022 ("run
quickstart scenarios end-to-end") becomes a code walkthrough, not a test run.
T023 is already satisfied (`issued`, #302–#324); Phase D flips the backlog to
`merged` — do **not** recreate GitHub issues.

---

### REQ-035-001 — Vendor tenant resolution (T003–T006) — CRITICAL

**Override to `tasks.md` T003: do NOT create a Product-local middleware.**
`tasks.md`, `plan.md` and `data-model.md` were written 2026-07-08, before
`030-vendor-audit` merged and before `034-brand-audit` established the reuse
precedent. `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php`
already exists and is mounted by **three** later modules (VendorAdmin `031`,
Settings `032`, Brand `034`). A fourth divergent copy of a NON-NEGOTIABLE
security check is strictly worse than reuse. **Reuse it**, and record the
deviation from T003 in the backlog note and module doc. If you find the
middleware missing or materially different from `034`'s description, stop and ask.

**Override to `tasks.md` T004:** it says register the middleware in
`ProductServiceProvider.php`. Route groups live in
`Modules/Product/App/Providers/RouteServiceProvider.php` — mount it there,
copying Brand's `mapVendorApiRoutes()` verbatim in shape:

```php
Route::prefix('api/vendor')
    ->middleware(['api', ResolveVendorTenantMiddleware::class])
    ->group(module_path($this->name, '/routes/vendor-api.php'));
```

Keep an explanatory docblock (why the middleware is there, that it is reused not
reimplemented, and that it 404s before any Product controller runs). Adding
`declare(strict_types=1);` to that file is fine; don't reformat unrelated lines.

**T005 — rewrite the three tenant-resolution sites (§1 above):**

- `Vendor\ProductController`: delete the `user()?->tenant_id` lookup and its
  `abort_if(..., 401)`. **Resolve lazily, per action — never in the
  constructor.** This controller binds middleware in `__construct()`, so Laravel
  instantiates it *before* the route middleware pipeline runs; a `tenant_id`
  captured there is always `null`. That exact bug shipped in `030` and caused a
  `TypeError`/500 on every payout-account call. Mirror Brand's shape:

  ```php
  protected function tenantId(): ?int
  {
      return (int) request()->input('tenant_id') ?: null;
  }
  ```

  `index()`, `show()`, `store()`, `update()`, `destroy()` and `submitForReview()`
  return the 404 `errorResponse` if it is null (defense in depth — the middleware
  should have caught it). `resolvedVendorId()` reads `vendor_id` from the JWT and
  stays as-is.
- `ProductService::resolvedTenantId()`: when the `vendor-api` guard is
  authenticated, take the middleware-merged `request()->input('tenant_id')`
  rather than `user()->tenant_id`. Leave the `tenant-api`/`user-api` branches
  behaving exactly as today (`user()->tenant_id`) so Tenant CRUD does not
  regress. Keep the `unset($data['tenant_id'])` body-stripping and the
  `vendor_id` stamping untouched.
- `Vendor\{Store,Update}ProductRequest::resolvedTenantId()`: same treatment, so
  the `brands`/`categories` `Rule::exists(...)` constraints validate against the
  real workspace.
- Delete `ProductVariantService::resolvedTenantId()` (dead, same bug).
- Preserve everything else on the Vendor surface: the `vendorPermission:`
  middleware map, `requireVendorOwnership()`'s `vendor_id` + `tenant_id`
  `firstOrFail()` 404 shape, eager-loads, resource/collection wrappers,
  `status => prohibited` on Store.

**T006 — write** `Modules/Product/tests/Feature/ProductVendorDualScopingTest.php`
mirroring `Modules/Brand/tests/Feature/BrandVendorDualScopingTest.php`: approved
workspace → 200 with that tenant's products; missing header, non-numeric header,
nonexistent tenant, pending/suspended/rejected relationship → 404 with
**identical bodies** (assert the anti-enumeration parity, not just the status); a
Tenant B product invisible under a Tenant A workspace; and — the regression the
three-site fix exists for — a vendor `store()` under an approved workspace
persists the correct `tenant_id` and accepts a `brand_id` from that tenant.
Write it; do not run it.

### REQ-035-002 — Variant ownership (T007–T010) — CRITICAL

- `ProductVariantServiceInterface`: change to
  `updateVariant(int $productId, int $variantId, array $data): Model` and
  `deleteVariant(int $productId, int $variantId): bool` (pick one parameter
  order and use it consistently in both).
- `ProductVariantService`: load the variant and reject unless
  `(int) $variant->product_id === $productId`. Use the same not-found exception
  path the method already uses (`throw new Exception(__('product::app.products.not-found'))`)
  so the controller's existing `handleNotFoundException($e)` maps it to 404 —
  do **not** introduce a new error shape or a 403.
- `deleteVariant()` currently delegates straight to `deleteOne($variantId)`; it
  must load and verify first.
- Keep the per-tenant SKU-uniqueness check and the `attributeValues` sync exactly
  as they are.
- `Tenant/ProductVariantController::update()`/`destroy()`: pass `$productId`
  through. `loadOwnedProduct($productId)` stays — it is the tenant gate; the new
  check is the parent-child gate. Both are required.
- Grep for every other caller of these two methods before changing the signature
  (jobs, observers, seeders, other controllers) and update them.

**T010 — write** `Modules/Product/tests/Feature/ProductVariantOwnershipTest.php`:
owned `productId` + foreign `variantId` → 404 on both `PUT` and `DELETE`, and the
foreign variant still exists afterwards (assert persistence, not just the status
code); a legitimate pair still 200s; a variant belonging to another *tenant's*
product is equally invisible.

### REQ-035-003 — Image ownership + the `getService()` fatal (T011–T012) — HIGH

- `ProductMediaServiceInterface::delete(int $productId, int $imageId): bool`;
  `ProductMediaService::delete()` verifies `(int) $image->product_id === $productId`
  before unlinking the file or deleting the row — the ordering matters, a
  mismatch must not delete the file.
- Preserve the existing "promote the next image to primary" behavior.
- `Tenant/ProductImageController::delete()` passes `$productId` through.
- Fix the incompatible `getService()` return type per §4 (recommended: drop
  `BaseController`, use `App\Http\Controllers\Controller` + `ApiResponseTrait`,
  delete the three stub methods). Keep every response body and status code in
  `upload()`/`reorder()`/`delete()` byte-identical.
- Do not touch `reorder()`'s scoping (already correct) or `upload()`.

**T012 — write** `Modules/Product/tests/Feature/ProductImageOwnershipTest.php`:
owned `productId` + foreign `imageId` → 404, the foreign image row **and its
file** survive; a legitimate delete still 200s and still promotes the next image
to primary.

### REQ-035-004 — Storefront guest access (T013–T015) — HIGH

Implement per §5 (validated public `X-Tenant-ID`, authenticated `tenant_id`
preferred, unresolvable → 404). Concretely:

- Remove `$this->middleware('auth:'.$this->guard);` from `User\ProductController`'s
  constructor and replace the stale comment with one describing the new
  mechanism. Keep `Auth::setDefaultDriver($this->guard)`.
- Rewrite `resolvedTenantId()` to return `?int`: authenticated scoped guard
  first, then the validated header, then `null`. `index()` and `show()` return
  the 404 `errorResponse` when it is null — **not** `abort(401)`.
- The `published => true` forced filter, the publishability rules, eager-loads,
  `per_page` default of 12 and both resource wrappers stay exactly as they are.
- Confirm nothing downstream of `index()`/`show()` assumes an authenticated user
  (`Auth::user()` calls in `ProductService::getAll()`, the filter, the resources,
  or the observer). If something does, fix that too and say so.
- If a new user-facing string is needed, add it to `lang/en/app.php` **and**
  `lang/ar/app.php`.

**T015 — write** `Modules/Product/tests/Feature/ProductStorefrontGuestAccessTest.php`:
guest + valid `X-Tenant-ID` → 200 with only that tenant's published products;
guest + missing/invalid/nonexistent header → 404; guest cannot see another
tenant's product or an unpublished one; an authenticated customer gets identical
results **and** their own `tenant_id` still wins over a conflicting header.

### REQ-035-005 — Enum helpers (T016) — MEDIUM

Additive only, per §6. Copy `Modules\Tenant\App\Enums\TenantTypeEnum`'s method
bodies verbatim in shape (`getValues`, `getNames`, `toArray`, `isValidValue`,
`isValidName`); keep each enum's existing `label()`, `values()`, `labels()`.
Apply to all four: `ProductStatus`, `ProductType`, `AttributeType`, `WeightUnit`.

### REQ-035-006 — Dead ACL key (T017) — LOW

`vendor.products.submit` exists in `config/vendor_acl.php` but nothing enforces
it. Decision rule — do not guess:

1. Check how vendor roles are seeded/assigned (`Modules/VendorAdmin`, any ACL
   seeder). If vendor roles are granted the full module key set automatically,
   **wire it**: change `submitForReview`'s middleware from
   `vendorPermission:vendor.products.update` to
   `vendorPermission:vendor.products.submit`.
2. If roles are hand-assigned per key, wiring it would start rejecting vendor
   admins who hold `update` but not `submit` — a live behavior change. In that
   case **remove the key** from `vendor_acl.php` (and its `lang` entry if it is
   otherwise unused) and note it.

Either way, state which branch you took and why. If the evidence is ambiguous,
**ask** rather than shipping a live permission change.

### REQ-035-007 — `AttributeValueCollection` (T018) — LOW

Create `App/resources/Tenant/AttributeValue/AttributeValueCollection.php`
structurally cloned from the sibling `Attribute/AttributeCollection.php` (same
namespace casing, same `$collects`/`toArray` shape). Adopt it in
`AttributeValueController::collectionClass()` and in `byAttribute()`'s
`AttributeValueResource::collection(...)` call. **Response shape must not
change** — verify the sibling Collection does not add pagination/meta keys that
the raw `::collection()` call omitted; if it does, say so before adopting it in
`byAttribute()`.

### REQ-035-008 — Tests (write only) (T002, T006, T010, T012, T015, T019–T020)

- Add `<testsuite name="Product"><directory>Modules/Product/tests</directory></testsuite>`
  to `phpunit.xml` after the `Brand` entry, matching the existing shape.
- Keep the `.gitkeep` in `tests/Unit/`.
- There is **no** `Modules/Product/Database/Factories/` directory. Either create
  `ProductFactory` (+ whatever variant/image/attribute fixtures you need,
  handling translations and the category pivot) or build fixtures inline; pick
  whichever matches `Modules/Brand/tests` and `Modules/Vendor/tests`, and state
  which you chose.
- Files: `ProductVendorDualScopingTest.php`, `ProductVariantOwnershipTest.php`,
  `ProductImageOwnershipTest.php`, `ProductStorefrontGuestAccessTest.php`,
  `ProductControllerTest.php` (Admin/Tenant CRUD 401/403/422/200/201/404, plus
  variant generation and translation coverage per T019–T020).
- **Write them correctly and completely; never execute them.** Given the `030`
  post-merge experience, re-read each assertion against the real controller and
  `BaseFormRequest::failedValidation()`'s `{errors, message, statusCode}` shape —
  it has **no** `success` key.

---

### Observed, out of scope unless you confirm

Report these; do not fix them silently.

- Price fields cast to PHP `float` in resource output despite `DECIMAL(10,2)`
  storage (spec Low gap, no REQ issued).
- `documentation/multitenancy.md` claims `BelongsToTenant` usage that `Product`
  does not have (doc fix belongs in Phase D, not the code).
- `ProductVariantController::generate()` returns `internalServerErrorResponse($e)`
  for a not-found product, where `index`/`update`/`destroy` return 404 —
  inconsistent, but outside REQ-035-002's ownership fix.
- Any *other* module whose controllers narrow `getService()` the same way
  `ProductImageController` does (grep while you're there; report, don't fix).

### Validation gates (must pass before merge — tests excluded)

```bash
./vendor/bin/pint --dirty
```

- Confirm by code inspection: quickstart scenarios 1–4; Scenario 5 by reviewing
  Admin/Tenant CRUD, variant generation, image upload/reorder, import/export and
  translation paths for regressions.
- Product's `RouteServiceProvider` mounts `Modules\Vendor\...\ResolveVendorTenantMiddleware`
  on the whole `api/vendor` group; **no Product-local copy of it exists**.
- No file under `Modules/Product` still reads `user()->tenant_id` on the
  `vendor-api` guard; `Vendor\ProductController` resolves lazily inside each
  action, never in `__construct()`.
- `updateVariant`/`deleteVariant`/media `delete` all take `$productId` and verify
  it; every call site was updated.
- `ProductImageController` no longer breaks class loading (`route:list` is
  loadable).
- Storefront `index`/`show` reachable unauthenticated; unresolvable tenant → 404;
  authenticated results unchanged.
- Four enums expose the full helper set **and** still expose `values()`/`labels()`.
- No key in `config/vendor_acl.php` is unreferenced.
- `AttributeValueCollection` exists and is adopted; output shape unchanged.
- `phpunit.xml` has a `Product` suite; the five test files exist.
- New lang keys exist in both `en` and `ar`.
- **Do not** run `php artisan test` or PHPUnit in any form.

### Commit style on the feature branch

Conventional commits, small and focused, explaining why:

- `fix(product): dual-scope vendor surface via shared ResolveVendorTenantMiddleware`
- `fix(product): verify variant belongs to parent product before mutation`
- `fix(product): verify image belongs to parent product before deletion`
- `fix(product): restore route:list by removing incompatible getService override`
- `feat(product): allow guest storefront browsing via validated tenant header`
- `refactor(product): add standard helper set to catalog enums`
- `chore(product): resolve dead vendor ACL key and add AttributeValueCollection`
- `test(product): add vendor dual-scoping, ownership, and guest-access coverage`
- `docs(product): document vendor workspace resolution and ownership checks`

No `Co-Authored-By` trailer. Commit only files belonging to this audit; no secrets
(and not the untracked `.zcode/plans/` file).

---

## Phase C — Merge into `master`

After Pint is clean and all requirement tasks are done (tests written, not run):

1. Push the feature branch if a remote is used:

   ```bash
   git push -u origin 035-product-audit
   ```

2. Merge into `master` (FF preferred; `--no-ff` acceptable to match recent audits):

   ```bash
   git checkout master
   git pull origin master
   git merge --ff-only 035-product-audit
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

### 1. `documentation/modules/product.md`

At minimum, document:

- The Vendor surface is dual-scoped via `X-Tenant-ID` + an `approved`
  `tenant_vendors` row, enforced by `Modules\Vendor`'s shared
  `ResolveVendorTenantMiddleware` (**reused**, not reimplemented — deviating from
  `tasks.md` T003/T004 because `030`/`034` merged in the interim), mounted on the
  whole `api/vendor` group; missing/invalid/non-approved → 404 anti-enumeration
- That the pre-fix vendor surface was non-functional in **three** places
  (controller, service, both FormRequests), so vendor clients must now send
  `X-Tenant-ID`
- Controllers resolve the workspace **lazily per action**, and why
- Variant and image mutation now verify the child belongs to the claimed parent
  product; mismatch → 404 (this was an exploitable cross-tenant IDOR)
- Storefront browsing is now **public**: tenant resolved from an authenticated
  claim when present, otherwise a validated `X-Tenant-ID`; unresolvable → 404 —
  and note this deviates from the spec's "domain/subdomain" clarification because
  no such mechanism exists in the codebase and adding one needs a migration
- The `ProductImageController::getService()` fatal that broke `route:list`
  repo-wide is fixed
- Enum helper set added; dead vendor ACL key resolved; `AttributeValueCollection`
  added
- Test suite registered in `phpunit.xml`; tests written but **not yet executed**
- Note spec `035-product-audit` implemented & merged; bump the code-verified date

### 2. Other `documentation/` touchpoints (only if stale)

Fix **only real contradictions**:

- `documentation/api-reference.md` — Vendor Product endpoints now require
  `X-Tenant-ID`; storefront Product endpoints are public and take an optional
  `X-Tenant-ID`; document the 404 semantics for both
- `documentation/multitenancy.md` — add Product to the list of modules using the
  shared vendor-workspace middleware, and correct the `BelongsToTenant` claim for
  `Product` (the trait does not exist; manual filtering is still the interim rule)
- `documentation/business-rules.md` / `business-requirements/guest-user.md` —
  guest storefront browsing is now supported for Product
- `documentation/README.md` / status matrix — only if Product notes contradict
- The `032-settings` backlog note's "known blocker" about `route:list` — record
  that it is now resolved
- Do not churn planning docs unless they actively mislead implementers

### 3. `specs/SPEC-KIT-BACKLOG.md`

The Product row is at roughly line 59
(`| Product | AUDIT | 3 — Catalog | 035-product-audit | issued | ... |`). Change
`issued` → `merged`, preserve issues #302–#324, and write an accurate note
covering:

- merge commit SHA and merge method (FF / `--no-ff`)
- **Critical (Principle IV, NON-NEGOTIABLE)**: vendor workspace resolution fixed
  by reusing `Modules/Vendor`'s `ResolveVendorTenantMiddleware` — note the
  deviation from `tasks.md` T003 ("create a Product-local middleware") and T004
  ("register in ProductServiceProvider"), and why; note the bug was in **three**
  sites, not the one the spec identified
- lazy per-action `tenant_id` resolution, citing the `030` constructor-caching bug
- **Critical (Principle I)**: the variant IDOR and the image IDOR, what an
  attacker could do before, and that the check lives at the Service layer
- The `ProductImageController::getService()` incompatible-return-type fatal that
  broke `php artisan route:list` repo-wide — explicitly closing the blocker
  recorded in the `032-settings` milestone note
- **High**: guest storefront access, and the **deviation** from the spec's
  domain/subdomain clarification (no such mechanism or `tenants.domain` column
  exists; validated public `X-Tenant-ID` used instead, no schema change)
- Medium/Low: enum helpers (additive — `values()`/`labels()` retained), the ACL
  key decision and which branch you took, `AttributeValueCollection`
- High: feature tests written + `phpunit.xml` `Product` suite registered
- Explicit: **tests written/registered but not executed** (human direction)
- Explicit: **no repository interfaces added** (human direction)
- Anything left open (price float casting; the `generate()` error-shape
  inconsistency; any other module found narrowing `getService()`)
- Branch `035-product-audit`

Also append a short **Implementation milestone** entry to the Tier checkpoint log,
matching the shape of the `030`/`032`/`034` entries.

Mark relevant tasks `[X]` once the backlog update is complete (T023's intent is
satisfied by the existing `issued` issues; Phase D's `merged` status completes it).

---

## Definition of done

- [ ] REQ-035-001 through REQ-035-008 implemented (tests written, not run)
- [ ] Vendor surface dual-scoped via the **shared** middleware; no Product-local copy
- [ ] All three vendor tenant-resolution sites fixed; the dead one deleted
- [ ] `tenant_id` resolved lazily per action, never cached in a constructor
- [ ] Variant and image mutation verify parent ownership at the Service layer
- [ ] `route:list` loads again — no incompatible `getService()` override
- [ ] Guest storefront browsing works; authenticated behavior unchanged; 404 on
      unresolvable tenant
- [ ] Four enums gained helpers without losing `values()`/`labels()`
- [ ] No dead key in `config/vendor_acl.php`; `AttributeValueCollection` adopted
- [ ] New lang keys in both `en` and `ar`
- [ ] `Product` suite registered in `phpunit.xml`; five test files written
- [ ] No repository interfaces created or bound; no controller calls a repository
- [ ] No test runner invoked at any point
- [ ] Pint clean on touched PHP files
- [ ] `035-product-audit` merged and pushed to `master`
- [ ] `documentation/modules/product.md` (+ related stale docs) updated
- [ ] `SPEC-KIT-BACKLOG.md` status `merged` with real SHA + overrides noted
- [ ] No unrelated work or secrets included (`.zcode/plans/` stays untracked)

## Stop conditions

Stop and ask the human if:

- `Modules/Vendor`'s `ResolveVendorTenantMiddleware` is missing or behaves
  differently from `034`'s description;
- the human would prefer a `tenants.domain` column / real subdomain resolution
  for REQ-035-004 instead of the validated `X-Tenant-ID` decision in §5 (that is
  a migration, and this audit is no-schema-change);
- fixing the `getService()` fatal cannot be done without changing
  `ProductImageController`'s public responses;
- the `vendor.products.submit` decision rule is ambiguous — wiring it is a live
  permission change and must be confirmed;
- adopting `AttributeValueCollection` would change the response shape of
  `byAttribute()`;
- a signature change to `updateVariant`/`deleteVariant`/`delete` has callers
  outside `Modules/Product` that you would have to modify;
- unrelated dirty work cannot be isolated safely;
- a change would violate Constitution Principles I, II, or IV;
- GitHub authentication or push permission is unavailable, or the merge would
  require destructive Git operations;
- any task appears to require creating a repository interface (skip + confirm).

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary — the two Critical fixes first (vendor
   dual-scoping, then the variant/image IDOR);
3. Pint result only — state explicitly that tests were **not** run;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. skipped items (repository interfaces; every test-execution task; the
   Product-local middleware from T003 and why; the `ProductServiceProvider`
   registration from T004 and why);
7. decisions taken on the flagged ambiguities (storefront tenant-resolution
   mechanism vs. the spec's domain/subdomain wording, the `getService()` fatal
   fix shape, the `vendor.products.submit` branch, factory vs. inline fixtures);
8. any pre-existing duplicate/orphaned variant or image data a human should audit
   before relying on the new ownership checks, plus remaining risks or blockers.
