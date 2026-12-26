# Webhooks

## Delivery reservations and history

Workers verify the endpoint and tenant before queuing an attempt. Reservation, attempt creation and replay state share one transaction. A rejected write prevents the HTTP call. History, replay completion and recovery match both tenant and delivery. Under the delivery lock the next sequence number uses the maximum for that delivery, matching its unique index even if older rows have inconsistent ownership.

## Event and endpoint writes

The outbox reserves a tenant and event key in the caller's transaction. A rejected insert aborts the operation. A committed replay retains its original destination snapshot. Endpoint updates, secret rotation and publication status also require successful writes. [Recovery tests](Tests/Feature/WebhookDurableRecoveryTest.php) exercise rejection, retries and replay.

[Delivery persistence](App/Repositories/TenantWebhookDeliveryRepository.php) owns attempts, numbering and locked outcomes. The [retention job](App/Jobs/PruneWebhookDataJob.php) walks the [retention contract](App/Contracts/WebhookRetentionRepositoryInterface.php) in bounded batches, including disabled tenants.
