# Marketplace operations

Payment reconciliation and Refund reconciliation project the owner modules’ open finance cases. Each queue needs its own finance read grant in addition to `marketplace-operations.show`. Platform Admin can narrow the queues to one tenant. Tenant staff use the owning module’s case actions. Vendor workspaces cannot read either queue.

## Immutable period-report commitment source (development)

`OrderOperationsCommitmentReadInterface` supplies bounded accepted-deadline
cohorts and per-order unmonitored reasons. New service-target creation retains an
independent immutable commitment observation. Its clock is reconstructed from
Order's actual retained confirmation and this module's original accepted policy;
later mutable target edits never rewrite the saved clock. A legacy confirmation
without the forward receipt remains `no_confirmation_evidence`, not a fabricated
deadline. First-party orders have no configured vendor dispatch commitment.

Due-date populations are independent of placement dates. Every observation uses
an exclusive knowledge cutoff, and missing forward projections or unresolved
legacy ownership make deadline coverage incomplete. A clean list of emitted
deadlines alone does not prove complete coverage. Fresh fully retained and
projected source can be complete. Read the operational source and business
acceptance rules in [planning34](../planning/34-order-operations-performance.md).

**Status: development implementation and focused verification across server, admin, tenant and vendor dashboards. Bilingual client guides/media and producer-owned Product publication review are delivered. Whole-order physical lifecycle is implemented behind its default-off activation gate. Dispatch metrics distinguish actual, unknown and test evidence; wider roadmap gates remain. No live deployment.**

MarketplaceOps owns tenant service-policy versions, vendor acceptance evidence, immutable order-service target snapshots, manual review cases and operational queue projections. Producer modules retain ownership of orders, shipments, compliance files, offers, returns, commissions and payouts. Dependency decisions are in [planning22](../planning/22-marketplace-operations.md).

Tenant staff publish bilingual policy versions and open/review cases. Approved vendor workspaces read their own policy, targets and cases, accept the exact policy version/hash under a dedicated permission, and respond or appeal warnings. Platform admins oversee allowlisted cross-tenant operational metadata. No customer endpoint exists. Context comes from authenticated/resolved scope; no body tenant_id is accepted. Wrong-store/vendor references return404.

Policies have no universal dispatch deadline. A first trusted order-confirmation event records an accepted policy/clock or an explicit unmonitored reason, once per order. Later acceptance or policy edits never rewrite history. Labels are not dispatch evidence. Cancellation attribution requires a known actor; an order belonging to a vendor alone does not prove vendor fault.

Cases have an owner, optional due time, optimistic revision and append-only conversation. Opening and event writes use durable idempotency keys and payload hashes. Outcomes are manual warning, resolution or dismissal; an appeal is a separate vendor response to a warning. No metric or case automatically changes seller approval, payment amounts or payout destinations. Global compliance-file paths and buyer details never enter tenant queue metadata.

## Registered API

All routes are under `/api/{admin|tenant|vendor}/v1/marketplace-operations`. Each surface uses its own JWT guard and view permission. Tenant identity comes from the resolved context; vendors additionally require their approved workspace. Platform oversight never accepts a body tenant scope.

Platform lists, summary and queues accept optional query-only `tenantId` to narrow an authorized central read and respect the admin dashboard's existing store filter. This is not an acting-tenant identity or a mutation scope. Case detail/history/review/assignment derive ownership from the saved case; caller-supplied write scope is rejected. Tenant/vendor readers cannot choose this filter.

- Every surface: `GET summary`, `GET cases`, `GET cases/{id}`, `GET cases/{id}/events`, `GET queues/{key}`.
- Tenant: `GET policies`, `GET policies/current`, `POST policies`, `GET reviewers`, `GET participants`, `POST cases`, `POST cases/{id}/review`, `PUT cases/{id}/assignment`. The participant picker is named, searchable and server-paged, restricted to linked vendors, with no contact fields.
- Vendor: `GET policies`, `GET policies/current`, `POST policies/accept`, `POST cases/{id}/responses`.
- Platform: `GET cases/{id}/reviewers`, `POST cases/{id}/review`, `PUT cases/{id}/assignment`. Platform staff cannot publish a store's policy through this surface.

Mutation permissions are separate from view: `marketplace-policies.publish`, `marketplace-cases.create`, `marketplace-cases.review`; vendor acceptance/replies require `vendor.marketplace-policies.accept` / `vendor.marketplace-cases.respond`. Case messages/reviews/assignments require UUID `idempotency_key`, `expected_revision` and an explanatory `message`. Policy acceptance requires exact `policy_id` and `policy_hash`.

Case lists use server pagination (default15, maximum100), optional `case_status`, `kind`, `vendor_id`, `owner_id`, `search`. A detail returns the latest100 events in chronological order. Older events are available in descending order using `before_id`, with `next_before_id`; warning/appeal eligibility uses independent aggregates rather than the loaded history window. Vendor responses omit internal staff IDs, assignment IDs and request hashes.

Staff history includes actor ID/display name only when its reference resolves in the correct tenant/vendor scope (platform actors resolve centrally). A malformed or missing actor reference has no resolved ID/name. Vendor history omits these fields entirely and retains team-level actor types. Contact data is never included.

