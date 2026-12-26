# Webhooks

## Endpoint validation

Creating a webhook requires a public HTTPS URL and at least one event. Updating a webhook can omit both fields. Omitting the URL leaves the destination unchanged and skips DNS resolution.

Both requests use the [same endpoint rules](App/Http/Requests/Tenant/Webhook/WebhookEndpointRequest.php). A rejected destination returns HTTP 422 with a translated reason in `errors.url`. An unexpected resolver failure returns the localized hostname resolution message. The warning records the exception type without the destination or resolver diagnostics. [Endpoint tests](Tests/Feature/WebhookEndpointValidationTest.php) cover both writes in English and Arabic using local DNS substitutes.

## Delivery reservations and history

Workers verify the endpoint and tenant before queuing an attempt. Reservation, attempt creation and replay state share one transaction. A rejected write prevents the HTTP call. History, replay completion and recovery match both tenant and delivery. Under the delivery lock the next sequence number uses the maximum for that delivery, matching its unique index even if older rows have inconsistent ownership.

## Event and endpoint writes

The outbox reserves a tenant and event key in the caller's transaction. A rejected insert aborts the operation. A committed replay retains its original destination snapshot. Endpoint updates, secret rotation and publication status also require successful writes. [Recovery tests](Tests/Feature/WebhookDurableRecoveryTest.php) exercise rejection, retries and replay.

[Delivery persistence](App/Repositories/TenantWebhookDeliveryRepository.php) owns attempts, numbering and locked outcomes. The [retention job](App/Jobs/PruneWebhookDataJob.php) walks the [retention contract](App/Contracts/WebhookRetentionRepositoryInterface.php) in bounded batches, including disabled tenants.
