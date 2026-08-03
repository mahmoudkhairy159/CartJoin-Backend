# Implement `047-shipping-audit` (Shipping Module — Compliance Audit)

## Goal

Implement the already-issued Shipping **AUDIT** spec at `specs/047-shipping-audit/`
using GitHub Spec Kit, merge the work into `master`, then sync
`documentation/` and `specs/SPEC-KIT-BACKLOG.md` so the rollout tracker
reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are complete
(status: `issued`, GitHub issues #619–#634, backlog row ~line 71).

Like `038`–`041`, `043`, `044`, and the merged `045`, this is an **AUDIT**, not
a from-scratch IMPLEMENT. `Modules/Shipping/` is fully implemented (Feature
021) and is the most mature module in Tier 6: zones/methods/rates CRUD,
translatable names, tinyint-backed enums, polymorphic Area linkage, a clean
`Controller → ServiceInterface → Service → Repository → Model` layering across
all four guards, and a `ShippingCalculatorService` that correctly implements
Cart's `ShippingEstimatorInterface` as a DI-bound lazy port. Do **not** rebuild
the module. Close the documented gaps with **zero behavior regression** to zone
resolution, rate matching, the Cart estimator port, or the Tenant/Admin/User
shipment flows.

**Read §3, §4, §5 and §7.1 before writing any code.** All three headline
requirements are real, but the spec pack is **wrong in three places** — the
mechanism prescribed for REQ-047-001 (the shared-trait-only fix) ignores the
`ResolveVendorTenantMiddleware` that seven sibling modules already mount and
that solves both REQ-047-001 *and* REQ-047-002 at the edge; REQ-047-002's
`approved` value is a **tinyint enum (`TenantVendorStatus::APPROVED = 2`), not
the string `'approved'`** the spec/research/T006 all assume; and the spec's
claimed blast radius for the trait (Brand, Product, Pricing, Banner) is false —
only **three** application files import that trait today. On top of that, the
spec never noticed that `shipment_events.status` is a **`string` column feeding
an enum-cast attribute**, so every `POST /shipments/{id}/events` carrying a
non-numeric status raises a raw `TypeError`. What actually ships, and how, is
spelled out below. Record every deviation in the backlog note.

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`,
   `vendor/bin/phpunit`, `composer test`, or any filtered/single-file test
   command. Do not treat a failing or missing test run as a merge blocker.
   You may still **write** the test files in `tasks.md` (T004, T008) — but
   **do not execute them**. T005's cross-module regression run
   (`php artisan test Modules/Brand/tests …`), quickstart's "Regression check",
   and every "STOP and VALIDATE with quickstart" checkpoint become code
   walkthroughs, not test runs. Compensate by re-reading every assertion you
   write against the code it exercises.
2. **NEVER run migrations, queue workers, the scheduler, or any DB command.**
   No `php artisan migrate`, `module:migrate*`, `migrate:fresh`, `queue:work`,
   `schedule:run`, or seeders. This holds even though §7.1 edits a migration
   **file** — editing the file is in scope, running it is not.
3. **Enums and booleans are always `unsignedTinyInteger` — no exceptions.**
   This is a standing project rule and it applies to every column this session
   touches or inspects:
   - A column that models a closed set of states → `unsignedTinyInteger`,
     backed by a PHP 8.1 native **int**-backed enum in `App/Enums/`, cast on
     the model via `protected $casts`. Never a MySQL `enum`, never a `string`,
     never a `varchar` holding a slug.
   - A column that models a yes/no flag → `unsignedTinyInteger` with a `0`/`1`
     default (`is_active`, `is_free`, `is_owner`, …). Never `boolean()`, never a
     `'boolean'` cast on the model — Shipping's existing `is_active` / `is_free`
     columns are already correct in both respects; **leave them alone and do
     not "improve" them into boolean casts**.
   - Validation for such fields is `['integer', Rule::in(SomeEnum::values())]`
     for enums and `['integer', 'in:0,1']` for flags — never `boolean` and
     never a free-form `string`.
   - Comparisons against another module's status column use the owning
     module's enum case value (e.g. `TenantVendorStatus::APPROVED->value`),
     never a hardcoded literal and never a string.
   - This rule is why §7.1 is in scope, and why REQ-047-002 must **not** be
     written as `where('status', 'approved')`.
4. **No new migration file.** `shipment_events.status`'s type change (§7.1) is
   made **in place** in the existing
   `Modules/Shipping/Database/migrations/2026_06_20_230500_create_shipment_events_table.php`,
   matching how this repo's unreleased module migrations are maintained
   (`php artisan module:migrate-fresh-ordered` is the reset path). Do not add
   an `alter`/`change` migration, do not install `doctrine/dbal`, and do not
   run anything. If the human says the table is already live in an environment
   that cannot be reset, **stop and ask** (§Stop conditions) rather than
   guessing.
5. **Do not touch `Modules/Vendor`, `Modules/Inventory`, `Modules/Pricing`,
   `Modules/Brand`, `Modules/Product`, `Modules/Banner`, `Modules/Cart`, or
   `Modules/Order`.** Shipping owns its side of every integration only.
   `ResolveVendorTenantMiddleware` and `TenantVendorStatus` are **consumed**
   (imported, mounted, read) — never edited, never reimplemented.
   `git diff master -- Modules/Vendor Modules/Inventory Modules/Pricing Modules/Brand Modules/Product Modules/Banner Modules/Cart Modules/Order`
   must be empty. The only file outside `Modules/Shipping/` you may modify is
   `app/Traits/ResolvesTenantContext.php` (§3.4) and `phpunit.xml`.
6. **NEVER implement repository interfaces.** `ShipmentService` injects the
   concrete `ShipmentRepository` — keep it that way. The five existing
   contracts (`ShipmentServiceInterface`, `ShippingCalculatorServiceInterface`,
   `ShippingMethodServiceInterface`, `ShippingRateServiceInterface`,
   `ShippingZoneServiceInterface`) stay exactly as they are; do not invent
   repository contracts and do not change any interface signature.
7. **Install no packages.** `composer.json` / `composer.lock` untouched.
8. **Do not commit `prompt.md`.** It is the instruction file for this session
   — leave it out of every commit.
9. **Do not expand scope into IMPLEMENT features.** No `CarrierInterface`, no
   carrier drivers (Aramex/DHL/FedEx/Bosta/J&T), no carrier webhook routes, no
   dimensional weight, no free-shipping-threshold allocation across vendor
   groups, no per-vendor-vs-blended shipping decision, no new ACL keys, no new
   routes, no change to `config/config.php`'s `resolution_order`,
   `weight_unit`, or `bind_cart_estimator` values.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes every other
   doc. Principle I (tenant isolation, 404-not-403 — §3 is a live breach),
   Principle II (Module-First: Shipping reaches Vendor/Order/Product through
   contracts, middleware, or lightweight `DB::table` joins — never a
   cross-module Eloquent write), Principle III (reuse the sibling pattern,
   don't invent — this is the crux of §3.2), Principle IV (dual-scoped vendor
   requests **with** an approved `tenant_vendors` link), Principle VII
   (observability + tests written, not run this session).
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/047-shipping-audit/spec.md`
   - `specs/047-shipping-audit/plan.md`
   - `specs/047-shipping-audit/research.md`
   - `specs/047-shipping-audit/data-model.md`
   - `specs/047-shipping-audit/contracts/api-contracts.md`
   - `specs/047-shipping-audit/tasks.md`
   - `specs/047-shipping-audit/quickstart.md`
   - `specs/047-shipping-audit/checklists/requirements.md`
5. Module docs: `documentation/modules/shipping.md` (partly stale — T-doc
   deliverable, see §8), plus `documentation/multitenancy.md`,
   `documentation/business-rules.md` (Shipping section),
   `documentation/api-reference.md` — the last two only if stale afterwards.
6. Live precedents in `master` (reuse — do not reinvent):
   - **`Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware`** —
     the canonical vendor-guard tenant resolver. Reads `X-Tenant-ID`, validates
     an `approved` `tenant_vendors` row via
     `TenantVendorStatus::APPROVED->value`, returns **404** (never 403) on
     miss/invalid/non-approved, and merges the resolved `tenant_id` into the
     request once. Read it in full before writing §3.2 and §4.
   - **`Modules/Brand/App/Providers/RouteServiceProvider::mapVendorApiRoutes()`**
     — the exact mount shape to copy (`->middleware(['api',
     ResolveVendorTenantMiddleware::class])`), plus its explanatory docblock.
     `Product`, `Pricing`, `Faqs`, `Settings`, `VendorAdmin`, and `Vendor`
     mount it identically.
   - **`Modules/Brand/App/Http/Controllers/Vendor/BrandController::tenantId()`**
     — the lazy `(int) request()->input('tenant_id') ?: null` read, with the
     docblock explaining **why it must not be captured in the constructor**
     (Laravel instantiates controllers once for middleware gathering before the
     pipeline runs). Copy this shape into Shipping's Vendor controller.
   - **`Modules/Pricing/App/Services/ProductPriceService::resolvedScopeTenantId()`**
     — the already-merged precedent for "stop relying on the shared trait's
     vendor branch, read the middleware-merged value instead", including the
     docblock that names this exact bug. Shipping is the second module to adopt
     it.
   - **`Modules/Vendor/App/Enums/TenantVendorStatus`** — `PENDING=1`,
     `APPROVED=2`, `SUSPENDED=3`, `REJECTED=4`, mirroring the
     `tenant_vendors.status` **tinyint** column. This is the value REQ-047-002
     must compare against.
   - **`Modules/Shipping/App/Enums/{ShipmentStatus,ShippingMethodType}`** and
     `Modules/Shipping/Database/migrations/*_create_shipments_table.php` — the
     module's own already-correct tinyint-enum pattern, including the
     `// 1=pending, 2=picked, …` comment above the column. §7.1 replicates it
     for `shipment_events`.
   - **`Modules/Wishlist/tests/Feature/*`** and
     `Modules/Cart/tests/Feature/*` — fixture style (`Tenant::create()`,
     model `::create()` — **not** raw `DB::table()`, **not** factories).
   - Completed AUDIT rows in `specs/SPEC-KIT-BACKLOG.md` (`030`, `033`–`036`,
     `038`–`041`, `043`–`045`) for backlog-note shape.

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before relying on framework behavior. Use Context7 with those
versions if verification is needed; if Context7 fails, stop and report — do
not guess.

---

## Ground truth: verified against the code on 2026-08-03

Re-verify before editing; **the code is authoritative if it has moved**.
Where this section contradicts `spec.md` / `plan.md` / `research.md` /
`data-model.md` / `tasks.md` / `contracts/`, this section wins and you must
record the deviation.

### 1. The module is fully implemented — do not scaffold

| Area | Reality |
|---|---|
| Models | `ShippingZone`, `ShippingMethod` (both `Translatable` + `HasActiveScope` + `Filterable`), `ShippingZoneTranslation`, `ShippingMethodTranslation`, `ShippingZoneRegion` (polymorphic to Area), `ShippingRate`, `Shipment` (`status` cast to `ShipmentStatus`, `nullableMorphs('created_by')`), `ShipmentEvent` (append-only, `UPDATED_AT = null`) |
| Contracts | `ShipmentServiceInterface`, `ShippingCalculatorServiceInterface`, `ShippingMethodServiceInterface`, `ShippingRateServiceInterface`, `ShippingZoneServiceInterface` — all bound in `ShippingServiceProvider`. **No repository interfaces** (keep it that way). `ShippingCalculatorService` **also** implements Cart's `ShippingEstimatorInterface`, bound behind `config('shipping.bind_cart_estimator')` |
| Services | `ShipmentService`, `ShippingCalculatorService`, `ShippingMethodService`, `ShippingRateService`, `ShippingZoneService` — all extend `BaseService` |
| Repositories | `ShipmentRepository`, `ShipmentEventRepository`, `ShippingMethodRepository`, `ShippingRateRepository`, `ShippingZoneRepository` — all extend `CustomBaseRepository` |
| Controllers | `Admin/ShipmentController` (read-only), `Tenant/{Shipment,ShippingMethod,ShippingRate,ShippingZone}Controller`, `Vendor/ShipmentController` (5 actions: `index`, `store`, `show`, `addTracking`, `addEvent`), `User/ShipmentController` (`listForOrder`, `track`) |
| Requests | `Tenant/Shipment/{UpdateShipmentRequest,AddTrackingRequest,AddShipmentEventRequest}`, `Tenant/{ShippingMethod,ShippingRate,ShippingZone}/{Store,Update}*Request`, `Vendor/Shipment/StoreVendorShipmentRequest` — all extend `BaseFormRequest`. The Vendor controller **reuses** the Tenant `AddTrackingRequest` / `AddShipmentEventRequest` (deliberate; do not fork them) |
| Resources | Under the **lowercase `App/resources/`** directory (namespace segment `Modules\Shipping\App\resources\…`) — `{Admin,Tenant,User,Vendor}/Shipment/*`, `Tenant/ShipmentEvent/*`, `Tenant/{ShippingMethod,ShippingRate,ShippingZone}/*`. Do not "fix" the casing |
| DTO | `ShippingOption` |
| Filters | `ShipmentFilter`, `ShippingMethodFilter`, `ShippingRateFilter`, `ShippingZoneFilter` |
| Routes | `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php` (all `v1`-prefixed, guard middleware on the group) + an inert `web.php` |
| Config / ACL | `config/config.php`, `acl.php`, `tenant_acl.php`, `vendor_acl.php` (`vendor.shipments.{show,create,tracking,events}`) — all present and correct |
| Migrations | 6 files: zones (+translations), zone_regions, methods (+translations), rates, shipments, shipment_events. Enum and flag columns are `unsignedTinyInteger` **except `shipment_events.status`** (§7.1) |
| Tests | `tests/Feature/` + `tests/Unit/` exist but are empty; **no** `Shipping` suite in `phpunit.xml` (suites currently end at `Promotion`, ~line 86). No factories — build fixtures with `::create()` |
| Strict types | Present in every `App/` file **except** the three Providers. Also absent from `routes/`, `config/`, `lang/`, and all 6 migrations — matches every sibling module and is outside REQ-047-003's stated scope (`App/Providers/*.php`) |

Business logic already correct — **do not touch it**: zone resolution
(city → state → country per `config('shipping.resolution_order')`), rate band
matching (subtotal/weight, `is_free`/pickup gating), `ShippingOption` shaping,
the Cart estimator binding, `stampDispatched()`/`stampDelivered()` lifecycle
timestamps, `ensureVendorOwnsOrderItems()`'s `order_items → products` join, and
the consistent `ModelNotFoundException → 404` mapping on every surface.

### 2. What the spec got right (implement as written)

REQ-047-003 (§6) is accurate as specced. REQ-047-001 and REQ-047-002 describe
**real, confirmed, High-severity defects** — but the mechanism prescribed for
each is wrong (§3.2 and §4.2 respectively).

### 3. REQ-047-001 — the Vendor shipment surface resolves tenant `0`

#### 3.1 The bug, precisely

`Vendor/ShipmentController` uses `App\Traits\ResolvesTenantContext` and calls
`$this->resolvedTenantId()` in all five actions. The trait iterates
`['tenant-api', 'vendor-api', 'user-api']` and returns
`(int) Auth::guard($guard)->user()->tenant_id`. `VendorAdmin` has **no
`tenant_id` column** — confirmed against its migration and `$fillable`
(`vendor_id`, `role_id`, `name`, `email`, `password`, `is_active`, `is_owner`,
`blocked`, `login_attempts`, `last_failed_login_at`, `last_login_at`,
`deleted_by_user_at`). The undefined attribute is `null`, and `(int) null` is
**`0`** — not `null`. So every Vendor Shipping request queries
`where('tenant_id', 0)`: `index` returns an empty page, `show`/`addTracking`/
`addEvent` 404 on rows the vendor genuinely owns, and `store` would stamp
`tenant_id = 0` (it 404s first, because `ensureVendorOwnsOrderItems()` also
filters on tenant `0`). **The entire Vendor shipment surface is dead today.**
Confirmed, not theoretical.

Note that `(int) null === 0`, never `null` — this also means Inventory's
defensive `?? Auth::guard('vendor-api')->user()->tenant_id` fallback can never
fire. Record that observation; do not fix it (Hard Override 5 — it is `049`'s).

#### 3.2 The fix — the spec's mechanism is incomplete; do this instead

`spec.md`, `plan.md`, `research.md`, `data-model.md`, and T003 all prescribe a
**single** fix: change the shared trait's `vendor-api` branch to read the
header. That is not how this repo solves this problem, and it would leave
REQ-047-002 unsolved.

**Ground truth:** `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware`
already exists (built in `030-vendor-audit`) and does **both** jobs — reads
`X-Tenant-ID`, rejects a missing/invalid header with 404, validates an
`approved` `tenant_vendors` row with 404 on miss, and merges the resolved
`tenant_id` into the request. **Seven** modules already mount it on their
vendor route group: `Vendor`, `VendorAdmin`, `Settings`, `Brand`, `Product`,
`Pricing`, `Faqs`. **Shipping does not.** That omission — not the trait — is
the proximate cause of this module's breakage, and Principle III (reuse the
sibling pattern) makes the middleware the required fix.

**Required work, in this order:**

1. **Mount the middleware.** In
   `Modules/Shipping/App/Providers/RouteServiceProvider::mapVendorApiRoutes()`,
   change the group to `->middleware(['api', ResolveVendorTenantMiddleware::class])`
   and import `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware`.
   Copy Brand's explanatory docblock, adapted to Shipping. Do **not** touch
   `mapWebRoutes()`, `mapAdminApiRoutes()`, `mapTenantApiRoutes()`, or
   `mapUserApiRoutes()`, and do **not** change `routes/vendor-api.php` (its
   `auth:vendor-api` group middleware, route URIs, and route names stay
   byte-identical).
2. **Read the merged value in the controller.** In
   `Vendor/ShipmentController`, add a `tenantId(): ?int` method that returns
   `(int) request()->input('tenant_id') ?: null`, copied from Brand's shape
   **including its "never in the constructor" docblock**, and replace all five
   `$this->resolvedTenantId()` call sites with it. Drop the
   `use App\Traits\ResolvesTenantContext;` import and the `use
   ResolvesTenantContext;` trait statement from this controller — with the
   middleware mounted it is dead weight, and leaving it invites the same bug
   back. **Keep `resolvedVendorId()`'s behavior** by reading
   `(int) Auth::guard('vendor-api')->user()->vendor_id` directly in a small
   `vendorId(): ?int` helper (the `vendor_id` column genuinely exists — only
   `tenant_id` does not).
3. **Guard `null` anyway.** The middleware already 404s a missing header
   before the controller runs, but each action must still handle
   `$tenantId === null` / `$vendorId === null` by returning the module's
   standard 404 envelope (`__('shipping::app.errors.not-found')`, status 404) —
   defense-in-depth, matching Brand's controller, and it keeps the methods
   honest under `declare(strict_types=1);` (the service signatures take
   non-nullable `int`, so an unguarded `null` would be a `TypeError`, i.e. a
   raw 500 — the exact failure mode `045` fixed in Cart).

#### 3.3 Do **not** do these

- Do not add a `tenant_id` column to `vendor_admins` (contradicts the
  multi-tenant vendor model; and no migration, per Hard Override 4).
- Do not change any `ShipmentServiceInterface` signature to accept `?int`
  (Hard Override 6).
- Do not write a Shipping-local re-implementation of the middleware or of the
  approval query at the controller layer.
- Do not touch the Tenant/Admin/User controllers' tenant resolution — they read
  `Auth::guard('tenant-api')->user()?->tenant_id` / the authenticated user id,
  which is correct for guards whose model genuinely carries the column.

#### 3.4 The shared trait — still fix it, but understand the real blast radius

The spec's Clarification (2026-07-10) explicitly chose to fix
`App\Traits\ResolvesTenantContext::resolvedTenantId()` itself. Honor it, with
one correction recorded as a deviation: **the spec's claimed blast radius is
wrong.** `spec.md`/`plan.md`/`contracts/api-contracts.md` say the trait is used
by "Brand, Product, Pricing, Banner, Shipping". Verified: exactly **three**
application files import `App\Traits\ResolvesTenantContext` —
`Modules/Pricing/App/Services/ProductPriceService.php`,
`Modules/Inventory/App/Http/Controllers/Vendor/InventoryAdjustmentController.php`,
and `Modules/Shipping/App/Http/Controllers/Vendor/ShipmentController.php`.
Brand, Product, and Banner define their **own** local `resolvedTenantId()`
methods (Banner's even has a Unit test,
`Modules/Banner/tests/Unit/BannerTenantResolutionTest.php`, asserting the
vendor-api guard is **not** in its loop) — they are entirely unaffected by any
change to the shared trait.

**The change:** in `resolvedTenantId()`, stop iterating `vendor-api` through
the `user()->tenant_id` path. For the `vendor-api` guard, resolve from the
request instead — `X-Tenant-ID` header first, `tenant_id` query/merged input as
fallback — returning `null` (not `0`) when unresolvable. Cast through `(int)`
and reject non-positive/non-numeric values, mirroring
`ResolveVendorTenantMiddleware::resolveTenantId()`'s `ctype_digit` +
`> 0` handling. Leave `tenant-api` and `user-api` untouched (those models do
carry a real `tenant_id`), leave `resolvedVendorId()`, `currentGuardIsAdmin()`,
and `currentGuardIsVendor()` untouched, and do **not** change the method
signature (zero-argument by design — reach the request via the `request()`
helper / `Request` facade inside the trait).

Effective blast radius after this change: **one** live consumer —
`Modules/Inventory`'s Vendor adjustment controller, which improves from a
guaranteed tenant `0` to the real header value. Pricing's service already
bypasses the vendor branch via its own `resolvedScopeTenantId()`. Shipping's
controller no longer calls it at all after §3.2. State plainly in the backlog
note that the trait change **does not** add an approval check anywhere — that
remains the middleware's job (and REQ-047-002's) — and that `049-inventory-audit`'s
sequenced cleanup of its dead `??` fallback is now unblocked.

