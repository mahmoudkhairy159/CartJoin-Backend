# Implement `045-cart-audit` (Cart Module — Compliance Audit)

## Goal

Implement the already-issued Cart **AUDIT** spec at `specs/045-cart-audit/`
using GitHub Spec Kit, merge the work into `master`, then sync
`documentation/` and `specs/SPEC-KIT-BACKLOG.md` so the rollout tracker
reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are complete
(status: `issued`, GitHub issues #553–#578, backlog row ~line 69).

Like `038`–`041`, `043`, and the just-merged `044`, this is an **AUDIT**, not
a from-scratch IMPLEMENT. `Modules/Cart/` is fully implemented and is the most
mature module in this tier (User-guard 7-action controller, server-authoritative
pricing on every mutation, `bcmath` money, a `lockForUpdate()` cart-creation
race guard, lazy `CouponEligibilityInterface`/`ShippingEstimatorInterface`
ports, lazy expiry-reset on read, soft stock clamping).
`documentation/modules/cart.md` still says "Scaffolded — module folder exists;
routes/controllers are stubs" and is wrong on many further points — do **not**
rebuild the module. Close the documented gaps with **zero behavior regression**
to pricing recalculation, the coupon/shipping ports, expiry handling, or the
positive-stock quantity clamp.

**Read §3, §4 and §7.1 before writing any code.** All five headline
requirements are real and deliverable this session, but the spec pack states
facts about the codebase that are **wrong in three places** (the tenant column
available on the catalog side; T015's claim that `validate()` needs no change;
and — most importantly — the spec never noticed that `CartItem`'s availability
logic reads a **column that does not exist**, so it is broken for every cart
line today). What actually ships, and how, is spelled out there. Record every
deviation in the backlog note.

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`,
   `vendor/bin/phpunit`, `composer test`, or any filtered/single-file test
   command. Do not treat a failing or missing test run as a merge blocker.
   You may still **write** the test files in `tasks.md` (T007, T012, T013,
   T016, T018) — but **do not execute them**. Quickstart's "Regression check"
   (`php artisan test Modules/Cart/...`) and every "STOP and VALIDATE with
   quickstart" checkpoint become code walkthroughs, not test runs. Compensate
   by re-reading every assertion you write against the code it exercises.
2. **NEVER run migrations, queue workers, the scheduler, or any DB command.**
   No `php artisan migrate`, `module:migrate*`, `migrate:fresh`, `queue:work`,
   `schedule:run`, or seeders.
3. **No schema change at all.** `data-model.md` is right that none is needed:
   every column the fixes read (`carts.tenant_id`, `cart_items.tenant_id`,
   `product_variants.tenant_id`, `products.tenant_id`, `products.status`)
   already exists. Do **not** add an FK to `cart_items.variant_id` — the
   FK-less soft reference is deliberate and documented in the model's own
   docblock.
4. **Do not touch `Modules/Product`, `Modules/Inventory`, `Modules/Pricing`,
   or `Modules/Wishlist`.** Cart owns its side of every integration only.
   `git diff master -- Modules/Product Modules/Inventory Modules/Pricing
   Modules/Wishlist` must be empty.
5. **NEVER implement repository interfaces.** `CartService` injects the
   concrete `CartRepository` / `CartItemRepository` — keep it that way. The
   three existing contracts (`CartServiceInterface`, `CouponEligibilityInterface`,
   `ShippingEstimatorInterface`) stay exactly as they are; do not invent
   repository contracts and do not change any interface signature.
6. **Install no packages.** `composer.json` / `composer.lock` untouched.
7. **Do not commit `prompt.md`.** It is the instruction file for this session
   — leave it out of every commit.
8. **Do not expand scope into IMPLEMENT features.** No Admin/Tenant/Vendor
   surface (the `.gitkeep`-only `Http/Controllers/{Admin,Tenant,Vendor}` and
   `Http/Requests/{Admin,Tenant,Vendor}` directories and the empty
   `admin-api.php`/`tenant-api.php`/`vendor-api.php` route stubs stay exactly
   as they are — the abandoned-cart report is Phase 2 per the docs, **not** a
   gap), no `acl.php`/`tenant_acl.php`/`vendor_acl.php`, **no guest/session
   cart**, no guest-cart merge-on-login, no vendor grouping of cart lines, no
   cart etag/versioning, and no change to the `cart.max_items` (50),
   `cart.expiry_days` (7), or `cart.default_currency` values.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes every other
   doc. Principle I (tenant isolation, 404-not-403 — §4 is a live breach),
   Principle II (Module-First: Cart reaches Coupon/Shipping/Inventory/Pricing
   only through their contracts), Principle III (reuse the sibling pattern,
   don't invent), Principle VII (observability + tests written, not run this
   session).
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/045-cart-audit/spec.md`
   - `specs/045-cart-audit/plan.md`
   - `specs/045-cart-audit/research.md`
   - `specs/045-cart-audit/data-model.md`
   - `specs/045-cart-audit/contracts/`
   - `specs/045-cart-audit/tasks.md`
   - `specs/045-cart-audit/quickstart.md`
   - `specs/045-cart-audit/checklists/`
5. Module docs: `documentation/modules/cart.md` (stale and internally
   inconsistent — T025's deliverable, see §8), plus
   `documentation/multitenancy.md`, `documentation/business-rules.md` (Cart
   section), `documentation/api-reference.md` — the last two only if stale
   afterwards.
6. Live precedents in `master` (reuse — do not reinvent):
   - **`Modules/Cart/App/Http/Controllers/User/CartController::index()`** —
     the module's *own* null-tenant guard, using the dedicated
     `cart::app.cart.tenant-missing` key. This is the pattern to copy into the
     other four unguarded actions, verbatim (§3.2). `update()` and `destroy()`
     carry the identical guard.
   - **`Modules/Wishlist/App/Services/WishlistService::addItem()`** (merged in
     `044`, commit `d7a16f1d`) — the exact shape of the cross-tenant variant
     check *and* the transaction-wrapped cap check this audit must mirror. Read
     it before writing §4.3 and §6.
   - **`Modules/Wishlist/App/Models/WishlistItem::isAvailable()`** — the
     already-merged read-time tenant match, and the **correct** way to test a
     product's active state (`product->status === ProductStatus::ACTIVE`).
     Cart gets this wrong today — see §7.1.
   - **`Modules/Wishlist/tests/Feature/WishlistControllerTest.php`** and
     **`WishlistTenantIsolationTest.php`** — the fixture style and matrix shape
     to follow for a `user-api` module (`Tenant::create()`, `User::create()`,
     model `::create()` — **not** raw `DB::table()`, **not** factories).
   - **`Modules/Cart/App/Http/Controllers/User/CartController::update()`** —
     the typed `CartItemNotFoundException` catch placed **above** the generic
     `catch (Exception $e)`. `store()` must be brought into line with this
     (§4.5).
   - Completed AUDIT rows in `specs/SPEC-KIT-BACKLOG.md` (`030`, `033`–`036`,
     `038`–`041`, `043`, `044`) for backlog-note shape.

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before relying on framework behavior. Use Context7 with those
versions if verification is needed; if Context7 fails, stop and report — do
not guess.

---

## Ground truth: verified against the code on 2026-08-02

Re-verify before editing; **the code is authoritative if it has moved**.
Where this section contradicts `spec.md` / `plan.md` / `research.md` /
`data-model.md` / `tasks.md` / `contracts/`, this section wins and you must
record the deviation.

### 1. The module is fully implemented — do not scaffold

| Area | Reality |
|---|---|
| Models | `Cart` (`Filterable` + `HasFactory`; `scopeActive`/`scopeExpired`/`isExpired()`; relations to tenant/user/items/coupon/currency) and `CartItem` (`Filterable` + `HasFactory`, soft `variant()` `belongsTo(ProductVariant::class,'variant_id')`, `isAvailable()`, `issues()`) |
| Contracts | `CartServiceInterface extends BaseServiceInterface` (bound in `CartServiceProvider::registerServices()`), plus the two outbound ports `CouponEligibilityInterface` and `ShippingEstimatorInterface` — **resolved lazily via the container**, never imported as models. **No repository interfaces** (keep it that way) |
| Service | `CartService extends BaseService implements CartServiceInterface`; injects `CartRepository`, `CartItemRepository`, `PriceResolverInterface`, `InventoryServiceInterface`, and `Container` |
| Repositories | `CartRepository`, `CartItemRepository` — both extend `CustomBaseRepository` |
| Controller | `User/CartController` only — `index`, `store`, `update`, `destroy`, `applyCoupon`, `removeCoupon`, `shippingEstimate` (**7 actions**). **No** Admin/Tenant/Vendor controllers (only `.gitkeep`) |
| Requests | `User/Cart/{StoreCartItemRequest,UpdateCartItemRequest,ApplyCouponRequest,ShippingEstimateRequest}`, all extending `BaseFormRequest` |
| Resources | `App/resources/User/Cart/{CartResource,CartItemResource}` — note the **lowercase `resources/`** directory and the matching lowercase namespace segment `Modules\Cart\App\resources\...`. Do not "fix" the casing. There is **no** `CartCollection` |
| DTO | `CartValidationResult` (`readonly`, `fromIssues()`, `toArray()`) |
| Exceptions | `CartItemNotFoundException extends RuntimeException` (so it **is** an `Exception` — catch-order matters, §4.5) and `FeatureUnavailableException` |
| Jobs | `ExpireCartsJob`, scheduled from `CartServiceProvider::boot()` |
| Routes | `user-api.php` only, under a `v1` prefix, `auth:user-api` on the group; `admin-api.php` / `tenant-api.php` / `vendor-api.php` / `web.php` exist as inert stubs — leave them |
| Config / ACL | `config/config.php` with `expiry_days` (7), `max_items` (50, **dead — read nowhere**), `default_currency` (USD). **No** `acl.php` / `tenant_acl.php` / `vendor_acl.php` — correct, there is no admin surface |
| Migrations | `carts`, `cart_items` — `cart_items` has `UNIQUE(cart_id, variant_id)`, `INDEX(tenant_id, variant_id)`, and **no FK on `variant_id`** (deliberate soft reference) |
| Tests | `tests/Feature/.gitkeep` + `tests/Unit/.gitkeep` only; **no** `Cart` suite in `phpunit.xml` (suites currently end at `Wishlist`, ~line 80). `Database/factories/` holds only a `.gitkeep` — build fixtures with `::create()` |
| Strict types | Present in every `App/` file **except** the three Providers (§7 / §6) — `grep -L` confirms exactly those three |

Business rules already correct — **do not touch them**: server-authoritative
pricing via `PriceResolverInterface::forCart()` on every mutation (client
totals ignored), `bcadd`/`bcsub`/`bcdiv` money at scale 2, the
`DB::transaction` + `lockForUpdate()` in `getOrCreateForUser()`, lazy
expiry-reset in `list()`, the 201-vs-200 split via
`consumeWasCreated()`, the clamp-adjustment metadata via `consumeAdjustment()`,
and the eager load of `currency` + `items.variant.product` +
`items.variant.image` + `loadCount(['items'])`.

### 2. What the spec got right (implement as written)

REQ-045-001 (§3), REQ-045-004 (§6), and REQ-045-005 (§7 hygiene) are accurate
as specced. REQ-045-002 and REQ-045-003 are real but reach the wrong code path
as written — see §4.2 and §5.

### 3. REQ-045-001 — missing tenant header currently raises a raw 500

#### 3.1 The bug, precisely

`CartController::resolveTenantId()` returns `?int` — `null` when neither the
`X-Tenant-Id` header nor the `tenant_id` query fallback is present.
`resolveCart()` passes that straight into
`CartServiceInterface::getOrCreateForUser(int $userId, int $tenantId)`, whose
second parameter is a non-nullable `int`.

`index()`, `update()`, and `destroy()` guard
(`if ($tenantId === null) { return $this->errorResponse([], __('cart::app.cart.tenant-missing'), 422); }`).
`store()`, `applyCoupon()`, `removeCoupon()`, and `shippingEstimate()` do
**not**. With `declare(strict_types=1);` in force, passing `null` throws a
**`TypeError`**, which extends `Error`, **not** `Exception` — so none of the
controller's `catch (Exception $e)` / `catch (FeatureUnavailableException $e)`
blocks catch it, and the client gets a raw framework 500 instead of the
project's standard envelope. This is confirmed, not theoretical, and matches
the correction `044`'s backlog note already recorded.

#### 3.2 The fix (do exactly this)

In each of `store()`, `applyCoupon()`, `removeCoupon()`, and
`shippingEstimate()`, immediately inside the `try` and **before**
`resolveCart()`:

```php
$tenantId = $this->resolveTenantId($request);
if ($tenantId === null) {
    return $this->errorResponse([], __('cart::app.cart.tenant-missing'), 422);
}
```

Copy `index()`'s call **verbatim**, including the message key. Cart already
has the dedicated `cart::app.cart.tenant-missing` key (unlike Wishlist, which
reuses a generic one) — do **not** introduce a new key and do **not** change
`index()`/`update()`/`destroy()`'s message.

Do **not** loosen `getOrCreateForUser()`'s signature to `?int` (research.md
rejected this and is right — it pushes an HTTP concern into the service, and
Hard Override 5 forbids interface changes anyway). Do **not** extract a shared
trait across Cart and Wishlist (also rejected — premature abstraction, and
Hard Override 4 forbids touching Wishlist).

`resolveCart()` itself stays unchanged: it re-resolves the tenant internally,
which is redundant with the guard but harmless, and rewriting it to take
`int $tenantId` would churn all seven call sites for no behavioral gain.

### 4. REQ-045-002 — cross-tenant catalog integrity (Principle I)

#### 4.1 The gap

`StoreCartItemRequest` validates `Rule::exists(ProductVariant::class, 'id')` —
the variant exists *anywhere on the platform*. `CartService::addItem()` then
calls `ProductVariant::find($variantId)` and checks only `is_active`. Nothing
verifies the variant belongs to the cart's tenant.

Worse, `clampQuantity()` **fails open**: when
`InventoryService::getBalance($variantId, $tenantId)` throws or returns no row
— exactly the case for a foreign-tenant variant with no balance in this tenant
— it returns `[$requested, null, false]`, applying the full requested quantity
unclamped. So a tenant-A buyer can add a tenant-B variant, have it priced by
the full Pricing pipeline, and carry it toward checkout with zero
tenant-ownership validation anywhere. Cart has **no** incidental protection.

#### 4.2 The tenant column — spec/data-model/tasks are wrong here

`spec.md`, `data-model.md`, and `tasks.md` T008/T009 all route the check
through `variant->product->tenant_id`, implying that is the only available
tenant fact. **It is not.** `product_variants` carries its **own** `tenant_id`
column — `unsignedBigInteger`, FK to `tenants`, indexed, and part of the
per-tenant SKU uniqueness constraint (`unique(['tenant_id','sku'])`) —
confirmed in
`Modules/Product/Database/migrations/2026_06_20_050700_create_product_variants_table.php`
and `fillable` on `Modules\Product\App\Models\ProductVariant`. This is the same
correction `044` already made and merged.

**Required check: both.** Compare the variant's own `tenant_id` to the cart's
tenant (direct, index-backed, no join), **and** — when the product relation is
present — also require `variant->product->tenant_id` to match. Requiring both
is what catches `spec.md`'s "variant reassigned to another tenant's product"
edge case, where the denormalized `product_variants.tenant_id` could be stale.
A missing variant **or** a missing product fails the check.

Cast both sides through `(int)` before comparing (`===` on a mixed int/string
attribute pair silently returns false).

Record as a deviation: the spec pack asserted a product-only path; the
implementation uses the direct variant column plus the product column,
matching the merged `044` fix exactly.

#### 4.3 Write-time enforcement — `CartService::addItem()`

Replace the existing `ProductVariant::find($variantId)` lookup with
`ProductVariant::with('product')->find($variantId)` and extend the guard block
that already sits at the top of the method, **before** `clampQuantity()` and
before the `DB::transaction` closure:

- Throw `CartItemNotFoundException` when the variant is missing, its product
  is missing, or either `tenant_id` differs from `$cart->tenant_id`.
- Leave the existing `is_active` check, the `clampQuantity()` call and its
  return-shape, the transaction, the `lastItemCreated` capture, the
  `recalculate()` call, the `lastAdjustment`/`lastInventoryChecked`
  assignment, and the `fresh(['variant.product','variant.image'])` return
  **untouched**.
- Keep the existing `\RuntimeException(__('cart::app.cart-item.variant-not-found'))`
  for the genuinely-missing-variant case only if you prefer; simpler and
  preferred is to fold "missing variant" into the `CartItemNotFoundException`
  branch so a nonexistent id and a foreign-tenant id are indistinguishable to
  the caller (which is the whole point of 404-not-403). If you fold it, the
  now-unused lang key stays in place — do not delete it.

Keep the import cross-module-read-only: `ProductVariant` is read via Eloquent
here exactly as it already is today and as `CartItem::variant()` does. Do
**not** import a Product *service*, and do **not** write to anything Product
owns.

#### 4.4 Read-time enforcement — `CartItem::isAvailable()` / `issues()`

Extend `isAvailable()`'s boolean chain with the same tenant match (variant's
own `tenant_id` **and** its product's `tenant_id`, both `(int)`-cast, both
compared to `$this->tenant_id`), and add a matching
`product-cross-tenant` code to `issues()` alongside the existing
`variant-deleted` / `variant-inactive` / `product-inactive` codes. Update both
docblocks and the `CartValidationResult` docblock's code list.

