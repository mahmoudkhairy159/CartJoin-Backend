# Implementation findings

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
