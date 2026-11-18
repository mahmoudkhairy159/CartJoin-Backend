# Marketplace operations implementation decisions

Development scope: implement the approved roadmap using existing vendor, order, return and settlement boundaries. No live deployment or automatic commercial penalty is authorized by a metric alone.

## Delivery sequence

1. Document expiry: date-only expiry through the end of its UTC day; optional when the document has no known expiry. Approval and temporal validity remain distinct. Expired evidence cannot be newly approved. Replacing an approved file requires re-review. Vendor identity on an evidence row is immutable. Preserve vendor-only upload and platform-only verification rights.
2. Versioned tenant service policies: explicit publication; immutable history; optional dispatch target rather than an invented universal SLA. Policy effective at first confirmed order determines its target. Orders without historical confirmation/policy evidence remain unmonitored, not fabricated late records.
3. Tenant/vendor review cases: reason, safe source reference, named actor, due time, immutable conversation, optimistic revision and idempotent opening. Vendor reply/appeal and tenant review are separate permissions. Warnings are review outcomes, not automatic suspensions. Cross-store and cross-vendor requests return404.
4. Operational queues: incomplete participation, expiring evidence metadata, rejected offers, overdue confirmed dispatch, open returns and payout exceptions. Each item names the owning store/vendor and a permitted existing screen/action. No bank detail, buyer profile or global document file is copied into tenant queues. Platform oversight remains distinct from tenant operational decisions.
5. Dashboards and bilingual guides/media: expose policy, queue and case workflows on their actual authorized surfaces; verify wrong-tenant, wrong-vendor, stale revision, repeat submission, expiry boundary and suspended servicing behavior.

## Attribution and historical rules

Cancelled orders are counted separately from cancellations attributable to a known vendor actor. Missing/system/customer actor evidence must not be labeled seller fault. Dispatch requires the actual lifecycle signal, not a created label. Preserve versioned policy evidence for orders and reviewer decisions; a later target change must not rewrite earlier performance.

Global vendor documents remain global to the organization. Tenant reviewers may see allowlisted expiry/verification metadata only where an actual tenant-vendor relationship authorizes it; do not expose another workspace's customer, payout or document file data. Expiry does not silently revoke every vendor workspace.

The constitutional approved-workspace requirement remains in force. Manual service warnings and appeals happen while that relationship remains approved; no metric creates an authentication bypass for suspended/rejected links. Any separate servicing-only access transition must be an explicit capability with narrow producer guards and regression evidence, never a broad middleware exception.

## Release boundary

Developer fixtures and adapter checks demonstrate implementation. Real provider access, legal/commercial acceptance, live pilot reconciliation and deployment remain separate operational gates. Existing tenant storefronts never acquire global CartJoin discovery/catalog records.

## Orchestration boundary selected after dependency review

Document expiry stays in Vendor. Cross-commerce policies, service targets, cases and queues belong in a new `MarketplaceOps` module. Vendor must not import Order/Shipping to implement orchestration and create a dependency cycle. MarketplaceOps may consume their domain events and allowlisted read contracts; it never changes payment amounts or seller approval automatically. Register its migrations after its producer modules and its test suite explicitly in phpunit.xml.

Publish tenant service policies as immutable bilingual versions with optional dispatch hours and configurable required-document/required-expiry types. Vendor acceptance is explicit and stored against the policy version/hash under a dedicated permission. An existing acceptance remains historical evidence; a later version must not silently rewrite it or earlier order targets. A policy is not a new commission or payout instruction.

At the first trusted OrderConfirmed event, store one tenant/vendor/order target snapshot, including the accepted policy, confirmation time and due time. Persist an unmonitored reason when no accepted policy/clock exists, so replay after later acceptance cannot apply a target retroactively. No universal 48-hour target is assumed. Historical orders without this evidence are unmonitored, never invented late records. Actual dispatch must use lifecycle evidence, not label creation; multiple parcels must all be accounted for. Carrier-to-order lifecycle integration needs its own regression checks.

Cases support late dispatch, cancellation, document review and general concerns. References are validated against the same store and vendor; global compliance paths/files are excluded from tenant metadata. Tenant operators open/review cases; platform admins oversee; approved vendor workspaces respond or appeal warnings. Creation and conversation writes use durable idempotency keys plus payload hashes. Expected revision prevents lost updates. The conversation is append-only and captures actor, time, state change and safe text. Manual warnings can be appealed; no warning automatically suspends an account. Generic create permission does not grant review.

Initial case states: Open, Response received, Warning, Resolved, Dismissed (integer-backed). Vendor replies are accepted on open/reviewable cases; appeals require a Warning. Review can warn, resolve or dismiss. Stale revisions or changed-body replay return409; foreign store/vendor references return404. Cases have a responsible tenant operator and optional explicitly chosen due time. Vendor responses do not expose staff identity, private review-only fields or another store's cases.

Fairness refinements: one appeal per recorded warning remains available even if the case was subsequently marked Resolved; a Dismissed warning has already been overturned. Assignment/due-date changes have their own append-only event and review permission. Record no dispatch clock when first-confirmation history is absent. Use the latest actually accepted policy as of that confirmation, preserve an explicit unmonitored snapshot otherwise, and never apply later acceptance to an earlier order. Required document/expiry types are tenant-policy-specific; tenant queues receive allowlisted metadata, never global file URLs.

Queues must distinguish incomplete evidence, expiry, rejected offers, confirmed dispatch targets, open returns and payout exceptions. Cancellation counts distinguish a proven vendor actor from system/customer/unknown actors. Monetary exceptions retain their own currency and producer record; no cross-currency total is fabricated. Tenant/vendor queues retain explicit predicates; platform-wide reads require the platform guard and permission. Opt-in discovery, consent/purpose-aware recovery and public customer-only aggregation remain subsequent phases.

## Producer publication gates — selected implementation sequence

Product owns publication. Introduce a Product-owned vendor-publication contract
implemented by MarketplaceOps, preserving producer dependency direction. Activation
checks run through the existing quota/mode entry point shared by create, update,
publish and import. Tenant-authored products without an external vendor remain
outside vendor-policy requirements. Vendor drafts remain editable before evidence
is complete. Existing active offers, stock corrections, unpublishing and historical
order servicing do not silently acquire retroactive terms.

For a new external activation or republication, read the current store policy
under the same tenant lock as policy publication, require exact policy/hash
acceptance, then require each declared document type to be approved, backed by
a nonempty file reference, unexpired through its UTC calendar date, and dated
where that policy explicitly requires expiry. Missing/invalid types become
localized actionable errors, never a compliance URL or bank/buyer disclosure.
Where no store service policy exists, retain existing mode/entitlement/approved
participation gates without inventing universal extra requirements.

Next add producer-owned immutable submission/approval/rejection receipts with
explicit review permission and optimistic revision. Rejection returns a draft
for correction and records a reason; Inactive must never masquerade as Rejected.
Close generic activation and import permission bypasses as part of that path,
and preserve safe servicing/unpublish actions. Material vendor edits must not
silently replace reviewed public content. Dashboard readiness explanations and
rejection history must use actual endpoints, with bilingual test/media evidence.
