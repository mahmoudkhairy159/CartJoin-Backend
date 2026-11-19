# Recorded order operations report wire

Development implementation contract, definition_version1. This is not a live deployment or complete acceptance claim. Planning authority: [planning34](../planning/34-order-operations-performance.md). Reports source/queued API and schema have focused tests; real owner-port integration and final cross-dashboard acceptance remain separate until their recorded release checkpoint.

## Routes and envelope

Six dedicated routes on each `/api/{admin|tenant|vendor}/v1/reports/order-operations` base: GET snapshot; POST `/generate`; GET `/generations/{UUID}`; POST `/export`; GET `/exports/{UUID}`; GET `/exports/{UUID}/download`. Existing JWT guard plus `reports.show`, `reports.generate`, `reports.export` permissions apply. Admin optional `tenantId` is query-only; tenant/vendor scope cannot be selected by a body. Wrong scope404. Vendor must remain approved at request, worker, status and download.

Standard envelope `{data,success,statusCode,message}`. Snapshot content below is `response.data`, and aggregate sections are `response.data.data`.

Unpublished snapshot: `{report_type:"order-operations",available:false,reason:"not_generated",generation:null|{id,status}}`.

Published snapshot: `report_type:"order-operations"`, `available:true`, `period_start`/`period_end` UTC `YYYY-MM-DD`, `as_of` exclusive UTC ISO timestamp, `definition_version:1`, `generated_at` ISO timestamp, `data` containing the seven sections below. Reads add `generation`, `expected_as_of`, `stale` and nullable `stale_reason:"new_observation_day"`.

Inputs `from`/`to` are inclusive UTC days, maximum93days, ending before today UTC. Default last30closed UTCdays (cutoff-30 through cutoff-1). No optional-funnel24h/180day or cancellation30day truncation applies.

## Seven aggregate sections

All counts are nonnegative integers. Rates are decimal percentage strings with two places or null. Null is never zero. No buyer/staff/contact/address/comment/tracking/private source payload appears.

| Section | Fields |
|---|---|
| `population` | `basis:"placed_child_orders"`, `orders`, `first_party_orders`, `vendor_orders`, `complete`, `available` |
| `cancellation` | `basis:"placed_cohort"`, `measurement:"observed_as_of"`, `cancelled_orders`, `not_cancelled_as_of`, `pre_confirmation_orders`, `post_confirmation_orders`, `confirmation_order_unknown`, `actor_counts`, `complete`, `available`, `observed_share_pct` |
| `cancellation_event_counts` | `basis:"cancellation_occurred_in_period"`, `count`, `actor_counts`, `complete`, `available` |
| `lifecycle_as_of` | `basis:"placed_cohort"`, `open`, `terminal`, `unknown`, `by_state`, `complete`, `available` |
| `dispatch` | `basis:"placed_cohort"`, `whole_order_dispatched`, `exact_time`, `unknown_time`, `known_not_whole_dispatched`, `unknown_state`, `complete`, `available`, `latency` |
| `sla` | `basis:"accepted_vendor_commitments_due_in_period"`, `due_commitments`, `cancelled_before_due`, `assessable`, `on_time`, `late_dispatched`, `overdue_without_recorded_dispatch`, `unknown`, `unmonitored_placed_orders`, `complete`, `available`, `reason`, `on_time_share_pct` |
| `coverage` | `complete`, nullable `source_rollout_at`, `unknown_population_or_owner`, `unknown_placement_time`, `unknown_lifecycle`, `unknown_dispatch_time`, `unknown_cancellation_time`, `unknown_provenance`, `test_excluded`, `commitment_missing_projection`, `legacy_commitment_scope_unresolved`, `source_populations` |

`actor_counts` always has `vendor`, `tenant`, `platform`, `customer`, `system`, `unknown`. Missing actor is not system. Initiation is not fault.

`lifecycle_as_of.by_state`, `sla.unmonitored_placed_orders` and `coverage.source_populations` are JSON objects in both HTTP snapshots and private JSON exports. An empty dictionary is `{}`, never `[]`; a fully monitored Vendor population therefore has `unmonitored_placed_orders:{}`. Serialization restores only these documented dictionary paths after associative database JSON casts; nonempty lists at these paths are rejected rather than interpreted as valid metrics. This changes no counts or rate definitions.

