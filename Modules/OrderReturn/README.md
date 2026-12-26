# Order returns

Eligibility uses delivery evidence from Shipping. The legacy order history applies only when no packing manifest exists. The return window starts from each delivered batch. A single grouped query counts units already claimed within this store and order. Pending or approved requests reserve the requested units. Finalized returns reserve the units actually received.

Intake locks the order before the matching return and checks each inspected item against the original order and variant. The receipt, parcel timestamp and status history must persist in the same transaction. A rejected write leaves the previous state intact and the same receipt key can be retried. Restocking uses the explicitly selected active location or the single location supported by confirmed reservations.

Refund recovery matches both the refund command and its payment legs to the tenant and original order. The Refund module owns allocation and settlement. Exchange and restock reuse the checked intake lines.

Run `php vendor/bin/phpunit Modules/OrderReturn/Tests` in an isolated test environment for ownership, transaction rollback, replay, restocking and refund checks.
