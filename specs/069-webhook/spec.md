# Webhook Module — Outbound Tenant Integrations

> **Status**: Approved
> **Spec Type**: IMPLEMENT
> **Phase**: Operations & Platform (Tier 9)
> **Feature ID**: 069
> **Module**: `Modules/Webhook/`

## Overview

Webhook lets a tenant connect its storefront to external ERP, CRM, accounting,
warehouse, and automation systems without polling. Tenant administrators choose
business events and an HTTPS endpoint; the platform sends a tenant-scoped,
versioned, signed payload and records every delivery, retry, and administrative
action.

This module owns only **outbound tenant webhooks**. Inbound payment and carrier
callbacks remain owned by Payment and ShippingProvider.

## Problem / Current State

`Modules/Webhook/` is a scaffold with two tables and models, empty Admin/Tenant
routes, and an unrelated User resource stub. It cannot create or safely manage a
subscription, publish an event, sign a payload, retry a failure, notify a tenant,
or provide delivery-health visibility. The existing feature pack is also stale:
it assumes Order, Payment, Refund, Shipping, Review, and OrderReturn are not real,
although those modules now exist and several already publish usable domain events.

Without this feature, every tenant integration requires bespoke coupling or
polling and the documented P2 integration capability is unmet. Webhook is therefore
necessary and must be implemented; removal is not justified.

## Outcome

Tenant administrators can securely manage outbound subscriptions and inspect or
retry their own deliveries. Platform administrators can monitor failures and
block abusive subscriptions. All documented v1 commerce events are emitted from
real domain transitions, serialized through tenant-safe allowlists, signed with a
per-subscription secret, delivered asynchronously, and retried predictably without
creating cross-tenant or SSRF exposure.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `tenant-api` | Subscription CRUD, secret rotation, test delivery, delivery log, manual replay | Own tenant only |
| Platform Admin | `admin-api` | Cross-tenant delivery health, inspect subscription health, block/unblock abusive subscriptions | All tenants |
| Vendor Admin | `vendor-api` | None in v1; vendor-scoped subscriptions remain Phase 2 | Not applicable |
| Customer/User | `user-api` | None | Not applicable |

## User Stories

### US1 — Manage a secure subscription (P1)

As a **Tenant Admin**, I want to register an integration endpoint and choose its
events so that my external system receives only the notifications I requested.

- Given a valid public HTTPS endpoint and allowed event names, creation returns a
  secret exactly once and the subscription is visible only inside that tenant.
- Given another tenant's subscription identifier, every read or mutation returns
  404 without revealing that the record exists.
- Rotating the secret returns a new value once; later deliveries use the new secret
  and no API response ever reveals the stored value again.

### US2 — Receive signed, versioned business events (P1)

As a **Tenant Admin**, I want each delivery to be authentic, replay-detectable,
and schema-versioned so that my integration can safely process it.

- Each delivery carries a stable delivery identifier, event name, schema version,
  occurrence time, tenant-safe event data, and a signature verifiable with the
  subscription secret.
- A retry reuses the same delivery identifier and exact payload bytes.
- A domain transition creates at most one delivery per matching subscription.

### US3 — Recover from transient failures (P1)

As a **Tenant Admin**, I want failed deliveries retried automatically and manually
replayable so that brief outages do not lose business events.

- A timeout, connection error, or non-2xx response follows the retry policy.
- The initial attempt may be followed by at most five automatic retries with
  exponential backoff and jitter; no seventh automatic attempt occurs.
- An authorized manual replay uses the same delivery identifier and payload, is
  audit-visible, and cannot target another tenant's delivery.

### US4 — Contain unsafe or persistently broken endpoints (P1)

As a **Platform Operator**, I want internal-network destinations and sustained
failure contained so that outbound delivery cannot become an SSRF or retry-storm
vector.

- Private, loopback, link-local, multicast, reserved, non-HTTP(S), credentialed,
  and non-standard-port destinations are rejected at registration and again before
  every connection.
- DNS resolution is pinned for the connection, so DNS rebinding cannot redirect a
  validated public hostname to an internal address.
- A subscription with uninterrupted failed deliveries spanning three days is
  disabled and its tenant administrators are notified; any successful delivery
  resets the sustained-failure window.
- A Platform Admin can block or unblock an abusive subscription with a recorded
  reason; a blocked subscription cannot be reactivated by its tenant.

### US5 — Monitor delivery health (P2)

As a **Tenant Admin or Platform Admin**, I want filterable delivery history and
health information so that I can diagnose integration failures.

- Tenant results contain only the authenticated tenant's subscriptions and
  deliveries; Platform Admin results may span tenants.
