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
