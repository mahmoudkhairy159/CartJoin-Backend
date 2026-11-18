# CartJoin roadmap implementation

Authorized 17 November 2026: publish bilingual docs and start implementation of the approved Store/Marketplace roadmap. Focused backend tests and relevant regressions explicitly authorized.

## Active checkpoint —19November2026

Global verified customer signup and tenant-neutral recovery are implemented, tested and published (Backend ac04bdce, Platform 11c8826, Docs 7cc64ad/2b5f9eb). Both 25-second English/Arabic clips played to completion with correct captions, RTL and no broken images. Global registration retains NULL signup origin and adds no store membership before trusted store access.

Cart recovery is published in Backend 04e44e81 and Tenant 5b693db, guarded and default-off: consumer/privacy/stock 23 tests/81 assertions, Inventory read port 6/25. Final Tenant 10 tests include initial Arabic and live language switching for all retained dates; production build passed after the notice theme fix (Tenant 153310b/7dfb6a6). Additive Auth, Cart recovery, encrypted notification outbox and the existing missing cart-item flash-sale column were applied to local MySQL and the named preview with original-row semantic hashes/counts unchanged. Actual accepted-test, consent-suppressed and transient-failure fixtures are visible in isolated Tenant 4318 against fixed named SQLite API 8001; main API 8000 stays untouched. Eight actual EN/AR screenshots and two captioned 24-second guided-screenshot clips are committed in Docs c2e3c00. Both clips ended at24/24 with matching captions, no broken images/errors and working interactive steps; both retry dialogs were cancelled and attempts remained1/3. Clean candidate documentation build/checks passed248pages/48diagrams/91tours/203routes. Final acceptance record publication is the current checkpoint before next implementation.

Remaining after this checkpoint: durable acquisition/purchase cohorts, genuinely observed browsing funnels and operational KPI definitions; reminder delivery monitoring/operator recovery and connector acceptance; then requirement-by-requirement roadmap and cross-dashboard acceptance. Existing webhook retry, billing outbox repair and MarketplaceOps queues are already built; audit their complete workflows instead of calling the infrastructure missing. Storage/message automation metering is proposed capacity extension, not an existing charge promise. Live deployment/provider activation remain separate; automatic fulfillment OFF. Each next feature must be tested/documented/pushed before the next implementation. Another chat actively changes shared master/worktrees; preserve all unowned work. Root is sole publisher for this agent team.

Next Review slice was audited read-only: existing durable scheduling marks sent_at at Notification-work creation, before transport acceptance; child enqueue/transport failure can be stranded. Add scoped durable correlated transport work and an operator reasoned retry view, preserve historical transport-unknown states and fixed/bounded policies, default-off guarded test delivery. Fix unreviewed eligibility to match tenant/product/customer uniqueness (a prior-order product review must suppress another invitation). Explicit buyer/local relationship eligibility must not depend on staff-sensitive global active scopes. Existing generic queue retries are present and their payload retryUntil is fixed; do not invent a sliding-deadline issue or describe all Notification infrastructure as absent.

## Phases
- [x] Publish docs and open EN/AR review pages. Docs main e798aee; EN/AR opened.
- [ ] Phase 0: source and migration audit, reconcile current behavior and decision gates.
- [x] Phase 1: central customer identity, signup-origin tenant_id, private tenant relationships, capability enforcement.
- [x] Phase 2: versioned plans, billing lifecycle, guided onboarding.
- [ ] Phase 3: Store journey and pilot readiness.
- [ ] Phase 4: Marketplace onboarding, servicing and settlement readiness.
- [ ] Phase 5: consent-aware growth and monitored integrations.
- [ ] Phase 6: separate global CartJoin acquisition frontend.
- [ ] Phase 7: opt-in discovery and customer-only aggregation.

## Decisions
Customer tenant_id is first-signup attribution only; normal login/profile changes cannot alter it. Commerce retains tenant ownership. No repeated signup per tenant. Current tenant storefront stays separate from future platform. No unverified production migration, provider commitment or commercial amount is assumed.

## Validation