- Logs expose bounded response diagnostics, attempt counts, timestamps, and the
  next retry time, but never subscription secrets or authorization credentials.

## Functional Requirements

### Subscription Lifecycle

**REQ-069-001**: The platform MUST let a Tenant Admin create, list, read, update,
deactivate, delete, test, and rotate the secret of subscriptions belonging to the
authenticated tenant.
- Acceptance: All lifecycle actions work for the owner tenant and return 404 for a
  wrong-tenant identifier; `tenant_id` supplied by a client is ignored or rejected.

**REQ-069-002**: A subscription MUST accept only supported v1 event names and a
public HTTPS destination. The secret MUST be generated by the platform, displayed
only on creation/rotation, protected at rest, and omitted from all later responses
and logs.
- Acceptance: Invalid event names, insecure destinations, and internal destinations
  fail validation; no list/detail/delivery response contains the secret.

### Event Catalog and Payload Safety

**REQ-069-003**: The v1 catalog MUST support:
`order.placed`, `order.confirmed`, `order.status_changed`, `order.cancelled`,
`order.delivered`, `payment.succeeded`, `payment.failed`, `payment.refunded`,
`shipment.dispatched`, `shipment.delivered`, `shipment.status_changed`,
`inventory.low_stock`, `review.published`, `return.approved`, `return.refunded`,
and `user.registered`.
- Acceptance: Each event is emitted from its real committed domain transition and
  a subscription receives only selected event names.

**REQ-069-004**: Every event MUST be serialized through an explicit event-specific
allowlist and scoped to the event's tenant. Payloads MUST NOT contain credentials,
internal notes, payment secrets, unrelated vendor/customer data, or records from a
different tenant.
- Acceptance: Security review of every v1 payload shows only documented fields;
  cross-tenant fixtures never appear in a delivery.

**REQ-069-005**: Every payload MUST use a stable v1 envelope containing a public
delivery identifier, event name, schema version `1`, occurrence timestamp, and
event data. The exact serialized bytes MUST remain unchanged across retries.
- Acceptance: A consumer can deduplicate all retries by delivery identifier and
  parse all v1 event types through the same envelope.

### Signed Asynchronous Delivery

**REQ-069-006**: Matching subscriptions MUST receive asynchronous HTTP POST
deliveries with `X-Webhook-Event`, `X-Webhook-Delivery-ID`,
`X-Webhook-Timestamp`, and `X-Webhook-Signature` headers. The signature MUST cover
the timestamp and exact payload bytes using the subscription's current secret.
- Acceptance: A consumer independently verifies a genuine delivery; changing the
  timestamp or any payload byte causes verification to fail.

**REQ-069-007**: Event publication MUST be transaction-safe and idempotent. A
rolled-back business transaction creates no delivery, while one committed domain
event creates at most one delivery per matching subscription.
- Acceptance: Replaying the same producer event identity does not create duplicate
  delivery rows for the same subscription.

### Failure Handling

**REQ-069-008**: Each failed delivery MUST record a bounded diagnostic and follow
the automatic policy of one initial attempt plus at most five retries with
exponential delays of approximately 1 minute, 5 minutes, 30 minutes, 2 hours, and
12 hours, each jittered to avoid synchronized retry storms.
- Acceptance: Six failed attempts exhaust automatic delivery; a seventh is never
  scheduled, and a 2xx response at any point marks the delivery delivered.

**REQ-069-009**: An authorized Tenant Admin MUST be able to manually replay an
owned failed or delivered delivery. Manual replay MUST preserve the delivery
identifier and payload, re-run destination safety validation, and record who
requested it.
- Acceptance: Manual replay is visible in delivery history and cannot bypass
  tenant isolation, block status, or SSRF checks.

**REQ-069-010**: Continuous delivery failure spanning three days MUST deactivate
the subscription and notify its tenant administrators. Any success resets the
failure window. Exhausting one delivery alone MUST NOT fabricate three days of
failure.
- Acceptance: Time-controlled verification demonstrates disablement only after the
  three-day continuous window and confirms notification and reset behavior.

### Administration and Observability

**REQ-069-011**: Tenant Admins MUST have tenant-scoped, filterable subscription and
delivery views. Platform Admins MUST have cross-tenant delivery-health views and
the ability to block/unblock a subscription with a reason.
- Acceptance: Permission checks are enforced on every endpoint; tenant requests are
  force-scoped, and block/unblock actions are attributable.

**REQ-069-012**: Delivery diagnostics MUST be bounded and safe: response bodies are
truncated, secrets and sensitive headers are never stored, failures are logged with
delivery/tenant identifiers, and retry/disable counts are measurable.
- Acceptance: Oversized or sensitive remote responses cannot expand storage without
  limit or expose configured secrets through APIs or application logs.

