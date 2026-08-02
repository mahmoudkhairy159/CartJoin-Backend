# Implement `044-wishlist-audit` (Wishlist Module — Compliance Audit)

## Goal

Implement the already-issued Wishlist **AUDIT** spec at
`specs/044-wishlist-audit/` using GitHub Spec Kit, merge the work into
`master`, then sync `documentation/` and `specs/SPEC-KIT-BACKLOG.md` so the
rollout tracker reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are complete
(status: `issued`, GitHub issues #534–#552, backlog row ~line 68).

Like `038`–`041` and `043`, this is an **AUDIT**, not a from-scratch
IMPLEMENT. `Modules/Wishlist/` is fully implemented (User-guard
list/add/remove/move-to-cart, idempotent add, transactional item-cap
enforcement, a lazily-resolved `CartServiceInterface` cross-module port, and
correct eager-loading). `documentation/modules/wishlist.md` still says
"Scaffolded — module folder exists; routes/controllers are stubs" and is wrong
on several other points — do **not** rebuild the module. Close the documented
gaps with **zero behavior regression** to idempotent add, the item cap, the
transaction boundary, or move-to-cart.

**Read §2 and §3 before writing any code.** Both headline requirements are
real and deliverable this session, but the spec pack states two facts about
the codebase that are **false** (Cart's guard coverage; the only available
tenant column on the catalog side). What actually ships, and how, is spelled
out there. Record every deviation in the backlog note.

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`,
   `vendor/bin/phpunit`, `composer test`, or any filtered/single-file test
   command. Do not treat a failing or missing test run as a merge blocker.
   You may still **write** the test files in `tasks.md` (T006, T010, T011) —
   but **do not execute them**. Quickstart's "Regression check"
   (`php artisan test Modules/Wishlist/...`) and every "STOP and VALIDATE with
   quickstart" checkpoint become code walkthroughs, not test runs. Compensate
   by re-reading every assertion you write against the code it exercises.
2. **NEVER run migrations, queue workers, the scheduler, or any DB command.**
   No `php artisan migrate`, `module:migrate*`, `migrate:fresh`, `queue:work`,
   `schedule:run`, or seeders.
3. **No schema change at all.** `data-model.md` is right that none is needed:
   every column the fixes read (`wishlists.tenant_id`,
   `wishlist_items.tenant_id`, `product_variants.tenant_id`,
   `products.tenant_id`) already exists. Do **not** add an FK to
   `wishlist_items.variant_id` — the FK-less soft reference is deliberate and
   documented.
4. **Do not touch `Modules/Cart` or `Modules/Product`.** Wishlist owns its side
   of the integration only. Cart has the *same* missing-tenant-guard bug on 4 of
   its 7 actions (§5.1) — that is `045-cart-audit`'s job, not this one.
   `git diff master -- Modules/Cart Modules/Product` must be empty.
5. **NEVER implement repository interfaces.** `WishlistService` injects the
   concrete `WishlistRepository` / `WishlistItemRepository` — keep it that way.
   The single existing contract (`WishlistServiceInterface`) stays; do not
   invent repository contracts.
6. **Install no packages.** `composer.json` / `composer.lock` untouched.
7. **Do not commit `prompt.md`.** It is the instruction file for this session
   — leave it out of every commit.
8. **Do not expand scope into IMPLEMENT features.** No Admin/Tenant/Vendor
   surface (the `.gitkeep`-only `Http/Controllers/{Admin,Tenant,Vendor}`
   directories and the empty `admin-api.php`/`tenant-api.php`/`vendor-api.php`
   route stubs stay exactly as they are — aggregate wishlist-count reporting is
   Phase 2 per the docs, **not** a gap), no `acl.php`/`tenant_acl.php`/
   `vendor_acl.php`, no back-in-stock notifications, no price-drop alerts, no
   guest-wishlist merge, no shared/public wishlists, no change to the
   `wishlist.max_items` cap value.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes every other
   doc. Principle I (tenant isolation, 404-not-403 — §3 is a live breach),
   Principle II (Module-First: Wishlist reaches Cart only through
   `CartServiceInterface`, never a Cart model), Principle III (reuse the
   sibling pattern, don't invent), Principle VII (observability + tests
   written, not run this session).
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/044-wishlist-audit/spec.md`
   - `specs/044-wishlist-audit/plan.md`
   - `specs/044-wishlist-audit/research.md`
   - `specs/044-wishlist-audit/data-model.md`
   - `specs/044-wishlist-audit/contracts/api-contracts.md`
   - `specs/044-wishlist-audit/tasks.md`
   - `specs/044-wishlist-audit/quickstart.md`
   - `specs/044-wishlist-audit/checklists/requirements.md`
5. Module docs: `documentation/modules/wishlist.md` (stale on many points —
   REQ-044-003's follow-up deliverable, see §6), plus
   `documentation/multitenancy.md`, `documentation/business-rules.md`
   (Wishlist section), `documentation/api-reference.md` — the last two only if
   stale afterwards.
6. Live precedents in `master` (reuse — do not reinvent):
   - **`Modules/Wishlist/App/Http/Controllers/User/WishlistController::index()`**
     — the module's *own* null-tenant guard. This is the pattern to copy into
     the other three actions, verbatim (§2.2). It is a closer precedent than
     Cart's, and it guarantees a zero-behavior-delta match with the spec's
     acceptance criterion ("matching `index()`'s existing behavior").
   - **`Modules/Cart/App/Http/Controllers/User/CartController::index()`** —
     the same guard shape in the sibling module (note its message uses a
     dedicated lang key; Wishlist's does not — §5.2).
   - **`Modules/Wishlist/App/Services/WishlistService::itemQuery()`** — the
     existing "scope by wishlist **and** tenant, defense-in-depth" idiom; the
     new check in `addItem()` should read as a natural continuation of it.
   - **`Modules/Category/tests/Feature/CategoryTenantScopingTest.php`** and
     **`Modules/Banner/tests/Feature/BannerTenantScopingTest.php`** — fixture
     style for a `user-api` tenant-scoping test (`Tenant::create()`,
     `User::create()`, model `::create()` — **not** raw `DB::table()`).
   - **`Modules/ContactMessage/tests/Feature/ContactMessageControllerTest.php`**
     — the 401/404/422/200/201 matrix shape for a User-guard controller.
   - Completed AUDIT rows in `specs/SPEC-KIT-BACKLOG.md` (`030`, `033`–`036`,
     `038`–`041`, `043`) for backlog-note shape.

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
| Models | `Wishlist` (`Filterable` + `HasFactory`; `tenant_id`, `user_id`), `WishlistItem` (**`public $timestamps = false`**, `const CREATED_AT = 'added_at'`, `Filterable`, `variant()` soft `belongsTo(ProductVariant::class, 'variant_id')`, `isAvailable()`) |
| Contracts | `WishlistServiceInterface extends BaseServiceInterface` — bound in `WishlistServiceProvider::registerServices()`. **No repository interfaces** (keep it that way) |
| Service | `WishlistService extends BaseService implements WishlistServiceInterface`; injects `WishlistRepository`, `WishlistItemRepository`, and `Container`; `cartService()` resolves `CartServiceInterface` lazily and wraps failure in a localized `Exception` |
| Repositories | `WishlistRepository`, `WishlistItemRepository` — both extend `CustomBaseRepository` |
| Controller | `User/WishlistController` only — `index`, `store`, `destroy`, `moveToCart`. **No** Admin/Tenant/Vendor controllers (only `.gitkeep`) |
| Requests | `User/Wishlist/StoreWishlistItemRequest` only (`variant_id` → `required|integer|exists:product_variants,id`), extends `BaseFormRequest` |
| Resources | `App/resources/User/Wishlist/{WishlistResource,WishlistItemResource,WishlistCollection}` — note the **lowercase `resources/`** directory and the matching lowercase namespace segment `Modules\Wishlist\App\resources\...`. Do not "fix" the casing |
| Exception | `WishlistItemNotFoundException extends RuntimeException` (so it **is** an `Exception` — catch-order matters, §5.3) |
| Routes | `user-api.php` only, under a `v1` prefix, `auth:user-api` on the group; `admin-api.php` / `tenant-api.php` / `vendor-api.php` / `web.php` exist as inert stubs — leave them |
| Config / ACL | `config/config.php` with `max_items` (`WISHLIST_MAX_ITEMS`, default 200). **No** `acl.php` / `tenant_acl.php` / `vendor_acl.php` — correct, there is no admin surface |
| Migrations | `wishlists`, `wishlist_items` — both with working `down()`; `wishlist_items` has `UNIQUE(wishlist_id, variant_id)`, `INDEX(tenant_id, variant_id)`, `added_at` `useCurrent()`, and **no FK on `variant_id`** (deliberate soft reference) |
| Tests | `tests/Feature/.gitkeep` + `tests/Unit/.gitkeep` only; **no** `Wishlist` suite in `phpunit.xml` (suites currently end at `Cms`, ~line 77) |
| Strict types | Present in every `App/` file **except** the three Providers (§4) |

Business rules already correct — **do not touch them**: idempotent add
(existing item → `[$existing, false]` → 200; new → 201), the
`DB::transaction`-wrapped cap check against `config('wishlist.max_items', 200)`,
`UNIQUE(wishlist_id, variant_id)` absorbing duplicates, and
`list()`'s eager load of `items.variant.product` + `items.variant.image` +
`loadCount(['items'])`.

### 2. REQ-044-001 — missing tenant header currently raises a raw 500

#### 2.1 The bug, precisely

`WishlistController::resolveTenantId()` returns `?int` — `null` when neither
the `X-Tenant-Id` header nor the `tenant_id` query fallback is present.
`resolveWishlist()` passes that straight into
`WishlistServiceInterface::getOrCreateForUser(int $userId, int $tenantId)`,
whose second parameter is a non-nullable `int`.

`index()` guards (`if ($tenantId === null) { return $this->errorResponse(...422); }`).
`store()`, `destroy()`, and `moveToCart()` do **not**. With
`declare(strict_types=1);` in force, passing `null` throws a **`TypeError`**,
which extends `Error`, **not** `Exception` — so none of the controller's
`catch (Exception $e)` blocks catch it, and the client gets a raw framework
500 instead of the project's standard envelope. This is confirmed, not
theoretical.

#### 2.2 The fix (do exactly this)

In each of `store()`, `destroy()`, and `moveToCart()`, immediately inside the
`try` and **before** `resolveWishlist()`:

```php
$tenantId = $this->resolveTenantId($request);
if ($tenantId === null) {
    return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 422);
}
```

Copy `index()`'s call **verbatim**, including the message key — do **not**
introduce a new `wishlist::app.wishlist.tenant-missing` key and do **not**
change `index()`'s message. Reasons: the spec's acceptance criterion is
literally "matching `index()`'s existing behavior", and changing `index()`'s
response message would be a behavior change on a shipping endpoint that this
audit does not authorize. Cart's nicer dedicated key is recorded as an open
item in §5.2, not fixed here.

Do **not** loosen `getOrCreateForUser()`'s signature to `?int` (research.md
rejected this and is right — it pushes an HTTP concern into the service).
Do **not** extract a shared trait across Cart and Wishlist (also rejected —
premature abstraction, and Hard Override 4 forbids touching Cart anyway).

`resolveWishlist()` itself stays unchanged: it re-resolves the tenant
internally, which is redundant with the guard but harmless, and rewriting it
to take `int $tenantId` would churn all four call sites for no behavioral gain.

### 3. REQ-044-002 — cross-tenant catalog integrity (Principle I)

#### 3.1 The gap

`StoreWishlistItemRequest` validates `exists:product_variants,id` — the
variant exists *anywhere on the platform*. Nothing in the FormRequest, the
service, or the model verifies the variant belongs to the wishlist's tenant.
`isAvailable()` checks only `is_active` on the variant and its product. So a
tenant-A buyer can save a tenant-B variant and then `move-to-cart` it straight
into their tenant-A cart. Unlike Cart, Wishlist has **no** incidental
protection (Cart's `InventoryService::getBalance($variantId, $tenantId)` is
tenant-scoped; Wishlist calls nothing equivalent).

#### 3.2 The tenant column — spec/data-model/tasks are wrong here

`spec.md`, `data-model.md`, and `tasks.md` T007/T008 all route the check
through `variant->product->tenant_id`, implying that is the only available
tenant fact. **It is not.** `product_variants` carries its **own**
`tenant_id` column — `unsignedBigInteger`, FK to `tenants`, indexed, and
part of the per-tenant SKU uniqueness constraint
(`unique(['tenant_id','sku'])`) — confirmed in
`Modules/Product/Database/migrations/2026_06_20_050700_create_product_variants_table.php`
and `fillable` on `Modules\Product\App\Models\ProductVariant`.

**Required check: both.** Compare the variant's own `tenant_id` to the
wishlist's tenant (direct, index-backed, no join), **and** — when the product
relation is present — also require `variant->product->tenant_id` to match.
Requiring both is what catches `spec.md`'s "product reassigned to another
tenant" edge case, where the denormalized `product_variants.tenant_id` could
be stale. A missing variant **or** a missing product fails the check.

Cast both sides through `(int)` before comparing (`===` on a mixed
int/string attribute pair silently returns false).

Record as a deviation: the spec pack asserted a product-only path; the
implementation uses the direct variant column plus the product column.

#### 3.3 Write-time enforcement — `WishlistService::addItem()`

Add the check **inside** the existing `DB::transaction` closure and **before**
the idempotency lookup — a foreign-tenant variant must 404 whether or not a
legacy row for it already exists:

- Load `ProductVariant::with('product')->find($variantId)`.
- Throw `WishlistItemNotFoundException` when the variant is missing, its
  product is missing, or either `tenant_id` differs from
  `$wishlist->tenant_id`.
- Leave the cap check, the `createOne()` call, the `[$item, $wasCreated]`
  return shape, and the transaction boundary otherwise untouched.

Keep the import cross-module-read-only: `ProductVariant` is read via Eloquent
here exactly as `WishlistItem::variant()` already does. Do **not** import a
Product *service*, and do **not** write to anything Product owns.

#### 3.4 Read-time enforcement — `WishlistItem::isAvailable()`

Extend the existing boolean chain with the same tenant match (variant's own
`tenant_id` **and** its product's `tenant_id`, both `(int)`-cast, both
compared to `$this->tenant_id`). This one edit closes the legacy-data half for
both call sites at once: the `is_available` badge in `WishlistItemResource`
and the `moveToCart()` gate in the service. Update the method's docblock to
state the tenant-match rule.

Per the resolved clarification, a legacy cross-tenant item is **still listed**
with `is_available: false` — it is never hidden, and `move-to-cart` on it
returns **422 "unavailable"** (the existing path), not 404.

#### 3.5 Controller mapping — `store()`

`store()` currently has a single `catch (Exception $e)` → 422. Because
`WishlistItemNotFoundException extends RuntimeException extends Exception`,
you **must** add the typed catch **above** the generic one:

```php
} catch (WishlistItemNotFoundException $e) {
    return $this->errorResponse([], $e->getMessage(), 404);
} catch (Exception $e) {
    return $this->errorResponse([$e->getMessage()], $e->getMessage(), 422);
}
```

Getting the order wrong silently produces 422 and quietly fails REQ-044-002's
acceptance criterion. `destroy()` and `moveToCart()` already have the typed
catch first — mirror them exactly. The class is already imported.

Do **not** add the tenant scope to `StoreWishlistItemRequest`'s
`Rule::exists(...)`. The clarified answer is **404, not 422**, and a
FormRequest rule can only produce 422. The service is the enforcement point.

### 4. REQ-044-003 — strict types

Confirmed missing from exactly three files:

- `Modules/Wishlist/App/Providers/WishlistServiceProvider.php`
- `Modules/Wishlist/App/Providers/RouteServiceProvider.php`
- `Modules/Wishlist/App/Providers/EventServiceProvider.php`

Add `declare(strict_types=1);` after the opening tag, blank line either side,
matching every other file in the module. Nothing else in these files changes.

Note (do **not** fix): `routes/*.php`, `config/config.php`, and both migration
files also lack the declaration — that matches every sibling module's style
and is outside the spec's stated grep scope (`App/Providers/*.php`). Record it
as an observation only.

### 5. Findings NOT in the spec

#### 5.1 The spec's claim about Cart is false — do not act on it

`spec.md` states Cart's `CartController` "checks `$tenantId === null` before
**every** action (`index`, `store`, `update`, `destroy`)". Verified false:
Cart guards `index`, `update`, and `destroy` only — `store`, `applyCoupon`,
`removeCoupon`, and `shippingEstimate` are unguarded and carry the identical
`TypeError` bug. `045-cart-audit`'s backlog note already records this
correction.

Consequence for this session: use **Wishlist's own `index()`** as the pattern
source (§2.2), not "Cart's universal guard". **Do not fix Cart** — Hard
Override 4. Record the corrected fact in the backlog note.

#### 5.2 Dead uninitialized property — remove it

`WishlistController` declares `protected ?int $tenantId;` and never assigns or
reads it. As a typed property without a default it is in the *uninitialized*
state; any future read before assignment throws
`Error: Typed property ... must not be accessed before initialization`.
`CartController` has no such property. Delete the declaration — it is dead
code with a latent trap, and removing it cannot change any current response.

Also note (do not fix): Wishlist's 422 tenant-missing message is the generic
`basemodule::app.something-went-wrong`, while Cart uses a dedicated
`cart::app.cart.tenant-missing`. A `wishlist::app.wishlist.tenant-missing` key
would read better but changes a shipping endpoint's message — open item.

#### 5.3 Smaller observations — record, do not fix

- `store()` maps every non-typed exception to 422 and `destroy()` maps them to
  500, while `moveToCart()` maps them to 422 — the module is internally
  inconsistent about generic-failure status. Out of scope; note it.
- `WishlistService::moveToCart()` adds to the cart and *then* deletes the
  wishlist item, outside any transaction — a failed delete after a successful
  cart insert leaves the item in both places. Real, but a behavior change to
  fix; out of scope this audit. Note it.
- `WishlistServiceProvider::boot()` calls
  `loadMigrationsFrom(module_path($this->name, 'database/migrations'))` with a
  lowercase `database`, while the directory is `Database/` — works on
  Windows/macOS, would break on a case-sensitive filesystem. Repo-wide
  pattern; backlog note only.
- `WishlistItemResource` nests `whenLoaded('variant.product')` **inside** the
  `whenLoaded('variant')` closure. It resolves today because `list()` eager
  loads the full chain. Do not restructure it; the `is_available` flag it
  exposes is the field REQ-044-002 changes the meaning of, and its shape must
  stay identical.
- `Wishlist` uses `HasFactory` but `Database/factories/` holds only a
  `.gitkeep` — build test fixtures with `::create()`, not factories.

### 6. Documentation corrections (follow-up deliverable, T018 + Phase D)

`documentation/modules/wishlist.md` claims vs. code:

| Topic | Doc today | Code |
|---|---|---|
| Status | "Scaffolded — module folder exists; routes/controllers are stubs" | Fully implemented (User guard) |
| Service methods | `getOrCreate(int $userId, int $tenantId): Wishlist` | `getOrCreateForUser(int $userId, int $tenantId): Wishlist` |
| `addItem` | `addItem(Wishlist, int $variantId): WishlistItem` | returns `array{0: WishlistItem, 1: bool}` `[item, wasCreated]` (drives 201 vs 200) |
| `moveToCart` | `moveToCart(Wishlist, int $variantId, Cart $cart): CartItem` | `moveToCart(Wishlist, int $variantId): bool` — the cart is resolved internally through `CartServiceInterface`, never passed in |
| `list` | `list(Wishlist): Collection` | `list(Wishlist): Wishlist` (loads `items.variant.product`, `items.variant.image`, `items_count`) |
| Layer inventory | Interface + Service only | also `WishlistRepository` / `WishlistItemRepository` (both `CustomBaseRepository`), `WishlistFilter` / `WishlistItemFilter`, `WishlistItemNotFoundException`, 3 User resources |
| Endpoints | `/api/user/v1/wishlist...` | matches — keep as-is |
| `wishlist_items` | implies `created_at`/`updated_at` | `$timestamps = false`; `added_at` only (`const CREATED_AT = 'added_at'`) |
| Open decision #2 ("MVP cap on wishlist size?") | open | **resolved** — `config('wishlist.max_items')`, default 200, env `WISHLIST_MAX_ITEMS`, enforced transactionally in `addItem()` |
| Open decision #1 (back-in-stock owner) | open | still open — leave it open |
| Dependencies | `Core, Tenant, User, Product, Notification` | `Core, Tenant, User, Product, Cart` (via `CartServiceInterface`); Notification is unused today |
| Tenant/Vendor aggregate counts | listed under actors | correct as **Phase 2** — state explicitly that no Admin/Tenant/Vendor surface exists today and that this is by design, not a gap |
| Business rules | no tenant-match rule | add: a saved variant's `tenant_id` (and its product's) must equal the wishlist's tenant at add-time (404 otherwise) and at read-time (`is_available: false`, still listed, blocked from move-to-cart) |

Keep the business-rules list, the schema tables, and the feature brief —
they otherwise match the code.

### 7. Tests (write only — never execute)

Register `<testsuite name="Wishlist">` in `phpunit.xml` pointing at
`Modules/Wishlist/tests`, adjacent to the existing `Cms` entry (T002).

Test env is **SQLite in-memory with a sync queue** (`phpunit.xml`). Namespace
every file `Modules\Wishlist\Tests\Feature` with `declare(strict_types=1);`.

- `tests/Feature/WishlistControllerTest.php` (T006) — the User-guard matrix:
  401 unauthenticated on all four routes; **422 (not 500)** on `store`,
  `destroy`, and `move-to-cart` with no `X-Tenant-Id` and no `tenant_id`
  query param (the REQ-044-001 regression test — assert the standard envelope
  keys, not just the status); 422 validation on a missing/non-existent
  `variant_id`; 201 on first add and **200** on re-adding the same variant
  (idempotency regression); 404 on `destroy`/`move-to-cart` for a variant not
  in the wishlist; 200 on `index` with a valid header.
- `tests/Feature/WishlistTenantIsolationTest.php` (T010, T011) — seed two
  tenants and a variant+product owned by tenant B: adding it to the tenant-A
  wishlist returns **404** (not 422, not 201); a directly-seeded legacy
  cross-tenant `WishlistItem` still **appears** in `GET /wishlist` with
  `is_available: false`; `move-to-cart` on that legacy item returns **422**
  and leaves the item in place; a same-tenant active variant still adds (201)
  and still reports `is_available: true` (no regression).

Caution on move-to-cart happy paths: a successful move runs through the real
`CartService`, which performs its own stock/inventory checks. Do **not**
assert an end-to-end successful move unless you also seed whatever inventory
Cart requires — prefer asserting the failure paths (404 missing, 422
unavailable), which never reach Cart. If you cannot construct a Cart-clean
happy path without touching `Modules/Cart`, skip that assertion and say so.

Re-read every assertion against the implementation before committing.

**Working tree caution:** `master` may carry unrelated dirty files. Preserve
them — do **not** commit them onto `044-wishlist-audit`. Stash, leave
unstaged, or stop for guidance if they cannot be isolated safely.
`prompt.md` stays uncommitted always.

---

## Scope (do exactly this — nothing more)

| REQ | Priority | Work |
|-----|---|------|
| **REQ-044-001** | P1 (High) | Null-tenant guard in `store()`, `destroy()`, `moveToCart()`, copied verbatim from `index()` (§2.2) |
| **REQ-044-002** | P1 (High, Principle I) | Tenant-match check in `addItem()` (throws `WishlistItemNotFoundException`), in `isAvailable()`, and the typed 404 catch in `store()` (§3) |
| **REQ-044-003** | P2 (Medium) | `declare(strict_types=1);` on the three Provider files (§4) |
| **(follow-up)** | P3 (Low) | Correct `documentation/modules/wishlist.md` (§6) |
| **(tests)** | P2 (Medium) | Write Feature tests + register the `Wishlist` suite in `phpunit.xml` (§7) — write only, never run |
| **(deviation)** | P3 (Low) | Delete the dead uninitialized `protected ?int $tenantId;` property (§5.2) |

### Clarifications already resolved (do not reopen)

- Cross-tenant add → **404** ("variant not found"), never 422.
- A legacy cross-tenant item → **shown** in the list, badged
  `is_available: false`, blocked from move-to-cart with 422. Never hidden.
- No vendor-approval check in Wishlist (Vendor/Product surface concern).
- No new migration; both fixes are controller/service/model logic.

### Hard constraints (do not violate)

- `tenant_id` never from the request body; it comes from the `X-Tenant-Id`
  header (with the pre-existing `tenant_id` query fallback, which this audit
  does **not** change) and is compared, never trusted, against catalog data.
- Cross-tenant variant access → **404, never 403**; unresolvable tenant →
  **422** with the standard envelope (this module's established behavior).
- Layering unchanged: `Controller → WishlistServiceInterface → WishlistService
  → *Repository → Model`. The service may read `ProductVariant` (read-only,
  same as the existing `WishlistItem::variant()` relation) but must not write
  to Product or import a Product service. Cart is reached only through
  `CartServiceInterface`.
- **Zero behavior change** to idempotent add (200/201 split), the item cap and
  its transaction, the move-to-cart flow, route URIs/names, or response shapes
  — except the intentional fixes above. `is_available` keeps its name and
  position; only the conditions that can make it `false` change.
- No schema change, no new migration, no new packages, no repository
  interfaces, no Admin/Tenant/Vendor surface, no ACL files.
- `declare(strict_types=1);` on every new PHP class file.
- Do not overwrite unrelated WIP, do not commit secrets or `prompt.md`, do
  not force-push `master`.

### Out of scope

- Any change to `Modules/Cart` or `Modules/Product` — including Cart's
  identical missing-guard bug (§5.1), which belongs to `045-cart-audit`.
- Adding an FK to `wishlist_items.variant_id`.
- A shared tenant-resolution trait across Cart and Wishlist (§2.2).
- A dedicated `wishlist::app.wishlist.tenant-missing` lang key / changing
  `index()`'s 422 message (§5.2).
- Wrapping `moveToCart()`'s cart-insert + item-delete in a transaction (§5.3).
- Normalizing the module's inconsistent generic-exception status codes (§5.3).
- Fixing the lowercase `database/migrations` path repo-wide (§5.3).
- Phase 2 features: back-in-stock notifications, price-drop alerts, guest
  wishlist merge, shared/public wishlists, aggregate count reporting.

---

## Phase A — Branch & active feature setup

1. `git status`. Preserve any unrelated WIP (stash with a clear message, or
   leave unstaged on `master` and never add it). Stop for guidance if it
   cannot be isolated safely.
2. Branch from up-to-date `master` (`044-wishlist-audit` does **not** exist
   yet, locally or on `origin` — expect to create it):

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 044-wishlist-audit 2>/dev/null || git checkout -b 044-wishlist-audit
   # if the branch exists but is behind master:
   git merge master
   ```

3. Point the active feature at this spec (it currently points at `040`):

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/044-wishlist-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (If unavailable, manually confirm `tasks.md` exists and FEATURE_DIR =
   `specs/044-wishlist-audit`.)

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` against `specs/044-wishlist-audit/tasks.md`,
marking each task `[X]` as you finish. Order: Setup (T001–T002) → US1
(T003–T006) → US2 (T007–T011) → US3 (T012–T015) → Polish (T016–T019).

Task-level overrides (beyond the Hard overrides):

- **T001** — branch clean of *Wishlist* work; unrelated WIP must not travel
  with you.
- **T002** — add `<testsuite name="Wishlist">` after the `Cms` entry in
  `phpunit.xml`.
- **T003–T005** — §2.2's guard, copied verbatim from `index()`. Do **not**
  introduce a new lang key. While in the file, delete the dead
  `protected ?int $tenantId;` property (§5.2).
- **T006, T010, T011** — write per §7; never execute.
- **T007** — §3.3: check inside the transaction, **before** the idempotency
  lookup, and compare **both** `variant->tenant_id` and
  `variant->product->tenant_id` (§3.2 — the spec's product-only path is
  incomplete), `(int)`-cast on both sides.
- **T008** — §3.4: same both-column rule, `(int)`-cast; update the docblock.
- **T009** — §3.5: the typed `WishlistItemNotFoundException` catch must come
  **above** the generic `catch (Exception $e)` in `store()`, or the 404 never
  fires.
- **T012–T014** — §4, one line each, nothing else in those files changes.
- **T015** — run the grep verification (read-only, allowed).
- **T016** — `./vendor/bin/pint --dirty` (Wishlist-touched files only if
  possible; do not "fix" unrelated dirty files).
- **T017** — quickstart scenarios are grep/read walkthroughs plus a diff
  review arguing the idempotency, cap, transaction, and move-to-cart paths are
  untouched. **No test runner, no migrate, no queue, no curl against a live
  app.**
- **T018** — §6's full correction table, not just the status banner.
- **T019** — backlog is **already** `issued` (#534–#552). Do **not** create
  new GitHub issues. Phase D flips the row to `merged`. Mark T019 `[X]` with a
  note that issue creation was previously completed.

### Validation gates (must pass before merge — tests, migrations, queues excluded)

```bash
./vendor/bin/pint --dirty
```

- `rg -n "tenantId === null" Modules/Wishlist/App/Http/Controllers/User/WishlistController.php`
  → **4 hits** (index, store, destroy, moveToCart).
- `rg -n "protected \?int \$tenantId" Modules/Wishlist` → no hits.
- `rg -n "WishlistItemNotFoundException" Modules/Wishlist/App/Http/Controllers/User/WishlistController.php`
  → present in `store()`, and its catch block appears **before** that method's
  `catch (Exception`.
- `rg -n "tenant_id" Modules/Wishlist/App/Services/WishlistService.php Modules/Wishlist/App/Models/WishlistItem.php`
  → the new both-column tenant match present in `addItem()` and
  `isAvailable()`.
- `grep -L "declare(strict_types=1);" Modules/Wishlist/App/Providers/*.php` →
  empty output.
- `git diff master -- Modules/Cart Modules/Product` → **empty**.
- `git diff master -- Modules/Wishlist/routes Modules/Wishlist/Database` →
  **empty** (no route, ACL, or migration churn).
- `git diff master -- Modules/Wishlist/` shows **only**: the three controller
  guards + dead-property removal + typed catch, the `addItem()` tenant check,
  the `isAvailable()` extension, the three `declare(strict_types=1);` lines,
  and new tests.
- `phpunit.xml` has the `Wishlist` suite; `composer.json`/`composer.lock`
  untouched.
- No repository interfaces introduced; no `acl.php`/`tenant_acl.php`/
  `vendor_acl.php` created; every new PHP file has `declare(strict_types=1);`.
- Quickstart scenarios verified by read/grep; every written test assertion
  re-read against the implementation.
- **No test runner, no migration, no queue worker, no scheduler invoked. No
  packages installed.**

### Commit style on the feature branch

Conventional commits, small and focused, no `Co-Authored-By` trailer:

- `fix(wishlist): reject cross-tenant variants on add and move-to-cart`
- `fix(wishlist): return 422 instead of a raw 500 when tenant context is missing`
- `refactor(wishlist): drop the unused tenantId controller property`
- `refactor(wishlist): declare strict types in the module providers`
- `docs(wishlist): correct module status, service signatures, and rules`
- `test(wishlist): cover tenant-context errors and cross-tenant isolation`
- `chore(test): register the Wishlist suite in phpunit.xml`

(Do not combine the Principle I tenant fix with unrelated work.)

---

## Phase C — Merge into `master`

After Pint is clean and all requirement tasks are done (tests written, not
run):

```bash
git push -u origin 044-wishlist-audit
git checkout master
git pull origin master
git merge --ff-only 044-wishlist-audit
# If FF-only fails: merge/rebase the feature onto updated master carefully,
# re-run Pint only (still no tests), then merge. Do NOT force-push master.
git push origin master
```

If a PR workflow is preferred, `gh pr create` targeting `master` and return
the URL. Restore any stashed unrelated WIP onto `master` afterwards without
committing it unless the human asks.

---

## Phase D — Update `documentation/` and backlog (on `master`)

### 1. `documentation/modules/wishlist.md`

Apply §6's full correction table on the feature branch, then verify on
`master` after merge. Additionally:

- Document the new tenant-match rule in the Business Rules section (add-time
  404; read-time `is_available: false`, still listed, move-to-cart blocked).
- State that the `max_items` cap (default 200) resolves the file's own Open
  decision #2, and leave Open decision #1 (back-in-stock ownership) open.
- State that no Admin/Tenant/Vendor surface exists and that this is correct
  for MVP (Phase 2 per this same doc), not a gap.
- Note tests written but not executed this session.

### 2. Other `documentation/` touchpoints (only if stale)

- `documentation/README.md` module status matrix — Wishlist row:
  scaffolded → implemented.
- `documentation/api-reference.md` — Wishlist User endpoints: confirm the four
  routes and add the `X-Tenant-Id` requirement plus the 404-on-cross-tenant
  behavior. Do not invent endpoints.
- `documentation/business-rules.md` — Wishlist section: add the tenant-match
  rule only if it is otherwise stale.
- Do not churn planning docs.

### 3. `specs/SPEC-KIT-BACKLOG.md`

Row ~line 68 (`| Wishlist | AUDIT | 5 — Shopping | 044-wishlist-audit |
issued | ...`): change `issued` → `merged`, preserve issues #534–#552, and
write a note covering:

- merge commit SHA and method;
- what shipped (one line per REQ);
- **deviations / confirmations**: (a) the spec's claim that Cart guards every
  action against a missing tenant header is **false** — Cart guards only
  `index`/`update`/`destroy`; Wishlist's own `index()` was used as the pattern
  source and Cart was left untouched for `045`; (b) `product_variants` has its
  **own** `tenant_id` column, so the check compares both `variant.tenant_id`
  and `variant.product.tenant_id`, not the product alone as
  spec/data-model/T007–T008 assumed; (c) the 404 is enforced in the service,
  not in `StoreWishlistItemRequest` — a FormRequest rule can only yield 422,
  which contradicts the clarified answer; (d) the typed
  `WishlistItemNotFoundException` catch had to be ordered above `store()`'s
  generic `catch (Exception)`, since it extends `RuntimeException`; (e) **new
  finding the spec missed** — a dead, uninitialized `protected ?int $tenantId;`
  property on the controller was removed; (f) the 422 message reuses
  `index()`'s existing generic key rather than introducing a Cart-style
  dedicated one, to avoid changing a shipping endpoint's response;
- explicit: tests written but not executed (human direction); no schema
  change; no Cart/Product edits; no repository interfaces; no packages; no
  Admin/Tenant/Vendor surface added;
- anything left open (`moveToCart()`'s non-transactional cart-insert +
  item-delete; inconsistent generic-exception status codes across
  `store`/`destroy`/`moveToCart`; the generic tenant-missing message; the
  lowercase `database/migrations` path; strict types absent from
  `routes/`/`config/`/migrations; back-in-stock ownership still undecided);
- branch `044-wishlist-audit`.

Append an **Implementation milestone** entry to the Tier checkpoint log
matching the shape of the `030`/`034`–`043` entries. Then mark the remaining
tasks `[X]` in `specs/044-wishlist-audit/tasks.md`.

---

## Definition of done

- [ ] REQ-044-001 … REQ-044-003 implemented per §2–§4 (tests written, not run)
- [ ] All four controller actions guard `$tenantId === null` and return the
      same 422 envelope; no action can reach `getOrCreateForUser()` with `null`
- [ ] A cross-tenant variant cannot be added (404 from the service, mapped by
      `store()`'s typed catch placed above the generic one)
- [ ] A legacy cross-tenant item is still listed with `is_available: false`
      and returns 422 on move-to-cart — never hidden, never moved
- [ ] Dead `protected ?int $tenantId;` property removed
- [ ] All three Provider files declare strict types; grep returns empty
- [ ] Idempotent add (200/201), the item cap, its transaction, and the
      move-to-cart flow are byte-for-byte unchanged in behavior
- [ ] No file under `Modules/Cart` or `Modules/Product` modified
- [ ] `documentation/modules/wishlist.md` matches reality per §6
- [ ] `Wishlist` testsuite registered in `phpunit.xml`; test files written per
      §7 with assertions re-read against the code
- [ ] No schema change, no packages, no repository interfaces, no ACL files,
      no test runner / migration / queue executed
- [ ] Pint clean on touched files; `prompt.md` uncommitted; unrelated WIP not
      mixed into Wishlist commits
- [ ] `044-wishlist-audit` merged and pushed to `master`
- [ ] `SPEC-KIT-BACKLOG.md` row `merged` with real SHA + deviations noted

## Stop conditions

Stop and ask the human if:

- they want the tenant check to use `variant.product.tenant_id` **only**, as
  the spec pack literally says, rather than both columns (§3.2) — default is
  both, because the direct column is index-backed and the product column
  catches reassignment drift;
- they want a dedicated `wishlist::app.wishlist.tenant-missing` lang key and
  `index()`'s 422 message changed to match Cart (§5.2) — default is to reuse
  `index()`'s existing key verbatim;
- they want Cart's identical missing-guard bug fixed here rather than in
  `045-cart-audit` (§5.1) — default is to leave Cart untouched;
- they want `moveToCart()`'s cart-insert + item-delete wrapped in a
  transaction (§5.3) — default is document-only, since it changes behavior;
- they consider the cross-tenant fix (§3) out of scope — default is to fix it,
  because merging a known Principle I breach is not acceptable; if they
  decline, stop rather than merging silently;
- `Modules/Cart`'s `CartServiceInterface` binding or `Modules/Product`'s
  `ProductVariant` shape has changed in `master`;
- a Cart-clean move-to-cart happy-path test cannot be written without touching
  `Modules/Cart` or seeding Inventory (§7) — skip the assertion and report it;
- unrelated dirty work cannot be isolated safely;
- any task appears to require a schema change, a new package, a Cart/Product
  edit, a repository interface, an ACL file, or running tests/migrations/
  queues (skip + confirm);
- GitHub auth/push is unavailable, or the merge would require destructive Git
  operations;
- a change would violate Constitution Principles I, II, or VII.

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary — the Principle I cross-tenant fix first,
   then the tenant-context 422 guards, then the controller hygiene
   (typed-catch ordering, dead property), then strict types, then docs and
   tests/phpunit;
3. Pint result only — state explicitly that tests were written but **not**
   run, and how each written assertion was verified by reading;
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. skipped/overridden items (every test/migration/queue execution step; T019
   issue creation; Cart/Product non-edits; schema non-changes; packages; the
   FormRequest-scoping approach rejected in favor of the service);
7. decisions taken on flagged ambiguities (both-column tenant check; generic
   422 message reuse; catch ordering);
8. remaining risks / observed-but-unfixed items (Cart's identical unguarded
   actions pending `045`; non-transactional move-to-cart; inconsistent
   generic-exception status codes; generic tenant-missing message; lowercase
   `database/migrations` path; strict types absent from routes/config/
   migrations; back-in-stock ownership undecided; anything new you find).