Remaining Phase4 hardening: finish client-guide rendering/playback verification and publication; complete carrier→whole-order lifecycle integration and explicit dispatch metrics/cohorts. Product review, dedicated publisher/import authority, material vendor-edit invalidation, receipt-backed corrections queue and all three dashboard workflows are implemented, tested and pushed. New-offer policy/evidence eligibility, actionable overdue queue, bounded evidence-only reconciliation and verified cancellation actor membership are implemented and tested. Existing local fixtures and policies must not rewrite historical targets or cause automatic penalties.

Current Phase4 checkpoint: backendd081101b, tenant3c983a6, vendor86a1063, adminc90cb93 and docs26aa34b are published. Admin55 focused/related checks and builds pass. Operations and publication readiness have EN/AR browser evidence. New guides add27 captures,3 interactive tours and6 localized30–40s captioned screenshot clips; all played to completion, with the updated tenant clips40s. Docs232 pages28 diagrams78 tours194 route entries and builds pass. Product+MarketplaceOps129 tests434 assertions plus final evidence/locale12 tests63 assertions pass; related Order62 tests177 assertions pass. MySQL read queries pass. Next implement planning23 producer review receipts, permissions and material edits; then carrier/order lifecycle, metrics, consent and discovery. The full roadmap remains active.
Use focused PHPUnit tests and relevant regressions, static/style checks, frontend build/browser review as needed. Preserve unrelated changes. Push verified scoped application and documentation changes to master; live deployment remains separate.

## Errors
None yet.

## Additional authorization
User requests business-gap handling and impact checks across backend, all four frontends, and docs; final verified changes must be pushed to master. Preserve unrelated local changes. Test authorization includes focused and relevant regressions.

### First test run
CustomerIdentityFoundation: 13 passed / 5 failed because newly inserted Eloquent relationships did not hydrate database defaults. Set matching model defaults before retry.

- CLI preflight against configured MySQL failed (connection refused); handle as an explicit incomplete audit, exit 2, and verify sanitized output. SQLite test validation remains available.

### Current delivery boundary
Central identity and bilingual dashboard/docs cutover is published. Mode enforcement, versioned test billing/onboarding and separate public package/application frontend are published with focused regression and browser evidence. Later roadmap phases are not marked complete. MySQL preflight is now available after six reviewed development migrations; no reset/reseed. All scoped code/docs changes will be published to master.

## Centralized login execution — 17 November 2026
- [x] Global identity schema with immutable nullable signup attribution; relationships backfilled without merging customers.
- [x] Global password/recovery/social identity lookup, automatic store membership and request-store authorization.
- [x] Tenant-local status/default addresses, customer management, exports/groups/notifications; guest claims remain ownership-verified.
- [x] Four-frontend contract and regression checks; bilingual docs/screenshots and master publication.
- [ ] Remaining full roadmap after identity: mode enforcement, test-adapter billing/onboarding, Store/Marketplace readiness, growth, separate private CartJoin-Platform-Frontend and opt-in discovery.

Owner confirmed: use test adapters for payment/shipping/SMS until provider access; create separate private platform repository; test and push master only, no live deployment. Identity JWT identifies the global customer; each commerce request independently validates its storefront (host/header), never signup origin.

Billing checkpoints a565c369, 5562b3bc and a9236b95 are pushed to backend master. Admin791776c, tenant8df49d6, private platform0ac04ba and docsdd507eb are pushed. Broad mode/commerce regression: 337 passed, two obsolete role-backfill fixtures corrected for the current development schema and both passed. Subscription/BaseModule 65 passed/897 assertions. Product offer policy 30 passed/73 assertions; mode return-window protection 7 passed/18 assertions. Browser verified EN/AR package comparison, application receipt/admin review, quote confirmation and simulated paid activation, with zero admin/tenant console errors. Added localized screenshot tours and bilingual guides. Remaining roadmap phases remain active work.

Phase3 active: manual carrier external callbacks now fail closed; signed test carrier uses tenant credentials, durable scoped event receipts, monotonic tracking and deterministic private PDF labels. Ten callback/label tests passed40 assertions; SMS encrypted ten-minute local test outbox/OTP bridge tests passed5/18. ShippingProvider regression still running; migration not yet applied outside tests. Online customer payment test adapter, seller servicing/SLA, consent growth and opt-in discovery remain implementation work.