Per the resolved clarification (inherited verbatim from `044`), a legacy
cross-tenant line is **still listed** in `GET /cart` with `is_available: false`
and the new issue code — it is never hidden, and it is never silently
accepted.

**Read §7.1 before touching these two methods** — they are broken today for a
reason the spec never noticed, and fixing that is a prerequisite for this
requirement to be observable at all.

#### 4.5 Controller mapping — `store()`

`store()` currently has a single `catch (Exception $e)` → 422. Because
`CartItemNotFoundException extends RuntimeException extends Exception`, you
**must** add the typed catch **above** the generic one:

```php
} catch (CartItemNotFoundException $e) {
    return $this->errorResponse([], __('cart::app.cart-item.not-found'), 404);
} catch (Exception $e) {
    return $this->errorResponse([$e->getMessage()], $e->getMessage(), 422);
}
```

Getting the order wrong silently produces 422 and quietly fails REQ-045-002's
acceptance criterion — this is exactly the trap `044` hit. `update()` and
`destroy()` already have the typed catch first with this same lang key —
mirror them exactly. The class is already imported in the controller.

Do **not** add a tenant scope to `StoreCartItemRequest`'s `Rule::exists(...)`.
The clarified answer is **404, not 422**, and a FormRequest rule can only
produce 422. The service is the enforcement point.

