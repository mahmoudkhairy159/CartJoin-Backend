# Retained shopping-funnel report

Development checkpoint, 19 November 2026: implemented and tested locally, with English/Arabic browser generation, scope, private-export and responsive checks. Live deployment and measurement activation remain separate. Product policy is [the approved shopping-funnel plan](../planning/33-retained-shopping-funnel.md).

## Population and stages

The unit is an admitted **recorded journey**, not a person, central customer, revenue amount or marketing conversion. Admission is a server-issued tenant capability granted under an optional versioned browser choice. Its conversion horizon is exactly 24 hours from admission. Empty admitted capabilities do not create views.

The ordered stages are `product_viewed`, `item_added`, `checkout_submitted`, `purchase_placed`, `purchase_funded`. Viewing remains a browser-reported observation. Cart additions and checkout stages come from owning server operations. A submitted checkout is distinct from its committed invoice; payment initialization can fail after placement commits. One split invoice is one placed purchase.

Reports consumes `Storefront\ShoppingFunnelReadInterface`, never queries customer identities or writes commerce. It reads bounded admissions and retained event sequences. An ordered submission requires a preceding measured addition for the same cart. Placement references that cart's retained submission receipt. Later stages never fill missing earlier ones. A valid later branch may progress; raw events that cannot form a prefix remain diagnostics.

Funding uses the existing `Payment\CohortFundingReadInterface`. The inclusive financial read receives one microsecond before the minimum exclusive report cutoff and effective optional-collection boundary. The boundary includes expiry, withdrawal, account/context invalidation, policy supersession/disable and a retained event-cap boundary. Funding must follow placement and occur before that boundary. Future changes do not erase earlier retained optional facts. There is no inferred new paid stage after optional collection ends.

Unpaid COD is not funded. Genuine committed internal tenders may qualify under the funding port. Full refund does not erase a historical funded purchase; this is not net revenue. Trusted test markers, canonical test funding or a placed child's retained physical test proof exclude a journey. `Order\PhysicalTestProvenanceReadInterface` supplies only scoped canonical test child IDs recorded strictly before the same effective optional-collection cutoff; calls are batched to at most 200 IDs. Vendor checks use only its projected child references. Current mutable shipping status and a backdated occurrence timestamp alone are not proof of when test evidence became known. Failed test payment attempts alone do not contaminate independently genuine funding. Absence of a test marker is not proof of genuine viewing: nonpurchase provenance remains explicitly unestablished.

## Entry days and cutoff

`from` and `to` are inclusive UTC admission-entry calendar days, one to 93 days, ending before the request's current UTC day. Default: 30 days from `cutoff − 31 days` through `cutoff − 2 days`, inclusive. This leaves a complete 24-hour horizon by the exclusive cutoff. Explicit yesterday remains allowed and usually provisional.

The frozen cutoff is exclusive 00:00 UTC at the request day's start. A delayed worker never recomputes it. Storefront source retention is 180 days. Before-rollout and expired-source days remain incomplete coverage, not fabricated measured zero.

## Response

The standard response envelope wraps a saved snapshot: `report_type`, `available`, `period_start`, `period_end`, `as_of`, `definition_version`, `generated_at`, `generation`, and, when available, `expected_as_of`, `stale`, `stale_reason`, `data`.

Missing snapshot: `available:false, reason:not_generated`; GET never performs the aggregate.

`data` contains:

- `unit:recorded_journeys`, `horizon_hours:24`.
- `population.admitted`: admitted nonexcluded journeys; `observed`: those with at least one valid retained raw stage; `mature`/`provisional`: admission's full 24-hour horizon relative to cutoff.
- Five `stages`: `stage`, ordered `journeys`, `raw_journeys`, `missing_prior_journeys`, `rate_from_view`, `rate_from_previous`. Counts are distinct journeys per stage; do not add stage or coverage counts together.
- `coverage`: `collection_started_at`, `retained_from`, `retention_days`, `collection_enabled`, `before_collection_days`, `expired_entry_days`, `unknown_linkage_journeys`, `test_excluded_journeys`, `provenance_not_established_journeys`, `collection_ended_early_journeys`, `event_limited_journeys`, `complete`, `reason`.

