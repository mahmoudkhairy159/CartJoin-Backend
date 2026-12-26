# Refund reads

`RefundServiceInterface` resolves a refund within the current guard's scope. Buyer detail requires both the tenant and the owner of the order. The buyer resource omits gateway failures, settlement evidence and internal history. Buyers can search by order number and the reason shown on their refund. Private provider IDs and failure messages are excluded. Vendor reads keep their separate vendor and tenant filters. Vendor search matches the order number. Refund reasons, provider IDs and failure messages never participate. The optional creation date range includes the entire final day for date-only inputs and honors exact timestamps.

`RefundDetailReadInterface` prepares tenant responses after a lookup or a command. It checks the tenant of every returned leg before loading data. Creation and idempotent replay also check the order and batch all leg items in one query. Detail, settlement, verification and withdrawal add the order item snapshots and tenant history. Settlement loads these details after the proof cleanup block so a read failure cannot delete evidence for a committed settlement.

Run `php vendor/bin/phpunit Modules/Refund/Tests/Feature/RefundServiceTest.php` against an isolated testing database to check split payments, item query count, actor visibility and tenant boundaries.