### 5. REQ-045-003 — stock integrity at checkout

#### 5.1 The gap

`documentation/modules/cart.md`'s Business Rules section states "A cart cannot
be checked out if any item has quantity > available stock." Nothing enforces
it: `validate()` reads only `isAvailable()`/`issues()`, neither of which
considers stock. `clampQuantity()` is a best-effort *add-time* soft clamp that
(a) fails open when Inventory can't resolve, and (b) does not clamp at all
when `$available <= 0` (the `$available > 0 &&` guard) — so a zero-stock
variant enters the cart at the full requested quantity. Stock can also drift
below the line quantity between add-time and checkout with no re-check.

#### 5.2 `tasks.md` T015 is wrong — `validate()` **does** need a change

T015 says `CartService::validate()` "requires no change beyond T014 — it
already iterates `issues()` per item." Verified false. It reads:

```php
foreach ($cart->items as $item) {
    if (! $item->isAvailable()) {
        foreach ($item->issues() as $code) { ... }
    }
}
```

`issues()` is gated behind `isAvailable()`. Since an insufficient-stock line is
still an *available product*, `isAvailable()` stays true and the new
`insufficient-stock` code would **never** reach `CartValidationResult`.

**Required fix: drop the gate.** Iterate `$item->issues()` unconditionally —
`issues()` already returns `[]` for a clean line, so the `ready` flag is
unchanged for every currently-passing case. Do **not** instead make
`isAvailable()` return false on low stock: `is_available` is a
product-availability flag surfaced per line in `CartItemResource`, and
overloading it with a quantity concern would change that field's meaning for
every client. Record this as a deviation from T015.

#### 5.3 The check itself — `CartItem::issues()`

Append an `insufficient-stock` code when the item's quantity exceeds the
variant's currently-available balance:

- Resolve `InventoryServiceInterface` **lazily from the container** inside the
  method (`app(InventoryServiceInterface::class)` or
  `Container::getInstance()->make(...)`), wrapped in `try`/`catch (\Throwable)`.
- Call `getBalance((int) $this->variant_id, (int) $this->tenant_id)` and read
  the `available` accessor (`on_hand - reserved`, **not** a persisted column —
  same as `clampQuantity()` does).
