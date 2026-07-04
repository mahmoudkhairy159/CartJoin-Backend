# Quickstart — Wishlist Module (018)

**Date**: 2026-07-04

A runnable validation guide proving the feature works end-to-end. Implementation
bodies live in `tasks.md`; this is the validation checklist.

See: [spec.md](./spec.md) · [data-model.md](./data-model.md) ·
[contracts/api-contracts.md](./contracts/api-contracts.md).

---

## Prerequisites

1. Platform running: `php artisan serve` (or `composer dev`).
2. DB migrated + seeded: `php artisan migrate --graceful && php artisan db:seed`.
3. A seeded `Tenant` (id known, e.g. `7`) and a `User` with a JWT for the
   `user-api` guard.
4. At least one active `ProductVariant` (e.g. `id 552`) whose `Product` is
   active — used as the add target.
5. A second inactive/deleted variant — used to prove the "unavailable" badge.
6. The FlashSale module enabled (it already is).

> **Cart caveat**: move-to-cart (scenario 5) requires a concrete
> `CartServiceInterface` binding. Until the Cart module ships one, that scenario
> is expected to fail at container resolution — which is the **correct,
> documented** behavior for this feature. The other scenarios are fully
> runnable today.

---

## Setup commands

```bash
composer install
php artisan migrate --graceful
php artisan db:seed
php artisan serve          # or: composer dev
```

Acquire a user JWT (via the existing Auth module login flow for `user-api`),
then export:

```bash
export TOKEN="<userJwt>"
export TENANT="7"
export VARIANT="552"
```

---

## Validation scenarios

### Scenario 1 — List returns an empty wishlist (no prior create)

```bash
curl -s -X GET http://localhost:8000/api/user/v1/wishlist \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT"
```
**Expect**: `200`, `success:true`, `data.items: []` (or an auto-created empty
wishlist). No 404 — empty list is valid.

---

### Scenario 2 — Add an item (first add → 201)

```bash
curl -s -X POST http://localhost:8000/api/user/v1/wishlist/items \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT" \
  -H "Content-Type: application/json" \
  -d "{\"variant_id\": $VARIANT}"
```
**Expect**: `201`, `data.variant_id == $VARIANT`, `data.is_available == true`.

---

### Scenario 3 — Idempotent re-add (same variant → 200, no duplicate)

Repeat Scenario 2's request.
**Expect**: `200` (not 422), still exactly one row for the variant. Verify:

```bash
curl -s -X GET http://localhost:8000/api/user/v1/wishlist \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT"
```
**Expect**: `data.items_count == 1`, the variant appears once.

---

### Scenario 4 — Unavailable badge

Add a variant whose `Product` or `ProductVariant` is inactive (or use a
hard-deleted variant id that still has a wishlist row).
**Expect on list**: the item is present with `"is_available": false`. It is
**not** silently dropped.

---

### Scenario 5 — Move to cart (qty = 1)

```bash
curl -s -X POST http://localhost:8000/api/user/v1/wishlist/items/$VARIANT/move-to-cart \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: $TENANT"
```
**Expect (with Cart binding present)**: `200`, message "Item moved to cart.",
and the item is **gone** from the next list call.
**Expect (without Cart binding — current state)**: container resolution error
(documented; not a bug). The item **stays** in the wishlist.

---

### Scenario 6 — Tenant isolation (cross-tenant → 404)

Using the same user JWT but a **different** `X-Tenant-Id`:
```bash
curl -s -X GET http://localhost:8000/api/user/v1/wishlist \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-Id: 999"
```
**Expect**: a separate, independent (likely empty) wishlist for tenant 999 —
never the items saved under tenant 7. Deleting tenant-7's item via tenant-999's
header must return **404**.

---

### Scenario 7 — Item cap (default 200)

Set a low cap to make this testable without 200 inserts — in `.env`:
`WISHLIST_MAX_ITEMS=2`, restart, add 2 distinct variants, then attempt a 3rd:
**Expect**: `422`, message "Wishlist item limit reached." Reset to default
afterward.

---

### Scenario 8 — FlashSale event wiring (the piggyback fix)

```bash
php artisan tinker
>>> $fs = Modules\FlashSale\App\Models\FlashSale::factory()->create(['status' => \Modules\FlashSale\App\Enums\FlashSaleStatus::ACTIVE]);
>>> event(new \Modules\FlashSale\App\Events\FlashSaleEnded($fs));
```
**Expect**: no "Class not found" error; `BustFlashSaleEndedCache` handles it.
Verify the stray `Modules/FlashSale/App/Listener/` (singular) directory is gone.

---

## Done criteria

- [ ] Scenarios 1–4, 6, 7 pass (core Wishlist, isolation, cap, badge).
- [ ] Scenario 5 either succeeds (with a Cart binding) or fails with the
      documented container-resolution error (item preserved).
- [ ] Scenario 8 confirms the FlashSale listener resolves and the stray dir is removed.
- [ ] `php artisan test` (once feature tests are added in `tasks.md`) is green.
- [ ] `./vendor/bin/pint` reports no style violations on touched files.
