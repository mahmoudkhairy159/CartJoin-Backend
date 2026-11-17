# CartJoin roadmap implementation

Authorized 17 November 2026: publish bilingual docs and start implementation of the approved Store/Marketplace roadmap. Focused backend tests and relevant regressions explicitly authorized.

## Phases
- [x] Publish docs and open EN/AR review pages. Docs main e798aee; EN/AR opened.
- [ ] Phase 0: source and migration audit, reconcile current behavior and decision gates.
- [ ] Phase 1: central customer identity, signup-origin tenant_id, private tenant relationships, capability enforcement.
- [ ] Phase 2: versioned plans, billing lifecycle, guided onboarding.
- [ ] Phase 3: Store journey and pilot readiness.
- [ ] Phase 4: Marketplace onboarding, servicing and settlement readiness.
- [ ] Phase 5: consent-aware growth and monitored integrations.
- [ ] Phase 6: separate global CartJoin acquisition frontend.
- [ ] Phase 7: opt-in discovery and customer-only aggregation.

## Decisions
Customer tenant_id is first-signup attribution only; normal login/profile changes cannot alter it. Commerce retains tenant ownership. No repeated signup per tenant. Current tenant storefront stays separate from future platform. No unverified production migration, provider commitment or commercial amount is assumed.

## Validation
Use focused PHPUnit tests and relevant regressions, static/style checks, frontend build/browser review as needed. Preserve unrelated changes. Publish only docs unless application publishing is requested separately.

## Errors
None yet.

## Additional authorization
User requests business-gap handling and impact checks across backend, all four frontends, and docs; final verified changes must be pushed to master. Preserve unrelated local changes. Test authorization includes focused and relevant regressions.

### First test run
CustomerIdentityFoundation: 13 passed / 5 failed because newly inserted Eloquent relationships did not hydrate database defaults. Set matching model defaults before retry.

- CLI preflight against configured MySQL failed (connection refused); handle as an explicit incomplete audit, exit 2, and verify sanitized output. SQLite test validation remains available.

### Current delivery boundary
First foundation slice is implemented and verified; full Phase 0 audit and Phase 1 auth cutover remain in progress. Later roadmap phases are not marked complete. MySQL preflight is now available after six reviewed development migrations; no reset/reseed. All scoped code/docs changes will be published to master.