- **Fail open, exactly like `clampQuantity()`**: if the port is unbound, the
  call throws, or the balance row is null, emit **no** issue. An unresolvable
  Inventory must never turn every cart line into a checkout blocker.
- Compare `(int) $this->quantity > $available` and append
  `'insufficient-stock'` when true. This must also fire when `$available <= 0`
  — that is the hole `clampQuantity()` leaves open.
- **No mutation.** Per the clarified answer, `issues()` is report-only; it must
  never write `quantity`, and it must not call `save()`/`forceFill()`.

Layering note (accept, then record): a Model reaching the container for a
service is not this project's usual direction of dependency, and because
`CartItemResource` calls `issues()` per line, `GET /cart` now issues one
inventory lookup per cart line (an N+1 bounded by `cart.max_items`).
`research.md` chose this location deliberately so the badge and the
checkout gate share one code path — keep it, but note both costs in the
backlog as open items.

### 6. REQ-045-004 — `cart.max_items` is declared but dead

`config('cart.max_items')` (default 50, env `CART_MAX_ITEMS`) is read
**nowhere** in the module — `grep -rn "max_items" Modules/Cart/` returns only
the config file itself. Carts can grow unbounded.

Enforce in `CartService::addItem()`, mirroring `WishlistService::addItem()`'s
merged pattern:

- Put the count-then-throw **inside the existing `DB::transaction` closure**,
  in the branch where `$existing` is null (i.e. a genuinely new distinct
  line). This is what closes the concurrent-overshoot race, and it is exactly
  where Wishlist puts it. Do **not** put it before the transaction.
- A quantity bump on an already-present variant is **exempt** — the spec's own
  edge case says so, and the `$existing` branch already returns before the cap
  check would run.
- Throw a plain `\RuntimeException` with a new localized message; `store()`'s
  generic `catch (Exception $e)` already maps it to 422, which is the
  convention the spec's Assumptions section asks for. Do **not** invent a new
  exception class and do **not** add a new status code.
- Add the message key to **both** `Modules/Cart/lang/en/app.php` and
  `Modules/Cart/lang/ar/app.php` under the existing `cart-item` group (e.g.
  `'limit-reached'`), matching the file's existing shape. Arabic must be a real
  translation, consistent in tone with the neighbouring strings — not an
  English string copied across.

### 7. Findings NOT in the spec

#### 7.1 `products.is_active` does not exist — `isAvailable()` is broken for every line

**This is the most important thing in this document and the spec pack misses
it entirely.**

`CartItem::isAvailable()` and `CartItem::issues()` both read
`$this->variant->product->is_active`. The `products` table has **no
`is_active` column** and `Product` defines no such accessor — it has
`status`, an `unsignedTinyInteger` cast to
`Modules\Product\App\Enums\ProductStatus` (`DRAFT=1`, `ACTIVE=2`,
`INACTIVE=3`, `ARCHIVED=4`, `UNDER_REVIEW=5`). Confirmed in
`Modules/Product/Database/migrations/*create_products_table*.php` and
`Modules/Product/App/Models/Product.php`.

Consequences today, on every cart line, for every buyer:

- `$product->is_active` resolves to `null` → `(bool) null` is `false`.
- `isAvailable()` therefore returns **false for every cart item, always**.
- `issues()` therefore emits **`product-inactive` for every cart item,
  always** — and `CartItemResource` exposes both `is_available` and `issues`
  directly in `GET /cart`.
- `validate()` therefore reports **every** cart as not-ready.
- `CartItemResource`'s nested `variant.product.is_active` is likewise always
  `false`.

`WishlistItem::isAvailable()` — merged in `044` — already does this correctly:
`$this->variant->product->status === ProductStatus::ACTIVE`.

**Fix it, in the same edit as §4.4 and §5.3.** Replace both
`is_active` reads on the *product* with a `ProductStatus::ACTIVE` comparison,
importing `Modules\Product\App\Enums\ProductStatus`. Do the same for
`CartItemResource`'s nested product entry — **keep the `is_active` key name**
(renaming it would be a response-contract change this audit does not
authorize) and compute its value from `status === ProductStatus::ACTIVE`.

Leave the *variant*'s `is_active` reads alone — `product_variants.is_active`
is a real `unsignedTinyInteger` column.

Rationale for including this in scope: REQ-045-002's `is_available: false`
acceptance criterion and REQ-045-003's `insufficient-stock` code are both
**unobservable** until this is fixed, because every line is already flagged
unavailable and already carries `product-inactive`. Shipping the audit without
it would mean writing tests that pass for the wrong reason. Record it as a
new finding in the backlog note, and flag it as a candidate follow-up spec if
other modules read `products.is_active` the same way (do **not** grep-and-fix
them here — Hard Override 4).

#### 7.2 Smaller observations — record, do not fix

- The module is internally inconsistent about generic-failure status codes:
  `index()` → 500, `destroy()` → 500, `store()`/`update()`/`applyCoupon()`/
  `removeCoupon()`/`shippingEstimate()` → 422; and `store()`/`update()` leak
  `$e->getMessage()` into the user-facing `message` field while `index()` and
  `destroy()` use the generic `basemodule::app.something-went-wrong`. Real,
  but out of scope; note it.
- `recalculate()`'s `expires_at` ternary has identical branches
  (`$cart->isExpired() ? now()->addDays(...) : now()->addDays(...)`) — dead
  conditional, harmless. Note it.
- `removeCoupon()` never consults `CouponEligibilityInterface` (its own
  comment says so) so it can never raise `FeatureUnavailableException`, making
  that catch block in the controller unreachable for this action. Note it.
- `Cart::coupon()` imports `Modules\Coupon\App\Models\Coupon` directly — a
  Module-First violation already recorded as left-open in `042`'s backlog
  note. Not this audit's job; note it.
- `updateItem()` calls `$item->cart()->first()` and passes the result to
  `recalculate()` without a null check; `removeItem()` does check. Latent, not
  reachable through the controller (the item is resolved from an owned cart).
  Note it.
- `CartService::validate()` is on the interface but **no route calls it** —
  Order will. Tests must observe the new issue codes through `GET /cart`'s
  `items.data[].issues`, not through a `validate()` endpoint (§9).
- `Cart` and `CartItem` use `HasFactory` but `Database/factories/` holds only a
  `.gitkeep` — build test fixtures with `::create()`, not factories.
