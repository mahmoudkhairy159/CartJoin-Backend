# Tenant Module Audit

**Reviewed:** routes on Admin/Tenant/User/Vendor surfaces; controller auth and permissions; FormRequests and validation envelope; resources; services and repository boundaries; models and tenancy traits; migrations and constraints; imports/exports/jobs; providers/config/ACL; translations; feature tests; Tenant/Branch docs, workflow, BRS, specs 027 and 077; API reference and Postman drift

## Summary

- Critical: 0 · High: 1 · Medium: 7 · Low: 0 · **Total: 8**
- All 8 findings resolved 2026-08-14 (review-and-refactor pass). Postman collection regeneration (`documentation/postman/_build_user.cjs`) and `php artisan migrate` were **not** run as part of this pass — the reviewer must run the build script and migrations before this closes out operationally.

## Findings

| ID | Finding | Category | Severity | Priority | Status |
|---|---|---|---|---|---|
| [BUG-001](BUG-001-storefront-branch-browsing-broken-by-context-migration.md) | Storefront branch browsing is broken by an incomplete tenant-context migration | bug | high | P1 | resolved |
| [AUTH-001](AUTH-001-show-actions-require-update-permission.md) | Tenant and branch show actions require update permission | auth | medium | P1 | resolved |
| [DATA-001](DATA-001-tenant-settings-use-database-enums.md) | Tenant settings persist closed sets as database-native enums | data | medium | P2 | resolved |
| [DATA-002](DATA-002-owner-replacement-is-not-atomic.md) | Tenant owner replacement is not atomic | data | medium | P1 | resolved |
| [ARCH-001](ARCH-001-tenant-service-bypasses-repository-boundary.md) | TenantService bypasses repository and service-interface boundaries | arch | medium | P2 | resolved |
| [PERF-001](PERF-001-excel-exports-and-previews-run-synchronously.md) | Tenant Excel exports and import previews run synchronously on API workers | perf | medium | P2 | resolved |
| [ARCH-002](ARCH-002-import-jobs-use-default-queue.md) | Tenant import jobs use the default queue instead of imports | arch | medium | P2 | resolved |
| [DOC-001](DOC-001-tenancy-documentation-mixes-old-and-new-mechanisms.md) | Tenant documentation mixes pre-adoption and canonical tenancy mechanisms | doc | medium | P1 | resolved |

## Coverage notes

- Confirmed Tenant-owned branch/settings/address models use automatic scope traits where classified and branch repository reads retain explicit tenant predicates.
- Confirmed tenant branch cross-tenant show/update/delete paths use explicit tenant lookup and return 404.
- Confirmed FormRequests inherit the project validation envelope and both enums implement the required helper set.
- `BranchVendorAccess` is currently unused and Inventory explicitly defers branch-level grants; no speculative enforcement finding was filed.
- Tests were inspected but not run, per repository instruction.