If the human would rather leave the shared trait alone this session (a
defensible reading, since the middleware makes it unnecessary for Shipping),
that is a **stop-and-ask**, not a silent decision.

### 4. REQ-047-002 — the `approved` half of dual-scoping is unchecked

#### 4.1 The gap

Constitution Principle IV requires every vendor-facing request to be
dual-scoped **and** carry an `approved` `tenant_vendors` link.
`ShipmentService::ensureVendorOwnsOrderItems()` checks item ownership
(`order_items` ⋈ `products` on `vendor_id` + `tenant_id`) but **nothing in
`Modules/Shipping` queries `tenant_vendors` at all** — confirmed by grep. A
vendor whose approval was revoked, but who still has historical order items in
that tenant, can create shipments, add tracking, and post events there.

#### 4.2 The value is a tinyint enum — spec, research, and T006 are wrong

`research.md` and T006 prescribe
`DB::table('tenant_vendors')->…->where('status', 'approved')->exists()`.
**`tenant_vendors.status` is an `unsignedTinyInteger`**, documented in its own
migration (`// Status: 1=pending, 2=approved, 3=suspended, 4=rejected`) and
backed by `Modules\Vendor\App\Enums\TenantVendorStatus`. A string comparison
would silently match nothing in MySQL's loose comparison (or worse, match row
0-ish garbage), making the check a no-op that *looks* implemented.