- `CartServiceProvider::boot()` uses the lowercase `database/migrations` path
  while the directory is `Database/` — works on Windows/macOS, would break on
  a case-sensitive filesystem. Repo-wide pattern (same as Wishlist's); backlog
  note only.
- `routes/*.php`, `config/config.php`, and both migration files lack
  `declare(strict_types=1);` — matches every sibling module's style and is
  outside REQ-045-005's stated scope (`App/Providers/*.php`). Observation only.

### 8. Documentation corrections (T025 + Phase D)

`documentation/modules/cart.md` claims vs. code:

| Topic | Doc today | Code |
|---|---|---|
| Status banner | "Scaffolded — module folder exists; routes/controllers are stubs" | Fully implemented (User guard, 7 actions) |
| `getOrCreate` | `getOrCreate(int $userId, int $tenantId): Cart` | `getOrCreateForUser(int $userId, int $tenantId): Cart` |
| `addItem` | `addItem(Cart, int $variantId, int $qty): CartItem` | returns `mixed` (kept for the Wishlist port's source-compat); 201-vs-200 is driven by `consumeWasCreated()`, clamp metadata by `consumeAdjustment()` |
| `updateItem` | returns `CartItem` | returns `?CartItem` — `null` when qty ≤ 0 removed the line |
| `estimateShipping` | returns `Collection` | returns `array<int, array{method,rate,eta}>` |
| `expire(Cart): void` | listed as a service method | **does not exist** — `ExpireCartsJob` handles expiry, plus `list()`'s lazy expiry-reset |
| Endpoints | `/api/user/cart...` | `/api/user/v1/cart...` — the `v1` prefix is missing throughout |
| Layer inventory | Interface + Service only | also `CartRepository`/`CartItemRepository` (both `CustomBaseRepository`), `CartFilter`/`CartItemFilter`, `CartValidationResult` DTO, `CartItemNotFoundException`, `FeatureUnavailableException`, `ExpireCartsJob`, 4 FormRequests, 2 User resources, and the two outbound ports `CouponEligibilityInterface`/`ShippingEstimatorInterface` |
| Dependencies | `Core, Tenant, User, Product, Coupon, Shipping` | add `Pricing` (`PriceResolverInterface`, hard), `Inventory` (`InventoryServiceInterface`, hard), `Currency`; Coupon and Shipping are **optional lazy ports** — a missing binding yields a clean 422, not a crash |
| Business Feature Brief | describes a guest cart via signed token, a guest→login merge user story, and a `Guest` actor row | **Never built, and correctly so** — the doc's own Business Rules section says "no guest/session carts", `carts.user_id` is NOT NULL, there is no `session_id` column. Reconcile the Brief to the Business Rules; mark guest cart explicitly out of scope, not a gap |
| Open decision #1 (TTL/cleanup cadence) | open | **resolved** — `config('cart.expiry_days')` default 7 (env `CART_EXPIRY_DAYS`), `ExpireCartsJob` scheduled from the provider, plus lazy expiry-reset on read |
| Open decision #2 (reserve at add vs. checkout) | open | still open — leave it open (Inventory owns it) |
| Item cap | not mentioned | add: `config('cart.max_items')`, default 50, env `CART_MAX_ITEMS`, enforced transactionally on new distinct lines in `addItem()` (this audit) |
| Business rules | no tenant-match rule; the stock rule has no enforcement note | add: an added variant's `tenant_id` (and its product's) must equal the cart's tenant at add-time (404 otherwise) and at read-time (`is_available: false` + `product-cross-tenant`, still listed); and the "quantity > available stock" rule is now enforced via the `insufficient-stock` issue code, report-only — the buyer adjusts quantity via `PUT /cart/items/{id}` |
| Tenant/Vendor surfaces | actor table lists a Tenant Admin abandoned-cart report | correct as **Phase 2** — state explicitly that no Admin/Tenant/Vendor surface exists today and that this is by design, not a gap |

Also update `documentation/README.md`'s module status matrix (~line 132):
`| Cart | Scaffolded — P1 |` → implemented.

Keep the schema tables, the total-calculation formula, and the KPI/risks
sections — they otherwise match the code.

### 9. Tests (write only — never execute)

Register `<testsuite name="Cart">` in `phpunit.xml` pointing at
`Modules/Cart/tests`, adjacent to the existing `Wishlist` entry (~line 80)
(T002).

Test env is **SQLite in-memory with a sync queue** (`phpunit.xml`). Namespace
every file `Modules\Cart\Tests\Feature` with `declare(strict_types=1);`.
Follow `Modules/Wishlist/tests/Feature/*`'s fixture style.

- `tests/Feature/CartControllerTest.php` (T007) — the User-guard matrix: 401
  unauthenticated on all seven routes; **422 (not 500)** on `store`,
  `applyCoupon`, `removeCoupon`, and `shipping-estimate` with no `X-Tenant-Id`
  and no `tenant_id` query param (the REQ-045-001 regression test — assert the
  standard envelope keys, not just the status); 422 validation on a
  missing/non-existent `variant_id` and on `quantity < 1`; 404 on
  `update`/`destroy` for an item id that is not in the buyer's cart; 200 on
  `index` with a valid header.
- `tests/Feature/CartTenantIsolationTest.php` (T012, T013) — seed two tenants
  and a variant+product owned by tenant B: adding it to the tenant-A cart
  returns **404** (not 422, not 201); a directly-seeded legacy cross-tenant
  `CartItem` still **appears** in `GET /cart` with `is_available: false` and
  `product-cross-tenant` in its `issues`.
- `tests/Feature/CartStockIntegrityTest.php` (T016, T018) — a line whose
  quantity exceeds the seeded available balance surfaces `insufficient-stock`
  in `GET /cart`'s `issues` **and** its `quantity` is unchanged after the read
  (the report-only assertion); adding a `max_items + 1`th distinct variant is
  rejected with 422 and the cart's line count is unchanged (drive this with a
  small `config(['cart.max_items' => 2])` override rather than seeding 51
  variants).

**Caution on every write path.** `addItem()`, `updateItem()`, `removeItem()`,
and `applyCoupon()` all call `recalculate()`, which runs the **real Pricing
pipeline** (`PriceResolverInterface::forCart()`) for every line and requires a
seeded `currencies` row (`getOrCreateForUser()` throws `RuntimeException('No
currency is configured...')` otherwise). Prefer assertions on paths that never
reach Pricing — the 401s, the 422 tenant-missing guards, the validation
failures, the cross-tenant **404** (which throws before `clampQuantity()` and
before the transaction), and read-time assertions on directly-seeded
`Cart`/`CartItem` rows. If a happy-path add cannot be constructed without
touching `Modules/Pricing`, `Modules/Inventory`, or `Modules/Product`, **skip
that assertion and say so** — do not weaken any of those modules to make a
test pass.

Re-read every assertion against the implementation before committing.

**Working tree caution:** `master` may carry unrelated dirty files. Preserve
them — do **not** commit them onto `045-cart-audit`. Stash, leave unstaged, or
stop for guidance if they cannot be isolated safely. `prompt.md` stays
uncommitted always.

---

## Scope (do exactly this — nothing more)

| REQ | Priority | Work |
|-----|---|------|
| **REQ-045-001** | P1 (High) | Null-tenant guard in `store()`, `applyCoupon()`, `removeCoupon()`, `shippingEstimate()`, copied verbatim from `index()` (§3.2) |
| **REQ-045-002** | P1 (High, Principle I) | Tenant-match check in `addItem()` (throws `CartItemNotFoundException`), in `isAvailable()`/`issues()` (`product-cross-tenant`), and the typed 404 catch in `store()` (§4) |
| **REQ-045-003** | P1 (High) | `insufficient-stock` issue code in `issues()` (fail-open, report-only) **and** removing `validate()`'s `isAvailable()` gate (§5) |
| **REQ-045-004** | P2 (Medium) | Enforce `config('cart.max_items', 50)` on new distinct lines inside `addItem()`'s transaction + en/ar lang keys (§6) |
| **REQ-045-005** | P2 (Medium) | `declare(strict_types=1);` on the three Provider files |
| **(deviation)** | P1 (High) | Fix `products.is_active` → `ProductStatus::ACTIVE` in `isAvailable()`, `issues()`, and `CartItemResource` (§7.1) |
| **(follow-up)** | P3 (Low) | Correct `documentation/modules/cart.md` + the README matrix row (§8) |
| **(tests)** | P2 (Medium) | Write Feature tests + register the `Cart` suite in `phpunit.xml` (§9) — write only, never run |

