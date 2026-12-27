# Refund processing

## Allocation and settlement

Tenant refund preview and creation require `amount` as a positive decimal string with at most two fractional digits. Both accept `"00.01"` and return HTTP 422 with `errors.amount` for zero, including `"00"` and `"00.00"`. Preview writes nothing. Creation also requires an `idempotency_key`.

`RefundFundingRepositoryInterface` scopes the order, items, payment and refund totals by tenant. Invoice payments share a capture ceiling across sibling orders. When the payment has a frozen allocation, dispatch and settlement also check the refunded order's share under lock. A legacy payment without an invoice must name the refunded order. A failed gift card settlement leaves only the independently captured amount available for a cancellation refund.

`RefundSettlementRepositoryInterface` persists commands, lines, history, dispatch claims and events. A rejected write rolls back the current transaction. Gateway calls follow a committed dispatch claim. Retrying the same command reuses its payment legs. The source abandonment check reads failure evidence for every leg together.

`RefundReconciliationRepositoryInterface` limits candidate matches to the case tenant and payment. Conflicting provider and attempt references require review. For event-only cases, the checker uses the actual transition result to confirm late success. A rejected transition above the captured amount leaves the case open.

Run `php vendor/bin/phpunit Modules/Refund/Tests` in an isolated test environment to check rollback, cross-tenant totals, replay, provider evidence and shared payments.

## Refund reads

`RefundServiceInterface` resolves a refund within the current guard's scope. Buyer detail requires both the tenant and the owner of the order. The buyer resource omits gateway failures, settlement evidence and internal history. Buyers can search by order number and the reason shown on their refund. Private provider IDs and failure messages are excluded. Vendor reads keep their separate vendor and tenant filters. Vendor search matches the order number. Refund reasons, provider IDs and failure messages never participate. The optional creation date range includes the entire final day for date-only inputs and honors exact timestamps.

`RefundDetailReadInterface` prepares tenant responses after a lookup or a command. It checks the tenant of every returned leg before loading data. Creation and idempotent replay also check the order and batch all leg items in one query. Detail, settlement, verification and withdrawal add the order item snapshots and tenant history. Settlement loads these details after the proof cleanup block so a read failure cannot delete evidence for a committed settlement.

Run `php vendor/bin/phpunit Modules/Refund/Tests/Feature/RefundServiceTest.php` against an isolated testing database to check split payments, item query count, actor visibility and tenant boundaries.