**Required: compare against `TenantVendorStatus::APPROVED->value`**, importing
`Modules\Vendor\App\Enums\TenantVendorStatus`. Never a literal `2`, never
`'approved'`. This is Hard Override 3 applied to a cross-module read.

#### 4.3 Where the check goes

The middleware mounted in §3.2 already performs this check at the edge and 404s
before any Shipping controller runs — that alone satisfies REQ-047-002's
acceptance criterion for the HTTP surface. **Also add the service-layer check**
as defense-in-depth, per `research.md`'s (correct) layering rationale that
tenant/vendor business rules live in the Service, not the Controller:

- Add `ensureVendorApproved(int $tenantId, int $vendorId): void` to
  `ShipmentService`, immediately beside `ensureVendorOwnsOrderItems()` and in
  the same style — a single `DB::table('tenant_vendors')` existence check on
  `(tenant_id, vendor_id, status = TenantVendorStatus::APPROVED->value)`,
  throwing `ModelNotFoundException(__('shipping::app.errors.not-found'))` when
  absent. Give it a docblock naming Principle IV and the 404-not-403 rule.
- Call it as the **first statement** of `listForVendor()`,
  `findOneForVendor()`, `createForVendor()`, `addTrackingForVendor()`, and
  `addEventForVendor()` — before `ensureVendorOwnsOrderItems()`, before any
  query, before any transaction.
