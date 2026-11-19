# Store and Marketplace implementation record

Date: 17 November 2026. Product roadmap: CartJoin-Client-Docs `/docs/en/roadmap` and `/docs/ar/roadmap`.

## Current checkpoint — 19 November 2026

Customer acquisition and monthly paid-purchase cohorts are published in Backend
`6d889fab`, Admin `67803f5`, Tenant `9638afe` and Vendor `06c737a`. Retained
registration attribution, store relationships and funded purchases are distinct.
Queued snapshots retain an exclusive UTC cutoff, uncertain legacy coverage and
canonical test exclusions; vendor results require the seller's own settled child.
Protected exports recheck actor ownership, permissions and active workspace approval.

Clean-source focused acceptance passed 43 tests / 205 assertions, alongside
checkout, identity and financial regressions. Dashboard tests passed 56 focused
checks under the Cairo timezone; all three app typechecks and production builds
passed. Actual English/Arabic browser generation and protected JSON downloads
matched controlled synthetic populations across global, tenant and vendor scope.
A date-only timezone rendering issue found in browser acceptance was corrected
and verified in both languages. Existing MySQL and named SQLite preview data
were preserved during reviewed schema application; no reset or reseed occurred.

The additional retained shopping-funnel development checkpoint implements optional
store/version-specific customer permission, authentic product/cart/checkout/placement
observations, bounded funding attribution and durable scoped reports/private exports.
Backend `df2d64de` and the tested Admin `d8b4168`, Tenant `83790d8`, Vendor
`54c8cd2` and Storefront `773795a` checkpoints have English/Arabic browser evidence.
The initial186frontend checks are supplemented by the focused34-test footer-fix
suite; these overlapping runs are not added together. All app typechecks and
isolated production builds pass. Actual browser withdrawal, controlled stop-outage
reload/retry, private downloads and390px layouts were checked. See [the full
measurement boundary and acceptance contract](33-retained-shopping-funnel.md).

Recorded order operations are now published at backend `e79f526f` (source
`f8946a00`), Admin `d2f1780`, Tenant `98ea02d`, Vendor `03441e6` and client docs
`06c66dc`. Placement cohorts, cancellation-event days and original accepted
vendor commitments keep separate populations and a fixed knowledge cutoff.
First-party dispatch is visible without an invented vendor SLA. Unknown timing,
legacy gaps and test exclusions remain explicit. The wire-boundary regression
passed 25 tests / 273 assertions; the three production dashboards passed120
focused tests, types and generated-contract checks. Actual bilingual browser
acceptance covered private exports, workspace clearing, empty days, cancellations
more than30days after placement and390px keyboard-scrollable timing tables.
The guides contain24 actual synthetic-preview screenshots and six captioned
24-second guided screenshot clips, all played to completion in the browser.
See [the operational reporting contract and validation](34-order-operations-performance.md).

Client guide media and its rendered playback are tracked separately in
CartJoin-Client-Docs. The roadmap remains open for merchant activation,
onboarding drop-off and lifecycle measures; integrated
payment/shipping/tracking/refund and HTTP webhook acceptance; owner-deletion export
cleanup; explicit discovery freshness/opt-out/suspension acceptance; and the final
cross-dashboard/mobile/accessibility/operational audit. Existing readiness checklists
are not substitutes for retained lifecycle measurement. Live provider activation
and deployment remain separate.

## Historical checkpoint — 18 November 2026

The historical sections below describe earlier checkpoints. Central identity,
canonical mode/entitlement checks, versioned test billing and assisted merchant
onboarding are implemented in development. The private platform frontend offers
packages and applications. Guarded payment, shipping and SMS test adapters are
implemented; provider activation and live deployment remain separate.

MarketplaceOps now implements immutable bilingual policies/acceptances, frozen
dispatch evidence, revisioned cases, manual review, vendor reply/appeal, owner
assignment and seven metadata-only queues. Tenant3c983a6, vendor86a1063 and
adminc90cb93 are published with EN/AR browser verification. Admin55 focused and
related regression tests pass. New bilingual client guidance has25 screenshots,
3 interactive tours and6 captioned30–40s screenshot clips with completed playback.

Target hardening: completed late dispatch clears actionable work without erasing
evidence or closing cases; cancellation actors must belong to the order's
store/vendor/buyer; customer signup origin never controls attribution. Reconciliation
queues missing or changed durable evidence in batches up to200, including delayed
backdated history, instead of requeueing unchanged settled orders. MarketplaceOps
51 tests230 assertions plus2 final tests9 assertions pass; relevant Order regression
62 tests177 assertions passes. Development MySQL queue/reconciliation reads pass.

Still active: publication eligibility/rejection receipts, carrier-to-whole-order
lifecycle integration, explicit performance cohorts/metrics, consent-aware growth,
platform completion and opt-in discovery/customer-only purchase aggregation.
No full-roadmap completion or live release is claimed.

## Confirmed product boundary

Customers will be centralized: one credential account usable at every tenant without repeated registration. The central customer's `tenant_id` records first registration source for statistics only. Active storefront context and commerce ownership are independent. Central customer login is implemented in development; commerce remains store-private.

The existing storefront is the tenant shop. A separate global marketing/subscription/discovery interface belongs to later roadmap phases. Checkout, invoices, money and vendor workspaces remain tenant-isolated. Development migrations and seeders may be revised directly under the owner's instruction; no reset/reseed of the working database was performed for this change.

## Implemented foundation

