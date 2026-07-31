# Implement `040-flash-sale-audit` (FlashSale Module — Compliance Audit)

## Goal

Implement the already-issued FlashSale **AUDIT** spec at
`specs/040-flash-sale-audit/` using GitHub Spec Kit, merge the work into
`master`, then sync `documentation/` and `specs/SPEC-KIT-BACKLOG.md` so the
rollout tracker reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are complete
(status: `issued`, GitHub issues #393–#413, backlog row ~line 63).

Like `038-banner-audit` and `039-faqs-audit`, this is an **AUDIT**, not a
from-scratch IMPLEMENT. `Modules/FlashSale/` is fully implemented (Admin
read/update, Tenant CRUD + activate/end/cancel + nested product enrollment,
User storefront `active`, scheduled activate/expire jobs, cache-busting
listeners, and the `FlashSalePriceResolverInterface` contract that
`Pricing\FlashSaleStage` consumes). `documentation/modules/flash-sale.md`
still says "Scaffolded — stubs" and is wrong on several other points — do
**not** rebuild the module. Close the documented gaps with **zero behavior
regression** to price resolution, scheduling display, and CRUD.

**Read §2 before planning any work.** This audit's two headline requirements
(REQ-040-001 stock-cap increment, REQ-040-002 checkout re-verification) are
written against an `OrderConfirmed` event and an order-confirmation flow that
**do not exist in this codebase**. What is deliverable, what is partial, and
what is blocked is spelled out there. Record every deviation in the backlog
note.

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`,
   `vendor/bin/phpunit`, `composer test`, or any filtered/single-file test
   command. Do not treat a failing or missing test run as a merge blocker.
   You may still **write** the test files in `tasks.md` (T006, T008, T011,
   T014, T017, T018) — but **do not execute them**. Quickstart Scenario 5
   step 1 ("run `php artisan test Modules/FlashSale`") and every "validate
   with quickstart" checkpoint become code walkthroughs, not test runs.
   Compensate by re-reading every assertion you write against the code it
   exercises.
2. **NEVER run migrations, queue workers, the scheduler, or any DB command.**
   No `php artisan migrate`, `module:migrate*`, `migrate:fresh`, `queue:work`,
   `schedule:run`, or seeders.
3. **No schema change at all.** `data-model.md` is right that none is needed:
   `sold_count`/`stock_limit` already exist. Do **not** add a
   `flash_sale_product_id` snapshot column to `order_items` (see §2.4) or any
   other column — that is Order's schema and Order's spec.
4. **Do not touch `Modules/Order`, `Modules/Cart`, or `Modules/Pricing`.**
   FlashSale owns its side of the integration only. `Pricing\FlashSaleStage`
   is confirmed correct — leave it byte-for-byte.
5. **NEVER implement repository interfaces.** `FlashSaleService` /
   `FlashSaleProductService` inject the concrete `FlashSaleRepository` /
   `FlashSaleProductRepository` — keep it that way. The three existing
   contracts (`FlashSaleServiceInterface`,
   `FlashSaleProductServiceInterface`, `FlashSalePriceResolverInterface`)
   stay; do not invent repository contracts.
6. **Install no packages.** `composer.json` / `composer.lock` untouched.
7. **Do not commit `prompt.md`.** It is the instruction file for this session
   — leave it out of every commit.
8. **Do not expand scope into IMPLEMENT features.** No vendor flash-sale
   surface (`routes/vendor-api.php` stays an empty stub — confirmed correct),
   no per-user purchase limits, no countdown/notification wiring, no
   scheduling-model redesign, no Scout/cache-warming work.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes every other
   doc. Principle I (tenant isolation, 404-not-403 — §2.5 is a live breach),
   Principle II (Module-First: FlashSale reacts to events, never calls into
   Order), Principle III (enum helper set), Principle VII (observability +
   tests written, not run this session).
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/040-flash-sale-audit/spec.md`
   - `specs/040-flash-sale-audit/plan.md`
   - `specs/040-flash-sale-audit/research.md`
   - `specs/040-flash-sale-audit/data-model.md`
   - `specs/040-flash-sale-audit/contracts/api-contracts.md`
   - `specs/040-flash-sale-audit/tasks.md`
   - `specs/040-flash-sale-audit/quickstart.md`
   - `specs/040-flash-sale-audit/checklists/requirements.md`
5. Module docs: `documentation/modules/flash-sale.md` (stale on many points —
   REQ-040-006's deliverable, see §5), plus
   `documentation/planning/10-events-jobs-queues.md` (the `OrderConfirmed`
   contract this audit codes against), `documentation/api-reference.md`,
   `documentation/business-rules.md` only if stale afterwards.
6. Live precedents in `master` (reuse — do not reinvent):
   - **`Modules/Product/App/Http/Controllers/User/ProductController.php`** —
     the storefront tenant-resolution pattern for §2.5: prefer an
     authenticated scoped guard's `tenant_id`, else a **validated**
     `X-Tenant-ID` header, unresolvable → **404** (anti-enumeration). Its
     class docblock explains why this deviates from "domain/subdomain" —
     mirror both the code and the reasoning.
   - **`Modules/Banner/App/Enums/BannerPlacement.php`** (post-`038`) — the
     additive standard-helper set added *alongside* pre-existing custom
     methods, for an int-backed enum. Exactly this audit's REQ-040-004 case.
   - **`Modules/Product/App/Enums/ProductStatus.php`** — canonical helper
     bodies.
   - **`Modules/Faqs/App/Http/Controllers/Tenant/FaqController.php`** (post-
     `039`) — lazy `resolvedTenantId()` called *inside* action methods, with
     the comment explaining why it is not captured in the constructor (§2.6).
   - **`Modules/Category/App/Http/Requests/Tenant/Category/StoreCategoryRequest.php`**
     — the `Rule::exists(...)->where('tenant_id', $tenantId)` shape for
     REQ-040-005.
   - **`Modules/Brand/tests/Feature/BrandControllerTest.php`** — fixture style
     for Admin/Tenant CRUD (`Tenant::create()`, `Admin::create()` +
     `Role::PERMISSION_TYPE_ALL`, `TenantAdmin::create()` +
     `TenantRole::PERMISSION_TYPE_ALL`, model `::create()` — **not** raw
     `DB::table()`).
   - Completed AUDIT rows in `specs/SPEC-KIT-BACKLOG.md` (`030`, `033`–`036`,
     `038`, `039`) for backlog-note shape.

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before relying on framework behavior. Use Context7 with those
versions if verification is needed; if Context7 fails, stop and report — do
not guess.

---

## Ground truth: verified against the code on 2026-07-31

Re-verify before editing; **the code is authoritative if it has moved**.
Where this section contradicts `spec.md` / `data-model.md` / `tasks.md` /
`contracts/`, this section wins and you must record the deviation.

### 1. The module is fully implemented — do not scaffold

| Area | Reality |
|---|---|
| Models | `FlashSale` (Translatable + Filterable + `UploadFileTrait` + `TracksUserActionsTrait`; `status` cast to `FlashSaleStatus`), `FlashSaleProduct` (**`public $timestamps = false`**, no translations), `FlashSaleTranslation` |
| Enum | `FlashSaleStatus: int` — DRAFT=1, ACTIVE=2, ENDED=3, CANCELLED=4; **already has `label()`**, plus `values()` / `labels()` |
| Services | `FlashSaleService extends BaseService` (activate/end/cancel/activateScheduled/endExpired), `FlashSaleProductService` (plain class, **not** BaseService; addProduct/removeProduct/getProductsByFlashSale), `FlashSalePriceResolver` |
| Contracts | `FlashSaleServiceInterface`, `FlashSaleProductServiceInterface`, `FlashSalePriceResolverInterface` — all bound in `FlashSaleServiceProvider::registerServices()`. No repository interfaces (keep it that way) |
| DTO | `FlashSalePrice` (`salePrice`, `flashSaleId`, `flashSaleProductId`) |
| Controllers | `Admin/FlashSaleController` (index/show/update), `Tenant/FlashSaleController` (CRUD + activate/end/cancel), `Tenant/FlashSaleProductController` (index/store/destroy), `User/FlashSaleController` (`active` only) |
| Requests | Admin `UpdateFlashSaleRequest`; Tenant `FlashSale/{Store,Update}FlashSaleRequest`; Tenant `FlashSaleProduct/StoreFlashSaleProductRequest` — **there is no `UpdateFlashSaleProductRequest` and no update route for enrolled products** |
| Jobs | `ActivateScheduledFlashSalesJob`, `EndExpiredFlashSalesJob` — thin `ShouldQueue` wrappers that delegate to the service and log+rethrow; scheduled `everyMinute()` in `FlashSaleServiceProvider::registerCommandSchedules()` |
| Events/Listeners | `FlashSaleStarted`/`FlashSaleEnded` → `BustFlashSaleStartedCache`/`BustFlashSaleEndedCache`, wired in `App/Providers/EventServiceProvider.php` (`$shouldDiscoverEvents = false`) |
| Routes | `admin-api.php`, `tenant-api.php`, `user-api.php` live under a `v1` prefix; **`vendor-api.php` is `<?php` only — confirmed correct, leave it** |
| Config / ACL | `config/acl.php` (`flash-sales.show`, `flash-sales.update`) and `config/tenant_acl.php` (7 keys) — note the keys are **kebab-case `flash-sales.*`**, not the doc's `flash_sales.*` |
| Migrations | `flash_sales`, `flash_sale_translations`, `flash_sale_products` — all with working `down()`; `flash_sales` already has both `created_by` and `updated_by` morph pairs |
| Tests | `tests/Feature/.gitkeep` + `tests/Unit/.gitkeep` only; **no** `FlashSale` suite in `phpunit.xml` (suites currently end at `Faqs`) |

The column on `flash_sale_products` is **`variant_id`**, not
`product_variant_id`. `spec.md` REQ-040-005, `data-model.md`, and `tasks.md`
T012/T013 all use the wrong name — use `variant_id` everywhere.

### 2. REQ-040-001 / REQ-040-002 — what is actually deliverable

This is the most important section. Read it fully before writing code.

#### 2.1 There is no `OrderConfirmed` event, and no order-confirmation flow

`Modules/Order/` contains **only** models (`Order`, `OrderItem`,
`OrderAddress`, `OrderNote`, `OrderStatusHistory`), filters, migrations, a
`User/OrderController`, and empty providers. There are **no** services,
**no** `App/Events/` directory, and **no** checkout/confirmation code
anywhere in the repo (`rg "OrderConfirmed"` returns nothing outside
documentation). `documentation/planning/10-events-jobs-queues.md` documents
the intended contract — `OrderConfirmed`, fired when a payment webhook
confirms payment, payload `order_id, payment_id` — but nothing emits it.

`spec.md`'s Dependencies section already anticipates this: *"if Order …
doesn't yet emit this, the increment logic should be written against the
documented event contract and wired in once Order's own spec lands."* That is
the instruction to follow.

#### 2.2 Deliverable now (do this)

- **`FlashSaleProductService::incrementSoldCount(int $flashSaleProductId, int $quantity): bool`**
  (add to `FlashSaleProductServiceInterface` too). A single conditional
  update, checked by affected-row count:

  ```sql
  UPDATE flash_sale_products
     SET sold_count = sold_count + :qty
   WHERE id = :id
     AND is_active = 1
     AND (stock_limit IS NULL OR sold_count + :qty <= stock_limit)
  ```

  Express it in the query builder (`->whereRaw`/`->where` + `increment`-style
  raw update) so it stays one statement; return `affectedRows === 1`. A
  `null` `stock_limit` means unlimited — it must still increment. `$quantity`
  must be `>= 1` (return `false` otherwise, do not throw). **No
  `lockForUpdate()`** here — research.md deliberately chose the low-contention
  conditional update for this hot path.
- **`Modules/FlashSale/App/Listeners/IncrementFlashSaleSoldCount.php`** —
  written against the documented `OrderConfirmed` contract, but defensively,
  because the event class does not exist yet:
  - `handle(object $event): void` — **do not type-hint
    `\Modules\Order\App\Events\OrderConfirmed`**; that class does not exist
    and a type-hint would fatal the moment anything dispatches a same-named
    event with a different FQCN.
  - Read the order id defensively (`$event->orderId ?? $event->order_id ??
    null`); return early if absent.
  - Load the order's items through `Modules\Order\App\Models\OrderItem`
    (read-only — allowed; do not modify Order).
  - For each item, re-resolve eligibility via
    `FlashSalePriceResolverInterface::resolve($item->variant_id,
    $item->tenant_id, $order->created_at ?? now())`. Only increment when a
    flash sale resolves **and** the item's effective unit price equals the
    resolved `salePrice` (see §2.4 for why this heuristic is necessary and
    what to flag about it).
  - Call `incrementSoldCount($result->flashSaleProductId, $item->quantity)`.
    A `false` return (cap already reached) is **not** an error — log at
    `info`/`warning` and continue, per the Clarifications' "fall back
    silently, never fail the order".
  - Wrap the whole handler in try/catch + `Log::error` so a promotional
    side-effect can never break order confirmation.
- **Registration** in `Modules/FlashSale/App/Providers/EventServiceProvider.php`
  (the file is named `EventServiceProvider.php`, *not*
  `FlashSaleEventServiceProvider.php` as `tasks.md` T005 claims). Key the
  `$listen` entry by the **string FQCN**
  `'Modules\Order\App\Events\OrderConfirmed'` — Laravel never autoloads a
  string listener key until the event is dispatched, so registering against a
  not-yet-existing class is inert and safe. Add a comment saying exactly
  that, and naming `documentation/planning/10-events-jobs-queues.md` as the
  contract source.

#### 2.3 Partial / blocked (do NOT fake this)

REQ-040-002's acceptance — *"a flash sale that expires or hits its cap
between cart-add and checkout does not apply its sale price at order
confirmation"* — requires the **order-confirmation pricing code to fall back
to the regular price**. That code does not exist and lives in Order/Cart,
which Hard Override 4 forbids touching. What FlashSale can and must ship is
the *re-verification primitive*: the listener re-resolves eligibility (window
+ cap + active flag) before incrementing, and the existing
`FlashSalePriceResolver` already answers "is this sale still honorable right
now?" for any caller.

Deliver that half, mark T007 done with that scope, and mark T008's
"expired/capped sale bills regular price" assertion as **blocked** — write
the test as far as FlashSale's own surface allows (resolver returns `null`
after expiry/cap; listener does not increment), and state plainly in the
backlog note that end-to-end billing fallback is blocked on Order.

#### 2.4 `order_items` has no flash-sale snapshot — flag, do not fix

`order_items` stores `variant_id`, `unit_price`, `unit_discount`,
`quantity`, `line_total` — but **no `flash_sale_id` / `flash_sale_product_id`**.
So the listener cannot know authoritatively which flash sale priced a line;
it must re-resolve by `variant_id` + `tenant_id`, which is why §2.2's price
match is a heuristic (it can miss when a variant's regular price happens to
equal the sale price, or when the sale changed between placement and
confirmation).

Document this limitation in a docblock on the listener and in the backlog
note. The correct long-term fix — snapshotting `flash_sale_product_id` on
`order_items` at placement — is **Order's** schema and Order's spec. Do not
add it here.

### 3. REQ-040-003 — race-safe transitions

`FlashSaleService::activate()/end()/cancel()` currently do a guard check,
then `$flashSale->update([...])`, then `event(...)`, with no transaction and
no lock. `activateScheduled()`/`endExpired()` do the same inside `->each()`.

Required:

- Wrap each transition in `DB::transaction()`, re-reading the row with
  `->lockForUpdate()` **inside** the transaction and re-checking the status
  guard after acquiring the lock (a check made before the lock is worthless).
  The invalid-transition `Exception` must still be thrown with the same
  `flashsale::app.flash-sales.invalid-status-transition` message so
  controller behavior is unchanged.
- `activateScheduled()`/`endExpired()`: keep the outer `->each()` iteration,
  but do the lock + re-check + update per row inside its own transaction, so
  one contended row can't stall the batch and a row already transitioned by a
  concurrent manual action is skipped rather than double-fired.
- **Fire lifecycle events only after commit** — collect them and dispatch
  after the transaction closure returns (or use `DB::afterCommit`), so a
  rollback can never leave `FlashSaleStarted`/`FlashSaleEnded` fired against
  a status that was never persisted. This is the "no double-fire lifecycle
  events" half of the acceptance criterion.
- Return values and method signatures stay identical
  (`activate(FlashSale $flashSale): FlashSale`, returning `->fresh()`).

### 4. REQ-040-004 / REQ-040-005 — enum + enrollment scoping

**Enum (REQ-040-004):** `FlashSaleStatus::label()` **already exists** —
`spec.md` and `tasks.md` T015 are wrong to list it as missing (same situation
as Banner `038`'s `BannerPlacement`). Add only the five missing helpers,
**additively**, keeping `values()` and `labels()` and every existing call
site (`FlashSaleStatus::values()` is used in FormRequest/filters — do not
churn them):

- `getValues(): array`
- `getNames(): array`
- `toArray(): array` — `[name => value]`
- `isValidValue(int|string $value): bool` — cast through `(int)` like
  `ProductStatus` does for int-backed enums
- `isValidName(string $name): bool`

**Enrollment scoping (REQ-040-005):** `StoreFlashSaleProductRequest` has

```php
'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
```

`product_variants` has its own `tenant_id` column (confirmed in
`Modules/Product/Database/migrations/*create_product_variants_table*`), so
the fix is one `Rule::exists`:

```php
'variant_id' => [
    'required',
    'integer',
    Rule::exists('product_variants', 'id')->where(function ($query) use ($tenantId) {
        $query->where('tenant_id', $tenantId);
    }),
],
```

with `$tenantId` from a local `protected function resolvedTenantId(): ?int`
reading **`Auth::guard('tenant-api')->user()?->tenant_id`** only — do **not**
copy the `foreach (['tenant-api','user-api','vendor-api'])` loop that older
siblings still carry (`vendor_admins` has no `tenant_id`; that bug was
removed from Banner in `038` and Faqs in `039`). If the tenant cannot be
resolved, **fail closed** (reject the `variant_id`).

**T013 has no target.** There is no `UpdateFlashSaleProductRequest` and no
update route for enrolled products (routes are `index` / `store` /
`destroy` only). Mark T013 `[X]` as **N/A — no update surface exists**;
do **not** create the request or a route for it.

Also add a defensive re-check in `FlashSaleProductService::addProduct()`:
the enrolled variant's `tenant_id` must equal `$flashSale->tenant_id` before
insert (the Admin surface has no enrollment endpoint today, but the service
is the layer that owns the invariant). Throw the standard not-found/
validation exception the controller already maps — do not change the
controller's status codes.

### 5. Findings NOT in the spec

#### 5.1 The User storefront leaks every tenant's flash sales (Principle I) — fix it

`User/FlashSaleController::active()`:

```php
$tenantId = $request->header('X-Tenant-Id') ?? $request->get('tenant_id');
// ...
if ($tenantId) {
    $query->where('tenant_id', (int) $tenantId);
}
```

With no header and no query param, **the tenant filter is skipped entirely**
and the endpoint returns active flash sales across *all* tenants. The route
has no `auth:` middleware, so this is an unauthenticated cross-tenant data
exposure — a Constitution Principle I breach, higher severity than anything
`spec.md` catalogued.

Required: adopt the Product/Search storefront pattern verbatim —

- prefer an authenticated scoped guard's `tenant_id` when one is present;
- otherwise read and **validate** `X-Tenant-ID` (numeric, tenant exists);
- unresolvable → **404** with the standard not-found body (anti-enumeration),
  never an unscoped result set;
- stop honouring a `tenant_id` **query parameter** as a tenant source —
  tenant context never comes from client-supplied body/query data.

Copy `Modules/Product/App/Http/Controllers/User/ProductController.php`'s
`resolvedTenantId()` and its explanatory docblock. Keep the response shape,
route name (`user-api.flash-sales.active`), and pagination identical.

This is a **mandated** fix, not optional: leaving it would merge a known
Principle I violation. Record it as a documented deviation (a finding the
spec missed) in the backlog note.

#### 5.2 Controllers capture `tenantID` in the constructor — align with the convention

`Tenant/FlashSaleController` and `Tenant/FlashSaleProductController` both do
`$this->tenantID = Auth::guard('tenant-api')->user()?->tenant_id;` in the
constructor. Laravel builds the controller once, before the middleware
pipeline runs, to gather controller middleware — the JWT guard usually still
resolves because it parses the Authorization header directly, so this is
**fragility, not a proven outage**. Do not describe it as broken.

Required: move resolution into a lazy `protected function resolvedTenantId(): ?int`
called inside the action methods / `indexFilters()` / `requireTenantOwnership()`,
matching `Modules/Faqs/App/Http/Controllers/Tenant/FaqController.php`
(post-`039`) and Brand's documented `030` post-merge review. Carry a short
comment saying why. Behavior for a normal authenticated request must be
identical; `requireTenantOwnership()` must keep throwing so cross-tenant
access stays **404, never 403**.

#### 5.3 Open-ended sales never price — flag, default: document only

`FlashSalePriceResolver::resolve()` requires `starts_at <= $at` **and**
`ends_at >= $at`, but both columns are nullable and
`StoreFlashSaleRequest` allows nulls, and `activateScheduled()` only checks
`starts_at`. So an ACTIVE sale with a null `ends_at` (or null `starts_at`)
resolves **no** price — silently. The doc says a sale "may have" a window.

**Default: do not change the resolver** — that would alter price-resolution
semantics, which this audit's constraint forbids. Document it in
`documentation/modules/flash-sale.md` (an active sale must have both
timestamps to price) and record it as an open item. See Stop conditions if
the human wants it treated as a bug this run.

#### 5.4 Smaller observations — record, do not fix

- `FlashSaleServiceProvider::boot()` calls
  `loadMigrationsFrom(module_path($this->name, 'database/migrations'))` with
  a lowercase `database`, while the directory is `Database/` — works on
  Windows/macOS, would break on a case-sensitive filesystem. Backlog note
  only (it is a repo-wide pattern, not this module's to fix alone).
- `Tenant/FlashSaleProductController::store()` maps **every** exception to
  422, so a genuine 500 or a cross-tenant miss surfaces as a validation
  error. Note it; do not restructure the controller's error handling in this
  audit.
- `FlashSaleProduct` has `public $timestamps = false` and its migration
  creates no `created_at`/`updated_at` — consistent, but worth stating in the
  doc since the doc's table omits it.

### 6. REQ-040-006 — documentation corrections

`documentation/modules/flash-sale.md` claims vs. code:

| Topic | Doc today | Code |
|---|---|---|
| Status | "Scaffolded — stubs" | Fully implemented (Admin/Tenant/User) |
| ACL keys | `flash_sales.show` etc. (snake) | `flash-sales.*` (kebab), in both `acl.php` and `tenant_acl.php` |
| Endpoints | `/api/admin/flash-sales`, `/api/user/flash-sales/active` | all under `v1`: `/api/admin/v1/flash-sales`, `/api/tenant/v1/flash-sales/...`, `/api/user/v1/flash-sales/active` |
| Tenant product routes | `GET\|POST /products`, `DELETE /products/{variant}` | matches — plus note there is **no update** route |
| `flash_sales` columns | lists `name`, `description` | those live on `flash_sale_translations`; `flash_sales` has no such columns |
| `FlashSaleProduct` | implies timestamps | `$timestamps = false`, no timestamp columns |
| Service methods | `list/create/update/...` | `BaseService` naming + `activate/end/cancel/activateScheduled/endExpired`; products via `addProduct/removeProduct/getProductsByFlashSale` |
| Resolver signature | `resolve(int $variantId, int $tenantId): ?float` | `resolve(int $variantId, int $tenantId, \DateTimeInterface $evaluatedAt): ?FlashSalePrice` |
| `sold_count` | "incremented atomically when an order is confirmed" | now true **only** via the listener shipped here, which is inert until Order emits `OrderConfirmed` — say so explicitly |
| Guards line | "`auth:admin-api`, `auth:tenant-api`, public" | accurate; add that the public surface now requires a resolvable tenant (auth guard or validated `X-Tenant-ID`) |
| Vendor | brief mentions a Vendor Admin actor | `vendor-api.php` is an intentionally empty stub; no vendor capability exists — keep it listed as future |

Keep the status lifecycle, scheduled-jobs, and events sections — they match
the code.

### 7. Tests (write only — never execute)

Register `<testsuite name="FlashSale">` in `phpunit.xml` pointing at
`Modules/FlashSale/tests`, adjacent to the existing `Faqs` entry (T002).

The test env is **SQLite in-memory with a sync queue** (`phpunit.xml`), so
真 true concurrency cannot be tested. Assert the *mechanism*, not threads:

- `tests/Feature/FlashSaleStockCapTest.php` (T006, T008) — `stock_limit = 1`,
  `sold_count = 0`: first `incrementSoldCount(id, 1)` returns `true` and
  persists `sold_count = 1`; the second returns `false` and leaves
  `sold_count` at `1` (this is exactly what the conditional `UPDATE`
  guarantees under concurrency). Null `stock_limit` increments without
  bound. `$quantity` of `0`/negative returns `false`. Then the resolver:
  once capped, `resolve()` returns `null`; once `ends_at` is past,
  `resolve()` returns `null` (the deliverable half of REQ-040-002 per §2.3).
- `tests/Feature/FlashSaleTransitionRaceTest.php` (T011) — `activate()` on a
  DRAFT sale succeeds and fires `FlashSaleStarted` once
  (`Event::fake()`/assertDispatchedTimes); a second `activate()` on the now-
  ACTIVE sale throws the invalid-transition exception and fires nothing;
  `activateScheduled()` skips a sale already ACTIVE (no duplicate event);
  `cancel()` from DRAFT fires no `FlashSaleEnded`, from ACTIVE fires exactly
  one.
- `tests/Feature/FlashSaleTenantScopingTest.php` (T014) — Tenant enrollment
  with a foreign-tenant `variant_id` → **422**; own-tenant variant → 201;
  Tenant show/update/destroy/activate on a foreign flash sale → **404** (not
  403); index never returns another tenant's sales.
- `tests/Feature/FlashSaleStorefrontTest.php` (§5.1) — `GET
  /api/user/v1/flash-sales/active` with no header and no auth → **404** (not
  an unscoped list); with a valid `X-Tenant-ID` → only that tenant's active
  sales; with a non-existent/non-numeric header → 404 with an identical body;
  a `tenant_id` **query param** is ignored as a tenant source.
- `tests/Feature/FlashSaleControllerTest.php` (T017) — Admin/Tenant CRUD
  matrix: 401 unauthenticated, 403 without permission, 422 validation,
  200/201 happy path, 404 missing.
- Price-resolution regression (T018) — a sale outside its window, CANCELLED,
  ENDED, or `is_active = 0` resolves `null`; an in-window ACTIVE sale
  resolves the expected `FlashSalePrice` (asserting no behavior change).

Every new test file gets `declare(strict_types=1);` and namespace
`Modules\FlashSale\Tests\Feature`. Re-read every assertion against the
implementation before committing.

**Working tree caution:** `master` may carry unrelated dirty files. Preserve
them — do **not** commit them onto `040-flash-sale-audit`. Stash, leave
unstaged, or stop for guidance if they cannot be isolated safely.
`prompt.md` stays uncommitted always.

---

## Scope (do exactly this — nothing more)

| REQ | Priority | Work |
|-----|---|------|
| **REQ-040-001** | P1 (High) | `incrementSoldCount()` atomic conditional update + `IncrementFlashSaleSoldCount` listener + inert registration against the documented `OrderConfirmed` contract (§2.2) |
| **REQ-040-002** | P1 (High, partial) | Listener-side window/cap re-verification; end-to-end billing fallback **blocked on Order** — document, do not fake (§2.3) |
| **REQ-040-003** | P2 (Medium) | `DB::transaction()` + `lockForUpdate()` + post-commit event dispatch on activate/end/cancel and both scheduled sweeps (§3) |
| **REQ-040-004** | P3 (Low) | Five additive helpers on `FlashSaleStatus`; `label()` already exists (§4) |
| **REQ-040-005** | P2 (Medium) | Tenant-scoped `variant_id` on `StoreFlashSaleProductRequest` + service-level re-check; T013 is N/A (§4) |
| **REQ-040-006** | P2 (Medium) | Correct `documentation/modules/flash-sale.md` (§6) |
| **REQ-040-007** | P2 (Medium) | Write Feature tests + register the `FlashSale` suite in `phpunit.xml` (§7) — write only, never run |
| **(deviation)** | P1 (Critical) | Storefront `active` tenant scoping — validated `X-Tenant-ID` or 404 (§5.1) |
| **(deviation)** | P3 (Low) | Lazy tenant resolution in both Tenant controllers (§5.2) |

### Clarifications already resolved (do not reopen)

- Failed re-verification → **silent fallback to regular price** for that line
  item; never fail the whole order.
- Integration with Order is **event-based** (FlashSale listens); no direct
  Order→FlashSale call, no Order-side changes.
- Atomic conditional `UPDATE` for `sold_count` (not `lockForUpdate()`);
  `lockForUpdate()` **is** the choice for low-frequency status transitions.
- Vendor surface stays an inert empty stub.

### Hard constraints (do not violate)

- `tenant_id` never from request body/query on Tenant/User surfaces; the
  storefront accepts only an authenticated guard's tenant or a **validated**
  `X-Tenant-ID` header.
- Cross-tenant single-record access → **404, never 403**; unresolvable
  storefront tenant → 404 with an identical body.
- Layering unchanged: `Controller → *ServiceInterface → *Service →
  *Repository → Model`. The listener may read `OrderItem` (read-only,
  cross-module read is unavoidable for the documented contract) but must not
  write to Order or import Order services.
- **Zero behavior change** to price resolution semantics, scheduling display,
  CRUD, route URIs/names, ACL keys, or response shapes — except the
  intentional fixes above.
- No schema change, no new migration, no new packages, no repository
  interfaces, no vendor surface.
- `declare(strict_types=1);` on every new PHP class file (config files match
  their siblings' style).
- Do not overwrite unrelated WIP, do not commit secrets or `prompt.md`, do
  not force-push `master`.

### Out of scope

- Any change to `Modules/Order`, `Modules/Cart`, `Modules/Pricing`
  (`FlashSaleStage` confirmed correct).
- Adding `flash_sale_product_id` to `order_items` (§2.4) — Order's spec.
- Changing the resolver's null-`starts_at`/`ends_at` behavior (§5.3) unless
  the human expands scope.
- Vendor flash-sale enrollment, per-user purchase caps, countdown/notification
  wiring, cache pre-warming / stampede work.
- Restructuring `Tenant/FlashSaleProductController`'s blanket-422 error
  mapping (§5.4).
- Fixing the lowercase `database/migrations` path repo-wide (§5.4).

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
   git checkout 040-flash-sale-audit 2>/dev/null || git checkout -b 040-flash-sale-audit
   # if the branch exists but is behind master:
   git merge master
   ```

3. Point the active feature at this spec (it currently points at `039`):

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/040-flash-sale-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (If unavailable, manually confirm `tasks.md` exists and FEATURE_DIR =
   `specs/040-flash-sale-audit`.)

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` against `specs/040-flash-sale-audit/tasks.md`,
marking each task `[X]` as you finish. Order: Setup (T001–T002) → US1
(T003–T006) → US2 (T007–T008) → US3 (T009–T011) → US4 (T012–T014) → US5
(T015) → US6 (T016) → US7 (T017–T018) → Polish (T019–T021).

Task-level overrides (beyond the Hard overrides):

- **T001** — branch clean of *FlashSale* work; unrelated WIP must not travel
  with you.
- **T002** — add `<testsuite name="FlashSale">` after the `Faqs` entry in
  `phpunit.xml`.
- **T003** — §2.2's conditional update; also add the method to
  `FlashSaleProductServiceInterface`.
- **T004** — §2.2's defensive listener (`handle(object $event)`, no
  type-hint on a nonexistent class, try/catch + log, silent no-op when
  capped).
- **T005** — the file is `App/Providers/EventServiceProvider.php`, **not**
  `FlashSaleEventServiceProvider.php`; register by **string FQCN** with the
  explanatory comment.
- **T006, T008, T011, T014, T017, T018** — write per §7; never execute.
- **T007** — scope is the listener-side re-verification only; the billing
  fallback is blocked on Order (§2.3). Say so in the task note.
- **T009–T010** — §3, including post-commit event dispatch and the
  re-check-after-lock.
- **T012** — `variant_id` (not `product_variant_id`); tenant from
  `tenant-api` only; fail closed.
- **T013** — **N/A**: no `UpdateFlashSaleProductRequest` and no update route
  exist. Mark `[X]` with that note; create neither.
- **T015** — additive helpers only; `label()` already present — do not
  duplicate it, do not remove `values()`/`labels()`.
- **T016** — §6's full correction list, not just the status line.
- **T019** — `./vendor/bin/pint --dirty` (FlashSale-touched files only if
  possible; do not "fix" unrelated dirty files).
- **T020** — quickstart scenarios 1–4 are grep/read walkthroughs; scenario 5
  is assertion re-read plus a diff review arguing CRUD/scheduling/price-
  resolution paths are untouched. **No test runner, no migrate, no queue.**
- **T021** — backlog is **already** `issued` (#393–#413). Do **not** create
  new GitHub issues. Phase D flips the row to `merged`. Mark T021 `[X]` with
  a note that issue creation was previously completed.

### Validation gates (must pass before merge — tests, migrations, queues excluded)

```bash
./vendor/bin/pint --dirty
```

- `rg -n "product_variant_id" Modules/FlashSale` → no hits (the column is
  `variant_id`).
- `rg -n "OrderConfirmed" Modules/FlashSale` → only the string-keyed
  registration and the listener's docblock; **no** `use` import of a
  nonexistent class, no type-hint on it.
- `git diff master -- Modules/Order Modules/Cart Modules/Pricing` → **empty**.
- `rg -n "lockForUpdate|DB::transaction" Modules/FlashSale/App/Services/FlashSaleService.php`
  → present on all five transition paths; lifecycle events dispatched after
  commit.
- `User/FlashSaleController` no longer reads `tenant_id` from a query param
  and returns 404 when the tenant is unresolvable.
- `Modules/FlashSale/routes/vendor-api.php` still exists and is effectively
  empty.
- `git diff master -- Modules/FlashSale/` shows **only**: the increment
  method + listener + registration, the transition locking, the enum helper
  additions, the tenant-scoped `variant_id` rule + service re-check, the
  storefront tenant resolution, the lazy controller tenant resolution, and
  new tests — no migration, no route/ACL/resource/response-shape churn.
- `phpunit.xml` has the `FlashSale` suite; `composer.json`/`composer.lock`
  untouched.
- No repository interfaces introduced; every new PHP class file has
  `declare(strict_types=1);`.
- Quickstart 1–4 verified by read/grep; every written test assertion re-read
  against the implementation.
- **No test runner, no migration, no queue worker, no scheduler invoked. No
  packages installed.**

### Commit style on the feature branch

Conventional commits, small and focused, no `Co-Authored-By` trailer:

- `fix(flash-sale): scope the storefront active endpoint to a resolved tenant`
- `feat(flash-sale): add atomic sold_count increment with stock-cap guard`
- `feat(flash-sale): react to OrderConfirmed to increment flash sale stock`
- `fix(flash-sale): make status transitions race-safe with row locking`
- `fix(flash-sale): reject cross-tenant variant enrollment`
- `refactor(flash-sale): add standard helpers to FlashSaleStatus enum`
- `refactor(flash-sale): resolve tenant lazily in tenant controllers`
- `docs(flash-sale): correct module status, acl keys, routes, and schema`
- `test(flash-sale): cover stock caps, transitions, scoping, and storefront`
- `chore(test): register the FlashSale suite in phpunit.xml`

(Do not combine the Principle I storefront fix with unrelated work.)

---

## Phase C — Merge into `master`

After Pint is clean and all requirement tasks are done (tests written, not
run):

```bash
git push -u origin 040-flash-sale-audit
git checkout master
git pull origin master
git merge --ff-only 040-flash-sale-audit
# If FF-only fails: merge/rebase the feature onto updated master carefully,
# re-run Pint only (still no tests), then merge. Do NOT force-push master.
git push origin master
```

If a PR workflow is preferred, `gh pr create` targeting `master` and return
the URL. Restore any stashed unrelated WIP onto `master` afterwards without
committing it unless the human asks.

---

## Phase D — Update `documentation/` and backlog (on `master`)

### 1. `documentation/modules/flash-sale.md`

Primary REQ-040-006 deliverable — apply §6's full correction table on the
feature branch, then verify on `master` after merge. Additionally:

- State that `sold_count` incrementing is implemented in FlashSale but
  **inert until `Modules/Order` emits `OrderConfirmed`** (contract:
  `documentation/planning/10-events-jobs-queues.md`), and that end-to-end
  checkout re-verification/billing fallback is blocked on Order.
- Note the missing `order_items.flash_sale_product_id` snapshot as the known
  limitation behind the listener's price-match heuristic.
- Note that an ACTIVE sale needs both `starts_at` and `ends_at` to resolve a
  price (§5.3), flagged as an open question.
- Note tests written but not executed this session.

### 2. Other `documentation/` touchpoints (only if stale)

- `documentation/README.md` module status matrix — FlashSale row:
  scaffolded → implemented.
- `documentation/api-reference.md` — FlashSale routes: `v1` prefixes,
  kebab-case ACL keys, and the storefront's `X-Tenant-ID` requirement. Do not
  invent endpoints.
- `documentation/business-rules.md` — only if it repeats the stale
  `sold_count` claim without the Order caveat.
- Do not churn planning docs.

### 3. `specs/SPEC-KIT-BACKLOG.md`

Row ~line 63 (`| FlashSale | AUDIT | 4 — Promotions & Content |
040-flash-sale-audit | issued | ...`): change `issued` → `merged`, preserve
issues #393–#413, and write a note covering:

- merge commit SHA and method;
- what shipped (one line per REQ);
- **deviations / confirmations**: (a) `OrderConfirmed` does not exist and
  `Modules/Order` has no confirmation flow — the increment + listener ship
  inert against the documented contract, and REQ-040-002's billing fallback
  is **blocked on Order**; (b) the spec/tasks used `product_variant_id`;
  the real column is `variant_id`; (c) `FlashSaleStatus::label()` already
  existed, so only five helpers were added; (d) T013 was N/A — no
  `UpdateFlashSaleProductRequest` or update route exists; (e) T005's
  `FlashSaleEventServiceProvider.php` is actually `EventServiceProvider.php`;
  (f) **new finding the spec missed** — the public `active` storefront
  returned every tenant's flash sales when `X-Tenant-ID` was absent (Principle
  I), fixed with the Product/Search validated-header-or-404 pattern; (g)
  tenant resolution moved out of both Tenant controllers' constructors;
- explicit: tests written but not executed (human direction); no schema
  change; no Order/Cart/Pricing edits; no repository interfaces; no packages;
- anything left open (`order_items` flash-sale snapshot column; open-ended
  sales never pricing; blanket-422 mapping in the product controller;
  lowercase `database/migrations` path; vendor surface still inert);
- branch `040-flash-sale-audit`.

Append an **Implementation milestone** entry to the Tier checkpoint log
matching the shape of the `030`/`034`–`039` entries. Then mark the remaining
tasks `[X]` in `specs/040-flash-sale-audit/tasks.md`.

---

## Definition of done

- [ ] REQ-040-001 … REQ-040-007 implemented or explicitly scoped/blocked per
      §2.3 (tests written, not run)
- [ ] `incrementSoldCount()` is a single conditional `UPDATE` that never lets
      `sold_count` exceed a non-null `stock_limit`, and treats null as
      unlimited
- [ ] Listener registered by string FQCN, inert until Order emits
      `OrderConfirmed`, never throws into the order flow
- [ ] No file under `Modules/Order`, `Modules/Cart`, or `Modules/Pricing`
      modified
- [ ] activate/end/cancel/activateScheduled/endExpired lock the row, re-check
      status under the lock, and dispatch lifecycle events only after commit
- [ ] Cross-tenant `variant_id` enrollment rejected with 422; service-level
      re-check present
- [ ] `FlashSaleStatus` exposes the standard helpers; `values()`/`labels()`/
      `label()` kept and call sites unchanged
- [ ] Storefront `active` returns 404 when no tenant resolves and never
      returns cross-tenant rows; query-param `tenant_id` no longer a tenant
      source
- [ ] Both Tenant controllers resolve tenant lazily inside actions
- [ ] `documentation/modules/flash-sale.md` matches reality per §6, including
      the Order-blocked caveat
- [ ] `FlashSale` testsuite registered in `phpunit.xml`; test files written
      per §7 with assertions re-read against the code
- [ ] No schema change, no packages, no repository interfaces, no test runner
      / migration / queue executed
- [ ] Pint clean on touched files; `prompt.md` uncommitted; unrelated WIP not
      mixed into FlashSale commits
- [ ] `040-flash-sale-audit` merged and pushed to `master`
- [ ] `SPEC-KIT-BACKLOG.md` row `merged` with real SHA + deviations noted

## Stop conditions

Stop and ask the human if:

- they want an `OrderConfirmed` event **created** in `Modules/Order` (or any
  Order/Cart edit) so REQ-040-001/002 can be end-to-end functional — default
  is the inert-listener approach in §2.2, with the fallback documented as
  blocked;
- they want `order_items.flash_sale_product_id` added so the listener stops
  relying on a price-match heuristic (§2.4) — default is document-only;
- they want the resolver changed to honour open-ended (null `starts_at` /
  `ends_at`) sales (§5.3) — default is document-only, since it changes
  pricing semantics;
- they consider the storefront tenant-scoping fix (§5.1) out of scope —
  default is to fix it, because merging a known Principle I breach is not
  acceptable; if they decline, stop rather than merging silently;
- `Modules/Product`'s storefront `resolvedTenantId()` pattern has changed or
  moved in `master`;
- unrelated dirty work cannot be isolated safely;
- any task appears to require a schema change, a new package, an Order/Cart/
  Pricing edit, a repository interface, or running tests/migrations/queues
  (skip + confirm);
- GitHub auth/push is unavailable, or the merge would require destructive Git
  operations;
- a change would violate Constitution Principles I, II, or VII.

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary — storefront Principle I fix first, then
   stock-cap increment + listener, then transition locking, then enrollment
   scoping, then enum/controller hygiene, then docs and tests/phpunit;
3. Pint result only — state explicitly that tests were written but **not**
   run, and how each written assertion was verified by reading;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. skipped/overridden items (every test/migration/queue execution step; T013
   N/A; T021 issue creation; Order/Cart/Pricing non-edits; schema
   non-changes; packages);
7. decisions taken on flagged ambiguities;
8. remaining risks / observed-but-unfixed items (REQ-040-002 blocked on
   Order; missing `order_items` flash-sale snapshot; open-ended sales never
   pricing; blanket-422 error mapping; lowercase `database/migrations` path;
   inert vendor surface; anything new you find).
