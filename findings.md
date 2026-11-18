# Implementation findings

## Product moderation and import boundary — 18 November

Reviewable content needs producer-owned revision/hash receipts; policy/document
eligibility alone is not an approval. Generic external activation and caller
identity fields are rejected. Existing active corrections must distinguish actual
material deltas from full-form unchanged fields and ordinary price/order changes.
New identity retained as live rechecks current eligibility; a vendor correction
that becomes Draft does not retroactively block on new policy terms. Category
primary selection participates in the fingerprint. Reviewed products archive
instead of deleting receipts. Core already provides the scoped import journal;
Product adapts it and exposes safe progress/first100 row corrections. Captured
worker identity is re-authorized from current records, with no serialized JWT.
The existing translation fragment directory contains old wording; merging every
fragment would overwrite later copy. Only the new productReview namespace was
merged, preserving existing English/Arabic catalogues.

## Current checkpoint — 18 November

Published: backendd081101b, adminc90cb93, tenant3c983a6, vendor86a1063,
clientdocs26aa34b. Admin read-only in-repository backend checkout is updated to
d081101b via fast-forward origin/master; its local branch still has the old
codex/store-marketplace-foundation name. Plain git pull follows that old branch,
so explicitly fast-forward origin/master when refreshing it. Preserve its files.

MarketplaceOps policies, acceptance, cases/review/appeal/assignment and queues
are implemented. New vendor publication gate is a Product-owned lazy port;
Product's bindIf cannot overwrite the MarketplaceOps implementation. New
activation/republication checks exact current acceptance and required approved,
nonblank, unexpired/datetime-required evidence. Existing servicing/drafts/stock/
unpublish remain available.53 earlier target-hardening tests plus Product+
MarketplaceOps129 tests434 assertions and final locale/evidence12 tests63 pass.
Order62 tests177 assertions passed; MySQL queries verified read-only.

Important next gaps discovered in live source: tenant publish/unpublish checks
catalog.products.update although catalog.products.publish exists. Generic
create/update/import can activate. Vendor material edits of active offers can
replace reviewed content; there is no actual rejection receipt/status. Selected
next implementation is documented in planning23; no receipt schema/API is built.
Carrier webhooks update Shipment directly, omit ShipmentStatusChanged, and
numeric status ordering alone is insufficient for order lifecycle. Shipment
has no line-allocation model or explicit packing-complete seal: all current
parcels alone cannot prove an entire order is represented. Do not auto-deliver
an order or release money merely because one parcel/label changes. A safe
fulfillment plan/finalization contract is needed before carrier→order automation.

Clientdocs232 pages28 diagrams78 tours86 MP4s,47 guides/language,194 mapped
frontend routes. Six localized Ops clips played to completion; tenant/vendor40s,
admin30s. Synthetic policy/case1 and draftProduct27 exist only in previewSQLite.
Draft27 remains unpublished after both EN/AR blocked UI attempts. Provider, pilot
and live deployment remain separate; consent, discovery and full roadmap pending.

- Backend starts on master with unrelated untracked bun.lock; preserve it.
- Existing User has BelongsToCurrentTenant, and user auth credentials include tenant_id. A safe centralization needs every consumer reviewed; removing one scope is insufficient.
- Historical memory files lag live code. Live code includes phone-first and guest checkout changes from 17 November 2026.
- Docs repository has 226 bilingual pages and reviewed roadmap; existing guest checkout updates/screenshots are included in the requested publication.

## Central login cutover
- Global User is no longer tenant-owned. Credentials remain one global record; every customer commerce request resolves trusted header/host independently. API ingress labels do not masquerade as store hosts.
- TenantCustomer owns local block/active flags and address defaults. Merchant updates cannot change global profile or credentials. Tenant identity import is restricted; explicit platform-authorized imports preserve origin and never auto-verify changed phones.
- SQLite global test config deliberately disables foreign keys. Added dedicated constraint-enabled regression test using transaction hook and isolated raw tenant creation, proving SET NULL origin deletion behavior.
- Initial central-login suite: 14 passing cases across Auth and origin-FK test; broader regressions running.

## Commercial implementation in progress — 18 November
- Central cutover published backend544678ff/admin ebfb919/tenant1d3674c/storefront638298e/docs e653f67. Vendor source unchanged; existing vendor notification/isolation tests cover affected backend contracts.
- Found Tenant.users still represented signup origin; working-tree correction uses tenant_customers, separate signupCustomers attribution. Shared ActiveScope now qualifies its column to avoid ambiguous joins; focused regression passes.
- Canonical CommercePolicy uses existing vendor_marketplace_enabled as the single persisted mode switch and positive CommerceMode enum. Blocks vendor selling in Store, requires approved active link; public product scope and checkout recheck. Downgrade refuses approved vendors, active offers and open financial/servicing obligations. Six new tests pass. Settings/Invoice/Vendor/Product/Cart broad regression running in session17004.
- Private repository CartJoin-Platform-Frontend created and verified; local Angular frontend development shell in separate folder. Initial dependency install passed; font dependencies added and need reinstall/build. No initial code pushed yet. No credentials or tenant storefront copied.
- New Subscription module working tree NOT registered/enabled yet. Models/migration/repository/contracts drafted; service/controllers/jobs/tests still to implement. Versioned plans immutable after publication, tenant subscriptions, separate commercial invoices/events/audit, short-lived persisted quotes and idempotent change requests, private merchant applications. Defaults are test data only, no live provider/payment/deployment.
- Commercial policy to implement: plan quotas nullable=unlimited,0=none; trial14days/grace7configurable; existing tenants grandfathered until explicitly enrolled; new merchant applications enrolled after review. Restrictions block new sales/writes while preserving servicing. Upgrade quotes15min, prorated with bcmath; downgrades scheduled and revalidated at boundary, never discard obligations. Test-payment events idempotent and cannot activate production provider flow. Renewal job creates invoices, never automatic simulated or real charges.

