# CartJoin roadmap implementation

Authorized 17 November 2026: publish bilingual docs and start implementation of the approved Store/Marketplace roadmap. Focused backend tests and relevant regressions explicitly authorized.

## Phases
- [x] Publish docs and open EN/AR review pages. Docs main e798aee; EN/AR opened.
- [ ] Phase 0: source and migration audit, reconcile current behavior and decision gates.
- [x] Phase 1: central customer identity, signup-origin tenant_id, private tenant relationships, capability enforcement.
- [ ] Phase 2: versioned plans, billing lifecycle, guided onboarding.
- [ ] Phase 3: Store journey and pilot readiness.
- [ ] Phase 4: Marketplace onboarding, servicing and settlement readiness.
- [ ] Phase 5: consent-aware growth and monitored integrations.
- [ ] Phase 6: separate global CartJoin acquisition frontend.
- [ ] Phase 7: opt-in discovery and customer-only aggregation.

## Decisions
Customer tenant_id is first-signup attribution only; normal login/profile changes cannot alter it. Commerce retains tenant ownership. No repeated signup per tenant. Current tenant storefront stays separate from future platform. No unverified production migration, provider commitment or commercial amount is assumed.

## Validation
Use focused PHPUnit tests and relevant regressions, static/style checks, frontend build/browser review as needed. Preserve unrelated changes. Push verified scoped application and documentation changes to master; live deployment remains separate.

## Errors
None yet.

## Additional authorization
User requests business-gap handling and impact checks across backend, all four frontends, and docs; final verified changes must be pushed to master. Preserve unrelated local changes. Test authorization includes focused and relevant regressions.

### First test run
CustomerIdentityFoundation: 13 passed / 5 failed because newly inserted Eloquent relationships did not hydrate database defaults. Set matching model defaults before retry.

- CLI preflight against configured MySQL failed (connection refused); handle as an explicit incomplete audit, exit 2, and verify sanitized output. SQLite test validation remains available.

### Current delivery boundary
Central identity and bilingual dashboard/docs cutover is published. Mode enforcement and versioned test billing/onboarding are being implemented and verified. Later roadmap phases are not marked complete. MySQL preflight is now available after six reviewed development migrations; no reset/reseed. All scoped code/docs changes will be published to master.

## Centralized login execution — 17 November 2026
- [x] Global identity schema with immutable nullable signup attribution; relationships backfilled without merging customers.
- [x] Global password/recovery/social identity lookup, automatic store membership and request-store authorization.
- [x] Tenant-local status/default addresses, customer management, exports/groups/notifications; guest claims remain ownership-verified.
- [x] Four-frontend contract and regression checks; bilingual docs/screenshots and master publication.
- [ ] Remaining full roadmap after identity: mode enforcement, test-adapter billing/onboarding, Store/Marketplace readiness, growth, separate private CartJoin-Platform-Frontend and opt-in discovery.

Owner confirmed: use test adapters for payment/shipping/SMS until provider access; create separate private platform repository; test and push master only, no live deployment. Identity JWT identifies the global customer; each commerce request independently validates its storefront (host/header), never signup origin.

Billing checkpoint a565c369 is committed locally; master push awaits the current reviewed dashboard/docs release. Broad mode/commerce regression: 337 passed, two obsolete role-backfill fixtures corrected for the current development schema and both passed. Subscription/BaseModule 65 passed/897 assertions. Product offer policy 30 passed/73 assertions; mode return-window protection 7 passed/18 assertions. Browser verified EN/AR package comparison, application receipt/admin review, quote confirmation and simulated paid activation, with zero admin/tenant console errors. Added localized screenshot tours and bilingual guides. Remaining roadmap phases remain active work.
