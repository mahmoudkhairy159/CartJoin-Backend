# Webhook Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Operations & Platform (Tier 9, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 069
> **Module**: `Modules/Webhook/`

## Overview

Webhook manages tenant-configured *outbound* webhooks — tenants register
HTTP endpoints and subscribe to business events; when a domain event fires,
the system posts a signed JSON payload to each registered endpoint and
tracks delivery status with retry support. This is the final module in
Tier 9.

## Problem / Current State

`Modules/Webhook/` has real `TenantWebhook`/`TenantWebhookDelivery` models
and migrations matching the doc's schema exactly, plus filters — but no
Contracts/Services/Repositories/ACL exist. The only wired controller (User
guard) is a default Laravel resource-stub `apiResource` route, despite the
doc's own "Guards" header listing only `admin-api`/`tenant-api` — no
`user-api` at all. This stray route/stub is removed, matching the pattern
already established this session. Vendor Admin is explicitly marked
"(Phase 2)" in the doc's own Actors table — `vendor-api.php`'s empty state
is confirmed correct, not a gap (unlike an earlier tenant-setting design, where
Vendor was real MVP scope).

**Minor doc-internal inconsistency, resolved.** The main "Delivery Flow"
section specifies a concrete retry schedule (1min/5min/30min backoff, max 3
attempts per delivery). The Business Feature Brief separately states
"retries 5× exponential backoff" and, independently, "3-day sustained
failure auto-disables." Read together, these describe two different
mechanisms at different levels, not a genuine contradiction: per-delivery
retry is capped at 3 attempts (the main section's specific, authoritative
numbers), while a separate webhook-level failure counter tracks consecutive
delivery failures and auto-disables the *entire* `TenantWebhook`
subscription once failures span 3 days — a distinct, higher-level
threshold. This spec builds both mechanisms as described, resolving the
apparent "3 vs 5" mismatch as two different counters, not one.