## Product review delivery — 18 November 2026, 13:20 Cairo
Backend583f2492, admin e159cfb, tenant94c8641 and vendor5c033a4 are pushed master. Product workflow suite37 passed157 assertions; final product/i18n dashboard suites admin64/tenant39/vendor51 pass and all development/production builds pass. Generated backend contracts match. Browser verified vendor submission, tenant correction, bilingual description/dimension edit, resubmission, tenant approval, outdated platform approval409 with retained reason, platform withdrawal and vendor refresh to Inactive/revision7. Fixed detail-tab draft loss, review/header refresh inconsistency, status-action review refresh, stale success/validation notices and machine conflict-code display. Import report1 comes from real worker with local fake storage; recognized row corrections now follow reader EN/AR without rewriting stored journal. Synthetic policy3 restores original document+expiry rules; no historical target, money or purchase changed. Product28 final Inactive, price/stock0. Docs new ENAR product-review guide, role links, three tours/six captioned screenshot clips (30/30/20s per language),23 captures generated. Structural docs check234 pages30 diagrams81 tours194 route entries passes; final build/browser playback/push still pending. Full roadmap remains active: carrier whole-order lifecycle, metrics/cohorts, consent growth, platform/discovery/customer overview and final cross-repo audit remain required. No live deployment.

## Product guide checkpoint — 18 November 2026
ClientDocs2667836 pushed master with234 pages,30 diagrams,81 tours,92 MP4 files. New EN/AR product-review pages, role links and roadmap status are published;23 synthetic dashboard captures and six20–30s localized clips. All six played to natural end, correct default captions, no media/console errors. Screenshot step/enlargement and single screen-guide anchor verified. Final build passed;234 rendered routes/links passed. Guide tabs64/65 left open. The final one-line diagram wording was rebuilt after playback; server3100 restarted (session16073). Backend source audit now selects planning24 for shipment item allocation, explicit complete packing seal, trusted evidence provenance and Order-owned whole-order transitions. No shipping implementation is claimed yet. Current parcel model lacks allocation/seal and signed callbacks do not emit the manual shipment event. Preserve unknown legacy timing and do not auto-mark paid/COD or trigger money from delivery. Whole roadmap remains active.

## Shipping packing foundation — work in progress, 18 November 2026
New local/uncommitted migration090000 creates shipment_fulfillment_manifests, shipment_item_allocations, shipment_fulfillment_events with composite order/tenant FK constraints and source enum helpers; adds nullable voided_at/reason to shipments. Three models, three enums, ENAR labels,8 schema tests cover cross-store/order ownership, immutable receipts and down/up retaining purchased records. Focused8/22 and fullShipping45/116 pass; Pint/diff check pass. No working database migration applied and no shipping behavior/API/UI or automatic order transition claimed. Do not regenerate front contracts until completing this boundary or otherwise account for the three new enum files. Next implement Packing context/repository/service/controllers/ACL and real allocation/seal/reopen/void business tests, then trusted carrier/manual evidence, Order-owned fulfillment port and concurrency, all4 dashboards and ENAR docs/media. planning24 records rules and verified source gaps. Existing callback writes shipment directly and emits no ShipmentStatusChanged; manual lifecycle has no allocation or trustworthy provenance. Order::updateStatus requires actorobject and does not lock fresh order before guard; do not passnull from automation. Shipping→Order existing dependency is allowed; Order must not importShipping to avoidcycle. Delivery cannot implyCODpaid; loyalty/settlement effects need review against actual contracts, not assumptions (Loyalty earning currently delivery-triggered and no explicit paidcheck in listener/service). Docs2667836 published and preview3100 session16073. Full goal stays active.