- `addTrackingForVendor()` and `addEventForVendor()` reach
  `findOneForVendor()` internally; calling the guard in both is harmless and
  keeps each public entry point self-defending. Do not try to be clever about
  deduplicating it.
- Every one of those five methods already throws `ModelNotFoundException` on
  wrong-scope, and the controller already maps it to 404 in every action — so
  **no controller change is needed for this requirement** and no new lang key
  is introduced. Reuse `shipping::app.errors.not-found` exactly.
- Per the spec's own edge case: this blocks *new* actions only. Do **not**
  retroactively hide existing shipments from the Tenant Admin oversight view,
  and do **not** add an approval check to any Tenant/Admin/User path.

### 5. REQ-047-003 — strict types on the three Providers

`ShippingServiceProvider.php`, `RouteServiceProvider.php`, and
`EventServiceProvider.php` lack `declare(strict_types=1);`. Add it as the line
after `<?php` in each, blank-line separated, matching every other `App/` file
in the module. One line per file — nothing else in `EventServiceProvider` or
`ShippingServiceProvider` changes (`RouteServiceProvider` also gets §3.2's
middleware mount).

Do **not** extend this to `routes/`, `config/`, `lang/`, or the migrations —
those match every sibling module's style and are outside the requirement's
stated scope. Record the observation.

### 6. Findings NOT in the spec

#### 6.1 `shipment_events.status` is a string feeding an int-backed enum — this is a live 500

**This is the most important thing in this document that the spec pack misses,
and it is exactly what Hard Override 3 exists to prevent.**

- `shipment_events.status` is declared `$table->string('status')` in
  `2026_06_20_230500_create_shipment_events_table.php`.
- `ShipmentEvent` has **no cast** for it — it is a raw string on the model.
- `AddShipmentEventRequest` validates `'status' => ['required', 'string', 'max:255']`
  — free-form text, no enum constraint at all. (Contrast
  `UpdateShipmentRequest` and `StoreVendorShipmentRequest`, which both correctly
  use `['integer', Rule::in(ShipmentStatus::values())]`.)
- `ShipmentService::addEvent()` and `addEventForVendor()` then do
  `$shipment->status = $data['status'];` — assigning that free-form string onto
  `Shipment::$status`, which **is** cast to `ShipmentStatus` (an `int`-backed
  enum). Laravel resolves the cast via `ShipmentStatus::from($value)`: a
  numeric string coerces, but any real status slug (`"delivered"`,
  `"in_transit"`) throws a `TypeError`/`ValueError` — an uncaught `Error`, not
  an `Exception`, so neither controller's `catch (ModelNotFoundException)` nor
  any generic handler catches it. The client gets a raw framework 500.
- `stampDelivered()`/`stampDispatched()` compare `$shipment->status ===
  ShipmentStatus::DELIVERED`, so they silently never fire for a string-shaped
  event status.
- `ShipmentEventResource` emits the raw `status` with no `status_label`, unlike
  `ShipmentResource`'s correct `value` + `label()` pair.

**Fix it, in one coherent edit, per Hard Override 3:**

1. **Migration (in place, never run):** change `$table->string('status');` to
   `$table->unsignedTinyInteger('status');` in
   `2026_06_20_230500_create_shipment_events_table.php`, and add the same
   `// 1=pending, 2=picked, … (see App/Enums/ShipmentStatus)` comment block the
   `shipments` migration already carries. Keep every other column, index, the
   `created_at` default, and the working `down()` unchanged. No new migration
   file (Hard Override 4).
2. **Model:** add `'status' => ShipmentStatus::class` to `ShipmentEvent::$casts`
   (importing the enum), leaving `occurred_at`/`created_at` casts,
   `UPDATED_AT = null`, `$fillable`, and both relations untouched.
3. **Request:** change `AddShipmentEventRequest`'s rule to
   `['required', 'integer', Rule::in(ShipmentStatus::values())]`, importing
   `Illuminate\Validation\Rule` and the enum — mirroring `UpdateShipmentRequest`
   line for line. This request is shared by the Tenant and Vendor controllers;
   both benefit, and neither response shape changes for a valid payload.
4. **Resource:** in `ShipmentEventResource`, emit
   `'status' => $this->status?->value` and add
   `'status_label' => $this->status?->label()`, matching `ShipmentResource`'s
   established shape. `status` keeps its key and position; it changes from a
   free-form string to the enum's int value, which is the whole point.
5. **Service:** no logic change needed once the cast lands — `$shipment->status
   = $data['status']` now receives a validated int and `stampDelivered()`
   starts firing correctly. Verify by reading; do not restructure `addEvent()`.

Rationale for including this in scope: the module's own documented convention
("Enum columns are stored as `tinyInt` and backed by a PHP native enum" —
`documentation/modules/shipping.md`, Models §) is violated by exactly one
column; the human's standing rule (Hard Override 3) mandates it; and
REQ-047-001/002's Vendor `addEvent` acceptance criteria are **unverifiable**
while that endpoint 500s on any realistic payload. Record it as a new finding
in the backlog note, and flag a follow-up sweep for other modules with
string-typed status columns (do **not** grep-and-fix them here — Hard
Override 5).

#### 6.2 Smaller observations — record, do not fix

- `ShipmentStatus` and `ShippingMethodType` expose only `label()`, `values()`,
  and `labels()` — not the project-standard helper set (`getValues`, `getNames`,
  `toArray`, `isValidValue`, `isValidName`) described in `CLAUDE.md`. Existing
  call sites (`Rule::in(...::values())`, resources) depend on the current
  names. Note it; do not rename or extend this session.
- `ShipmentFilter::status()` filters on the raw column value, so a caller must
  pass the tinyint. Correct under Hard Override 3, but undocumented — note it.
- `ShippingRate::$casts` has no entry for `is_free` (reads as int `0`/`1`) and
  `ShippingZone`/`ShippingMethod` have none for `is_active`. **This is correct**
  under Hard Override 3 — do **not** add `'boolean'` casts. Note only.
- `documentation/modules/shipping.md` documents a `ShippingServiceInterface` /
  `ShippingService` pair and a `CarrierInterface` that do not exist; the real
  contracts are the five listed in §1 (§8 fixes the doc).