Queue keys currently implemented: `late-dispatch`, `document-expiry`, `required-evidence`, `participation`, `offers-under-review`, `publication-corrections`, `open-returns`, `payout-exceptions`. Queue rows select allowlisted producer fields only. Required evidence is evaluated against the latest explicit store policy: approved status, a nonempty file reference, non-expired validity and a known expiry where required. Empty synthetic file references cannot satisfy it. Under-review offers are explicitly **not** rejected offers. Publication corrections require a Draft external offer with an actual latest Rejected or Invalidated Product receipt; an ordinary draft or inactive product is not inferred to be rejected. Metadata includes `review_id`, `review_action`, `review_revision`, `reviewed_at`, without free-text reasons, snapshots or actor identifiers. Read the authorized original product review screen for the explanation. Legacy Under review offers honestly have nullable receipt metadata. Resubmission removes a correction from that queue; no queue automatically penalizes a seller. Payout rows retain their individual currency ID and decimal amount; there is no mixed-currency sum or payout destination.

## Projection and reconciliation

The `cod-reconciliation` queue surfaces retained legacy remittance rows that
need attention. Platform finance can also open version 2 COD statement
exceptions for a selected store with the dedicated statement read permission.
That view shows a saved comparison and links to scoped evidence when available.
See [carrier COD statements](shipping-provider.md#version-2-synthetic-cod-statements).

The `fulfillment-attention` queue links retry and attention rows to the owning
order on each authorized surface. Staff can also read `settlement-review`,
`return-refund-attention`, and `cod-reconciliation`. Vendor workspaces receive only their own fulfillment
queue rows. Queue payloads contain identifiers, operational status and timing,
with financial processing details kept in the owning modules.

New vendor activation/republication uses the Product-owned
`VendorPublicationRequirementsInterface`. MarketplaceOps supplies exact current
policy acceptance and approved, nonblank, unexpired required-document checks.
Product remains the publication owner; operational validation also applies to
generic activation and imports through its shared gate. No policy adds no
invented universal requirement. Existing active corrections, drafts, stock,
unpublishing and old order servicing remain available. Localized errors disclose
only the requirement, never private files. Dedicated rejection receipts and
publisher permission enforcement remain separate implementation work.

After committed OrderConfirmed/OrderStatusChanged/OrderCancelled events, a retryable `maintenance` job projects target evidence under the order's own tenant context. It uses the first durable confirmation-history timestamp and latest policy actually accepted at that time. Missing historical evidence persists an unmonitored reason. A later publication/acceptance never rewrites a target. Whole-order shipped/delivered history is the recorded dispatch observation; one parcel or a label is not sufficient evidence. Missing dispatch time on a legacy fulfilled order is explicit unknown evidence and excluded from late-dispatch accusations. Cancellation attribution verifies both morph type and identity: platform actor exists, tenant staff belongs to the order store, vendor staff belongs to its vendor, or the central customer is the order buyer. Signup origin is irrelevant. Missing/foreign actors become Unknown with no retained actor ID; a vendor-owned order alone never proves vendor fault.

`php artisan marketplace-operations:reconcile` queues only missing targets or new durable dispatch/cancellation evidence, plus legacy fulfillment needing an explicit Unknown timestamp classification. It advances by order ID in batches of at most 200, skips missing vendor organizations and does not repeatedly queue unchanged settled history. Backdated history is discovered by evidence existence rather than a timestamp watermark. It runs hourly under scheduler single-server/overlap protection. Workers must consume the `maintenance` queue. The summary includes the count of vendor orders still missing projections so a failed or delayed queue cannot appear to be a clean dispatch report; invalid historical ownership can require source repair. Projection and case review never move money or change producer lifecycle/approval states. Existing order history has second precision; acceptance must be strictly earlier than that timestamp. Equal-second ordering cannot prove prior acceptance and therefore remains conservatively unmonitored.

The late-dispatch action queue contains overdue, still-undispatched orders only. Whole-order dispatch clears that task even if it was late; fulfilled/refunded/cancelled orders do not appear as unfinished dispatch work while projection catches up. The original due/dispatch timestamps remain on the target, and existing cases remain open until an explicit human decision. A supported historical late-dispatch case can still reference the retained target.

Remaining implementation gates: finish review dashboard/client-media integration, carrier/order lifecycle integration, explicit performance cohorts/metrics, consent-aware growth and opt-in discovery. Product review backend743ef3d4 and safe weight-unit contract208074e7 are published. Earlier admin operations c90cb93, tenant3c983a6 and vendor86a1063 are published. New review frontend work remains in development. Existing client operations guidance/media has six EN/AR captioned screenshot clips with verified playback; publication is tracked in the execution log. Real provider, commercial acceptance, pilot and live deployment gates remain separate.

## Physical dispatch timing

A label, one dispatched parcel, legacy mutable status or history `created_at`
cannot establish actual whole-order dispatch time. The projector uses the live
Order SHIPPED receipt's nullable `occurred_at`; test receipts are excluded from
real seller clocks. Unknown physical time remains `TIME_UNKNOWN`, outside exact
late/on-time classification. The recording timestamp is never substituted.
Later exact retained physical evidence may refine the mutable service-target
projection through a fresh Shipping assessment; the original unknown-time Order
receipt stays immutable. Reconciliation selects missing/changing durable sources
and separately recognizes later exact evidence. Store/order locks precede
assessment to preserve the producer lock order. These metrics never automatically
warn, punish or change vendor approval or money.
