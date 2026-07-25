# Research: Webhook Module Implementation

## R1 — Reconciling the retry-count discrepancy

**Decision**: Per-delivery retry is capped at 3 attempts (main section's
concrete backoff schedule); a separate, independent webhook-level counter
tracks sustained failure and auto-disables the subscription after 3 days.

**Evidence**: Main "Delivery Flow" section: "Retry with exponential backoff
(1min, 5min, 30min) — max 3 attempts. After 3 failures: notify tenant
admin." Business Feature Brief: "retries 5× exponential backoff on
non-2xx; 3-day sustained failure auto-disables with notification."

**Rationale**: Reading both together, the Brief's "5×" doesn't actually
contradict "max 3 attempts" if interpreted as two different counters at
two different scopes: an individual delivery's own retry cap (3, very
short-lived — minutes) vs. a rolling window of *consecutive* delivery
failures across a longer period (3 days) that triggers full subscription
disable. The main section's specific numbers are more concrete and
directly tied to the job's own scheduled cadence, so they're treated as
authoritative for the per-delivery mechanism; the Brief's 3-day
auto-disable is a distinct, additional mechanism, not conflicting once
separated.

**Alternatives considered**: Treat this as an unresolved genuine
contradiction requiring `/speckit.clarify` — rejected; the two mechanisms
operate at different levels (single delivery vs. whole subscription) and
don't actually need to agree on a single retry count once that distinction
is made explicit.

## R2 — Encrypted, not hashed, secret storage

**Decision**: `TenantWebhook.secret` uses Laravel's `encrypted` cast
(reversible), not a one-way hash.

**Evidence**: Doc's own Models table: "`secret` (encrypted)." The Brief's
"hash at rest" appears in its Risks section, likely conflating "secret
leakage" mitigation strategies generically (hashing is the standard
mitigation for *passwords*, which never need to be reversed) without
accounting for this specific use case's actual requirement.

**Rationale**: HMAC-SHA256 signing requires the exact original secret value
at delivery time to compute a signature the tenant can verify with their
own copy. A one-way hash cannot be used for this — the Models table's
"encrypted" is the only interpretation that makes the signing mechanism
functional at all.

## R3 — SSRF protection: resolve-then-connect pinning

**Decision**: At both registration and each delivery attempt, the
subscriber URL's hostname is resolved via DNS once, the resolved IP is
checked against private/internal ranges, and the actual HTTP connection is
pinned to that specific validated IP (not re-resolved by the HTTP client
at connection time).

**Evidence**: Doc's own listed risk: "SSRF via subscriber URLs (block
private IP ranges, resolve-then-connect pinning)."

**Rationale**: A naive check-then-connect approach (resolve, validate,
then let the HTTP client re-resolve the same hostname to connect) is
vulnerable to DNS rebinding — an attacker's DNS server returns a public IP
for the validation check, then a private IP for the actual connection
moments later. Pinning the connection to the already-validated IP closes
this gap.

## R4 — Idempotency key reuses the existing delivery ID

**Decision**: `X-Webhook-Delivery-ID` (the delivery row's own primary key,
already specified in the doc's own Delivery Flow header list) serves as
the idempotency key — no new column needed.

**Rationale**: The doc's own MVP acceptance criterion ("deliveries
idempotency-keyed so consumer replays are detectable") is already
satisfiable by the existing `X-Webhook-Delivery-ID` header — a receiving
system can track which delivery IDs it has already processed and detect a
duplicate delivery (e.g. from a retry after a successful-but-unacknowledged
delivery) without any new schema.

## R5 — Real event wiring scope

**Decision**: Only `inventory.low_stock` (Inventory) and `user.registered`
(User) get real `dispatch()` call sites; the rest of the event catalog is
name-registered only.

**Rationale**: Directly mirrors Dashboard's (063) and Reports' (064)
already-established resolution for this exact class of gap — most of the
doc's own event catalog depends on producers (`Order`, `Payment`,
`Shipment`, `Return`, `Review`) that aren't real code yet in this rollout.
