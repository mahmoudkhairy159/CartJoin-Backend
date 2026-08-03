# Implement `049-inventory-audit` (Inventory Module — Compliance Audit)

## Goal

Implement the already-issued Inventory **AUDIT** spec at `specs/049-inventory-audit/`
using GitHub Spec Kit, merge the work into `master`, then sync
`documentation/` and `specs/SPEC-KIT-BACKLOG.md` so the rollout tracker
reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are complete
(status: `issued`, GitHub issues #658–#672, backlog row ~line 73).

Like `038`–`041`, `043`–`045`, `047`, and `048`, this is an **AUDIT**, not a
from-scratch IMPLEMENT. `Modules/Inventory/` is **fully implemented** — the
reservation engine (atomic conditional `UPDATE`, idempotent adjustments,
chunked expiry sweep) is solid and Cart already depends on
`InventoryServiceInterface`. Do **not** rebuild the module. Close the
documented gaps with **zero behavior regression** to `reserve()` /
`confirmReservation()` / `releaseReservation()` / `applyAdjustment()` /
`transfer()` / `releaseExpiredReservations()`, or to the Admin/Tenant
surfaces.

**Read §3, §4, §5, §6 and §7 before writing any code.** The three headline
requirements are real, but the pack is **stale in one critical place**:
REQ-049-002 was sequenced behind `047-shipping-audit`, and **047 is already
merged** (`39848851` / backlog note) — the shared
`ResolvesTenantContext` trait now resolves `vendor-api` from `X-Tenant-ID`
(returning `null`, never `0`). That means T005 is **unblocked and must ship
in this session**, not as a follow-up. On top of that, the pack never noticed
that Inventory's vendor route group still does **not** mount
`ResolveVendorTenantMiddleware` (the sibling pattern Brand/Product/Pricing/
Shipping already use), and that the Vendor adjustment ownership miss returns
**403 instead of 404**. What actually ships, and how, is spelled out below.
Record every deviation in the backlog note.

Module doc to keep in sync: `documentation/modules/inventory.md` (banner,
`available` column claim, and branch-grant MVP wording are all stale —
§7 / T014).

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`,
   `vendor/bin/phpunit`, `composer test`, or any filtered/single-file test
   command. Do not treat a failing or missing test run as a merge blocker.
   You may still **write** the test files in `tasks.md` (T004, T006, T011) —
   but **do not execute them**. Quickstart's "Reservation engine regression
   check" and every "STOP and VALIDATE with quickstart" checkpoint become
   code walkthroughs / grep checks, not test runs. Compensate by re-reading
   every assertion you write against the code it exercises.
2. **NEVER run migrations, queue workers, the scheduler, or any DB command.**
   No `php artisan migrate`, `module:migrate*`, `migrate:fresh`, `queue:work`,
   `schedule:run`, or seeders. This audit needs **no migration** (Hard
   Override 4).
3. **Enums and booleans are always `unsignedTinyInteger` — no exceptions.**
   Standing project rule. Inventory's migrations already follow it
   (`locations.type`/`is_active`, `reservations.status`, `movements.type`,
   `adjustments.status`) — **leave them alone**. Do not "improve" any `0`/`1`
   flag into a `boolean()` column or a `'boolean'` cast. Validation for such
   fields stays `['integer', Rule::in(SomeEnum::values())]` / `['integer',
   'in:0,1']`.
4. **No new migration file.** Both REQs are controller-layer. Do not add an
   `alter`/`change` migration, do not invent a `can_stock` grant table
   (Clarifications: Phase 2), do not install `doctrine/dbal`.
5. **Do not touch `Modules/Vendor`, `Modules/Shipping`, `Modules/ShippingProvider`,
   `Modules/Pricing`, `Modules/Brand`, `Modules/Product`, `Modules/Cart`, or
   `Modules/Order`.** Inventory owns its side of every integration only.
   `ResolveVendorTenantMiddleware` and `TenantVendorStatus` are **consumed**
   (imported, mounted, read) — never edited, never reimplemented.
   `app/Traits/ResolvesTenantContext.php` was already fixed in `047` — **do
   not edit it again**.
   `git diff master -- Modules/Vendor Modules/Shipping Modules/ShippingProvider Modules/Pricing Modules/Brand Modules/Product Modules/Cart Modules/Order app/Traits/ResolvesTenantContext.php`
   must be empty (aside from `phpunit.xml` and Inventory itself).
6. **Do not invent repository interfaces.** Keep the existing contracts
   (`InventoryServiceInterface`, `InventoryLocationServiceInterface`) and
   bindings exactly as they are. Do not change any interface signature. Do
   not touch reservation/adjust/transfer service logic except where a
   controller-layer call site needs a null-tenant guard before invoking it.
7. **Install no packages.** `composer.json` / `composer.lock` untouched.
8. **Do not commit `prompt.md`.** It is the instruction file for this session
   — leave it out of every commit.
9. **Do not expand scope into IMPLEMENT / Phase-2 features.** No
   `can_stock` / branch-grant, no backorder mode, no reservation-TTL tuning,
   no nightly `balance == SUM(movements)` reconciliation job, no new ACL
   keys, no new routes, no schema changes, no rewrite of the reservation
   engine.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes every other
   doc. Principle I (tenant isolation, 404-not-403 — §3 is a live leak;
   §6.1's 403 is a live violation), Principle II (Module-First: Inventory
   reaches Product/Vendor through lightweight `DB::table` joins / DI
   contracts — never a cross-module Eloquent write), Principle III (reuse
   the sibling `ResolveVendorTenantMiddleware` mount — §3.2), Principle IV
   (dual-scoped vendor requests **with** an approved `tenant_vendors` link),
   Principle VII (observability + tests written, not run this session).
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/049-inventory-audit/spec.md`
   - `specs/049-inventory-audit/plan.md`
   - `specs/049-inventory-audit/research.md`
   - `specs/049-inventory-audit/data-model.md`
   - `specs/049-inventory-audit/contracts/api-contracts.md`
   - `specs/049-inventory-audit/tasks.md`
   - `specs/049-inventory-audit/quickstart.md`
   - `specs/049-inventory-audit/checklists/requirements.md`
5. Module docs: `documentation/modules/inventory.md` (stale — T014 /
   §7 deliverable), plus `documentation/multitenancy.md`,
   `documentation/business-rules.md` (Inventory / stock section),
   `documentation/api-reference.md` — the last two only if stale afterwards.
6. Live precedents in `master` (reuse — do not reinvent):
   - **`Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware`**
     — canonical vendor-guard tenant resolver. Reads `X-Tenant-ID`, validates
     an `approved` `tenant_vendors` row via
     `TenantVendorStatus::APPROVED->value`, returns **404** on
     miss/invalid/non-approved, merges `tenant_id` into the request.
   - **`Modules/Shipping/App/Providers/RouteServiceProvider::mapVendorApiRoutes()`**
     and **`Modules/Brand/App/Providers/RouteServiceProvider::mapVendorApiRoutes()`**
     — the exact mount shape to copy
     (`->middleware(['api', ResolveVendorTenantMiddleware::class])`).
   - **`Modules/Brand/App/Http/Controllers/Vendor/BrandController::tenantId()`**
     — lazy `(int) request()->input('tenant_id') ?: null` read, with the
     "never in the constructor" docblock. Prefer this over the shared trait
     for Inventory's Vendor controllers once the middleware is mounted
     (Principle III; matches Shipping's post-047 Vendor controller).
   - **`app/Traits/ResolvesTenantContext`** — already fixed in `047`. The
     `vendor-api` branch resolves from `X-Tenant-ID` / merged `tenant_id`
     and returns `null` (never `0`). Do not edit. Inventory's adjustment
     controller may keep using it **or** switch to the Brand-style
     `tenantId()` helper after the middleware mount — prefer the Brand
     helper so both Vendor controllers share one resolution shape and the
     trait import can be dropped from Inventory entirely.
   - **`Modules/Cart/tests/Feature/*`**, **`Modules/Wishlist/tests/Feature/*`**,
     **`Modules/Shipping/tests/Feature/*`** — fixture style (`Tenant::create()`,
     model `::create()`, raw `DB::table()` only for pivots like
     `tenant_vendors`).
   - Completed AUDIT rows in `specs/SPEC-KIT-BACKLOG.md` (`030`, `033`–`036`,
     `038`–`041`, `043`–`045`, `047`) for backlog-note shape.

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
| Models | `InventoryLocation` (+ translation), `InventoryBalance` (`available` is a **derived accessor**, never a column), `InventoryReservation`, `InventoryMovement` (append-only), `InventoryAdjustment`, `InventoryAdjustmentItem` |
| Contracts | `InventoryServiceInterface`, `InventoryLocationServiceInterface` — bound in `InventoryServiceProvider`. Keep them. |
| Services | `InventoryService` (reserve / release / confirm / adjust / transfer / expiry sweep), `InventoryLocationService` |
| Repositories | `InventoryLocationRepository` (extends `CustomBaseRepository` / Prettus) — no repository interface; keep it that way |
| Controllers | `Admin/InventoryBalanceController` (read-only), `Tenant/{InventoryLocation,InventoryBalance,InventoryAdjustment,InventoryMovement}Controller`, `Vendor/{InventoryBalance,InventoryAdjustment}Controller` |
| Requests | `Tenant/InventoryLocation/{Store,Update}*`, `Tenant/InventoryAdjustment/Store*`, `Vendor/InventoryAdjustment/Store*` — Form Requests with `failedValidation()` |
| Resources | Under **lowercase `App/resources/`** — `{Admin,Tenant,Vendor}/InventoryBalance/*`, `Tenant/{InventoryLocation,InventoryAdjustment,InventoryMovement}/*`, `Shared/InventoryAdjustmentItemResource`. Do not "fix" the casing |
| Filters | `InventoryBalanceFilter` (**already has a correct `tenantId()` method** — REQ-049-001 is pure wire-up), `InventoryLocationFilter`, `InventoryAdjustmentFilter`, `InventoryAdjustmentItemFilter`, `InventoryMovementFilter` |
| Routes | `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php` + inert `web.php`. Vendor surface today: `GET /inventory/balances`, `POST /inventory/adjustments` |
| Config / ACL | `config/config.php`, `acl.php`, `tenant_acl.php`, `vendor_acl.php` — present |
| Migrations | 7 files under `Database/migrations/` — enum/flag columns are already `unsignedTinyInteger`. **No `available` column** on `inventory_balances` (doc schema table is wrong) |
| Jobs / Events | `ReleaseExpiredReservationsJob`; `StockReserved` / `StockReleased` / `StockConfirmed` / `StockAdjusted` / `LowStockThresholdReached` + listeners |
| Tests | `Modules/Inventory/tests/` does **not** exist (no Feature/Unit files). **No** `Inventory` suite in `phpunit.xml` (suites currently end at `ShippingProvider`, ~line 92) |
| Strict types | Present in every `App/` file **except** the three Providers. Also absent from `routes/`, `config/`, `lang/`, migrations — matches siblings; outside REQ-049-003's stated scope |

Business logic already correct — **do not touch it**: the single-statement
conditional `UPDATE` in `reserve()`, the paired `on_hand`/`reserved`
decrements in `confirmReservation()`, the `GREATEST(...,0)` floor in
`releaseReservation()`, `applyAdjustment()`'s pessimistic-lock +
`status.isApplied()` idempotency, `transfer()`'s two-location atomicity, and
`releaseExpiredReservations()`'s chunked per-row isolation.

### 2. What the spec got right (implement as written, with the sequencing update)

- **REQ-049-001** — Vendor balance `index()` never adds `tenantId` to the
  filter array. Confirmed live leak for multi-tenant vendors.
- **REQ-049-002** — the `?? Auth::guard('vendor-api')->user()->tenant_id`
  fallback is dead/misleading once 047's trait fix is present. **047 has
  shipped** → remove it now.
- **REQ-049-003** — three Providers lack `declare(strict_types=1);`.
- Branch-grant / `can_stock` correctly out of scope (Clarifications 2026-07-10).
- `available` is derived — doc schema table is wrong (documentation fix only).

### 3. REQ-049-001 — Vendor balance listing is not tenant-scoped

#### 3.1 The bug, precisely

`Vendor/InventoryBalanceController::index()` builds:

```php
$filters = array_merge(
    $request->only(['variantId', 'locationId', 'lowStock']),
    ['vendorId' => $vendor->vendor_id]
);
```

It never resolves a tenant id and never passes `'tenantId'`.
`InventoryBalanceFilter::vendorId()` joins `product_variants`/`products` on
`products.vendor_id` only — so a Vendor Admin selling on Tenant A and Tenant B
sees **both** tenants' on-hand / reserved / threshold rows in one response.
Confirmed Principle I leak of business-sensitive stock levels.

`InventoryBalanceFilter::tenantId()` already exists and is correct
(`where('tenant_id', $id)`). This is wire-up only.

#### 3.2 The fix — mount the middleware, then wire `tenantId`

The pack's T003 / research prescribe: import `ResolvesTenantContext`, call
`$this->resolvedTenantId()`, add `'tenantId' => $tenantId`. That **works**
now that 047 fixed the trait — but it leaves Principle IV (approved
`tenant_vendors` link) unenforced, and Inventory is the odd Vendor surface
that still has no `ResolveVendorTenantMiddleware` mount while Brand, Product,
Pricing, Faqs, Settings, VendorAdmin, Vendor, and Shipping all do.

**Required work, in this order (Principle III override — record as
deviation):**

1. **Mount the middleware.** In
   `Modules/Inventory/App/Providers/RouteServiceProvider::mapVendorApiRoutes()`,
   change the group to
   `->middleware(['api', ResolveVendorTenantMiddleware::class])` and import
   `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware`. Copy
   Brand/Shipping's explanatory docblock, adapted to Inventory. Do **not**
   touch `mapWebRoutes()`, `mapAdminApiRoutes()`, `mapTenantApiRoutes()`, or
   `mapApiRoutes()`, and do **not** change `routes/vendor-api.php` (URIs,
   names, and `auth:vendor-api` / `vendorPermission:` middleware on the
   controllers stay byte-identical).
2. **Wire tenant into the balance filter.** In
   `Vendor/InventoryBalanceController::index()`:
   - Add a lazy `tenantId(): ?int` helper matching Brand's shape
     (`(int) request()->input('tenant_id') ?: null` + the "never in the
     constructor" docblock). Prefer this over importing
     `ResolvesTenantContext` on a controller that previously did not use it
     — one resolution shape for the whole Vendor surface.
   - Resolve `$tenantId = $this->tenantId();`. If `$tenantId === null`,
     return the module's 404 envelope
     (`__('inventory::app.not-found')`, status 404) — defense-in-depth
     (middleware already 404s a missing header) and keeps
     `declare(strict_types=1);` honest.
   - Merge `'tenantId' => $tenantId` **and** `'vendorId' => $vendor->vendor_id`
     into the filter array (keep the existing `variantId` / `locationId` /
     `lowStock` passthrough).
3. **Do not** add a global scope on `InventoryBalance`, do not invent a new
   filter method, do not change `InventoryBalanceFilter::vendorId()` to also
   join on `products.tenant_id` this session (the balance-row `tenant_id`
   filter is sufficient; note the join as an observation if you want).

### 4. REQ-049-002 — remove the dead fallback (047 has shipped)

#### 4.1 Sequencing is done — do not treat T005 as blocked

`research.md` / `tasks.md` / `plan.md` all say T005 is **BLOCKED until
`047-shipping-audit` merges**. Verified: 047 is `merged` on `master`
(`39848851`, backlog note documents the trait fix at
`app/Traits/ResolvesTenantContext.php`). **Ship T005 in this session.**

#### 4.2 The change

In `Vendor/InventoryAdjustmentController::store()`:

1. Replace
   `$tenantId = $this->resolvedTenantId() ?? Auth::guard('vendor-api')->user()->tenant_id;`
   with a single resolution path. Prefer the same Brand-style `tenantId()`
   helper as §3.2 (and drop `use ResolvesTenantContext` from this
   controller once both actions use it). If you keep the trait instead,
   the line must be exactly `$tenantId = $this->resolvedTenantId();` with
   **no** `??` fallback and **no** read of `user()->tenant_id`.
2. **Null-guard before any service call.** If `$tenantId === null` (or
   `$vendor` / `$vendor->vendor_id` is unresolvable), return
   `__('inventory::app.not-found')` / 404 — never pass `null` into
   `getDefaultLocation(int $tenantId)` (that would be a `TypeError` → raw
   500 under strict types, the exact failure mode `045` fixed in Cart).
3. Confirm by grep that
   `Auth::guard('vendor-api')->user()->tenant_id` has **zero** hits under
   `Modules/Inventory/` afterwards.

### 5. REQ-049-003 — strict types on the three Providers

`InventoryServiceProvider.php`, `RouteServiceProvider.php`, and
`EventServiceProvider.php` lack `declare(strict_types=1);`. Add it as the
line after `<?php` in each, blank-line separated, matching every other
`App/` file in the module. One line per file — nothing else in
`EventServiceProvider` or `InventoryServiceProvider` changes
(`RouteServiceProvider` also gets §3.2's middleware mount).

Do **not** extend this to `routes/`, `config/`, `lang/`, or the migrations.
Record the observation.

### 6. Findings NOT in the spec

#### 6.1 Vendor adjustment ownership miss returns 403, not 404

**Live Principle I / anti-enumeration violation the pack missed.**

In `Vendor/InventoryAdjustmentController::store()`:

```php
if ($ownedCount !== $variantIds->count()) {
    return $this->errorResponse('One or more variants do not belong to this vendor.', 403);
}
```

Constitution + every audited Vendor surface: cross-scope → **404, never
403**. Hardcoded English string, no lang key.

**Fix it in the same adjustment-controller edit as §4:**

- Return `__('inventory::app.not-found')` (or reuse an existing Inventory
  lang key — do **not** invent a verbose "does not belong" key that
  confirms ownership semantics) with status **404**.
- Keep the dual-scoped ownership query itself
  (`products.vendor_id` + `products.tenant_id` + `whereIn` variants) —
  that part is correct MVP behavior (no branch-grant).

Record as a new finding in the backlog note.

#### 6.2 Smaller observations — record, do not fix

- `InventoryBalanceFilter::vendorId()` does not also constrain
  `products.tenant_id` in its subquery. Harmless once the balance-row
  `tenantId` filter is wired; do not change the filter this session.
- Doc Models table lists `branch_id`; real column is `tenant_branch_id`
  with a real FK to `tenant_branches` — documentation fix only (§7).
- Doc Stock Movement Types lists `adjustment_in` / `adjustment_out` /
  `return` / `transfer_in` / `transfer_out`; the real
  `InventoryMovementType` enum is the coarser set already in code — do not
  expand the enum this session; correct the doc to match code.
- Doc Services table lists only `InventoryServiceInterface`; real module
  also has `InventoryLocationServiceInterface` — document it.
- Doc Open Decision #1 (branch-level stock) is **resolved** by this audit's
  Clarifications → Phase 2 / tenant-level MVP. Strike or annotate it.
- Strict types absent from `routes/` / `config/` / `lang/` / migrations —
  sibling pattern; observation only.
- `Vendor/*Controller` extends `Illuminate\Routing\Controller` while Brand
  extends `App\Http\Controllers\Controller` — harmless; note only.
- Zero existing tests despite the reservation engine being the platform's
  anti-oversell core — T011 addresses this (write only).

### 7. Documentation corrections (Phase D / T014)

`documentation/modules/inventory.md` claims vs. code:

| Topic | Doc today | Code / required correction |
|---|---|---|
| Status banner | "Scaffolded — module folder exists; routes/controllers are stubs" | **Implemented** — reservation engine, Vendor/Tenant/Admin surfaces, jobs/events all real (Feature / prior build). Same drift pattern as Shipping/Cart |
| `available` in schema table | stored `integer default 0` column | **Derived accessor only** — `getAvailableAttribute()` = `on_hand - reserved`; migration has no such column |
| MVP vendor user story | "dual-scoped + branch-grant checked" | Drop the branch-grant clause; MVP is dual-scoped (`vendor_id` + active `tenant_id`) only. Branch-grant (`can_stock`) = Phase 2 per Clarifications |
| Open Decision #1 | still open | Resolved → Phase 2 / tenant-level MVP |
| Location key field | `branch_id` | `tenant_branch_id` (nullable FK → `tenant_branches`) |
| Vendor surface | dual-scoped implied | Document: balances/adjustments require `X-Tenant-ID`; middleware mounts `ResolveVendorTenantMiddleware` (approved `tenant_vendors` → 404 otherwise); balance listing filters by both `vendorId` and `tenantId` |
| Services & Contracts | only `InventoryServiceInterface` | Also `InventoryLocationServiceInterface` → `InventoryLocationService`. List real `InventoryService` methods from the interface |
| Movement types table | fine-grained names | Align with the real `InventoryMovementType` enum cases in code |
| Endpoints | missing `v1` | Confirm `v1`-prefixed Vendor/Tenant/Admin paths |

Also update `documentation/README.md`'s module status matrix (~line 136):
`| Inventory | Scaffolded — P1 |` → implemented.

Keep the atomic-reservation SQL block, ACL keys, scheduled job, and domain
events sections — they otherwise match the code.

### 8. Tests (write only — never execute)

Register `<testsuite name="Inventory">` in `phpunit.xml` pointing at
`Modules/Inventory/tests`, adjacent to the existing `ShippingProvider`
entry (~line 92) (T002).

Test env is **SQLite in-memory with a sync queue** (`phpunit.xml`). Namespace
every file `Modules\Inventory\Tests\Feature` with `declare(strict_types=1);`.
Follow Cart / Brand / Shipping fixture style (`Tenant::create()`, model
`::create()`, raw `DB::table()` only for `tenant_vendors`).

Create `Modules/Inventory/tests/Feature/` (and `Unit/` if useful) — the
directory does not exist yet.

- `tests/Feature/VendorInventoryBalanceTest.php` (T004 + T006):
  - 401 unauthenticated on `GET …/inventory/balances` and
    `POST …/inventory/adjustments`.
  - **404** with no `X-Tenant-ID` (middleware anti-enumeration — assert
    envelope, not just status).
  - Vendor with balances in Tenant A and Tenant B: with `X-Tenant-ID: A` and
    an approved link, `index` returns **only** Tenant A rows (REQ-049-001).
  - Adjustment `store` with a resolvable tenant and owned variants is
    reachable after the fallback removal (T006); with a variant owned by
    another vendor / other tenant → **404** (not 403) (§6.1).
  - Optional: unapproved `tenant_vendors` status → 404 on both routes
    (middleware). Prefer this over inventing a Shipping-style
    `ensureVendorApproved()` inside Inventory unless you already have a
    natural service seam — middleware alone satisfies Principle IV at the
    edge for this thin Vendor surface.
- `tests/Feature/ReservationEngineTest.php` (T011):
  - Concurrent-style reservation: seed `on_hand`/`reserved` so only one of
    two `reserve()` calls for the remaining available qty can succeed; the
    other throws `InsufficientStockException`.
  - `confirmReservation()` decrements both `on_hand` and `reserved`.
  - `releaseReservation()` floors `reserved` at 0 via `GREATEST`.
  - `applyAdjustment()` second call on an already-applied adjustment is a
    no-op (idempotent).

**Caution on every write path.** Prefer assertions that never need Order /
Cart / Payment fixtures. Seed `InventoryLocation`, `InventoryBalance`,
`InventoryReservation`, `InventoryAdjustment` (+ items) directly. For the
Vendor ownership check, seed minimal `products` / `product_variants` rows
via `DB::table` or model `::create()` **without modifying** those modules'
code. If a happy-path adjustment cannot be constructed without editing
Product, **skip that assertion and say so** — do not weaken Product.

Re-read every assertion against the implementation before committing.

**Working tree caution:** the current branch may be
`048-shipping-provider-audit` (or another feature) with substantial unrelated
WIP under `Modules/ShippingProvider/` and `phpunit.xml`. Preserve that WIP —
stash with a clear message, or leave it unstaged on its branch and never add
it onto `049-inventory-audit`. `prompt.md` stays uncommitted always.

---

## Scope (do exactly this — nothing more)

| REQ | Priority | Work |
|-----|---|------|
| **REQ-049-001** | P1 (High, Principle I) | Mount `ResolveVendorTenantMiddleware` on Inventory's vendor route group; wire `'tenantId'` into `Vendor/InventoryBalanceController::index()` via the middleware-merged `tenantId()` helper + null → 404 (§3) |
| **REQ-049-002** | P2 (Low cleanup — **unblocked**, 047 merged) | Remove the `?? …->tenant_id` fallback; single resolution path + null → 404 before `getDefaultLocation()` (§4) |
| **REQ-049-003** | P2 (Medium) | `declare(strict_types=1);` on the three Provider files (§5) |
| **(deviation)** | P1 (High) | Ownership miss on Vendor adjustment → **404** + lang key, never 403 / hardcoded English (§6.1) |
| **(follow-up)** | P3 (Low) | Correct `documentation/modules/inventory.md` + README matrix row (§7 / T014) |
| **(tests)** | P2 (Medium) | Write Feature tests + register the `Inventory` suite in `phpunit.xml` (§8) — write only, never run |

### Clarifications already resolved (do not reopen)

- Branch-grant / `can_stock` → **Phase 2**, not MVP (Clarifications 2026-07-10).
- `available` is derived, never stored.
- Cross-scope vendor access → **404**, never 403.
- REQ-049-002 ships **now** because 047 already merged — do not leave T005
  blocked.
- No schema / migration / new ACL / new routes.

### Hard constraints (do not violate)

- `tenant_id` never from the request body. For `vendor-api` it comes from the
  `X-Tenant-ID` header, validated by `ResolveVendorTenantMiddleware` against
  an approved `tenant_vendors` row, and read back from the merged request
  value.
- Cross-scope or unapproved vendor access → **404, never 403**; missing /
  invalid header → **404** (middleware shape).
- Every enum or boolean column stays `unsignedTinyInteger`; no new
  `boolean()` / `'boolean'` cast (Hard Override 3).
- Layering unchanged. Reservation engine untouched.
- **Zero behavior change** to Admin/Tenant surfaces, movement ledger
  semantics, ACL keys, route URIs/names, or service interface signatures —
  except the intentional Vendor fixes above.
- No new migration file, no new packages, no repository interfaces, no
  interface-signature changes, no new routes, no new ACL keys. New lang keys
  only if strictly required (prefer reusing `inventory::app.not-found`).
- `declare(strict_types=1);` on every new PHP file.
- Do not overwrite unrelated WIP (especially in-progress `048`), do not
  commit secrets or `prompt.md`, do not force-push `master`.

### Out of scope

- Any change to `Modules/Vendor`, `Modules/Shipping`,
  `Modules/ShippingProvider`, `Modules/Pricing`, `Modules/Brand`,
  `Modules/Product`, `Modules/Cart`, `Modules/Order`, or a second edit to
  `app/Traits/ResolvesTenantContext.php`.
- Branch-grant / `can_stock`, backorder mode, reservation-TTL tuning,
  nightly ledger reconciliation.
- Expanding `InventoryMovementType` to the doc's fine-grained names.
- Adding the project-standard enum helper set if any Inventory enum is
  missing methods — note only.
- Normalizing Provider migration path casing or adding strict types to
  `routes/`/`config/`/`lang/`/migrations.

---

## Phase A — Branch & active feature setup

1. `git status`. Preserve any unrelated WIP (especially
   `048-shipping-provider-audit` / `Modules/ShippingProvider/**` / dirty
   `phpunit.xml`). Stash with a clear message, or leave it on its branch and
   never add it. Stop for guidance if it cannot be isolated safely.
2. Branch from up-to-date `master`:

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 049-inventory-audit 2>/dev/null || git checkout -b 049-inventory-audit
   # if the branch exists but is behind master:
   git merge master
   ```

3. Point the active feature at this spec:

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/049-inventory-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (If unavailable, manually confirm `tasks.md` exists and FEATURE_DIR =
   `specs/049-inventory-audit`.)

5. Confirm 047's precondition on this checkout:

   ```bash
   rg -n "resolveVendorTenantIdFromRequest|X-Tenant-ID" app/Traits/ResolvesTenantContext.php
   ```

   Must show the post-047 vendor-api branch. If the trait is somehow still
   the old `(int) user()->tenant_id` path, **stop and ask** — do not re-fix
   the trait here (Hard Override 5); restore/merge 047 first.

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` against `specs/049-inventory-audit/tasks.md`,
marking each task `[X]` as you finish. Order: Setup (T001–T002) → US1
(T003–T004) → US2 (T005–T006) → US3 (T007–T011) → Polish (T012–T015).

Task-level overrides (beyond the Hard overrides):

- **T001** — branch clean of *Inventory* work; unrelated WIP (048 etc.) must
  not travel with you.
- **T002** — add `<testsuite name="Inventory">` after the `ShippingProvider`
  entry in `phpunit.xml`. Create `Modules/Inventory/tests/Feature/` as
  needed.
- **T003** — **the task's mechanism is incomplete.** §3.2 first: mount
  `ResolveVendorTenantMiddleware` in
  `RouteServiceProvider::mapVendorApiRoutes()`, then wire `'tenantId'` via
  the Brand-style `tenantId()` helper (null → 404). Using the shared trait
  alone is acceptable only as a secondary path if you also mount the
  middleware; do not ship the filter wire-up without the mount. Record the
  deviation.
- **T004** — write per §8; never execute.
- **T005** — **NO LONGER BLOCKED.** 047 is merged. Remove the fallback per
  §4; include §6.1's 403→404 fix in the same edit. Mark `[X]` with a note
  that the 047 precondition was already satisfied on `master`.
- **T006** — write per §8; never execute.
- **T007–T009** — one line each; `RouteServiceProvider` also carries T003's
  mount.
- **T010** — run the grep verification (read-only, allowed).
- **T011** — write `ReservationEngineTest.php` per §8; never execute.
- **T012** — `./vendor/bin/pint --dirty` (touched files only; do not "fix"
  unrelated dirty files).
- **T013** — quickstart scenarios are grep/read walkthroughs. Scenario 2
  (fallback gone) is in scope now. **No test runner, no migrate, no queue,
  no curl against a live app.** Argue reservation engine untouched by diff
  review.
- **T014** — apply §7's documentation corrections.
- **T015** — backlog is **already** `issued` (#658–#672). Do **not** create
  new GitHub issues. Phase D flips the row to `merged`. Mark `[X]` with a
  note that issue creation was previously completed.
- **(unlisted, required)** — §6.1's 403→404 fix and §3.2's middleware mount
  have no dedicated task ids. Do them anyway, and append `[X]` entries to
  `tasks.md` noting they are audit findings / Principle III–IV overrides
  beyond the issued task list.

### Validation gates (must pass before merge — tests, migrations, queues excluded)

```bash
./vendor/bin/pint --dirty
```

- `rg -n "ResolveVendorTenantMiddleware" Modules/Inventory/App/Providers/RouteServiceProvider.php`
  → present in the import **and** in `mapVendorApiRoutes()`'s middleware
  array.
- `rg -n "tenantId" Modules/Inventory/App/Http/Controllers/Vendor/InventoryBalanceController.php`
  → filter array includes `'tenantId' => …`; null guarded to 404.
- `rg -n "Auth::guard\('vendor-api'\)->user\(\)->tenant_id" Modules/Inventory/`
  → **no hits**.
- `rg -n "errorResponse\(.*403\)|->errorResponse\([^)]*403" Modules/Inventory/App/Http/Controllers/Vendor/`
  → **no hits** (ownership miss is 404).
- `grep -L "declare(strict_types=1);" Modules/Inventory/App/Providers/*.php`
  → empty output.
- `rg -n "boolean\(|'boolean'" Modules/Inventory/` → **no hits** introducing
  new boolean casts/columns (existing code already correct).
- `git diff master -- Modules/Vendor Modules/Shipping Modules/ShippingProvider Modules/Pricing Modules/Brand Modules/Product Modules/Cart Modules/Order app/Traits/ResolvesTenantContext.php`
  → **empty**.
- `git diff master -- Modules/Inventory/routes Modules/Inventory/config`
  → **empty** (no route-file or config churn; middleware mount is in the
  Provider).
- `git diff master -- Modules/Inventory/` shows **only**: the
  `RouteServiceProvider` middleware mount + 3 strict-types lines, the two
  Vendor controllers' tenant-resolution / filter / 404 fixes, new tests,
  and (if done on the feature branch) doc touch-ups under
  `documentation/` (docs may also land in Phase D on `master`).
- `phpunit.xml` has the `Inventory` suite; `composer.json`/`composer.lock`
  untouched.
- No repository interfaces introduced; no interface signature changed; no
  new ACL keys; every new PHP file has `declare(strict_types=1);`.
- Quickstart scenarios verified by read/grep; every written test assertion
  re-read against the implementation.
- **No test runner, no migration, no queue worker, no scheduler invoked. No
  packages installed.**

### Commit style on the feature branch

Conventional commits, small and focused, no `Co-Authored-By` trailer:

- `fix(inventory): scope vendor balance listing to the active tenant workspace`
- `fix(inventory): resolve vendor tenant via ResolveVendorTenantMiddleware`
- `fix(inventory): remove dead vendor tenant-id fallback after 047`
- `fix(inventory): return 404 (not 403) for unowned vendor adjustment variants`
- `refactor(inventory): declare strict types in the module providers`
- `docs(inventory): correct status, available field, and vendor scoping`
- `test(inventory): cover vendor tenant scoping and reservation engine`
- `chore(test): register the Inventory suite in phpunit.xml`

(Do not combine the Principle I balance-scoping fix with unrelated work;
keep the middleware mount visible in history.)

---

## Phase C — Merge into `master`

After Pint is clean and all requirement tasks are done (tests written, not
run):

```bash
git push -u origin 049-inventory-audit
git checkout master
git pull origin master
git merge --ff-only 049-inventory-audit
# If FF-only fails: merge/rebase the feature onto updated master carefully,
# re-run Pint only (still no tests), then merge. Do NOT force-push master.
git push origin master
```

If a PR workflow is preferred, `gh pr create` targeting `master` and return the
URL. Restore any stashed unrelated WIP (`048` etc.) onto its branch afterwards
without committing it unless the human asks.

---

## Phase D — Update `documentation/` and backlog (on `master`)

### 1. `documentation/modules/inventory.md`

Apply §7's full correction table on the feature branch, then verify on
`master` after merge. Additionally:

- Document the Vendor surface's real enforcement chain (middleware →
  `X-Tenant-ID` → approved `tenant_vendors` → 404; balance filter =
  `vendorId` + `tenantId`).
- State that before this audit, Vendor balance listing spanned every tenant
  the vendor sold on.
- State that `available` is derived and was never a stored column.
- Strike branch-grant from MVP; mark Open Decision #1 resolved → Phase 2.
- Note tests written but not executed this session.

### 2. Other `documentation/` touchpoints (only if stale)

- `documentation/README.md` module status matrix (~line 136) — Inventory
  row: scaffolded → implemented.
- `documentation/api-reference.md` — Inventory Vendor endpoints: confirm
  `v1` prefix + `X-Tenant-ID` requirement + 404-on-unapproved / cross-scope.
  Do not invent endpoints.
- `documentation/business-rules.md` / `documentation/multitenancy.md` —
  only if they still describe Inventory as scaffolded or omit Vendor
  tenant-scoping.
- Do not churn planning docs.

### 3. `specs/SPEC-KIT-BACKLOG.md`

Row ~line 73 (`| Inventory | AUDIT | 6 — Fulfillment core | 049-inventory-audit | issued | ...`):
change `issued` → `merged`, preserve issues #658–#672, and write a note
covering:

- merge commit SHA and method;
- what shipped (one line per REQ);
- **deviations / confirmations**:
  (a) **047 precondition already satisfied** — T005 was marked blocked in
  `tasks.md` / `research.md`; shipped in this session because
  `047-shipping-audit` is `merged` and the shared trait already resolves
  `vendor-api` from `X-Tenant-ID`;
  (b) **spec's T003 mechanism was incomplete for Principle IV** — mounted
  `ResolveVendorTenantMiddleware` on Inventory's vendor route group
  (sibling pattern) in addition to wiring `'tenantId'` into the balance
  filter; Brand-style lazy `tenantId()` helper preferred over newly
  importing `ResolvesTenantContext` onto the balance controller;
  (c) **new finding the spec missed** — Vendor adjustment ownership miss
  returned **403** with a hardcoded English string; fixed to **404** +
  `inventory::app.not-found` (anti-enumeration);
  (d) reservation / confirm / release / adjust / transfer logic **untouched**;
  (e) no migration; no `can_stock`; no packages; no forbidden-module edits;
  trait file not re-edited;
- explicit: tests written but not executed (human direction); quickstart
  scenario 2 verified by grep (fallback gone);
- anything left open (`vendorId` filter not also joining on
  `products.tenant_id`; movement-type doc vs enum naming; enum helper-set
  completeness; branch-grant Phase 2; backorder / TTL open decisions;
  nightly reconciliation idea);
- branch `049-inventory-audit`.

Append an **Implementation milestone** entry to the Tier checkpoint log
matching the shape of the `045`/`047` entries. Then mark the remaining
tasks `[X]` in `specs/049-inventory-audit/tasks.md`.

---

## Definition of done

- [ ] REQ-049-001 … REQ-049-003 implemented per §3–§5 (tests written, not run)
- [ ] `ResolveVendorTenantMiddleware` mounted on Inventory's vendor route group
- [ ] `Vendor/InventoryBalanceController::index()` filters by both `vendorId`
      and `tenantId`; null tenant → 404
- [ ] `Vendor/InventoryAdjustmentController::store()` has a single tenant
      resolution path (no `?? …->tenant_id`); null → 404 before
      `getDefaultLocation()`
- [ ] Unowned / cross-tenant variant on Vendor adjustment → **404**, never 403
- [ ] All three Provider files declare strict types; grep returns empty
- [ ] Reservation / confirm / release / adjust / transfer logic unchanged
- [ ] No file under the forbidden modules / shared trait modified
- [ ] `documentation/modules/inventory.md` matches reality per §7; README
      matrix row updated
- [ ] `Inventory` testsuite registered in `phpunit.xml`; test files written
      per §8 with assertions re-read against the code
- [ ] No new migration file, no packages, no repository interfaces, no
      interface signature changes, no new routes/ACL keys, no test runner /
      migration / queue executed
- [ ] Pint clean on touched files; `prompt.md` uncommitted; unrelated WIP
      (048 etc.) not mixed into Inventory commits
- [ ] `049-inventory-audit` merged and pushed to `master`
- [ ] `SPEC-KIT-BACKLOG.md` row `merged` with real SHA + deviations noted

## Stop conditions

Stop and ask the human if:

- `app/Traits/ResolvesTenantContext.php` on this checkout does **not** yet
  contain the post-047 `vendor-api` / `X-Tenant-ID` resolution — default is
  to require 047 on `master` first, not to re-fix the trait here;
- they want REQ-049-001 done **only** as the trait wire-up T003 literally
  prescribes, without mounting `ResolveVendorTenantMiddleware` — default is
  mount the middleware (Principle III/IV; eight sibling modules) **and**
  wire the filter;
- they consider the 403→404 ownership fix (§6.1) out of scope — default is
  to fix it (constitution Principle I); if they decline, stop rather than
  shipping a Vendor surface that still enumerates via 403;
- they still want T005 held as a follow-up despite 047 being merged —
  default is to ship it now;
- they want a service-layer `ensureVendorApproved()` in addition to the
  middleware (Shipping's defense-in-depth) — default is middleware-only for
  this thin Vendor surface unless a natural service seam already exists;
- unrelated dirty work (`048-shipping-provider-audit` etc.) cannot be
  isolated safely;
- any task appears to require a new migration file, a new package, an edit
  to a forbidden module, a repository interface, an interface-signature
  change, a new route/ACL key, branch-grant/`can_stock`, or running
  tests/migrations/queues (skip + confirm);
- GitHub auth/push is unavailable, or the merge would require destructive
  Git operations;
- a change would violate Constitution Principles I, II, III, IV, or VII.

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary — Principle I balance tenant-scoping +
   middleware mount first, then the dead-fallback removal, then the
   403→404 ownership fix, then strict types, then docs and tests/phpunit;
3. Pint result only — state explicitly that tests were written but **not**
   run, and how each written assertion was verified by reading;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. skipped/overridden items (every test/migration/queue execution step;
   T003's incomplete mechanism; T005's obsolete "blocked on 047" gate;
   T015 issue creation; the forbidden-module non-edits; packages; no-new-
   migration);
7. decisions taken on flagged ambiguities (middleware mount as primary
   Principle IV fix; Brand-style `tenantId()` vs keeping the trait; 047
   precondition treated as satisfied; 403→404 in scope; middleware-only
   approval unless a service seam already existed);
8. remaining risks / observed-but-unfixed items (`vendorId` filter not
   also joining on `products.tenant_id`; movement-type doc vs enum;
   branch-grant Phase 2; backorder / TTL still open; nightly reconciliation
   idea; anything new you find).