### Clarifications already resolved (do not reopen)

- `validate()` on an over-quantity line is **report-only** — flag
  `insufficient-stock`, never auto-clamp (spec.md Clarifications, 2026-07-09).
- Cross-tenant add → **404** ("cart item not found"), never 422.
- A legacy cross-tenant line → **shown** in `GET /cart`, badged
  `is_available: false` with an issue code. Never hidden.
- No vendor-approval check in Cart (Vendor/Product surface concern).
- No new migration; all fixes are controller/service/model/resource logic.
- The cap-reached error is a thrown exception mapped to 422 by the existing
  catch — not a new status code.

### Hard constraints (do not violate)

- `tenant_id` never from the request body; it comes from the `X-Tenant-Id`
  header (with the pre-existing `tenant_id` query fallback, which this audit
  does **not** change) and is compared, never trusted, against catalog data.
- Cross-tenant variant access → **404, never 403**; unresolvable tenant →
  **422** with the standard envelope (this module's established behavior).
- Layering unchanged: `Controller → CartServiceInterface → CartService →
  *Repository → Model`. The service may read `ProductVariant` (read-only, as
  it already does) but must not write to Product or import a Product service.
  Coupon, Shipping, Inventory, and Pricing are reached **only** through their
  contracts.
- **Zero behavior change** to server-side price recalculation, the
  `lockForUpdate()` cart-creation guard, lazy expiry-reset, the 201/200 split,
  clamp-adjustment metadata, the positive-stock clamp itself, coupon
  apply/remove, shipping estimation, route URIs/names, or response shapes —
  except the intentional fixes above. `is_available` and `issues` keep their
  names and positions; only the conditions that populate them change.
- No schema change, no new migration, no new packages, no repository
  interfaces, no interface-signature changes, no Admin/Tenant/Vendor surface,
  no ACL files, no guest cart.
- `declare(strict_types=1);` on every new PHP file.
- Do not overwrite unrelated WIP, do not commit secrets or `prompt.md`, do not
  force-push `master`.

### Out of scope

- Any change to `Modules/Product`, `Modules/Inventory`, `Modules/Pricing`, or
  `Modules/Wishlist` — including a repo-wide sweep for other readers of the
  nonexistent `products.is_active` (§7.1), which belongs in its own spec.
- Adding an FK to `cart_items.variant_id`.
- A shared tenant-resolution trait across Cart and Wishlist (§3.2).
- Changing `clampQuantity()`'s fail-open behavior or its `$available > 0`
  guard (§5.1) — REQ-045-003 closes the hole at read time instead.
- Normalizing the module's inconsistent generic-exception status codes or its
  leaked `$e->getMessage()` (§7.2).
- `Cart::coupon()`'s direct Coupon model import (§7.2).
- Fixing the lowercase `database/migrations` path repo-wide (§7.2).
- Phase 2 features: guest cart + merge-on-login, abandoned-cart report and
  nudges, vendor-grouped cart lines, cart etag/versioning, stock reservation
  at add-to-cart.

---

## Phase A — Branch & active feature setup

1. `git status`. Preserve any unrelated WIP (stash with a clear message, or
   leave unstaged on `master` and never add it). Stop for guidance if it
   cannot be isolated safely.
2. Branch from up-to-date `master` (`045-cart-audit` does **not** exist yet,
   locally or on `origin` — expect to create it):

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 045-cart-audit 2>/dev/null || git checkout -b 045-cart-audit
   # if the branch exists but is behind master:
   git merge master
   ```

3. Point the active feature at this spec (it currently points at `044`):

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/045-cart-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (If unavailable, manually confirm `tasks.md` exists and FEATURE_DIR =
   `specs/045-cart-audit`.)

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` against `specs/045-cart-audit/tasks.md`, marking
each task `[X]` as you finish. Order: Setup (T001–T002) → US1 (T003–T007) →
US2 (T008–T013) → US3 (T014–T016) → US4 (T017–T018) → US5 (T019–T022) →
Polish (T023–T026).

Task-level overrides (beyond the Hard overrides):

- **T001** — branch clean of *Cart* work; unrelated WIP must not travel with
  you.
- **T002** — add `<testsuite name="Cart">` after the `Wishlist` entry in
  `phpunit.xml`.
- **T003–T006** — §3.2's guard, copied verbatim from `index()` including the
  existing `cart::app.cart.tenant-missing` key. Do **not** introduce a new key.
- **T007, T012, T013, T016, T018** — write per §9; never execute.
- **T008** — §4.3: load the variant `with('product')`, compare **both**
  `variant->tenant_id` and `variant->product->tenant_id` (§4.2 — the spec's
  product-only path is incomplete), `(int)`-cast on both sides, throw
  `CartItemNotFoundException`, all **before** `clampQuantity()` and the
  transaction.
- **T009 + T010** — §4.4 *and* §7.1 in one edit: add the both-column tenant
  match plus the `product-cross-tenant` code, **and** replace the broken
  `product->is_active` reads with `ProductStatus::ACTIVE`. Do the same to
  `CartItemResource`'s nested product entry, keeping the `is_active` key name.
- **T011** — §4.5: the typed `CartItemNotFoundException` catch must come
  **above** the generic `catch (Exception $e)` in `store()`, or the 404 never
  fires.
- **T014** — §5.3: lazy container resolution, `try`/`catch (\Throwable)`,
  **fail open**, no mutation, fires even when `available <= 0`.
- **T015** — **the task is wrong.** §5.2: `validate()` **must** change —
  remove the `if (! $item->isAvailable())` gate and iterate `issues()`
  unconditionally. Mark T015 `[X]` with a note recording the correction.
- **T017** — §6: cap check **inside** the existing `DB::transaction` closure,
  in the new-line branch only; plus the en/ar lang keys.
- **T019–T021** — one line each, nothing else in those files changes.
- **T022** — run the grep verification (read-only, allowed).
- **T023** — `./vendor/bin/pint --dirty` (Cart-touched files only if possible;
  do not "fix" unrelated dirty files).
- **T024** — quickstart scenarios are grep/read walkthroughs plus a diff
  review arguing the pricing, expiry, coupon/shipping-port, 201/200-split, and
  clamp paths are untouched. **No test runner, no migrate, no queue, no curl
  against a live app.**
- **T025** — §8's full correction table (including the guest-cart Brief
  reconciliation and the README matrix row), not just the status banner.