- The doc's `ShippingCalculatorService` signatures are wrong: actual is
  `resolveZone(int $tenantId, array $address)`,
  `getAvailableMethods(int $tenantId, array $address, float $cartSubtotal, float $cartWeight = 0): array`,
  `calculateRate(ShippingMethod $method, float $cartSubtotal, float $cartWeight = 0): ?ShippingOption`,
  plus `estimate(Cart $cart, array $address): array` for the Cart port (§8).
- `Modules/Inventory`'s `?? Auth::guard('vendor-api')->user()->tenant_id`
  fallback is unreachable dead code because `(int) null === 0` (§3.1). `049`'s
  job, not this one.
- `ShippingServiceProvider::boot()` registers migrations from a lowercase
  `database/migrations` path while the directory is `Database/` — repo-wide
  pattern (same as Cart's and Wishlist's); backlog note only.
- Strict types absent from `routes/*.php`, `config/*.php`, `lang/*/app.php`,
  and all 6 migrations — matches every sibling module; observation only.
- `Vendor/ShipmentController` extends `Illuminate\Routing\Controller` while
  Brand's extends `App\Http\Controllers\Controller`; harmless inconsistency,
  note only.

### 7. Documentation corrections (Phase D)

`documentation/modules/shipping.md` claims vs. code:

| Topic | Doc today | Code |
|---|---|---|
| Services & Contracts table | `ShippingServiceInterface` → `ShippingService`; `CarrierInterface` → `ManualCarrier`/`AramexCarrier`/`BostaCarrier` | Real contracts are `ShipmentServiceInterface`, `ShippingCalculatorServiceInterface`, `ShippingMethodServiceInterface`, `ShippingRateServiceInterface`, `ShippingZoneServiceInterface`. `CarrierInterface` and the carrier drivers **do not exist** — mark them explicitly Phase 2, not a gap |
| `ShippingService` methods (`createShipment`, `updateStatus(…string $status…)`) | listed | do not exist — replace with `ShipmentService`'s real surface: `listForTenant`, `findOneForTenant`, `updateForTenant`, `addTracking`, `addEvent`, `listForVendor`, `findOneForVendor`, `createForVendor`, `addTrackingForVendor`, `addEventForVendor`, `listForUserOrder`, `findForUser` |
| Calculator signatures | `resolveZone(array $address, int $tenantId)`, `getAvailableMethods(Cart $cart, array $address): Collection`, `calculateRate(…): float` | see §6.2 — tenant-id-first, primitive args, `array` / `?ShippingOption` returns, plus `estimate(Cart $cart, array $address): array` implementing Cart's `ShippingEstimatorInterface` behind `config('shipping.bind_cart_estimator')` |
| `ShipmentEvent` key fields | `status` (untyped) | `status` is now `tinyInt → ShipmentStatus` (this audit, §6.1) — document it exactly like `shipments.status` is documented |
| Vendor surface | described as dual-scoped | add: dual-scoping is enforced by mounting the shared `ResolveVendorTenantMiddleware` (`X-Tenant-ID` → approved `tenant_vendors` row → 404 otherwise), **plus** a service-layer `ensureVendorApproved()` check — and state that before this audit the surface resolved tenant `0` and was non-functional |
| Business rules | no approval rule | add: a Vendor Admin must have an `approved` `tenant_vendors` link (`TenantVendorStatus::APPROVED`) for the active workspace before any shipment action; revocation blocks new actions but does not hide existing records from Tenant Admin oversight |
| Conventions block | "Enum columns are stored as `tinyInt`…" | keep, and extend it to state that **boolean flags are `unsignedTinyInteger` 0/1 with no boolean cast** (`is_active`, `is_free`) — the project-wide rule |
| Endpoints | verify | all four surfaces are `v1`-prefixed (`/api/{admin,tenant,vendor,user}/v1/...`); the Vendor surface additionally **requires** `X-Tenant-ID` |
| Open decisions | per-vendor vs. blended charges; per-vendor vs. aggregated buyer-visible lines | leave both open (out of scope per the spec) |

Also update `documentation/README.md`'s module status matrix (~line 139):
`| Shipping | Scaffolded — P1 |` → implemented (the module doc's own banner
already says "Implemented (Feature 021)" — the matrix is the stale one).

Keep the schema tables, zone-resolution algorithm, KPI, and risks sections —
they otherwise match the code.

### 8. Tests (write only — never execute)

Register `<testsuite name="Shipping">` in `phpunit.xml` pointing at
`Modules/Shipping/tests`, adjacent to the existing `Promotion` entry (~line 86)
(T002).

