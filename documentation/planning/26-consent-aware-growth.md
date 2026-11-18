# Consent-aware growth: implementation boundary

The tenant-purpose customer consent foundation is implemented separately from campaign dispatch. See `documentation/modules/notification.md` for its contract. Customer identity is global; signup tenant attribution must never authorize store access or substitute for the acting tenant.

## Next independently publishable slices

1. **Retained-fact reporting:** extend existing Reports snapshots with first-signup counts separately from tenant purchase cohorts. Current carts are mutable snapshots, not a retained browsing/checkout funnel. Never infer page views, historic abandonment timestamps or marketing attribution from missing facts. Cohorts must be computed with tenant predicates before first-purchase grouping; vendors must not see other vendors' customers. Guarded test transactions must not inflate operational figures.
2. **Bounded cart recovery:** queue tenant-aware evaluation using a dedicated deduplicated ledger. Recheck purpose/channel consent, notice version, eligible global account, current non-empty/unexpired cart, unchanged cart facts, purchases after scheduling and valid contact at delivery time. Record suppression separately from failure, cap attempts/retries, surface exhausted work for attention, and expire stale candidates. Send only through a guarded test adapter until provider access and activation are separately ready. No real campaigns or secrets in client media.
3. **Measured follow-up:** count attempts and accepted test-adapter deliveries honestly, without calling them delivered messages or attributed recovered revenue. True campaign conversion needs retained campaign references and a documented observation window before it is reported.

These slices remain future work until their implementation, focused regression tests, dashboard walkthrough and bilingual docs are published. This file is analysis, not evidence of shipped recovery or funnels.