ShippingProvider callback/label regression passed37/121; additional manual-label and wrong-tenant checks passed. SMS/Auth/Notification regression passed110/358. Signed receipt migration applied to development MySQL and preview SQLite without reset or reseed. Provider and SMS adapter implementation under final review; online customer payment simulation remains next.

18 November provider checkpoint: shipping/SMS pushed4e65f4ed. Customer payment simulator implemented and guarded by local/testing+flag, explicit buyer/store ownership and test-intent evidence. Payment/Invoice/Refund regression251 passed987 assertions; focused simulation12 passed66; credit-note display/currency/isolation1 passed7. Definitive decline cancels invoice/orders and releases holds; never retry against released stock. Frontend payment field/status mismatches and blank credit notes corrected, bilingual browser walkthrough in progress.

Provider docs/media checkpoint e72de7f pushed, EN/AR32s clips played to completion and contextual image steps verified; fixed supplementary-tour duplicate anchor with optional anchor prop. Next Store UI gap: tenant form forces uploads even for generated test labels; vendor requires numeric provider IDs. In progress: safe shipment-scoped eligible-provider lookup with named label mode, explicit manual-file validation after scope checks, nested label-delete ownership/evidence protection, permanent test marker. Carrier provider lookup tests running. Tenant/vendor UI not yet changed. Remaining: Marketplace SLA/review/appeal/expiry and queues, tenant-purpose growth consent, opt-in global discovery and customer purchase overview. No new feature is marked shipped before verification.

Shipment provider lookup/evidence contract regression37 passed139 assertions. Tenant UI now being wired to the server label_mode (manual/carrier/test); vendor dropdown remains to implement. Backend locks shipment before label deletion to serialize against signed callbacks. Current changes are not yet published.

18 November carrier UI progress: backend provider lookup/evidencef7e5c763, tenant policy permission/API5eacc6b6, replay/late-booking protection0bf5fbf9 pushed. Tenant named provider/test generation/policy UI and vendor named provider/test generation UI implemented locally; tenant17 focused tests, vendor7 focused+4i18n tests passed; development/prod builds pass so far (final tenant prod after policy still needed). Existing untranslated Arabic JSON configuration label corrected. Local SQLite fixtures provider5, tenantShipment3, vendor1 shipment4 prepared; tenant policy enabled through UI with explicit review, no real booking. Browser capture underway; no CUA completion summary yet for this carrier portion. Found/fixed alternate customer carrier tracking missing buyer ownership and enum serialization plus rawheader controller bypass. New tracking privacy3 tests9 assertions pass; broader Shipping regression pending. Carrier status domain event/Order lifecycle integration still to analyze with operational roadmap, along with SLA/review/appeal/expiry, consent and discovery.

18 November expiry delivery: backend8db1df30, admin7ef78b1 and vendoree9b240 are pushed. Additive expiry migration applied to MySQL and preview SQLite without reset. Full Vendor48 tests127 assertions pass; admin26 tests plus final13 updated-dialog checks, vendor17 tests and all affected production/development builds pass. Storefront56aa211 renewable basket routing9 tests/prod build passed. English/Arabic expiry screens captured with synthetic metadata and no actual file upload, expired approval disabled, explicit no-change review default verified. Docs4-step/32s EN+AR clips played to completion with correct default captions and no console/media errors; docs230 pages26 diagrams75 tours/build passed and published. New MarketplaceOps orchestration boundary/policy-target/case decisions are saved in planning22 to avoid Vendor/Order dependency cycles. No operational policy/case module is implemented yet. Remaining work: MarketplaceOps queues/review/appeal/servicing integration, consent-aware recovery/funnels/integrations, separate-platform completion and opt-in discovery/customer-only aggregation. Goal remains active; no live deployment.


18 November packing UI checkpoint: tenant/vendor command workspaces and admin read-only oversight implemented, dedicated route/order/shipment links, independent can_create_parcel capability. Shipping/provider128 tests426 assertions and dashboard related suites admin53/tenant44/vendor44 pass; development/production builds pass. Synthetic preview order21 confirmed packing revision6 remains confirmed and unpaid, no dispatch/delivery. ENAR guide and32s screenshot clips added; final browser playback/route check/master publication in progress. Full phase4 and the full roadmap remain incomplete; next trusted evidence provenance and Order-owned aggregate transitions, then metrics/growth/platform/discovery.