Rates are decimal percentage strings, never floats. `rate_from_view` uses ordered product-view journeys as denominator, not admission tokens. First-view percentage is 100 only with a positive denominator and complete mature coverage. Zero denominator returns null. Any provisional population, unknown linkage, source-coverage gap, early collection end or event limit suppresses all final rates. Stopped observation is not abandonment.

Coverage reasons are nullable controlled values: `not_started`, `before_rollout`, `outside_retention`, `no_eligible_participation`, `collection_ended_early`, `unknown_linkage`, `event_limit_reached`. Complete means coverage of the selected admitted retained facts; it does not claim every shopper consented, all traffic was captured or observations represent humans. A disabled policy does not remove valid historical facts. `collection_enabled` describes policy history at the observation cutoff: for a scoped store it describes that store; in the central aggregate true means at least one store was enabled, never that every store or all traffic was measured.

## API and access

Every route is available under `/api/{admin|tenant|vendor}/v1/reports/shopping-funnel`:

| Method / suffix | Permission | Outcome |
| --- | --- | --- |
| `GET` | `reports.show` | Exact saved snapshot, generation/staleness metadata |
| `POST /generate` | `reports.generate` | 202 with `generation_id` UUID and status |
| `GET /generations/{id}` | `reports.show` | Reloadable queued/processing/ready/failed status |
| `POST /export` | `reports.export` | 202 with actor-private `job_id` UUID; 409 if no snapshot |
| `GET /exports/{id}` | `reports.export` | Actor-private status and expiry |
| `GET /exports/{id}/download` | `reports.export` | Authenticated private/no-store JSON download |

Admin optionally selects a store with query `tenantId`; missing filter is a central aggregate of store journeys, not globally unique people. Body tenant selection is rejected. Tenant scope comes only from resolved context. Vendor scope additionally uses the authenticated vendor and current approved workspace. The reader projects only that vendor's frozen participation/events/children before aggregation. Its funded stage requires intersection with that vendor's settled invoice child. It receives no store-wide admissions, acquisition counts, customer IDs or other sellers' raw denominators. Wrong scope is404.

## Durable work, recovery and storage

`ShoppingFunnelReportServiceInterface → ShoppingFunnelReportRepositoryInterface` implements the module layering. It reuses Reports' existing one-based actor/work enums without renaming or altering cohort storage, periods or definitions.

The central registries `shopping_funnel_generations` and `shopping_funnel_exports` have nullable owner IDs and explicit scope predicates. They are work/expiry metadata, not tenant-owned event tables. Owner IDs deliberately survive tenant/vendor deletion so maintenance can delete private files; API and worker actor checks still fail closed for removed owners. Source-owned tenant event tables retain their own tenancy constraints.

Generation identity is scope + exact entry period + cutoff + definition version. Repeated requests reuse it and never reset a three-attempt budget. Jobs serialize only the internal work ID and run on `exports`; reconciliation runs on `maintenance` every five minutes. Broker loss retains queued work. Expired processing leases are repaired after 30 minutes within the original attempt budget. Attempt fencing prevents stale workers publishing or changing a newer lease. Period locking and cutoff comparison prevent an older observation replacing a newer snapshot.

Export jobs use only the requested saved snapshot/cutoff, never regenerate source facts synchronously. They fail closed if that snapshot changes. Files have attempt-specific private names. A lost commit acknowledgement must not delete an already accepted file. Status/download recheck requesting staff actor, current permission, scope/workspace approval and 24-hour expiry. Symfony file responses are explicitly marked private after construction.

Maintenance deletes only the exact three owned attempt filenames of expired registry rows, including unacknowledged attempts; it never scans or deletes arbitrary paths. Cleanup is bounded, survives parent removal, and isolates filesystem failures so unrelated generation repair continues. Historical snapshots are retained under the existing Reports snapshot lifecycle; private export access is not extended by retries.

## Acceptance evidence

Owned suites: `ShoppingFunnelAggregationTest` (ordered prefixes, raw diagnostics, causality, bounded collection, UTC maturity, provenance and seller funding), `ShoppingFunnelPipelineTest` (actual routes/guards, durable jobs, fencing, retries, exports and expiry), `ShoppingFunnelRetainedFactsTest` (actual admission/record/read ports, invoice issuance, canonical funding, withdrawal and split seller projection). Source producer/optional-commerce transaction regression tests are owned by their respective modules. Historical recommendation counters are never backfilled into this report.