- **T026** — backlog is **already** `issued` (#553–#578). Do **not** create
  new GitHub issues. Phase D flips the row to `merged`. Mark T026 `[X]` with a
  note that issue creation was previously completed.

### Validation gates (must pass before merge — tests, migrations, queues excluded)

```bash
./vendor/bin/pint --dirty
```

- `rg -n "tenantId === null" Modules/Cart/App/Http/Controllers/User/CartController.php`
  → **7 hits** (index, store, update, destroy, applyCoupon, removeCoupon,
  shippingEstimate).
- `rg -n "CartItemNotFoundException" Modules/Cart/App/Http/Controllers/User/CartController.php`
  → present in `store()`, and its catch block appears **before** that method's
  `catch (Exception`.
- `rg -n "tenant_id" Modules/Cart/App/Services/CartService.php Modules/Cart/App/Models/CartItem.php`
  → the new both-column tenant match present in `addItem()` and
  `isAvailable()`/`issues()`.
- `rg -n "is_active" Modules/Cart/` → **no hits on a `product->is_active`
  read** anywhere (variant `is_active` reads are expected and correct);
  `rg -n "ProductStatus" Modules/Cart/` → present in `CartItem` and
  `CartItemResource`.
- `rg -n "max_items" Modules/Cart/App/Services/CartService.php` → present.
- `rg -n "insufficient-stock" Modules/Cart/App/Models/CartItem.php` → present;
  `rg -n "isAvailable" Modules/Cart/App/Services/CartService.php` → **no hit
  inside `validate()`** (the gate is gone).
- `grep -L "declare(strict_types=1);" Modules/Cart/App/Providers/*.php` →
  empty output.
- `git diff master -- Modules/Product Modules/Inventory Modules/Pricing Modules/Wishlist`
  → **empty**.
- `git diff master -- Modules/Cart/routes Modules/Cart/Database Modules/Cart/config`
  → **empty** (no route, migration, or config-default churn).
- `git diff master -- Modules/Cart/` shows **only**: the four controller
  guards + typed catch, `addItem()`'s tenant check and cap check,
  `CartItem::isAvailable()`/`issues()` (tenant match + `insufficient-stock` +
  the `ProductStatus` fix), `validate()`'s gate removal, `CartItemResource`'s
  `ProductStatus` fix, two lang keys in en+ar, the three
  `declare(strict_types=1);` lines, and new tests.
- `phpunit.xml` has the `Cart` suite; `composer.json`/`composer.lock`
  untouched.
- No repository interfaces introduced; no interface signature changed; no
  `acl.php`/`tenant_acl.php`/`vendor_acl.php` created; every new PHP file has
  `declare(strict_types=1);`.
- Quickstart scenarios verified by read/grep; every written test assertion
  re-read against the implementation.
- **No test runner, no migration, no queue worker, no scheduler invoked. No
  packages installed.**

### Commit style on the feature branch

Conventional commits, small and focused, no `Co-Authored-By` trailer:

- `fix(cart): reject cross-tenant variants on add and surface them in-cart`
- `fix(cart): return 422 instead of a raw 500 when tenant context is missing`
- `fix(cart): read product status via ProductStatus instead of a missing column`
- `feat(cart): block checkout on insufficient stock via validate()`
- `feat(cart): enforce the cart.max_items line cap`
- `refactor(cart): declare strict types in the module providers`
- `docs(cart): correct module status, service signatures, and rules`
- `test(cart): cover tenant-context errors, isolation, and stock integrity`
- `chore(test): register the Cart suite in phpunit.xml`

(Do not combine the Principle I tenant fix with unrelated work.)

---

## Phase C — Merge into `master`

After Pint is clean and all requirement tasks are done (tests written, not
run):

```bash
git push -u origin 045-cart-audit
git checkout master
git pull origin master
git merge --ff-only 045-cart-audit
# If FF-only fails: merge/rebase the feature onto updated master carefully,
# re-run Pint only (still no tests), then merge. Do NOT force-push master.
git push origin master
```

If a PR workflow is preferred, `gh pr create` targeting `master` and return
the URL. Restore any stashed unrelated WIP onto `master` afterwards without
committing it unless the human asks.

---

## Phase D — Update `documentation/` and backlog (on `master`)

### 1. `documentation/modules/cart.md`

Apply §8's full correction table on the feature branch, then verify on
`master` after merge. Additionally:

- Document the new tenant-match rule in the Business Rules section (add-time
  404; read-time `is_available: false` + `product-cross-tenant`, still listed).
- Document that the "quantity > available stock" rule now has a real
  enforcement point (`insufficient-stock`, report-only, buyer adjusts via the
  update endpoint), and that the check fails open when Inventory is
  unresolvable.
- State that the `max_items` cap (default 50) is now enforced, and that
  `expiry_days` (default 7) + `ExpireCartsJob` resolve the file's own Open
  decision #1; leave Open decision #2 (reserve at add vs. checkout) open.
- Reconcile the Business Feature Brief's guest-cart flow against the Business
  Rules section — guest cart is explicitly not built and not a gap.
- State that no Admin/Tenant/Vendor surface exists and that this is correct
  for MVP (Phase 2 per this same doc), not a gap.
- Note tests written but not executed this session.

### 2. Other `documentation/` touchpoints (only if stale)

- `documentation/README.md` module status matrix (~line 132) — Cart row:
  scaffolded → implemented.
- `documentation/api-reference.md` — Cart User endpoints: confirm the seven
  routes under `/api/user/v1/`, and add the `X-Tenant-Id` requirement plus the
  404-on-cross-tenant behavior. Do not invent endpoints.
- `documentation/business-rules.md` — Cart section: add the tenant-match and
  stock-integrity rules only if it is otherwise stale.
- Do not churn planning docs.

### 3. `specs/SPEC-KIT-BACKLOG.md`

Row ~line 69 (`| Cart | AUDIT | 5 — Shopping | 045-cart-audit | issued | ...`):
change `issued` → `merged`, preserve issues #553–#578, and write a note
covering:

- merge commit SHA and method;
- what shipped (one line per REQ);
- **deviations / confirmations**:
  (a) **new finding the spec missed entirely** — `products` has no
  `is_active` column (it has `status`, a `ProductStatus` enum), so
  `CartItem::isAvailable()` returned **false for every cart line** and
  `issues()` emitted `product-inactive` for every line, making `validate()`
  report every cart as not-ready; fixed to `ProductStatus::ACTIVE` in
  `isAvailable()`, `issues()`, and `CartItemResource`, without which
  REQ-045-002/003 would have been unobservable;
  (b) **`tasks.md` T015 is wrong** — `validate()` gates `issues()` behind
  `isAvailable()`, so `insufficient-stock` could never surface; the gate was
  removed rather than overloading `is_available` with a quantity concern;
  (c) `product_variants` has its **own** `tenant_id` column, so the check
  compares both `variant.tenant_id` and `variant.product.tenant_id`, not the
  product alone as spec/data-model/T008–T009 assumed (same correction `044`
  merged);
  (d) the 404 is enforced in the service, not in `StoreCartItemRequest` — a
  FormRequest rule can only yield 422, contradicting the clarified answer;
  (e) the typed `CartItemNotFoundException` catch had to be ordered above
  `store()`'s generic `catch (Exception)`, since it extends `RuntimeException`;
  (f) the `insufficient-stock` check **fails open** when Inventory is unbound
  or has no balance row, mirroring `clampQuantity()` — an unresolvable
  Inventory must not block every cart;
  (g) the tenant-missing 422 reuses Cart's existing dedicated
  `cart::app.cart.tenant-missing` key (Cart already had one; Wishlist did not);
- explicit: tests written but not executed (human direction); no schema
  change; no Product/Inventory/Pricing/Wishlist edits; no repository
  interfaces; no interface-signature changes; no packages; no
  Admin/Tenant/Vendor surface added; no guest cart;
- anything left open (a possible repo-wide sweep for other readers of the
  nonexistent `products.is_active`; the Model→container Inventory lookup and
  its per-line N+1 on `GET /cart`; `clampQuantity()`'s fail-open and its
  `$available > 0` guard; inconsistent generic-exception status codes and
  leaked `$e->getMessage()`; `recalculate()`'s dead `expires_at` ternary;
  `removeCoupon()`'s unreachable `FeatureUnavailableException` catch;
  `Cart::coupon()`'s direct Coupon model import (carried over from `042`);
  `updateItem()`'s unchecked `$item->cart()->first()`; the lowercase
  `database/migrations` path; strict types absent from
  `routes/`/`config/`/migrations; reserve-at-add-vs-checkout still undecided);
- branch `045-cart-audit`.

Append an **Implementation milestone** entry to the Tier checkpoint log
matching the shape of the `030`/`034`–`044` entries. Then mark the remaining
tasks `[X]` in `specs/045-cart-audit/tasks.md`.

---

## Definition of done

- [ ] REQ-045-001 … REQ-045-005 implemented per §3–§7 (tests written, not run)
- [ ] All seven controller actions guard `$tenantId === null` and return the
      same 422 envelope; no action can reach `getOrCreateForUser()` with `null`
- [ ] A cross-tenant variant cannot be added (404 from the service, mapped by
      `store()`'s typed catch placed above the generic one)
- [ ] A legacy cross-tenant line is still listed with `is_available: false`
      and a `product-cross-tenant` issue — never hidden
- [ ] `issues()` emits `insufficient-stock` when quantity exceeds available
      stock, fails open when Inventory is unresolvable, and mutates nothing;
      `validate()` no longer gates `issues()` behind `isAvailable()`
- [ ] `cart.max_items` is enforced inside `addItem()`'s transaction for new
      distinct lines only, with en + ar lang keys
- [ ] `products.is_active` is no longer read anywhere in Cart;
      `ProductStatus::ACTIVE` is used in `isAvailable()`, `issues()`, and
      `CartItemResource` (key name `is_active` preserved)
- [ ] All three Provider files declare strict types; grep returns empty
- [ ] Pricing recalculation, the `lockForUpdate()` guard, lazy expiry-reset,
      the 201/200 split, clamp metadata, and the coupon/shipping ports are
      byte-for-byte unchanged in behavior
- [ ] No file under `Modules/Product`, `Modules/Inventory`, `Modules/Pricing`,
      or `Modules/Wishlist` modified
- [ ] `documentation/modules/cart.md` matches reality per §8; README matrix row
      updated
- [ ] `Cart` testsuite registered in `phpunit.xml`; test files written per §9
      with assertions re-read against the code
- [ ] No schema change, no packages, no repository interfaces, no interface
      signature changes, no ACL files, no test runner / migration / queue
      executed
- [ ] Pint clean on touched files; `prompt.md` uncommitted; unrelated WIP not
      mixed into Cart commits
- [ ] `045-cart-audit` merged and pushed to `master`
- [ ] `SPEC-KIT-BACKLOG.md` row `merged` with real SHA + deviations noted

## Stop conditions

Stop and ask the human if:

- they consider the `products.is_active` fix (§7.1) out of scope — default is
  to fix it inside Cart, because REQ-045-002 and REQ-045-003 are unobservable
  without it and every cart is currently reported as not-ready; if they
  decline, stop rather than shipping tests that pass for the wrong reason;
- they want the `products.is_active` bug swept repo-wide rather than fixed
  only inside Cart — default is Cart-only, with a follow-up noted;
- they want the tenant check to use `variant.product.tenant_id` **only**, as
  the spec pack literally says, rather than both columns (§4.2) — default is
  both, matching the merged `044` fix;
- they disagree with removing `validate()`'s `isAvailable()` gate (§5.2) and
  would rather have `isAvailable()` return false on low stock — default is to
  remove the gate and keep `is_available` product-scoped;
- they want the `insufficient-stock` check to **fail closed** when Inventory
  is unresolvable (§5.3) — default is fail-open, mirroring `clampQuantity()`;
- they want `clampQuantity()`'s fail-open or `$available > 0` guard changed —
  default is document-only, since it changes shipping behavior;
- they consider the cross-tenant fix (§4) out of scope — default is to fix it,
  because merging a known Principle I breach is not acceptable; if they
  decline, stop rather than merging silently;
- `Modules/Product`'s `ProductVariant`/`Product` shape, `Modules/Inventory`'s
  `getBalance()` contract, or `Modules/Pricing`'s `PriceResolverInterface` has
  changed in `master`;
- a write-path test cannot be written without touching Pricing, Inventory, or
  Product, or without seeding a currency (§9) — skip the assertion and report
  it;
- unrelated dirty work cannot be isolated safely;
- any task appears to require a schema change, a new package, a
  Product/Inventory/Pricing/Wishlist edit, a repository interface, an
  interface-signature change, an ACL file, or running tests/migrations/queues
  (skip + confirm);
- GitHub auth/push is unavailable, or the merge would require destructive Git
  operations;
- a change would violate Constitution Principles I, II, or VII.

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary — the Principle I cross-tenant fix first,
   then the `products.is_active` correction, then the stock-integrity gate,
   then the tenant-context 422 guards, then the `max_items` cap, then strict
   types, then docs and tests/phpunit;
3. Pint result only — state explicitly that tests were written but **not**
   run, and how each written assertion was verified by reading;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. skipped/overridden items (every test/migration/queue execution step; T015's
   incorrect "no change expected"; T026 issue creation;
   Product/Inventory/Pricing/Wishlist non-edits; schema non-changes; packages;
   the FormRequest-scoping approach rejected in favor of the service);
7. decisions taken on flagged ambiguities (both-column tenant check;
   `ProductStatus` fix in scope; `validate()` gate removal; fail-open
   inventory lookup; dedicated 422 key reuse; catch ordering);
8. remaining risks / observed-but-unfixed items (other possible readers of the
   nonexistent `products.is_active`; the Model→container Inventory lookup and
   its per-line N+1; `clampQuantity()`'s fail-open and `$available > 0` guard;
   inconsistent generic-exception status codes and leaked exception messages;
   the dead `expires_at` ternary; `removeCoupon()`'s unreachable catch;
   `Cart::coupon()`'s direct model import; `updateItem()`'s unchecked cart
   lookup; lowercase `database/migrations`; strict types absent from
   routes/config/migrations; reserve-at-add-vs-checkout undecided; anything
   new you find).
