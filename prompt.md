# Inventory Module — Production-Readiness Review

**Scope**: `Modules/Inventory/` — migrations, models, `InventoryService`, controllers (Admin/Tenant/Vendor), form requests, filters, resources, job, listeners, config, routes, tests.
**Stack**: Laravel 12, PHP 8.1+, MySQL (single shared DB), PHPUnit/SQLite in-memory test env.
**Note on prior audit**: spec `049-inventory-audit` fixed the Vendor balance tenant-leak and dead fallback. It did **not** examine the Location CRUD, the reservation idempotency model, the movement sign convention, or the silent no-ops in confirm/release. Those are the substance of this review.

---

## Resolution log (applied this session)

All findings below were verified against the live source, fixed, and Pint-cleaned. Findings #1–#7 are **resolved in code**. #8 (test execution) remains pending the user's go-ahead to run the suite; #9–#13 are deferred (survivable at MVP scale).

| # | Status | Fix applied |
|---|--------|-------------|
| 1 + 2 | ✅ Fixed | `Tenant/InventoryLocationController.php` — added `index/show/destroy` delegating methods + `requireTenantOwnership()` (mirrors `Brand`); swapped non-existent `updateOneById()` → `updateOne()` + `handleShow()`; added `JsonResponse` return types. IDOR + 500s both closed. |
| 3 | ✅ Fixed | `InventoryService::reserve()` — added `lockForUpdate()` existence check for an ACTIVE reservation on the same `(referenceable_type, referenceable_id, variant_id)`, returns it if found. New migration `2026_08_03_200000_add_reservations_idempotency_index.php` drops the old `(referenceable_type, referenceable_id)` index in favor of composite `(referenceable_type, referenceable_id, status, variant_id)`. |
| 4 | ✅ Fixed | New `App/Exceptions/ReservationNotActiveException.php`. `confirmReservation()` now no-ops only on CONFIRMED (genuine idempotent revisit) and **throws** on RELEASED. `releaseReservation()` symmetric: no-op on RELEASED, throws on CONFIRMED. Interface docblocks updated. |
| 5 | ✅ Fixed | All movement writes now route through `InventoryMovementType::sign()`: `confirmReservation` OUT → negative; `transfer` OUT/IN → signed; `applyAdjustment` → `sign(abs(realDelta))`. Signed ledger convention is uniform; `SUM(quantity)` reconciles. |
| 6 | ✅ Fixed | `StoreInventoryLocationRequest` + `UpdateInventoryLocationRequest` — `tenant_branch_id` now validated with a tenant-scoped closure (`->where('tenant_id', $tenantId)`), matching the adjustment requests' variant-scoping pattern. |
| 7 | ✅ Fixed | `Tenant/InventoryAdjustmentController.php` — cross-tenant variant injection now returns **404** + `__('inventory::app.not-found')`, matching the Vendor equivalent and the constitution's anti-enumeration rule. |
| 8 | ⏳ Pending | Tests not run (requires user confirmation per AGENTS.md). When run, expect setup bugs (see #8 detail): `InventoryLocation` creation passes `name`/`type` as if direct columns (they're translatable / enum-cast), and `ReservationEngineTest` asserts `status === 'active'` against an enum-cast attribute. |
| 9–13 | 🕒 Deferred | Scalability/perf/doc-drift items; survivable at MVP scale. See findings table. |

### Contract change for downstream consumers (spec 050 — Order/checkout)

The reservation engine's public contract changed in this session. Any future consumer (`Modules/Order`, `Modules/Payment`) MUST account for:

1. **`reserve()` is now idempotent** on the referenceable. Calling it twice with the same `$referenceable` returns the same ACTIVE `InventoryReservation` instead of creating a second one. Order/checkout can safely retry on transient failure without double-reserving.
2. **`confirmReservation()` throws `ReservationNotActiveException`** if the reservation was released (e.g. by the expiry sweep) between payment success and the confirm call. The Order layer MUST catch this and either re-reserve + re-confirm, or fail the order explicitly — **do not** treat confirm as fire-and-forget.
3. **`releaseReservation()` throws `ReservationNotActiveException`** if called on a CONFIRMED reservation (its stock was already consumed). Cancel/refund flows MUST catch this.
4. **Movement `quantity` is now signed** (negative for OUT/TRANSFER_OUT/ADJUSTMENT_OUT). Ledger reconciliation `on_hand_delta == SUM(quantity)` now holds across all movement types.

---

## Findings summary (sorted by severity)

| # | Severity | Area | File:line | One-line finding |
|---|----------|------|-----------|------------------|
| 1 | **Critical** | Maintainability/Logic | `Tenant/InventoryLocationController.php` (whole class) + `routes/tenant-api.php:13-17` | Location `index`/`show`/`destroy` routes map to **undefined** controller methods; `update` calls `updateOneById()` which **does not exist** in `BaseService` (only `updateOne`). Four of five Location endpoints 500. |
| 2 | **Critical** | Security (IDOR/Principle I) | `Tenant/InventoryLocationController.php` + `BaseModule/.../CustomBaseRepository.php:54-58` | No `requireTenantOwnership()` guard (unlike sibling `Brand`); repo `getOneById`/`updateOne`/`deleteOne` are unscoped. Once #1 is wired up, any tenant admin can read/update/delete **another tenant's** location by ID. |
| 3 | **Critical** | Data integrity (retry) | `InventoryService.php:123-156` + migration `...200200...:16-27` | `reserve()` has **no idempotency**: no unique constraint on `(referenceable_type, referenceable_id, status)` and no "already-reserved?" check. A retried checkout/webhook creates a 2nd ACTIVE reservation → double-counted reserved stock. |
| 4 | **Critical** | Logic (silent failure) | `InventoryService.php:163-167` (`release`) and `175-179` (`confirm`) | Both methods silently `return;` on a non-active reservation. If an expiry job releases a reservation **between** payment success and `confirmReservation()`, the confirm no-ops with no signal → order "fulfilled" with **no `out` movement, no stock decrement**, caller none the wiser. |
| 5 | **High** | Data integrity | `InventoryService.php:196-203` vs `222-229` | Movement quantity **sign convention is inconsistent**: `confirmReservation` stores `+qty` for an `OUT` movement; `applyAdjustment` stores a **negative** `realDelta` for `ADJUSTMENT_OUT`. Any `SUM(quantity)` report/ledger reconciliation is wrong for one of the two. |
| 6 | **High** | Security (Principle I) | `Tenant/InventoryLocation/StoreInventoryLocationRequest.php:40` (and `Update...:37`) | `tenant_branch_id` validated with global `exists:tenant_branches,id` — **not scoped to the tenant**. A tenant admin can link a location to another tenant's branch (cross-tenant reference injection; same class of bug the adjustment controllers fixed for variants). |
| 7 | **High** | Security (Principle IV) | `Tenant/InventoryAdjustmentController.php:75` | Cross-tenant variant injection returns **403** with a hardcoded English string. Constitution mandates **404** (anti-enumeration) and `__('inventory::app.not-found')`. The Vendor equivalent was fixed to 404 in this very audit (§6.1); the Tenant one was missed. |
| 8 | **High** | Test coverage (Principle VII) | `tests/Feature/ReservationEngineTest.php`, `tests/Feature/VendorInventoryBalanceTest.php` | Both files were **written but never executed** (task notes: "hard override"). The anti-oversell engine has **zero verified coverage**. The written tests also contain setup bugs that would make them fail if run (see #8 detail). |
| 9 | **Medium** | Scalability | `InventoryServiceProvider.php:84-88` (`everyMinute`) + `InventoryService.php:276-291` | Single every-minute expiry job sweeps **all tenants** serially with no `withoutOverlapping()`. At multi-tenant scale runs overlap and re-process. |
| 10 | **Medium** | Performance | `InventoryService.php:115-121` | `getLowStockItems()` does an unbounded `->get()` (no pagination/chunking) on a computed `(on_hand - reserved)` predicate with no supporting index. |
| 11 | **Low** | Doc drift | `config/acl.php`, `routes/admin-api.php` vs `documentation/modules/inventory.md` | Doc advertises admin `movements.show`, `adjustments.create`, `export` and a `GET /api/admin/inventory/export` route; none exist in code. Admin surface only exposes `balances.index`. |
| 12 | **Low** | Maintainability | `resources/{Tenant,Admin,Vendor}/InventoryBalance/InventoryBalanceResource.php` | `is_low_stock` recomputed inline in 3 resources instead of delegating to the existing `InventoryBalance::isLowStock()` — duplicated predicate drift risk. |
| 13 | **Low** | Dead code | `EventServiceProvider.php` + `InventoryService.php` (event() calls) | `StockReserved`, `StockConfirmed`, `StockAdjusted` are fired but have **no listeners** registered. `NotifyLowStockThresholdReached` and `NotifyStockReleased` are TODO stubs. |

---

## Top findings in detail

### #1 + #2 — Location CRUD is both broken AND IDOR-vulnerable (Critical)

**Why it's wrong.** `InventoryLocationController` extends `BaseController` and defines only `store()` and `update()`. The tenant routes file (`routes/tenant-api.php:13-17`) registers `index`, `show`, `update`, `destroy`. `BaseController` provides only `protected handleIndex/handleShow/handleStore/handleUpdate/handleDestroy` — **not** public `index/show/destroy`. The sibling `Brand` controller (the documented pattern) explicitly declares `public function index/show/update/destroy` that delegate to the `handle*` methods **and** call `requireTenantOwnership($id)` first. Inventory's Location controller does neither. Worse, its `update()` calls `$this->getService()->updateOneById(...)` — but `BaseService` exposes `updateOne`, not `updateOneById` (confirmed: `updateOneById` does not exist anywhere in `Modules/` or `app/`).

**Failure scenario.**
- `GET /api/tenant/v1/inventory/locations` → `BadMethodCallException` (no `index` method) → 500.
- `PUT /api/tenant/v1/inventory/locations/{id}` → `BadMethodCallException: updateOneById` → 500.
- The moment someone "fixes" these by adding delegating methods **without** also copying `requireTenantOwnership` (the easy, tempting fix), Tenant A's admin sends `DELETE /api/tenant/v1/inventory/locations/{B's-location-id}`. `deleteOne` does `$this->model->findOrFail($id)` with no `tenant_id` clause (verified in `CustomBaseRepository::deleteOne`) → Tenant A deletes Tenant B's location → cascade-deletes Tenant B's balances/reservations/adjustments (all FK `cascadeOnDelete` on `location_id`).

**Fix.** Mirror `Brand` exactly — add the four delegating methods and a tenant-ownership guard. Replace the non-existent `updateOneById` call:

```php
// InventoryLocationController.php
protected function requireTenantOwnership(int $id): void
{
    $location = $this->inventoryLocationService->findOneById($id);
    if ((int) $location->tenant_id !== (int) Auth::guard('tenant-api')->user()->tenant_id) {
        throw new \Exception(__('basemodule::app.not-found'));
    }
}

public function index(Request $request): JsonResponse
{
    return $this->handleIndex($request);
}

public function show(int $id): JsonResponse
{
    try {
        $this->requireTenantOwnership($id);
        return $this->handleShow($id);
    } catch (\Exception $e) {
        return $this->handleNotFoundException($e);
    }
}

public function update(UpdateInventoryLocationRequest $request, int $id)
{
    try {
        $this->requireTenantOwnership($id);
        $location = $this->getService()->updateOne($id, $request->validated()); // updateOne, not updateOneById
        return $this->successResponse(new ($this->resourceClass())($location));
    } catch (\Exception $e) {
        return $this->handleNotFoundException($e);
    }
}

public function destroy(int $id): JsonResponse
{
    try {
        $this->requireTenantOwnership($id);
        return $this->handleDestroy($id);
    } catch (\Exception $e) {
        return $this->handleNotFoundException($e);
    }
}
```

Note `indexFilters` already correctly injects `tenantId`, so **listing** is scoped; it's single-record read/write/delete that's unguarded.

**Cost of not fixing.** Today: four 500s on a documented endpoint set. After a naive fix: silent cross-tenant destruction of stock data with cascading deletes. Either way, the Location surface cannot ship.

---

### #3 — `reserve()` is not idempotent on retry (Critical)

**Why it's wrong.** The atomic `UPDATE ... WHERE (on_hand - reserved) >= ?` correctly prevents oversell **within a single call**, but there is nothing tying a reservation to its business `referenceable` (cart/order) as unique. The migration has only a non-unique `INDEX(referenceable_type, reference_id)` (`...200200...:27`). `reserve()` unconditionally inserts a new `InventoryReservation` row every time it's called with the same referenceable.

**Failure scenario.**
1. Checkout calls `reserve(variant=5, qty=2, referenceable=$cart)`. `reserved` = 2. Reservation row R1 created, status ACTIVE.
2. The payment webhook delivery fails network-side and the queue retries, OR the frontend double-clicks "Place Order", OR `DB::transaction` commits the reservation but the response is lost and the client retries.
3. `reserve(variant=5, qty=2, referenceable=$cart)` runs again. `(on_hand - reserved)` is still ≥ 2 (assuming stock allows). `reserved` = 4. Reservation R2 created, ACTIVE.
4. The order is paid once, `confirmReservation` is called once (on R1) → `reserved` drops to 2, `on_hand` drops by 2. **R2 stays ACTIVE** until its TTL expires (up to 15 min by default), needlessly blocking 2 units of real stock. Worse: if the caller never confirms/releases R2, the nightly sweep eventually frees it — but in the window, available stock is undercounted and genuine buyers see "out of stock."

**Fix.** Two layers:
1. **Idempotency check in `reserve()`** — before the UPDATE, look up an existing ACTIVE reservation for this referenceable and return it if found:

```php
// inside reserve(), at the top of the transaction
$existing = InventoryReservation::where('referenceable_type', $referenceable->getMorphClass())
    ->where('referenceable_id', $referenceable->getKey())
    ->where('status', InventoryReservationStatus::ACTIVE)
    ->where('variant_id', $variantId)
    ->lockForUpdate()
    ->first();
if ($existing) {
    return $existing; // idempotent: same referenceable → same reservation
}
```
2. **Index to support the lookup** (MySQL has no partial unique indexes; use a composite non-unique index and rely on the `lockForUpdate` + existence check above as the guard):

```php
// migration
$table->index(['referenceable_type', 'referenceable_id', 'status']); // supports the lookup
```
The `lockForUpdate` + existence check is the pragmatic guard and matches the codebase's existing pessimistic-lock style. The doc itself flags idempotency as a concern — this is the concrete answer.

**Cost of not fixing.** Oversell is prevented but **stock-thrash + phantom stock-outs** on every retried checkout/webhook. For the platform's core anti-oversell path this is reputation-critical.

---

### #4 — `confirmReservation` / `releaseReservation` silently no-op (Critical)

**Why it's wrong.** Both methods early-`return;` when the reservation isn't ACTIVE, with **no return value, no exception, no event**. The caller has no way to distinguish "I confirmed and stock moved" from "I did nothing because someone else already released it."

**Failure scenario (the dangerous one).**
1. Checkout reserves stock for an order. Reservation R is ACTIVE, TTL = 15 min.
2. Payment succeeds at minute 14:30.
3. At minute 15:00, the expiry job fires (every minute) and runs `releaseReservation(R)` → R is now RELEASED, `reserved` decremented.
4. The order module, on payment success callback, calls `confirmReservation(R)`. The method locks R, sees `status !== ACTIVE`, **returns silently**. No `out` movement written, `on_hand` not decremented, `StockConfirmed` never fired, no exception.
5. The order is marked "paid/fulfilled" in the Order module. Inventory shows the goods as still on hand (they were never decremented) and reserved stock was returned to available. The customer is charged for goods the warehouse still thinks it owns — stock drift begins on day one.

**Fix.** Stop swallowing the inactive case. Either throw (preferred — let the caller decide), or return a status the caller must check:

```php
public function confirmReservation(InventoryReservation $reservation): void
{
    DB::transaction(function () use ($reservation) {
        $locked = InventoryReservation::lockForUpdate()->findOrFail($reservation->id);

        if ($locked->status->isConfirmed()) {
            return; // genuinely idempotent re-confirm — safe no-op
        }

        if (! $locked->status->isActive()) {
            // Released/expired/cancelled — the caller MUST know. Throwing forces
            // the Order/Payment layer to handle the race instead of silently
            // treating a non-confirm as a success.
            throw new \Modules\Inventory\App\Exceptions\ReservationNotActiveException($locked);
        }
        // ... existing decrement + movement + CONFIRMED transition ...
    });
}
```
The same treatment for `releaseReservation` (returning a bool, or distinguishing "already released" from "released just now"). Symmetric for `applyAdjustment`'s `isApplied()` early return — though there idempotency is the *intent*, so a bool return suffices.

**Cost of not fixing.** Silent, undetectable ledger drift at exactly the moment the system is under payment/queue race pressure — the worst possible failure mode for an inventory ledger.

---

### #5 — Movement quantity sign is inconsistent (High)

**Why it's wrong.** Two places write OUT-type movements with opposite sign conventions:
- `confirmReservation` (`InventoryService.php:222`): `'quantity' => $locked->quantity` → a **positive** integer for an `OUT` movement.
- `applyAdjustment` (`InventoryService.php:196-203`): `$realDelta = $after - $before` (negative when stock leaves), then `'quantity' => $realDelta` → a **negative** integer for an `ADJUSTMENT_OUT`.

The `InventoryMovementType::sign()` helper exists precisely to normalize this, but **neither call site uses it**.

**Failure scenario.** A reporting query `SELECT SUM(quantity) FROM inventory_movements WHERE variant_id = ? AND tenant_id = ?` (the exact "balance == SUM(movements)" reconciliation the doc's Risks section calls for) produces a wrong number, because `OUT` movements contribute +5 while `ADJUSTMENT_OUT` movements contribute −3. The ledger can never reconcile against `on_hand`. The audit log, which is supposed to be the source of truth, internally contradicts itself.

**Fix.** Pick one convention and apply it everywhere via the enum helper that already exists. Append-only audit logs conventionally store the **signed** delta:

```php
// confirmReservation
InventoryMovement::create([
    // ...
    'type' => InventoryMovementType::OUT,
    'quantity' => InventoryMovementType::OUT->sign($locked->quantity), // → negative
    // ...
]);

// applyAdjustment already stores a signed $realDelta — leave as-is, just delete
// the unused sign() helper if you go the other way, OR normalize both to positive
// and rely on `type` for direction. Either is fine; pick one.
```
The decision is arbitrary; the inconsistency is not.

**Cost of not fixing.** Every downstream report, reconciliation job, and financial audit built on `inventory_movements` will be wrong. KPIs in the doc ("shrinkage per adjustment reason") become uncomputable.

---

### #6 — `tenant_branch_id` cross-tenant reference injection (High)

**Why it's wrong.** `StoreInventoryLocationRequest.php:40` and `Update...:37`:
```php
'tenant_branch_id' => ['nullable', 'integer', 'exists:tenant_branches,id'],
```
This validates existence **globally**, not within the tenant. The adjustment controllers got this right for variants (a closure scoping `->where('tenant_id', $tenantId)`); the location requests did not.

**Failure scenario.** Tenant A's admin creates a location with `tenant_branch_id` = Tenant B's branch ID (obtained by guesswork or leaked). The location is now soft-linked to another tenant's branch. Any future report/join that traverses `inventory_locations.tenant_branch_id → tenant_branches` leaks Tenant B's branch identity into Tenant A's data, and any branch-scoped stock logic (Phase 2) would mis-attribute stock.

**Fix.** Same closure pattern the adjustment request uses:

```php
'tenant_branch_id' => [
    'nullable', 'integer',
    function (string $attribute, mixed $value, Closure $fail) use ($tenantId) {
        if ($value === null) { return; }
        $exists = DB::table('tenant_branches')
            ->where('id', $value)
            ->where('tenant_id', $tenantId)
            ->exists();
        if (! $exists) { $fail('The selected branch does not belong to this tenant.'); }
    },
],
```

**Cost of not fixing.** A Principle I leak the constitution calls absolute. Low blast radius today (branch stock is Phase 2), but the hole is open now.

---

### #7 — Tenant adjustment returns 403, not 404 (High — consistency + constitution)

**Why it's wrong.** `Tenant/InventoryAdjustmentController.php:75`:
```php
return $this->errorResponse('One or more variants do not belong to this tenant.', 403);
```
Constitution: cross-tenant resource access returns **404, never 403** (anti-enumeration). The Vendor equivalent was corrected to 404 + `__('inventory::app.not-found')` in this same audit pass (the unlisted §6.1 finding). The Tenant controller's identical check was not touched. A tenant admin probing variant IDs can distinguish "exists in my tenant" (200/201) from "exists in another tenant" (403) — exactly the enumeration the rule forbids.

**Fix.**
```php
if ($ownedCount !== $variantIds->count()) {
    return $this->errorResponse(__('inventory::app.not-found'), 404);
}
```

**Cost of not fixing.** Tenant-scoped enumeration of which variant IDs exist anywhere on the platform.

---

### #8 — Zero executed test coverage; written tests have setup bugs (High)

**Why it's wrong.** The 049 tasks.md states both test files were written under a "hard override" and **not executed**. So the platform's core anti-oversell mechanism has no verified coverage (Constitution Principle VII). Reading the tests, they would also fail if run:
- `ReservationEngineTest::setUp` and `VendorInventoryBalanceTest::createLocationAndBalance` create `InventoryLocation` with `'name' => 'Test Warehouse'`, but `InventoryLocation` uses `Astrotomic\Translatable` (`$translatedAttributes = ['name']`); `name` is **not** a direct column and won't be mass-assigned this way. The location is created with no translation.
- Same calls pass `'type' => 'warehouse'` (string), but the column is `unsignedTinyInteger` with an `InventoryLocationType` enum cast — the string won't round-trip cleanly through the int-backed enum.
- `ReservationEngineTest::test_…` asserts `$res1->status === 'active'` (string) but `status` is cast to the `InventoryReservationStatus` **enum**, so `$res1->status` is an enum instance, not `'active'`. Assertion fails.

**Fix.** Run the suite (you said not to without confirmation — so this is a "do this first" item for you, not me): `php artisan test Modules/Inventory/tests/Feature`. Then fix the factories to use the translation API (`->translateOrNew('en')->name = ...` or a factory), pass enum values (`InventoryLocationType::WAREHOUSE->value`), and assert against enum cases (`InventoryReservationStatus::ACTIVE`). Add coverage for #3 (retry idempotency), #4 (confirm-after-release race), #5 (movement sign).

**Cost of not fixing.** The reservation engine is the one component in the platform that absolutely cannot regress silently. Right now it can.

---

### #9 — Expiry sweep scales poorly (Medium)

Every-minute `ReleaseExpiredReservationsJob` (`InventoryServiceProvider.php:84-88`) calls `releaseExpiredReservations()`, which `chunkById(200, ...)`s across **every tenant's** expired reservations in a single job. No `withoutOverlapping()`; at multi-tenant scale a slow minute's job overlaps the next. Fix: scope the sweep per-tenant or add `->withoutOverlapping()`, and consider `->onQueue('maintenance')` per the AGENTS.md named-queue convention (currently uses default).

### #10 — `getLowStockItems()` unbounded (Medium)

`InventoryService.php:115-121` does `->get()` over all low-stock rows for a tenant with no limit. Add `->limit(...)` or paginate; the computed `(on_hand - reserved) <= low_stock_threshold` predicate has no index and will scan.

---

## Missing context

- **No consumer of `reserve()`/`confirmReservation()`/`releaseReservation()` exists yet** (`grep` of `Modules/Cart`, `Modules/Order`, `Modules/Pricing` for `InventoryServiceInterface` returned nothing). Findings #3 and #4 are therefore **latent** — they will bite the moment Order/checkout (spec 050, Tier 7) wires up. Worth fixing now, before the consumer encodes the broken contract.
- `Modules/Product` was not attached — I could not verify how/whether `initBalance()` is actually called on variant creation (the doc claims it is). If it isn't, every first `reserve()` auto-creates a zero balance, which works, but the "init on create" contract is unverified.
- `Tenant` / `TenantVendor` / `VendorAdmin` / `VendorRole` factory/seed state assumptions in the tests were not verified against current schemas.

## Deliberate non-findings (do not re-litigate)

- **`available` is a derived accessor, not a stored column.** The doc's schema table still lists it as a column; that's documentation drift (already flagged in 049), **not** a code defect. The code is correct.
- **No FK on `variant_id` (soft ref).** Consistent with the platform-wide pattern; intentional, documented. Deleting a variant orphans rows — by design, so stock history survives product deletion.
- **`getDefaultLocation()` auto-creates a "Default Warehouse".** Side-effecty but documented and idempotent (deterministic `DEFAULT-{tenantId}` code + `23000` catch for the concurrent-create race). Correct.
- **`reserve()` uses `DB::raw('reserved + '.(int) $qty)`.** The `(int)` cast makes the interpolation injection-safe; this is not a raw-SQL vulnerability. Acceptable.
- **`chunkById` on the expiry sweep.** Correctly chosen over `chunk()` — `chunkById` is safe against the mutating result set (status flips to RELEASED mid-sweep) because it pages by `id`, not offset.
- **`GREATEST(reserved - qty, 0)` floor in `releaseReservation`.** Correct defense against the theoretical "reserved already lower than qty" race. The zero-floor is the right call.
- **Admin `InventoryBalanceController` is unscoped by tenant (cross-tenant view).** Correct — Platform Admin is genuinely cross-tenant by design; `currentGuardIsAdmin()` returns null tenant deliberately.

## Do this first (ordered)

1. **Run the two test files** (`php artisan test Modules/Inventory/tests/Feature`) — with your confirmation. They are the cheapest way to expose #5, #8, and the setup bugs in one shot, and Principle VII is currently at zero.
2. **Fix #1 + #2 together** (Location CRUD + tenant-ownership). Wire the four delegating methods, swap `updateOneById` → `updateOne`, and copy `requireTenantOwnership` from `Brand`. This unblocks the entire Location surface and closes the IDOR before it ships.
3. **Fix #4 (silent no-ops in confirm/release).** One new exception class, three early-return sites changed. Smallest change that prevents the worst failure mode (silent ledger drift under payment race).
4. **Fix #3 (reserve idempotency)** — the `lockForUpdate` + existence check in `reserve()` before the UPDATE. This must land **before** Order/checkout (spec 050) encodes the non-idempotent contract.
5. **Fix #5 (movement sign) + #6 (branch_id scoping) + #7 (403→404)** as a single "convention correctness" commit — they're each 1–3 lines and they remove three classes of future bug at once.

Items #9–#13 are real but survivable at MVP scale; sequence them after the five above.