**Secret storage clarified.** The doc's Models table states `secret
(encrypted)`; the Brief separately says "hash at rest." This spec treats
the Models table as authoritative: the secret must be *reversibly
encrypted* (Laravel's `encrypted` cast), never one-way hashed — a hash
cannot be used to recompute an HMAC-SHA256 signature at delivery time, so
"hash at rest" would make the entire signing mechanism non-functional.

**Dependency reality.** The doc's own "Supported Outbound Events" list
(`order.*`, `payment.*`, `shipment.*`, `return.*`, `review.published`)
mostly depends on `Order`/`Payment`/`Shipment`/`Return`/`Review` producers
that are either specced-but-not-implemented or not yet reached in this
rollout. Only `inventory.low_stock` (`Inventory`, real) and
`user.registered` (`User`, real) have real firing producers today. This
spec builds the full generic dispatch/delivery/retry/signing/auto-disable
infrastructure — usable by any future real event producer without further
Webhook-side changes — but wires actual `dispatch()` call sites only into
these two currently-real producers, mirroring Dashboard's (063) and
Reports' (064) already-established resolution for the same class of gap.
The rest of the event catalog is registered by name (tenants can subscribe
to it now) but has no real trigger yet.

## Outcome

`Modules/Webhook` gains a full Contract/Service/Repository stack across
Admin/Tenant surfaces (no Vendor/User surface, both confirmed correctly
out of scope); HMAC-SHA256 payload signing with an encrypted, reversible
secret; SSRF-protected subscriber URL validation; per-delivery retry with
backoff (max 3 attempts) and per-webhook auto-disable after 3 days of
sustained failure; idempotency-keyed deliveries via the existing delivery
ID (no new column needed); and real dispatch wiring for the two
currently-real event producers.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `tenant-api` | Subscription CRUD (URL, events, secret rotation), delivery log | Own tenant |
| Platform Admin | `admin-api` | Global delivery health, abuse blocklist | All tenants |

Vendor Admin is explicitly Phase 2 — not built in this pass. User has no
capability at all — the existing stray route/stub is removed.

## User Stories

- As a **Tenant Admin**, I want to subscribe my ERP's endpoint to `inventory.low_stock`, so that my external system is notified without polling.
- As a **Tenant Admin**, I want a failed delivery retried automatically with backoff, so that a brief outage on my end doesn't require me to manually resend anything.
- As a **Tenant Admin**, I want my webhook automatically disabled after sustained failure, so that a permanently broken endpoint doesn't retry forever and pollute my delivery log.
- As a **Platform Admin**, I want a subscriber URL that resolves to a private IP address to be rejected, so that the platform can't be used as an SSRF vector against internal infrastructure.

## Functional Requirements

### Signed Delivery

**REQ-069-001**: `WebhookDispatcherServiceInterface::dispatch(string $eventType, array $payload, int $tenantId): void` finds every `active` `TenantWebhook` for the tenant subscribed to `$eventType`, creates a `pending` `TenantWebhookDelivery` for each, and queues `DeliverWebhookJob` (queue: `default`, per the doc), which POSTs the payload with `X-Webhook-Event`, `X-Webhook-Delivery-ID` (the delivery's own row id, serving as the idempotency key per the doc's own MVP acceptance criterion — no new column needed), and `X-Webhook-Signature` (HMAC-SHA256 of the payload using the webhook's own reversibly-encrypted secret).
- Acceptance: A registered webhook subscribed to the fired event type receives a POST with a correctly-computed HMAC signature the tenant can verify with their own copy of the secret; the delivery ID in the header is stable and unique per delivery, allowing the receiving system to detect a duplicate delivery.

### Per-Delivery Retry

**REQ-069-002**: A non-2xx response marks the delivery `failed`, increments `attempt_count`, and schedules `next_retry_at` per the doc's own backoff schedule (1min, 5min, 30min); after 3 total attempts, the delivery stays `failed` permanently (no further automatic retry for that specific delivery, though it remains manually retryable via the doc's own `POST .../retry` endpoint).
- Acceptance: A delivery that fails 3 times is never automatically retried a 4th time; it remains visible in the delivery log as `failed` and can still be manually retried on demand.

### Per-Webhook Auto-Disable

**REQ-069-003**: A `TenantWebhook` with sustained delivery failure spanning 3 days (tracked independently of any single delivery's own 3-attempt cap) is automatically set `is_active = false`, and the Tenant Admin is notified.
- Acceptance: A webhook whose every delivery attempt has failed continuously for 3 days is disabled and the tenant admin receives a notification; a webhook with intermittent successes within that window is never disabled.

### SSRF Protection

**REQ-069-004**: A subscriber URL is validated at registration time (and re-validated before each delivery attempt) to reject private/internal IP ranges (RFC 1918, loopback, link-local) — resolved via DNS then the resolved IP is what's actually connected to (resolve-then-connect pinning), preventing a DNS-rebinding bypass.
- Acceptance: Registering a webhook URL that resolves to `127.0.0.1`, `10.0.0.0/8`, `192.168.0.0/16`, or `169.254.0.0/16` is rejected; a URL that initially resolves to a public IP but is rebound to a private IP between validation and delivery is still blocked at delivery time (the connection targets the pinned, validated IP, not a freshly-re-resolved one).

### Real Event Wiring (Currently-Real Producers Only)

**REQ-069-005**: `dispatch('inventory.low_stock', ...)` is called from `Inventory`'s existing low-stock threshold check; `dispatch('user.registered', ...)` is called from `User`'s existing registration flow. Every other event in the doc's "Supported Outbound Events" list is registered as a valid subscription target (so a Tenant Admin can create a subscription for it now) but has no real trigger call site in this pass.
- Acceptance: A tenant subscribed to `inventory.low_stock` or `user.registered` receives real deliveries when those events genuinely occur; a tenant subscribed to `order.placed` (not yet wired) never receives a delivery, since `Order` doesn't fire it yet — this is expected, not a bug, per Clarifications.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| A `User`-guard `apiResource` route + stub controller exists despite the doc's own "Guards" header never listing `user-api` at all | Scope/doc mismatch | Low |
| Main section's concrete retry schedule (3 attempts) vs. Brief's "5×" wording | `documentation/modules/webhook.md` internal inconsistency | Resolved — two distinct mechanisms (per-delivery cap vs. per-webhook auto-disable), not a real conflict |
| Models table's "encrypted" vs. Brief's "hash at rest" for the shared secret | `documentation/modules/webhook.md` internal inconsistency | Resolved — encrypted (reversible) is correct and necessary for HMAC signing; "hash" is imprecise wording |
| No `TenantWebhookDeliveryStatus` backed enum exists despite the migration defining an exact 3-value enum set | Constitution Principle III | Medium |

## Success Criteria

- Every delivered payload's HMAC signature is verifiable by the receiving tenant using their own secret copy.
- No delivery is automatically retried more than 3 times.
- A webhook with 3 days of continuous failure is always auto-disabled with a notification; one with any success in that window never is.
- No webhook URL resolving to a private/internal IP address can ever be registered or delivered to.

## Tenant Isolation Rules

- `tenant_webhooks`/`tenant_webhook_deliveries` are tenant-scoped via
  `tenant_id`, always resolved from context, never the request body.
- Every delivered payload is built from the firing module's own
  tenant-scoped data — this spec doesn't introduce a new leak vector, but
  relies on each real event's own payload builder (`Inventory`'s,
  `User`'s) already being correctly tenant-scoped, per the doc's own
  "payloads never include other tenants' data" rule.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `TenantWebhook` | A tenant's registered outbound webhook subscription | Yes |
| `TenantWebhookDelivery` | A single delivery attempt (or retry) of an event to a webhook | Yes (via parent) |

## Reference Modules

- `Dashboard` (`063-dashboard`) / `Reports` (`064-reports`) — the "build the generic infrastructure, wire only currently-real producers" resolution pattern this spec applies to its own event catalog.

## Documentation Sources

- `documentation/modules/webhook.md`
- `.specify/memory/constitution.md`
- `specs/063-dashboard/spec.md` / `specs/064-reports/spec.md` (the dependency-reality resolution pattern this spec reuses)

## Edge Cases

- A webhook's `events` json array subscribes to an event name that is not
  yet real (e.g. `order.placed`) — accepted at registration time (the
  subscription itself is valid), simply never triggers a delivery until
  `Order` is implemented and wired.
- A delivery's HTTP response takes longer than a configured timeout — treated
  as a failure (same retry/backoff path as a non-2xx response), never left
  hanging indefinitely.

## Assumptions

- Payload versioning strategy (doc's own listed open decision) is deferred
  — this MVP ships a single, unversioned payload shape per event type; a
  versioning scheme can be added later without breaking this spec's
  delivery/signing mechanism.
- The event catalog for v1 (doc's own listed open decision, "orders,
  payments, stock?") is resolved by dependency reality itself (see
  Dependency Reality) rather than a separate product decision — only
  currently-real producers get real dispatch wiring.

## Dependencies

- **Requires**: `Inventory` (already real, supplies the `inventory.low_stock` trigger), `User` (already real, supplies the `user.registered` trigger).
- **Enables**: Once `Order`/`Payment`/`Shipment`/`Return`/`Review` are implemented, their own modules can call `dispatch()` for their respective events without any change to this spec's own infrastructure.

## Out of Scope

- Wiring `dispatch()` into `Order`/`Payment`/`Shipment`/`Return`/`Review`'s event flows — none of those producers are real/implemented yet in this rollout.
- Payload versioning — doc's own listed open decision, deferred.
- Vendor Admin subscriptions — explicitly Phase 2 per the doc's own Actors table.
- An abuse-blocklist management UI for Platform Admin (doc's own mention of "abuse blocklist") beyond the basic cross-tenant delivery-health read endpoint — a smaller follow-up.

## Clarifications

_(none — both doc-internal inconsistencies were resolved directly by
reading the two sections together and recognizing they describe distinct
mechanisms, not a genuine open question requiring `/speckit.clarify`)_