## Success Criteria

- 100% of supported event deliveries use the versioned envelope and verifiable
  signature, and every retry preserves the same delivery identifier and bytes.
- 100% of tenant reads and mutations are force-scoped; wrong-tenant identifiers
  return 404.
- No private, loopback, link-local, reserved, or DNS-rebound destination reaches the
  HTTP client.
- No delivery exceeds five automatic retries after its initial attempt.
- Every subscription failing continuously for three days is disabled and notified;
  every intervening success resets the window.
- Domain transactions are not delayed by outbound network calls.

## Tenant Isolation Rules

- `tenant_webhooks` and `tenant_webhook_deliveries` are owned by exactly one tenant.
- Tenant identity comes from authenticated/resolved context or the trusted producer
  event, never from request payloads or subscriber-controlled content.
- Repository methods centralize tenant filters; wrong-tenant access returns 404.
- Event serializers load only already-scoped records and expose explicit allowlists.
- Vendor-scoped outbound subscriptions are not part of v1; no partial vendor surface
  may ship.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|---|---|---|
| `TenantWebhook` | Subscription, event selection, protected secret, health/block state | Yes |
| `TenantWebhookDelivery` | Immutable event envelope plus mutable attempt/result state | Yes |
| `WebhookEventCatalog` | Canonical v1 event names and payload serializers | By event |

## Reference Modules

- `ShippingProvider` — signed webhook boundary and HTTP integration patterns.
- `Payment` — idempotent queued webhook/event processing and sensitive diagnostics.
- `AuditLog` — recent Admin/Tenant service/repository scoping and API conventions.
- `Inventory`, `Order`, `Payment`, `Refund` — existing producer-owned domain events.

## Documentation Sources

- `documentation/modules/webhook.md`
- `documentation/business-rules.md`
- `documentation/api-reference.md`
- `documentation/architecture.md`
- `documentation/multitenancy.md`
- `documentation/planning/10-events-jobs-queues.md`
- `documentation/planning/21-platform-operations.md`
- `.specify/memory/constitution.md`

## Edge Cases

- DNS returns multiple addresses and any candidate is non-public: reject the
  destination rather than choosing a convenient public address.
- A hostname changes between attempts: resolve and validate again, then pin that
  attempt's connection to the validated address.
- A remote endpoint returns a redirect: do not follow it automatically; redirects
  could bypass destination validation.
- A subscription is rotated, deactivated, blocked, or deleted while a delivery is
  queued: the worker rechecks current state before connecting and records a safe
  terminal result when delivery is no longer allowed.
- A timeout occurs after the consumer accepted the payload: the later retry uses the
  same delivery identifier so the consumer can deduplicate it.
- An event commits while no subscription matches: no delivery row is created.

## Assumptions

- The Business Feature Brief is the newer product-level authority for retry count;
  v1 therefore uses five retries after the initial attempt. The earlier 3-attempt
  flow in `documentation/modules/webhook.md` must be corrected as documentation
  drift, not reinterpreted as another counter.
- Secrets are reversibly encrypted at rest because outbound signing requires the
  original secret. The brief's phrase “hash at rest” is corrected to “protect at
  rest”; one-way hashing would make HMAC delivery impossible.
- V1 supports HTTPS on port 443 only. Local HTTP exceptions, arbitrary ports, and
  redirects are excluded because they weaken the SSRF boundary.
- Payload schema version `1` is selected now to avoid an unversioned public contract;
  future incompatible shapes use a new version without changing historical rows.

## Dependencies

- **Requires**: Core, Tenant, Notification, Order, Payment, Refund, Shipping,
  Inventory, Review, OrderReturn, and User domain models/events.
- **Enables**: Tenant ERP/CRM/accounting/warehouse integrations and future
  dual-scoped vendor subscriptions.

## Out of Scope

- Inbound payment or carrier webhooks.
- Vendor Admin subscriptions (Phase 2).
- Arbitrary custom event names or tenant-authored payload templates.
- Payload schema versions beyond v1.
- Following HTTP redirects or allowing private-network destinations.

## Clarifications

### Session 2026-08-06

- No user question was required: live-code inspection disproved the old dependency
  premise, and the newer MVP brief resolves retry behavior to five retries after
  the initial attempt.
- “Hash at rest” is normalized to protected, reversible encryption because the
  signing secret must be recovered to compute outbound HMAC signatures.
- The open payload-versioning decision is resolved to an explicit v1 envelope to
  prevent an unversioned external contract.