`by_state` contains only observed supported states: `pending`, `confirmed`, `processing`, `shipped`, `delivered`, `cancelled`, `refund_requested`, `refunded`. Terminal means terminal-at-cutoff, not a forecast that later refund/return work cannot occur. Placement initial status and ordered retained transitions establish state; no current order status is read by Reports.

`dispatch.latency` contains `duration_rounding:"floor_to_whole_seconds"`, `placement_to_dispatch` and `confirmation_to_dispatch`. Each sample summary has `sample_count`, `percentile_method:"nearest_rank"`, nullable integer `p50_seconds`/`p90_seconds`. Exact integer microsecond subtraction precedes whole-second flooring; no floating-point interpolation. Unknown/negative/unsupported times do not become samples. First-party orders contribute supported samples without a vendor SLA.

`unmonitored_placed_orders` is a sparse count map with allowlisted keys `first_party_no_commitment`, `missing_projection`, `no_policy`, `no_acceptance`, `clock_disabled`, `no_confirmation_evidence`, `unknown_commitment`. First-party shipping ETA is not a dispatch SLA. These placed-cohort diagnostics are not a fabricated due-date denominator.

`source_populations` separately names `placed`, `events`, `due`; each has `complete`, `unknown_population_or_owner`, `unknown_placement_time`, `unknown_lifecycle`. First-page source-only diagnostics exclude returned rows. They must not be added across the three independent populations as unique orders. `commitment_missing_projection` is a scoped count of proven confirmations lacking a retained commitment projection; `legacy_commitment_scope_unresolved` is a Boolean indicating source-wide uncertainty about historical commitment population. They are diagnostics, never extra due-denominator orders. Top-level population/time/lifecycle coverage counters describe placed-cohort diagnostics plus its returned-row failures; event-only cancellation timing is separate.

## Fairness and scopes

Admin/tenant include first-party `vendor_idNULL` and vendor child orders. Vendor includes only its frozen children; `population.first_party_orders` is null, and `vendor_orders` is its own count, never storewide seller totals. A split invoice can contribute multiple child orders, not multiple shoppers.

Observed cancellation share includes all known cohort cancellations retained before cutoff, including cancellations more than30days after placement. Open orders remain denominator; a later observation cutoff may show a higher share. Incomplete/zero denominator yields null. Actor unknown does not erase a known cancellation. Event-date cancellation counts include orders placed outside selected days and have no percentage over selected placements.

A supported original whole-order receipt remains counted even when later refinement coverage is incomplete; its independently supported original exact clock can remain a latency sample, while overall completeness and unjustified SLA rates stay unavailable. Exact whole-order SHIPPED occurrence at/before due is on time. Partial/label/delivery-only evidence never invents a dispatch clock. Pre/on-due cancellation can be excluded from SLA only with explicit source-owned no-prior-handoff proof; unknown handoff does not qualify. Post-due cancellation cannot erase missed commitment and may remain `overdue_without_recorded_dispatch`, which intentionally does not call a cancelled order “awaiting”. Missing/contradictory outcome suppresses overall timeliness. Empty accepted-clock population has `available:false`, `reason:"no_eligible_commitment"`, null percentage.

No automatic seller restriction, warning, ranking, money or payout action follows a report. Essential COD orders do not require cash collection to enter operations. Canonical test exclusion comes from owner ports; failed test attempts alone cannot poison genuine evidence. Occurrence, original owner, source/physical/test proof and independent recording must all respect the same strict cutoff.

## Durable work and private exports

Generate202 returns `{generation_id,status}`; status GET returns `{status}`. Closed work labels: `queued`, `processing`, `ready`, `failed`. ID-only jobs use the exports queue, durable scope/window/cutoff/version identity, three attempts, backoff, broker-loss reconciliation, fencing and monotonic snapshot publication. A lightweight GET never invokes the aggregate.

Export202 returns `{job_id}`; status returns `{status,expires_at}`. Export identity is actor/scope/window/snapshot-cutoff/version/request-UTC-day: duplicate requests share the same bounded work budget. A later UTC day can create a new private export without reviving an expired URL. Expiry24hours; download is protected/private/no-store. Nullable-owner central work registries retain cleanup metadata after tenant/vendor deletion, while current access fails closed. Cleanup addresses only the exact owned UUID/attempt1..3 paths and isolates filesystem failure.
