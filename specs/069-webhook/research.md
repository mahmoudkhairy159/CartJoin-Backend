# Research: Outbound Tenant Webhooks

## R1 — Keep and implement the module

**Decision**: Webhook is necessary.

**Rationale**: `documentation/modules/webhook.md` assigns a distinct P2 business
outcome—tenant ERP/CRM/accounting integrations—to outbound delivery. Payment and
ShippingProvider handle the opposite direction and cannot replace it. Removing the
module would remove an explicit business capability and would not simplify inbound
webhook ownership.

**Alternatives considered**: Remove Webhook and let every commerce module call tenant
URLs directly. Rejected because it duplicates signing/retry/security policy and
couples domain transactions to integration transport.

## R2 — Retry policy

**Decision**: One initial attempt plus five automatic retries. Delays are 1 minute,
5 minutes, 30 minutes, 2 hours, and 12 hours, with bounded random jitter.

**Rationale**: The Business Feature Brief explicitly defines the MVP as “retries 5×
exponential backoff” and is the newer product-level statement. The older detailed
flow's three-attempt sentence is documentation drift, not a different counter.
Three-day auto-disable remains a subscription-level health rule independent of one
delivery's retry count.

**Alternatives considered**: Three total attempts (old flow); five total attempts;
unbounded queue retries. Rejected because they either miss the MVP acceptance or
create ambiguous/unbounded behavior.

## R3 — Secret lifecycle

**Decision**: Generate 32 random bytes, return the encoded secret only on creation or
rotation, and store it with Laravel's reversible encrypted cast.

**Rationale**: Outbound HMAC generation requires the original key. A one-way hash
cannot sign later payloads. Encryption at rest plus show-once API behavior meets the
actual leakage risk while preserving function.

**Alternatives considered**: One-way hash (non-functional for signing); tenant-supplied
secret (weaker entropy and accidental request logging); plaintext (unacceptable).

## R4 — Signature and immutable payload

**Decision**: Serialize a v1 envelope once, persist exact bytes in `payload_body`, and
sign `"{unix_timestamp}.{payload_body}"` with HMAC-SHA256. Send the hex digest in
`X-Webhook-Signature`, timestamp separately, and preserve both payload body and public
delivery UUID across retries.

**Rationale**: Timestamp binding prevents signature transplantation; persisting exact
bytes avoids JSON re-encoding differences; UUIDs avoid exposing sequential database
volume and give consumers a stable dedupe key.

**Alternatives considered**: Sign only decoded/re-encoded JSON; expose numeric row ID;
create a new delivery row per retry. Rejected for signature instability, information
leakage, or broken replay detection.

## R5 — Event idempotency

**Decision**: Each adapter derives a deterministic `event_key` from the producer type,
record identity, terminal/transition identity, and committed timestamp/history key.
The database enforces uniqueness on `(tenant_webhook_id, event_key)`.

**Rationale**: Existing producer events do not share a UUID contract. A deterministic
key provides at-most-one delivery per subscription without modifying every event
class. The outbound public delivery UUID remains separate.

**Alternatives considered**: Random event IDs (cannot dedupe producer replay); global
unique key (would suppress different subscriptions); no constraint (race-prone).

## R6 — SSRF boundary

**Decision**: Allow HTTPS, port 443, no URL credentials, and no redirects. Resolve all
addresses, reject the URL if any result is not globally routable, then keep the
original hostname in the URL while pinning cURL with `CURLOPT_RESOLVE` to the selected
validated address. Repeat for every attempt.

**Rationale**: Keeping the hostname preserves TLS SNI/certificate validation while
pinning prevents a second resolver lookup from enabling DNS rebinding. Rejecting any
mixed public/private answer avoids address-selection ambiguity.

**Alternatives considered**: Validate then let the client resolve again; replace the
URL hostname with an IP; follow redirects. Rejected for DNS rebinding, TLS mismatch,
or redirect-based SSRF.

## R7 — Delivery state and attempt history

**Decision**: Replace the native string enum with integer-backed
`TenantWebhookDeliveryStatus`; retain one delivery row per event/subscription and add
an append-only `tenant_webhook_delivery_attempts` row per network attempt. Automatic
attempt count remains on the delivery for efficient scheduling; manual replay is
recorded separately and does not reopen automatic retries.

**Rationale**: Project rules forbid database-native enums and require tiny integers.
An attempt table is necessary to truthfully record every attempt while preserving the
stable delivery identity.

**Alternatives considered**: Overwrite the last response only (loses history); new
delivery per attempt (breaks idempotency); string status (violates conventions).

## R8 — Producer integration

**Decision**: Webhook listens to producer-owned events. Existing Order, Payment,
Refund, and Inventory events are reused. Missing committed signals are added to their
own modules: OrderPlaced dispatch, ShipmentStatusChanged, ReviewPublished,
ReturnStatusChanged, and UserRegistered. `WebhookEventSerializer` converts events to
catalog names and explicit allowlisted data.

**Rationale**: The old feature pack's dependency premise is stale. Listening keeps
producers independent of Webhook and avoids direct service calls scattered through
commerce code. Producer-owned events also serve future consumers.

**Alternatives considered**: Wire only Inventory/User (stale); inject Webhook into
every producer service (coupled); Eloquent observers inside Webhook for foreign models
(hidden cross-module behavior).

## R9 — Sustained failure and notification

**Decision**: Store `failure_started_at` and `consecutive_failures` on the
subscription. Every successful delivery clears both. A failure starts/increments the
window; the scheduled sweep disables active, unblocked subscriptions once the window
is at least three days and sends one database notification to tenant administrators.

**Rationale**: Persisted health state makes the rule deterministic and cheap to
schedule. A dedicated `disabled_at` prevents duplicate notifications.

**Alternatives considered**: Infer from delivery rows every run (expensive and
ambiguous); disable after one exhausted delivery (does not represent three days).

## R10 — Platform blocking

**Decision**: Block/unblock a specific subscription using `blocked_at`,
`blocked_by_admin_id`, and `block_reason`. Tenant activation is refused while blocked.

**Rationale**: This satisfies the documented abuse-control capability with an
attributable action and without inventing a global domain/IP policy language in v1.

**Alternatives considered**: Separate global URL-pattern blocklist. Deferred because
matching semantics, precedence, and tenant appeals are not specified.

## R11 — Diagnostics and response handling

**Decision**: Do not persist request headers or secrets. Store status code, exception
class/message stripped to a bounded string, and at most 8 KiB of response body. Use a
5-second connect timeout, 15-second total timeout, and do not retry inside the HTTP
client.

**Rationale**: Application-level attempts remain observable and deterministic while
remote responses cannot cause unbounded storage or secret leakage.

## R12 — API surfaces and permissions

**Decision**: Tenant permissions are `webhooks.show`, `webhooks.create`,
`webhooks.update`, `webhooks.destroy`, `webhooks.test`,
`webhook-deliveries.show`, and `webhook-deliveries.retry`. Admin permissions are
`webhook-deliveries.show`, `webhooks.block`, and `webhooks.unblock`.

**Rationale**: One action per middleware entry follows the repository ACL convention
better than the old broad `webhooks.manage` key. User has no surface; Vendor remains
Phase 2.