## Packing operator API checkpoint — 18 November 2026
Implemented current authenticated packing context, repository/service interfaces,14 admin/tenant/vendor packing routes, dedicated fulfillment ACLs, snapshot/fingerprint/retry rules, split allocations, explicit seal/reopen/void and immutable receipt history. Added tenant parcel creation deriving frozen seller; both creation paths block additions behind a confirmed manifest. Current Refund-owned settled unit counts reduce physical targets without erasing purchase quantities; monetary refunds alone do not. Fresh parcel locks block status/tracking/events on voided parcels; provider choices and label purchase also refuse voids. Operator APIs show void metadata; buyer tracking omits the explanation. FullShipping+ShippingProvider125 tests412 assertions passed, plus final privacy1/7; combined Order/Invoice/FlashSale98/304 passed for the preceding combined snapshot. Pint on36 ownedPHPfiles passes. Postman15 additions (14packing+tenantcreate),1167 URLs match fresh routes; fixed verifier to exitnonzero on missing URLs. Additive090000 migrated localMySQL and previewSQLite; producer counts unchanged (MySQL16orders32items7parcels; preview20/33/4). No packing fixtures or sales/money created. Dashboard controls, carrier/manual evidence provenance, Order-owned aggregate lifecycle and media remain to implement; fullroadmapnotcomplete. Other active chat continues broader competitive/auth/stock/recovery work in the shared tree. User explicitly requested pushing ALL current changes, including that work; checkpoint commits must not imply universal test verification.


## Order fulfillment next cut — inspected18November
Carrier evidence is now a real Shipping-owned ledger, with provider signature/binding and per-source replay checks; snapshots guard retained handoff and test flags. Do not use operational parcel status/timestamps alone for projection. Next implement an Order-owned proof/receipt port, not updateStatus(null): the existing manual method dereferences the actor and emits OrderDelivered. Automated history needs an explicit system origin and nullable actor, plus actual occurred_at separate from recorded created_at so MarketplaceOps cannot label a delayed Delivered-first observation as an on-time dispatch. Existing OrderService.prepareForDispatch owns stock confirmation and must be reused under fresh parent locks. confirmInventory is also used during paid-order settlement, so do not globally substitute physical remaining quantities without analysing confirmed/refunded reservation semantics. Existing Loyalty AwardDeliveredOrderLoyalty currently responds to delivery without checking payment or test proof; prevent unpaid COD/test proof from awarding real points, while handling later actual collection without forging another delivery. Review and outbound webhooks also consume OrderDelivered. Shipping projection must preserve source/test/unknown-time distinctions, recheck sealed per-item coverage and evidence under locks, retain contradictory signed observations without treating them as coherent proof, never resurrect Pending/Cancelled/Refunded orders, and use durable queued reconciliation for missed/failing projections. No projection/manual confirmation implementation exists yet.

Whole-order coordinator audit: Order receipts/phase uniqueness and schema are implemented locally, with actorless history, actual vs recorded timestamps, test metadata, Payment-owned release check, rollback and inventory call. Migration210000 applied to MySQL/isolated preview without producer changes. Local Shipping projection generation/retry/attention model+repository+jobs+service and migration220000 are drafted, UNBOUND and not active; source producers/scheduler not wired, migration220000 not applied yet. Before activation, implement a durable Order event-publication outbox: direct DB::afterCommit event dispatch can fail after commit, leaving a committed stage whose retry will not emit the missing event. Store pending publication atomically with the receipt, publish at-least-once via a tenant-aware worker, make recipient effects idempotent, and reconcile failed enqueue/delivery. Do not substitute logging for durable publication. Also finish mixed-credit COD dispatch commitments/expiry, payment-provider changes after physical release, paid-COD reward resumption, exclusion of test deliveries from verified-purchase review claims, and actual/unknown timing in MarketplaceOps before auto producer activation. The projection service currently has an off-by-default internal config guard and requires a real seal timestamp, not parse(null)->now. Broader final regression log is .capture-runtime/order-fulfillment-regression-final.log; currently live exec session24482. Initial broad run had one SQLite named-FK rollback failure, fixed with column-based SQLite foreign-key removal; focused schema5 passes. Latest reward guard9/27 passes including genuine paid path and legacy event metadata. Existing InnoDB two-connection Order lock test passes1/2 using random prefixed disposable tables in local schema. No new phase code pushed yet.

Activation blockers confirmed in current source: OrderService.updateStatus still directly permits shipped/delivered and therefore bypasses the new Payment-owned readiness/whole-order evidence port. Replace these generic transitions only together with explicit store-confirmation APIs and tenant/vendor/admin UI paths, so legitimate manual fulfillment is preserved. Loyalty listener still derives vendor from mutable product ownership and lacks later-paid COD/residual partial-refund earning; switch to immutable order snapshots and add durable paid-delivered reconciliation. Review SendReviewRequestJob cached scheduled marker lets a duplicate event send before the three-day delay; replace with durable due/sent delivery state before at-least-once publication is enabled. Test-delivered receipts must also be excluded from verified-purchase review eligibility, not just review-request email. Event outbox230000 and projection220000 are now applied on local MySQL/preview with unchanged producer counts; projection is bound and captures source work but default auto flag remainsfalse. Latest tests: publication17/91 plus recovery1/4; schema8/12; projection4/39; signed/evidence36/150 plus durable producer2/15. Integration boundary regression is running .capture-runtime/fulfillment-boundary-regression.log (session42619). No new backend phase pushed yet.