- `users:audit-central-identity [--json]`: read-only console preflight across active, inactive and self-deleted customer identities. Excludes guest placeholders. Detects cross-store and cross-field collisions, noncanonical phone rows and missing identities. Outputs aggregate counts, never email, phone, password or tokens. No data mutation, automatic merging or global-login toggle. Exit 1 indicates data blockers; exit 0 means data checks passed, never authorization cutover approval.
- `tenant_customers`: reversible module migration, unique tenant/customer pair, private local active/block state and no credentials. Tenant ownership has Eloquent scoping plus an explicit repository predicate. The relationship service derives the tenant exclusively from TenantContextInterface, creates idempotently and preserves local restrictions. Global blocked/deleted/inactive or guest actors are rejected. This service is connected to successful login and authorized customer requests.
- User ORM updates reject registration-tenant reassignment. The platform-admin update request validates a changed registration store as 422 with English/Arabic copy. Existing origin remains in unchanged payloads.
- Platform-admin customer edit disables the store picker and explains its fixed value in both languages. Creation remains unchanged.

## Business-gap and integration register

| Area | Current verified risk | Required closure before global login |
|---|---|---|
| Customer identity | User still has a tenant scope; identity constraints are tenant-composite | Coordinated central model/uniqueness change; verified duplicate resolution, no silent merges |
| Signup attribution | users.tenant_id is currently required and cascade-deletes with origin tenant | Nullable attribution with safe deletion rule; preserve permitted statistics; never derive active store from origin |
| Session context | Auth, resolver and middleware derive a customer store from the user row | Explicit session/storefront context; host/header conflict checks; reject stale or mismatched scopes |
| Registration/recovery/social | Lookup and uniqueness are tenant-specific | Global proof of ownership and recovery, no email-text-only account takeover; revisit OTP/provider mapping |
| Platform admin | Admin user management is account-wide | Explicit permissioned global management; origin read-only; reports distinguish origin and customer relationships |
| Tenant dashboard | Customer CRUD changes account-wide profile/security fields | Tenant-local relationship management; prohibit merchant changes to global credentials/security; list only local relationships |
| Vendor dashboard | Vendor order resources must remain dual-scoped and redact contacts | Keep workspace approval, seller scope and contact redaction; central ID never broadens access |
| Storefront | Auth routes, token storage and user profile are the current contract | Same-account login at a second store; separate carts/receipts; phone verification for guest claims; no other-shop account data |
| Address book | Creation copies user.tenant_id and defaults are account pointers | Use current store for local addresses/defaults; explicit customer address selection, immutable purchase snapshots |
| Coupon/tracking | Some handlers read customer.tenant_id directly | Replace origin-based scope with trusted commerce context and verify wrong-store 404 |
| Imports/exports/groups | Current helpers use tenant user ownership | Tenant relationship authorization for queries, jobs, fields and group membership |
| Mode control | vendor_marketplace_enabled exists without a complete capability policy | Single server policy across publication, cart, checkout, imports/jobs and approvals; preserve servicing |
| Billing/onboarding | Subscription module is still planned | Versioned offers, separate invoice/commission flows, idempotent provisioning, recovery and explicit restrictions |
| Global site/discovery | Separate frontend does not exist | Later acquisition frontend and opt-in public projections; never a private tenant query bypass |

## Acceptance and release discipline

The current slice is infrastructure, not a production central-account release. No provider payments, mode transition or global discovery capability is enabled. Tests cover signup-origin immutability, 422 validation, relationship idempotency/uniqueness, local blocking, global restrictions, missing context, tenant scope, audit collisions, redaction and migration reversal. Existing Auth/User suites and each frontend's relevant regression checks establish the baseline. A green unchanged frontend suite does not prove a future global-login contract.

Subsequent phases must update this register, the affected dashboard contract guides, screenshots where UI changes, and the English/Arabic client docs with actual evidence. Keep unresolved requirements visible; never describe an unconnected service as an enabled customer feature.

## Development database verification

MySQL at 127.0.0.1:3306 became reachable during the work. Six pending migrations (five existing guest/phone updates plus the new relationship table) were applied successfully, without reset or reseed. The aggregate identity preflight completed: four customer accounts, zero collision groups, zero phone-normalization blockers and zero missing login identities. Authorization cutover is still false. The isolated preview SQLite audit also completed independently.

Validation: 21 foundation tests passed (53 assertions); the earlier Auth/User suite run passed 86 tests (227 assertions, including the then-current 18 foundation tests). Six tenancy architecture/scoping/financial tests passed (12,262 assertions). Frontend baseline runs passed: admin 177, tenant 85, vendor 86, storefront 2; admin edit form subsequently passed 18 tests including the new safeguard. All four app TypeScript checks passed. Admin development build and browser checks verified the disabled store field and its actual English/Arabic text; tenant customers, vendor orders and storefront shop loaded without captured console errors. These checks do not establish readiness of unimplemented phases.

## Central login delivery

Global identity and local notification/default-address migrations are applied to development MySQL and the separate browser-preview SQLite database without reset/reseed. Same credentials work across stores; origin remains unchanged; local blocks do not revoke access elsewhere. Tenant identity editing/import is disabled, deletion revokes only local access, and verified guest claims preserve existing credentials.

Broad regression: 280 passed plus one relationship timestamp failure, corrected and verified separately. Additional merchant access and guest ownership regression:24 passed/72 assertions. Admin customer frontend61tests pass. Tenant build and affected TypeScript checks pass. Four bilingual screenshots capture actual customer sign-in and tenant local access management. Final financial/tenant checks are recorded in progress.md. No live deployment.

Remaining roadmap: canonical mode policy, versioned billing/onboarding with test adapters, Store/Marketplace readiness, consent-aware growth, separate private platform frontend and opt-in discovery. These are not yet declared complete.
