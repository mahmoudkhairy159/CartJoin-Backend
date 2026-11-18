# Marketplace operations

**Status: server implementation under development verification; dashboard integration and user documentation remain in progress. No live deployment.**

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

Queue keys currently implemented: `late-dispatch`, `document-expiry`, `required-evidence`, `participation`, `offers-under-review`, `open-returns`, `payout-exceptions`. Queue rows select allowlisted producer fields only. Required evidence is evaluated against the latest explicit store policy: approved status, a nonempty file reference, non-expired validity and a known expiry where required. Empty synthetic file references cannot satisfy it. Under-review offers are explicitly **not** rejected offers; a producer rejection receipt remains subsequent work. Payout rows retain their individual currency ID and decimal amount; there is no mixed-currency sum or payout destination.

## Projection and reconciliation

After committed OrderConfirmed/OrderStatusChanged/OrderCancelled events, a retryable `maintenance` job projects target evidence under the order's own tenant context. It uses the first durable confirmation-history timestamp and latest policy actually accepted at that time. Missing historical evidence persists an unmonitored reason. A later publication/acceptance never rewrites a target. Whole-order shipped/delivered history is the recorded dispatch observation; one parcel or a label is not sufficient evidence. Missing dispatch time on a legacy fulfilled order is explicit unknown evidence and excluded from late-dispatch accusations. Cancellation actor type is resolved from recorded morph type; unknown actors remain unknown.

`php artisan marketplace-operations:reconcile` queues repair from durable non-pending vendor orders in bounded source chunks. It runs hourly under scheduler single-server/overlap protection. Workers must consume the `maintenance` queue. The summary includes the count of vendor orders still missing projections so a failed or delayed queue cannot appear to be a clean dispatch report. Projection and case review never move money or change producer lifecycle/approval states. Existing order history has second precision; acceptance must be strictly earlier than that timestamp. Equal-second ordering cannot prove prior acceptance and therefore remains conservatively unmonitored.

Remaining implementation gates: publication eligibility/rejected-publication workflows, carrier/order lifecycle integration, full dashboard integration, bilingual user guidance/media and broader commerce regression. Real provider, commercial acceptance, pilot and live deployment gates remain separate.
