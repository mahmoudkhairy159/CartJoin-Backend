# Webhook Module (Outbound)

| Property | Value |
|---|---|
| Status | Implemented — P2 |
| Namespace | `Modules\Webhook` |
| Guards | `auth:admin-api`, `auth:tenant-api` |
| Route files | `admin-api.php`, `tenant-api.php` |

## Purpose

Webhook is the outbound integration boundary for tenant-owned ERP, CRM,
accounting, and automation consumers. A Tenant Admin subscribes a public HTTPS
endpoint to selected business events. The module creates an immutable delivery,
signs its exact JSON bytes, delivers it asynchronously, and records every
attempt.

This module is necessary and is intentionally separate from inbound payment and
carrier callbacks, which remain owned by Payment and Shipping. There is no User
API surface. Vendor-managed subscriptions remain Phase 2 and the Vendor route
file is intentionally empty.

## Actors and scope

| Actor | Capabilities | Scope |
|---|---|---|
| Tenant Admin | CRUD subscriptions, rotate secret, test, inspect deliveries, manually replay | Resolved authenticated tenant only |
| Platform Admin | Cross-tenant health monitoring, inspect deliveries, block/unblock destinations | Platform-wide |

`tenant_id` is never accepted from the request body. Every Tenant query is
repository-scoped, and wrong-tenant webhook or delivery identifiers return 404.
A platform block overrides tenant activation.

## V1 event catalog

- Orders: `order.placed`, `order.confirmed`, `order.status_changed`,
  `order.cancelled`, `order.delivered`
- Payments: `payment.succeeded`, `payment.failed`, `payment.refunded`
- Shipping: `shipment.dispatched`, `shipment.delivered`,
  `shipment.status_changed`
- Other: `inventory.low_stock`, `review.published`, `return.approved`,
  `return.refunded`, `user.registered`

Producer modules publish producer-owned events only after their transaction
commits. Webhook maps those events through explicit allowlists; model dumps,
credentials, internal comments, and unrestricted metadata are never serialized.
The unique `(tenant_webhook_id, event_key)` constraint makes delivery creation
idempotent.

## Delivery contract

The exact stored body is delivered and reused for every automatic or manual
attempt:

```json
{
  "id": "delivery-uuid",
  "event": "order.placed",
  "schema_version": 1,
  "occurred_at": "2026-08-06T12:00:00+00:00",
  "data": {}
}
```

Headers:

```text
X-Webhook-Event: order.placed
X-Webhook-Delivery-ID: {public UUID}
X-Webhook-Timestamp: {Unix timestamp}
X-Webhook-Signature: HMAC-SHA256(secret, timestamp + "." + exact_body)
```

The generated 256-bit secret is shown only on creation or rotation and stored
with Laravel's reversible encrypted cast, because HMAC delivery requires the
original key. Resources and logs never expose it.

## Delivery, retry, and containment

- Network delivery runs on the `default` queue with a 5-second connect timeout,
  15-second total timeout, no redirects, and an 8 KiB response-body cap.
- Any timeout, connection error, or non-2xx response fails the attempt.
- Policy is one initial attempt plus five jittered retries, based on 1 minute,
  5 minutes, 30 minutes, 2 hours, and 12 hours. Six failed automatic attempts
  produce `exhausted`; no seventh automatic attempt is scheduled.
- An authorized Tenant Admin may manually replay a failed or delivered delivery.
  The public UUID, timestamp, and exact payload bytes remain unchanged, and the
  actor/trigger is recorded in the attempt ledger.
- A successful delivery resets the subscription failure window. Continuous
  failure for three days disables the subscription once and queues a Tenant
  Admin notification.
- Platform Admin block/unblock is independent of automatic disablement.

### Durable dispatch and attempt recovery

Enqueueing `DeliverWebhookJob` happens after the delivery row commits, so a
queue-transport failure or a worker dying mid-flight must never strand a
delivery. Recovery is bounded and reuses the existing statuses only:

- **Initial dispatch durability.** Non-test deliveries are created already due
  (`next_retry_at = now()`); the after-commit enqueue claims the due marker by
  reserving the attempt. A lost initial enqueue therefore leaves the row PENDING
  and due with `attempt_count = 0` — no network attempt is consumed or
  fabricated. Test deliveries (`webhook.test`) stay fire-and-forget; the Tenant
  Admin can re-run the test endpoint or manually replay.
- **Due-dispatch recovery (sweeper phase A).** Every five minutes, per tenant,
  the sweeper claims deliveries that are PENDING/FAILED, below the six-attempt
  ceiling, due, and hold no open reserved attempt; it then enqueues a fresh
  automatic drive. Claiming clears the due marker and never increments
  `attempt_count`. If the enqueue itself fails, the row is kept due for the
  next sweep.
