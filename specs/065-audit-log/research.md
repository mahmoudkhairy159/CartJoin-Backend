# Research: AuditLog Module Implementation

## R1 — Scoping to the mechanism, not the retrofit

**Decision**: Build `record()`, the `Auditable` trait, the read surface, and
the purge job — do not modify Product, Order, Inventory, Payment, Coupon,
Shipping, Tenant, OrderReturn, or Review in this spec.

**Rationale**: Retrofitting 9 separate modules (each needing its own model
changes, testing, and review) is a fundamentally different, much larger
scope of work than implementing the shared mechanism itself. This rollout
already has a direct precedent in `055-base-module-audit`: the shared
`CustomBaseRepository::createOne/updateOne/deleteOne` fix was scoped to the
one shared class, not to auditing every module that uses it for
correctness. The same reasoning applies here — build the tool, don't wield
it across the whole codebase in the same pass.

**Alternatives considered**: Retrofit at least one or two "flagship"
modules (e.g. Order, Payment) to demonstrate the trait in use — rejected;
those two modules aren't even implemented yet in this rollout (specced
only), so there's nothing real to retrofit them onto anyway.

## R2 — Async recording

**Decision**: `record()` dispatches a queued `RecordAuditLogJob` rather than
writing synchronously.

**Evidence**: The doc's own MVP acceptance criterion: "writes are async
(queue) but loss-alarmed."

**Rationale**: Audit logging must never slow down or fail the business
operation that triggered it (e.g. a price update shouldn't fail because the
audit-log table has a lock contention issue). Capturing request-context
fields (IP, user agent, URL) *before* queueing avoids losing that context
once the job runs in a different (queue worker) request lifecycle.

## R3 — Field-level redaction as a global denylist

**Decision**: A configurable list of field names (`password`, `token`,
`secret`, etc.) is stripped from `old_values`/`new_values` before storage,
applied globally rather than per-model.

**Rationale**: Matches the doc's own listed risk ("PII in old/new payloads
(field-level redaction registry)") with the simplest MVP-adequate
mechanism. A more granular per-model registry is a legitimate future
refinement but isn't required to close the confirmed gap (no redaction
mechanism exists at all today).

**Alternatives considered**: A per-model redaction registry configured at
the `Auditable` trait's adoption site — rejected as premature, since no
module adopts the trait in this pass anyway (see R1); a global denylist is
sufficient until a real per-model need arises.

## R4 — Archival destination configurability

**Decision**: `PurgeAuditLogsJob`'s archive-before-delete step writes to
Laravel's configured default filesystem disk (`config('filesystems.default')`),
not hardcoded to S3.

**Rationale**: The doc mentions S3 specifically, but nothing in this
codebase's existing config confirms S3 credentials are set up. Hardcoding
an S3 dependency into a scheduled job would make the job fail in any
environment without S3 configured. Using the app's own default disk keeps
the job functional out of the box, with S3 usable simply by configuring it
as the default disk — no code change needed either way.

## R5 — Retention window default

**Decision**: 2 years, per the doc's own stated default, configurable via
`config('auditlog.retention_years', 2)`.

**Rationale**: Directly matches the doc; the doc's own open decision
("retention length per category?") is left unresolved — this MVP applies
one uniform retention window, not per-category windows, since no category
distinction exists in the schema today (`event` type isn't a retention
category).