Test env is **SQLite in-memory with a sync queue** (`phpunit.xml`). Namespace
every file `Modules\Shipping\Tests\Feature` with `declare(strict_types=1);`.
Follow `Modules/Cart/tests/Feature/*`'s and `Modules/Brand/tests/Feature/BrandVendorDualScopingTest.php`'s
fixture style (`Tenant::create()`, model `::create()`, raw `DB::table()` only
for the `tenant_vendors` pivot, exactly as Brand's helper does).

- `tests/Feature/VendorShipmentControllerTest.php` (T004) — the Vendor-guard
  matrix: 401 unauthenticated on all five routes; **404** with no `X-Tenant-ID`
  header (the middleware's anti-enumeration response — assert the envelope, not
  just the status); with a valid header **and** an approved link, `index`
  returns only that tenant's shipments for that vendor and a shipment belonging
  to another tenant 404s on `show`; 422 validation on `store` with a missing
  `order_id` and on `addEvent` with a **non-integer / out-of-enum** `status`
  (the §6.1 regression test).
- `tests/Feature/VendorApprovalTest.php` (T008) — seed genuine order-item
  ownership, then a `tenant_vendors` row in each of
  `PENDING`/`SUSPENDED`/`REJECTED`: all five Vendor actions return **404**;
  flip the same row to `APPROVED` and assert the action is reachable (or, where
  reaching it needs Order/Product fixtures you cannot build without touching
  those modules, assert only that the response is no longer the approval 404 —
  and say so in a comment).
- Optionally `tests/Unit/ShipmentEventStatusTest.php` — assert
  `AddShipmentEventRequest`'s rules reject a slug status and accept a valid
  `ShipmentStatus` value, and that `ShipmentEvent::$casts['status']` is the
  enum. Cheap, no DB.

**Caution on every write path.** `createForVendor()` needs a real `orders` row
plus `order_items` ⋈ `products` with matching `vendor_id`/`tenant_id`, all owned
by `Modules/Order` and `Modules/Product`. Prefer assertions on paths that never
need them — the 401s, the middleware 404s, the approval 404s (which throw
before `ensureVendorOwnsOrderItems()`), validation 422s, and read-time
assertions on directly-seeded `Shipment`/`ShipmentEvent` rows. If a happy-path
`store` cannot be constructed without modifying `Modules/Order`,
`Modules/Product`, or `Modules/Inventory`, **skip that assertion and say so** —
do not weaken any of those modules to make a test pass.

Re-read every assertion against the implementation before committing.

**Working tree caution:** `master` may carry unrelated dirty files. Preserve
them — do **not** commit them onto `047-shipping-audit`. Stash, leave unstaged,
or stop for guidance if they cannot be isolated safely. `prompt.md` stays
uncommitted always.

---

## Scope (do exactly this — nothing more)

| REQ | Priority | Work |
|-----|---|------|
| **REQ-047-001** | P1 (High, Principle I) | Mount `ResolveVendorTenantMiddleware` on Shipping's vendor route group; replace `resolvedTenantId()` with the middleware-merged `tenantId()` read in `Vendor/ShipmentController` (+ null guards); fix the shared trait's `vendor-api` branch to resolve from the header (§3) |
| **REQ-047-002** | P1 (High, Principle IV) | `ensureVendorApproved()` in `ShipmentService`, compared against `TenantVendorStatus::APPROVED->value`, called first in all five `*ForVendor` methods (§4) |
| **REQ-047-003** | P2 (Medium) | `declare(strict_types=1);` on the three Provider files (§5) |
| **(deviation)** | P1 (High) | `shipment_events.status` → `unsignedTinyInteger` + `ShipmentStatus` cast + enum-constrained request rule + `status_label` in the resource (§6.1) |
| **(follow-up)** | P3 (Low) | Correct `documentation/modules/shipping.md` + the README matrix row (§7) |
| **(tests)** | P2 (Medium) | Write Feature tests + register the `Shipping` suite in `phpunit.xml` (§8) — write only, never run |

### Clarifications already resolved (do not reopen)

- The shared `ResolvesTenantContext` trait **is** fixed here (spec.md
  Clarifications, 2026-07-10) — but the middleware mount is the primary fix for
  Shipping, and the trait's real blast radius is one module, not four (§3.4).
- Cross-scope vendor access → **404**, never 403, on every Vendor action.
- Revoked approval blocks **new** actions only; existing shipments stay visible
  to Tenant Admin oversight.
- `tenant_vendors.status` semantics are owned by `Vendor` (030) — consumed
  here, never redefined.
- No carrier integration, no dimensional weight, no shipping-charge-allocation
  decision.

### Hard constraints (do not violate)

- `tenant_id` never from the request body. For `vendor-api` it comes from the
  `X-Tenant-ID` header, validated by `ResolveVendorTenantMiddleware` against an
  approved `tenant_vendors` row, and read back from the merged request value.
- Cross-scope or unapproved vendor access → **404, never 403**; missing/invalid
  header → **404** (the middleware's shape), never 422 — Shipping has no
  established 422 tenant-missing precedent and must not invent one.
- Every enum or boolean column is `unsignedTinyInteger` backed by an int enum
  or a 0/1 flag; validated with `integer` + `Rule::in(...)` or `in:0,1`; never
  `boolean()`, never a string, never a MySQL `enum` (Hard Override 3).
- Layering unchanged: `Controller → *ServiceInterface → *Service →
  *Repository → Model`. Cross-module reads stay as lightweight `DB::table`
  existence checks or DI-bound contracts — no cross-module Eloquent writes, no
  new model imports from Order/Product/Vendor.
- **Zero behavior change** to zone resolution, rate band matching, the
  `ShippingOption` shape, the Cart estimator port and its config flag,
  lifecycle timestamp stamping, `ensureVendorOwnsOrderItems()`, route
  URIs/names, ACL keys, or the Admin/Tenant/User response shapes — except the
  intentional fixes above. `ShipmentEventResource.status` keeps its key and
  position; only its type changes (string → enum int), plus the additive
  `status_label`.
- No new migration file, no new packages, no repository interfaces, no
  interface-signature changes, no new routes, no new ACL keys, no new lang
  keys.
- `declare(strict_types=1);` on every new PHP file.
- Do not overwrite unrelated WIP, do not commit secrets or `prompt.md`, do not
  force-push `master`.

### Out of scope

- Any change to `Modules/Vendor`, `Modules/Inventory`, `Modules/Pricing`,
  `Modules/Brand`, `Modules/Product`, `Modules/Banner`, `Modules/Cart`, or
  `Modules/Order` — including Inventory's dead `??` fallback (`049`'s) and a
  repo-wide sweep for other string-typed status columns (§6.1), which belongs
  in its own spec.
- Adding the project-standard enum helper set to Shipping's two enums (§6.2).
- Boolean casts on `is_active` / `is_free` (§6.2) — forbidden by Hard
  Override 3.
- Carrier API integration, carrier webhooks, dimensional weight, free-shipping
  threshold allocation across vendor groups, per-vendor vs. blended charge
  decisions.
- Normalizing the lowercase `database/migrations` provider path or adding
  strict types to `routes/`/`config/`/`lang/`/migrations (§6.2).
- Retroactively editing `030`/`034`/`035`/`036`/`038`'s specs beyond T015's
  cross-reference note.

---

## Phase A — Branch & active feature setup

1. `git status`. Preserve any unrelated WIP (stash with a clear message, or
   leave unstaged on `master` and never add it). Stop for guidance if it
   cannot be isolated safely.
2. Branch from up-to-date `master`:

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 047-shipping-audit 2>/dev/null || git checkout -b 047-shipping-audit
   # if the branch exists but is behind master:
   git merge master
   ```

3. Point the active feature at this spec:

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/047-shipping-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (If unavailable, manually confirm `tasks.md` exists and FEATURE_DIR =
   `specs/047-shipping-audit`.)

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` against `specs/047-shipping-audit/tasks.md`,
marking each task `[X]` as you finish. Order: Setup (T001–T002) → US1
(T003–T005) → US2 (T006–T008) → US3 (T009–T012) → Polish (T013–T016).

Task-level overrides (beyond the Hard overrides):

- **T001** — branch clean of *Shipping* work; unrelated WIP must not travel
  with you.
- **T002** — add `<testsuite name="Shipping">` after the `Promotion` entry in
  `phpunit.xml`.
- **T003** — **the task is incomplete.** §3.2 first: mount
  `ResolveVendorTenantMiddleware` in `RouteServiceProvider::mapVendorApiRoutes()`
  and switch `Vendor/ShipmentController` to the middleware-merged `tenantId()`
  read (dropping the trait from that controller). *Then* §3.4's trait change,
  recording the corrected blast radius (three consumers, not five; Brand /
  Product / Banner use their own local methods).
- **T004** — write per §8; never execute.
- **T005** — **skipped by Hard Override 1.** Do not run any module's suite.
  Compensate with a read-through of the three real trait consumers (Pricing's
  `resolvedScopeTenantId()` bypass, Inventory's controller, Shipping's own —
  now decoupled) and argue in the commit/backlog note why no consumer
  regresses. Mark `[X]` with that note.
- **T006** — §4.2/§4.3: `ensureVendorApproved()` compares
  `TenantVendorStatus::APPROVED->value`, **not** the string `'approved'` the
  task specifies. Mark `[X]` with a note recording the correction.
- **T007** — call it as the first statement of all five `*ForVendor` methods.
- **T008** — write per §8; never execute.
- **T009–T011** — one line each; `RouteServiceProvider` also carries T003's
  mount, nothing else changes in those files.
- **T012** — run the grep verification (read-only, allowed).
- **T013** — `./vendor/bin/pint --dirty` (touched files only; do not "fix"
  unrelated dirty files).
- **T014** — quickstart scenarios are grep/read walkthroughs plus a diff review
  arguing zone resolution, rate matching, the Cart estimator port, and the
  Admin/Tenant/User paths are untouched. **No test runner, no migrate, no
  queue, no curl against a live app.**
- **T015** — add the cross-reference note to `030`/`034`/`035`/`036`/`038`'s
  `tasks.md`, and **correct it**: the trait bug is fixed here, but Brand (034),
  Product (035), and Banner (038) were never trait consumers — their local
  `resolvedTenantId()` methods are unaffected, and Brand/Product already mount
  the middleware. Only Pricing (036, already self-bypassing) and Inventory
  (049) are downstream of the trait change.
- **T016** — backlog is **already** `issued` (#619–#634). Do **not** create new
  GitHub issues. Phase D flips the row to `merged`. Mark `[X]` with a note that
  issue creation was previously completed.
- **(unlisted, required)** — §6.1's `shipment_events.status` fix and §7's
  documentation corrections have no task ids. Do them anyway, in their own
  commits, and add them to `tasks.md` as appended `[X]` entries with a note
  that they are audit findings beyond the issued task list.

### Validation gates (must pass before merge — tests, migrations, queues excluded)

```bash
./vendor/bin/pint --dirty
```

- `rg -n "ResolveVendorTenantMiddleware" Modules/Shipping/App/Providers/RouteServiceProvider.php`
  → present in the import **and** in `mapVendorApiRoutes()`'s middleware array.
- `rg -n "ResolvesTenantContext|resolvedTenantId" Modules/Shipping/`
  → **no hits** (the Vendor controller no longer uses the trait).
- `rg -n "tenant_id" Modules/Shipping/App/Http/Controllers/Vendor/ShipmentController.php`
  → the lazy `request()->input('tenant_id')` read present, never in the
  constructor; all five actions guard `null`.
- `rg -n "TenantVendorStatus" Modules/Shipping/App/Services/ShipmentService.php`
  → present; `rg -n "'approved'" Modules/Shipping/` → **no hits**.
- `rg -n "ensureVendorApproved" Modules/Shipping/App/Services/ShipmentService.php`
  → 6 hits (1 definition + 5 call sites).
- `rg -n "string\('status'\)|boolean\(" Modules/Shipping/Database/migrations/`
  → **no hits**; `rg -n "unsignedTinyInteger\('status'\)" Modules/Shipping/Database/migrations/`
  → 2 hits (`shipments`, `shipment_events`).
- `rg -n "ShipmentStatus" Modules/Shipping/App/Models/ShipmentEvent.php Modules/Shipping/App/Http/Requests/Tenant/Shipment/AddShipmentEventRequest.php Modules/Shipping/App/resources/Tenant/ShipmentEvent/ShipmentEventResource.php`
  → present in all three.
- `rg -n "'boolean'" Modules/Shipping/` → **no hits** (Hard Override 3).
- `grep -L "declare(strict_types=1);" Modules/Shipping/App/Providers/*.php`
  → empty output.
- `git diff master -- Modules/Vendor Modules/Inventory Modules/Pricing Modules/Brand Modules/Product Modules/Banner Modules/Cart Modules/Order`
  → **empty**.
- `git diff master -- Modules/Shipping/routes Modules/Shipping/config`
  → **empty** (no route or config churn).
- `git diff master -- Modules/Shipping/` shows **only**: the
  `RouteServiceProvider` middleware mount + 3 strict-types lines, the Vendor
  controller's tenant/vendor resolution swap, `ShipmentService`'s
  `ensureVendorApproved()` + 5 call sites, the `shipment_events` migration
  column type, `ShipmentEvent`'s cast, `AddShipmentEventRequest`'s rule,
  `ShipmentEventResource`'s status/status_label, and new tests.
- `git diff master -- app/Traits/ResolvesTenantContext.php` → only the
  `vendor-api` branch changed; `resolvedVendorId()`, `currentGuardIsAdmin()`,
  `currentGuardIsVendor()`, and the `tenant-api`/`user-api` behavior identical;
  no signature change.
- `phpunit.xml` has the `Shipping` suite; `composer.json`/`composer.lock`
  untouched.
- No repository interfaces introduced; no interface signature changed; no new
  ACL/lang keys; every new PHP file has `declare(strict_types=1);`.
- Quickstart scenarios verified by read/grep; every written test assertion
  re-read against the implementation.
- **No test runner, no migration, no queue worker, no scheduler invoked. No
  packages installed.**

### Commit style on the feature branch

Conventional commits, small and focused, no `Co-Authored-By` trailer:

- `fix(shipping): resolve vendor tenant context via ResolveVendorTenantMiddleware`
- `fix(shipping): require an approved tenant-vendor link for vendor shipment actions`
- `fix(shipping): store shipment_events.status as a tinyint-backed enum`
- `fix(core): resolve vendor-api tenant context from the X-Tenant-ID header`
- `refactor(shipping): declare strict types in the module providers`
- `docs(shipping): correct contracts, service signatures, and vendor scoping`
- `test(shipping): cover vendor tenant scoping, approval gating, and event status`
- `chore(test): register the Shipping suite in phpunit.xml`

(Do not combine the Principle I/IV vendor fixes with unrelated work; keep the
shared-trait change in its own commit so it can be reverted independently.)

---

## Phase C — Merge into `master`

After Pint is clean and all requirement tasks are done (tests written, not
run):

```bash
git push -u origin 047-shipping-audit
git checkout master
git pull origin master
git merge --ff-only 047-shipping-audit
# If FF-only fails: merge/rebase the feature onto updated master carefully,
# re-run Pint only (still no tests), then merge. Do NOT force-push master.
git push origin master
```

If a PR workflow is preferred, `gh pr create` targeting `master` and return the
URL. Restore any stashed unrelated WIP onto `master` afterwards without
committing it unless the human asks.

---

## Phase D — Update `documentation/` and backlog (on `master`)

### 1. `documentation/modules/shipping.md`

Apply §7's full correction table on the feature branch, then verify on `master`
after merge. Additionally:

- Document the Vendor surface's real enforcement chain (middleware →
  `X-Tenant-ID` → approved `tenant_vendors` → 404; plus the service-layer
  `ensureVendorApproved()` defense-in-depth), and state that before this audit
  it resolved tenant `0` and was non-functional.
- Document `shipment_events.status` as `tinyInt → ShipmentStatus`, exactly as
  `shipments.status` is documented, and note that the endpoint previously
  accepted free-form strings and 500'd.
- Extend the Conventions block to state the project-wide rule: **every enum and
  boolean column is `unsignedTinyInteger`** — enums backed by an int enum,
  flags as 0/1 with no boolean cast.
- State that `CarrierInterface` and the carrier drivers are Phase 2 and their
  absence is by design, not a gap.
- Note tests written but not executed this session.

### 2. Other `documentation/` touchpoints (only if stale)

- `documentation/README.md` module status matrix (~line 139) — Shipping row:
  scaffolded → implemented.
- `documentation/api-reference.md` — Shipping endpoints: confirm the four
  `v1`-prefixed surfaces and add the Vendor `X-Tenant-ID` requirement plus the
  404-on-unapproved behavior. Do not invent endpoints.
- `documentation/business-rules.md` — Shipping section: add the vendor-approval
  rule only if it is otherwise stale.
- `documentation/multitenancy.md` — only if its vendor-scoping section still
  describes `resolvedTenantId()`'s old behavior.
- Do not churn planning docs.

### 3. `specs/SPEC-KIT-BACKLOG.md`

Row ~line 71 (`| Shipping | AUDIT | 6 — Fulfillment core | 047-shipping-audit | issued | ...`):
change `issued` → `merged`, preserve issues #619–#634, and write a note
covering:

- merge commit SHA and method;
- what shipped (one line per REQ);
- **deviations / confirmations**:
  (a) **the spec's mechanism for REQ-047-001 was incomplete** — the repo
  already has `ResolveVendorTenantMiddleware` (built in `030`) mounted by seven
  modules; Shipping simply never mounted it. The fix is the mount plus the
  middleware-merged `tenant_id` read (matching Brand/Product/Pricing), which
  also satisfies REQ-047-002 at the edge; the shared-trait change was still
  made per the Clarification, but as the secondary fix;
  (b) **the spec's trait blast radius is wrong** — only three application files
  import `App\Traits\ResolvesTenantContext` (Pricing's `ProductPriceService`,
  Inventory's Vendor adjustment controller, Shipping's Vendor controller).
  Brand, Product, and Banner have their own local `resolvedTenantId()` methods
  (Banner even has a Unit test asserting vendor-api is excluded) and are
  unaffected; after this change the only live beneficiary is Inventory, which
  unblocks `049`'s sequenced cleanup;
  (c) **`tenant_vendors.status` is a tinyint enum, not the string `'approved'`**
  that `research.md` and T006 specify — the check compares
  `TenantVendorStatus::APPROVED->value`;
  (d) **new finding the spec missed entirely** — `shipment_events.status` was a
  `string` column with a free-form `string` validation rule, assigned onto
  `Shipment::$status` (an int-backed enum cast), so any realistic status slug
  raised an uncaught `TypeError` (raw 500) and `stampDelivered()` never fired;
  fixed to `unsignedTinyInteger` + `ShipmentStatus` cast + enum-constrained
  validation + `status_label`, per the project's standing "enums and booleans
  are tinyint" rule;
  (e) `(int) null === 0`, so the vendor tenant id resolved to `0`, never
  `null` — which is why Inventory's `??` fallback is unreachable dead code;
  (f) the approval check lives in `ShipmentService` (per `research.md`'s
  layering rationale) **and** at the middleware edge — deliberate
  defense-in-depth, not duplication;
  (g) no new lang key was needed — every Vendor action already maps
  `ModelNotFoundException` to `shipping::app.errors.not-found` / 404;
- explicit: tests written but not executed (human direction); T005's
  cross-module regression run skipped for the same reason; no new migration
  file (the existing `shipment_events` migration was edited in place and never
  run); no Vendor/Inventory/Pricing/Brand/Product/Banner/Cart/Order edits; no
  repository interfaces; no interface-signature changes; no packages; no new
  routes or ACL keys; no carrier integration;
- anything left open (a repo-wide sweep for other string-typed status columns;
  Shipping's two enums missing the project-standard helper set; Inventory's
  dead `??` fallback and `049`'s now-unblocked cleanup; the lowercase
  `database/migrations` provider path; strict types absent from
  `routes/`/`config/`/`lang/`/migrations; `ShipmentFilter::status()` requiring
  a raw tinyint; per-vendor-vs-blended shipping charges still undecided);
- branch `047-shipping-audit`.

Append an **Implementation milestone** entry to the Tier checkpoint log
matching the shape of the `030`/`034`–`045` entries. Then mark the remaining
tasks `[X]` in `specs/047-shipping-audit/tasks.md`.

---

## Definition of done

- [ ] REQ-047-001 … REQ-047-003 implemented per §3–§5 (tests written, not run)
- [ ] `ResolveVendorTenantMiddleware` mounted on Shipping's vendor route group;
      `Vendor/ShipmentController` reads the middleware-merged `tenant_id`
      lazily (never in the constructor) and no longer uses the shared trait
- [ ] All five Vendor actions guard a null tenant/vendor and return the
      module's 404 envelope; none can reach the service with `null`
- [ ] `ensureVendorApproved()` runs first in all five `*ForVendor` methods and
      compares `TenantVendorStatus::APPROVED->value` — no string literal
      anywhere in the module
- [ ] `app/Traits/ResolvesTenantContext::resolvedTenantId()`'s `vendor-api`
      branch resolves from `X-Tenant-ID` (query fallback) and returns `null`
      when unresolvable; every other branch and `resolvedVendorId()` unchanged;
      signature unchanged
- [ ] `shipment_events.status` is `unsignedTinyInteger`, cast to
      `ShipmentStatus`, validated with `integer` + `Rule::in(...)`, and exposed
      as `status` (int value) + `status_label`
- [ ] No `boolean()` column, no `'boolean'` cast, and no string-typed enum
      column anywhere in `Modules/Shipping`
- [ ] All three Provider files declare strict types; grep returns empty
- [ ] Zone resolution, rate matching, the `ShippingOption` shape, the Cart
      estimator port, lifecycle timestamps, and the Admin/Tenant/User surfaces
      are unchanged in behavior
- [ ] No file under `Modules/Vendor`, `Modules/Inventory`, `Modules/Pricing`,
      `Modules/Brand`, `Modules/Product`, `Modules/Banner`, `Modules/Cart`, or
      `Modules/Order` modified
- [ ] `documentation/modules/shipping.md` matches reality per §7; README matrix
      row updated
- [ ] `Shipping` testsuite registered in `phpunit.xml`; test files written per
      §8 with assertions re-read against the code
- [ ] No new migration file, no packages, no repository interfaces, no
      interface signature changes, no new routes/ACL/lang keys, no test runner
      / migration / queue executed
- [ ] Pint clean on touched files; `prompt.md` uncommitted; unrelated WIP not
      mixed into Shipping commits
- [ ] `047-shipping-audit` merged and pushed to `master`
- [ ] `SPEC-KIT-BACKLOG.md` row `merged` with real SHA + deviations noted

## Stop conditions

Stop and ask the human if:

- they want REQ-047-001 done **only** as the shared-trait change the spec
  literally prescribes, without mounting `ResolveVendorTenantMiddleware` —
  default is mount the middleware (Principle III; seven sibling modules) **and**
  fix the trait;
- they would rather leave `app/Traits/ResolvesTenantContext.php` untouched this
  session now that the middleware makes it unnecessary for Shipping — default
  is to change it, per the spec's Clarification, and to record the corrected
  one-module blast radius;
- they consider the `shipment_events.status` fix (§6.1) out of scope — default
  is to fix it, because the standing tinyint rule mandates it and Vendor
  `addEvent` currently 500s on any realistic payload, making REQ-047-001/002's
  own acceptance criteria unverifiable; if they decline, stop rather than
  shipping tests that pass for the wrong reason;
- `shipment_events` is already deployed somewhere that cannot be reset by
  `module:migrate-fresh-ordered`, so the in-place migration edit (Hard Override
  4) would not apply to that environment — default is in-place, but this needs
  their call;
- they want the string-typed-status sweep run repo-wide rather than fixed only
  inside Shipping — default is Shipping-only, with a follow-up noted;
- they want the approval check **only** at the middleware or **only** in the
  service — default is both;
- `Modules/Vendor`'s `ResolveVendorTenantMiddleware` / `TenantVendorStatus`,
  `Modules/Order`'s `order_items` shape, or `Modules/Product`'s
  `products.vendor_id`/`tenant_id` columns have changed in `master`;
- a Vendor write-path test cannot be written without touching Order, Product,
  or Inventory (§8) — skip the assertion and report it;
- unrelated dirty work cannot be isolated safely;
- any task appears to require a new migration file, a new package, an edit to a
  forbidden module, a repository interface, an interface-signature change, a
  new route/ACL key, or running tests/migrations/queues (skip + confirm);
- GitHub auth/push is unavailable, or the merge would require destructive Git
  operations;
- a change would violate Constitution Principles I, II, III, IV, or VII.

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary — the Principle I vendor tenant-context fix
   (middleware mount + controller read) first, then the Principle IV approval
   gate, then the `shipment_events.status` tinyint correction, then the shared
   trait change and its real blast radius, then strict types, then docs and
   tests/phpunit;
3. Pint result only — state explicitly that tests were written but **not** run
   (including T005's cross-module regression run), and how each written
   assertion was verified by reading;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. skipped/overridden items (every test/migration/queue execution step; T003's
   incomplete mechanism; T005's regression run; T006's `'approved'` string;
   T015's incorrect four-module attribution; T016 issue creation; the
   forbidden-module non-edits; the no-new-migration-file constraint; packages);
7. decisions taken on flagged ambiguities (middleware mount as the primary
   REQ-047-001 fix; trait still changed per the Clarification;
   `TenantVendorStatus::APPROVED->value` instead of a string; approval check in
   both middleware and service; `shipment_events.status` in scope; in-place
   migration edit);
8. remaining risks / observed-but-unfixed items (other modules with
   string-typed status columns; Shipping's enums missing the project-standard
   helper set; Inventory's unreachable `??` fallback and `049`'s unblocked
   cleanup; `ShipmentFilter::status()` requiring a raw tinyint; the lowercase
   `database/migrations` path; strict types absent from
   routes/config/lang/migrations; `Vendor/ShipmentController`'s base-class
   inconsistency; per-vendor-vs-blended shipping charges undecided; anything
   new you find).