- **Abandoned-lease recovery (sweeper phase B).** A reserved attempt whose
  ledger row stays open longer than `WebhookEventCatalog::ATTEMPT_LEASE_SECONDS`
  (900s — well above the 20s network ceiling) is closed as abandoned. The
  delivery is then: re-scheduled if automatic attempts remain below the
  ceiling, marked `exhausted` (with `exhausted_at`) when the interrupted attempt
  was the sixth — never a seventh attempt —, or cancelled if the subscription
  is no longer deliverable. Manual/test triggers get ledger repair only.
- **Pre-network recheck.** Each reserved attempt re-checks the subscription
  under lock (`isDeliverable()`: active, not disabled, not platform-blocked)
  before any network I/O; undeliverable deliveries are marked `cancelled` with
  zero HTTP requests.
- Recovery logic lives in `WebhookRecoveryService` (Service→Repository→Model);
  delivery/attempt claims use explicit tenant predicates in the repositories,
  and jobs run under the delivery's tenant context.

## SSRF boundary

Subscriber URLs must use HTTPS on port 443 without embedded credentials. Every
DNS answer must be a public address. DNS is resolved again immediately before
each attempt, redirects are disabled, and the selected public address is pinned
with cURL `CURLOPT_RESOLVE` to prevent DNS rebinding between validation and
connection.

## Persistence

### `tenant_webhooks`

Stores tenant, URL, encrypted secret, event allowlist, active/disabled/block
state, rotation timestamp, failure window/counter, and last delivery health.

### `tenant_webhook_deliveries`

Stores tenant/subscription ownership, public UUID, deterministic event key,
event/schema/occurrence metadata, allowlisted data, immutable serialized body,
signature timestamp, integer status, bounded response/error details, automatic
and manual counts, retry timestamps, and delivery/exhaustion timestamps.

Statuses are integer-backed: `pending`, `delivered`, `failed`, `exhausted`, and
`cancelled`.

### `tenant_webhook_delivery_attempts`

Append-only attempt history containing tenant/delivery ownership, attempt
number, automatic/manual/test trigger, optional requesting actor, HTTP outcome,
bounded response/error, and start/completion timestamps.

## API endpoints

```text
# Tenant Admin — /api/tenant/v1
GET    /webhooks
POST   /webhooks
GET    /webhooks/{webhook}
PUT    /webhooks/{webhook}
DELETE /webhooks/{webhook}
POST   /webhooks/{webhook}/rotate-secret
POST   /webhooks/{webhook}/test
GET    /webhooks/{webhook}/deliveries
GET    /webhooks/{webhook}/deliveries/{delivery}
POST   /webhooks/{webhook}/deliveries/{delivery}/retry

# Platform Admin — /api/admin/v1
GET  /webhooks
GET  /webhooks/deliveries
GET  /webhooks/{webhook}/deliveries/{delivery}
POST /webhooks/{webhook}/block
POST /webhooks/{webhook}/unblock
```

## Permissions

Tenant ACL: `webhooks.show`, `webhooks.create`, `webhooks.update`,
`webhooks.destroy`, `webhooks.test`, `webhook-deliveries.show`, and
`webhook-deliveries.retry`.

Admin ACL: `webhook-deliveries.show`, `webhooks.block`, and
`webhooks.unblock`.

## Scheduling and dependencies

`RetryFailedWebhookDeliveriesJob` runs every five minutes on the `maintenance`
queue with overlap prevention. It runs `WebhookRecoveryService` (abandoned-lease
repair, then due-dispatch recovery) and applies the three-day disable rule.

Producer dependencies: Order, Payment, Refund, Shipping, Inventory, Review,
OrderReturn, and User. Framework dependencies: queue workers, Laravel HTTP
client/cURL, scheduler, and database encryption key.

Recovery scans use keyset batches of 100 deliveries rather than loading the full
backlog. Each recovery lock repeats the explicit owning-tenant predicate, including
when no ambient tenant context is initialized.

A duplicate worker cannot reserve a new attempt while an unfinished attempt exists.
An abandoned `webhook.test` attempt becomes FAILED with an explanatory error and
no automatic retry schedule, allowing an authorized explicit replay.

## Verification status

Durable recovery is covered by `Modules/Webhook/Tests/Feature/WebhookDurableRecoveryTest.php`
(14 feature tests against a real committed database, with after-commit enqueue
paths actually executed and queue-transport failures simulated at the queue
connection boundary) and `Modules/Webhook/Tests/Feature/WebhookTlsReceiverProofTest.php`
(real HTTP over TLS against a loopback receiver with a generated test CA:
503 → due retry → 2xx with byte-identical payload and verifiable signatures on
both requests). Unit coverage: event catalog, URL validator, signature contract.

## Tenancy Ownership (Feature 077)

Tenant webhooks and deliveries are `T`; delivery attempts are `P→T`. Delivery and retry jobs derive tenant identity from trusted persisted mappings.
