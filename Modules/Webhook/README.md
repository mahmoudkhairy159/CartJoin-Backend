# Webhooks

## Delivery reservations and history

Workers verify the endpoint and tenant before queuing an attempt. Reservation, attempt creation and replay state share one transaction. A rejected write prevents the HTTP call. History, replay completion and recovery match both tenant and delivery. Under the delivery lock the next sequence number uses the maximum for that delivery, matching its unique index even if older rows have inconsistent ownership.
