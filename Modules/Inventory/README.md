# Inventory

Inventory owns stock by store, variant and location. Orders, returns and product creation use `InventoryServiceInterface`. Checkout reads use `CheckoutStockReadInterface`. Keep reservations, balances and movements together because a single transaction must reconcile all three.

## Persistence and locking

`InventoryServiceProvider` binds the service and repository contracts. Services decide eligibility, transaction boundaries, replay behavior and events. Repositories apply scope, acquire locks and write the ledger.

| Operation | Invariants |
| --- | --- |
| Reserve | Require a positive quantity. Reuse the active hold for the same store, owner and variant. A conditional increment succeeds only when `on_hand - reserved` covers the request. |
| Confirm | Lock the hold by store and ID. Decrement both counters in one guarded update. Record one negative sale movement. Repeating a completed confirmation has no effect. |
| Release | For an order hold, lock the store and order before locking the reservation and rechecking its owner. Preserve stock with physical handoff evidence. The expiry worker also leaves held flash allocations alone. |
| Compensate | The caller holds the order lock and establishes that the goods did not ship. Lock the confirmed reservation, replay a prior operation key or credit at most the remaining units at the original location. The receipt, balance and positive movement commit together. |
| Restock | Record a positive return movement. OrderReturn owns replay protection for physical returns. |
| Adjust | Check store or vendor variant ownership and branch access. Lock the adjustment and each balance before recording its actual before and after quantities. A recount floors stock at zero and emits a single adjustment event on first application. |
| Transfer | Lock the tenant and recheck the active, unrestricted tenant administrator and permission before looking up the request key. Debit only available stock, credit the destination, write opposite movements and record the audit entry together. |

## Tenant API

The tenant inventory prefix is `/api/tenant/v1/inventory`. Location, balance and adjustment detail routes accept numeric IDs. Location codes are unique within a store and branches must belong to that store. Duplicate codes and foreign branches return localized field errors with HTTP 422. Omitting the Arabic location name retains it. Sending `name.ar` as null removes that translation. Locations with stock or order history cannot be deleted.

`POST /transfers` accepts `variant_id`, `from_location_id`, `to_location_id`, positive `quantity` and a UUID `idempotency_key`. Retrying the same payload returns the original receipt. Changing the payload for that key or moving reserved stock returns HTTP 409. A location or variant outside the store returns HTTP 404.

## Regression coverage

Run `Modules/Inventory/Tests` in the isolated test environment. `ReservationEngineTest` checks tenant scope, replay, compensation limits, expiry and stock conservation. `InventoryWorkspaceEndpointsTest` covers guard permissions, location translations, branch access, transfer receipts and vendor adjustments. For changes to reservation transitions, also run `OrderStatusTransitionTest`, `TestPaymentAdapterTest`, `ReturnRestockTest` and `FlashSaleCheckoutAllocationTest`.
