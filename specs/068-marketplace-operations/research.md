# Research: MarketplaceOperations Module Implementation

## R1 — Confirming `vendor_product_auto_publish` already resolves open decision #1

**Decision**: A `ModerationQueueItem` is created only when the submitting
tenant's `tenant_settings.vendor_product_auto_publish` is falsy.

**Evidence**: `Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php`
already has `$table->unsignedTinyInteger('vendor_product_auto_publish')->default(0);`
— confirming per-tenant configurability already exists in real schema.

**Rationale**: The doc's own open question ("mandatory for all vendor
products or configurable per tenant?") is answered by the schema itself —
a real, already-migrated column exists specifically for this. Building a
second configuration mechanism would ignore existing, correct
infrastructure.

## R2 — Resolving open decision #2 via dependency reality

**Decision**: Dispute resolution always records the resolution
(`resolution_type`, note, resolver) immediately; the actual refund
execution resolves `RefundServiceInterface` lazily.

**Rationale**: `Refund` (052) is specced but not implemented in this
rollout. "Write refunds directly" is not a real option today regardless of
which answer the doc's open question implies — this spec's design is
forced toward record-then-lazily-execute, which happens to also be the
safer of the two options the doc poses (recording immediately, executing
once genuinely possible, rather than blocking the whole resolution on a
dependency that doesn't exist).

## R3 — Optimistic locking for double-resolution race

**Decision**: `ModerationQueueItem`/`MarketplaceDispute` status
transitions include an `updated_at`-based (or dedicated `version` column)
optimistic lock check — a transition only succeeds if the row's current
state matches what the request expected when it read it.

**Evidence**: The doc's own "Risks & edge cases" section explicitly names
this: "double-resolution race (optimistic lock on
`moderation_queue_items.status`)."

**Rationale**: Directly implements the doc's own named risk mitigation,
using the standard Laravel optimistic-locking pattern (conditional
`UPDATE ... WHERE id = ? AND updated_at = ?`, checking affected-row count).

## R4 — SLA breach idempotency

**Decision**: `CheckModerationSlaJob` only writes a new `SlaBreachLog` for
an item that doesn't already have one for its current `pending`/`escalated`
lifecycle — a repeated job run never double-logs the same breach.

**Rationale**: A daily/frequent scheduled job checking "is this item
overdue" needs to be idempotent by design — otherwise every run after the
first breach would create a duplicate log entry for the same still-overdue
item.

## R5 — Reference-only dispute/ticket relationship

**Decision**: `MarketplaceDispute` stores `ticket_id` (a reference) plus
dispute-specific fields (`resolution_type`, `resolved_at`, `resolved_by`)
— it does not copy the ticket's message thread.

**Rationale**: Per the doc's own listed open TODO ("how deeply should
`MarketplaceDispute` duplicate vs. reference `SupportTicket` data?") — a
reference-only design avoids data duplication and the drift risk of two
copies of the same conversation history diverging over time. `SupportTicket`
(062, already real and correctly tenant-scoped) remains the single source
of truth for the actual message thread.
