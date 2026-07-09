# Phase 1 Data Model: Tenant Module — Compliance Audit

No new entities. No schema migrations except an optional additive ACL-seeder step (REQ-027-006, not a table change).

## Existing Entities (unchanged schema)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| Tenant | `tenants` | code (auto-generated, unique), type, is_active | No (platform-level) |
| TenantBranch | `tenant_branches` | tenant_id (FK), name (translatable), slug | Yes |
| BranchAddress | `branch_addresses` | branch_id (FK) | Yes (via branch) |
| BranchVendorAccess | `branch_vendor_accesses` | branch_id, vendor_id | Dual (tenant + vendor) |
| TenantSetting | `tenant_settings` | tenant_id (FK) | Yes |

## Code-Level Changes (not schema)

| Class | Before | After |
|---|---|---|
| `User/TenantBranchController::index()`/`show()` | No enforced tenant scoping | Requires a validated `tenant_id`/`code` query param; all queries filtered by it; `show()` 404s if the branch doesn't belong to that tenant |
| `Admin/TenantBranch/UpdateTenantBranchRequest`, `Tenant/TenantBranch/UpdateTenantBranchRequest` | `TenantBranch::findOrFail(request('id'))` | `TenantBranch::findOrFail($this->route('id'))` |
| `TenantServiceInterface` | Missing `import`/`export`/`validateImport` | Declares all three, matching `TenantService`'s existing implementation |
| `TenantBranchServiceInterface` | Same gap | Same fix |
| `tenant-api.php` routes | Includes `dealer-platform/tenants` + `{id}` pointing at nonexistent methods | Routes removed |
| `config/acl.php` (optional) | Branch endpoints reuse `tenants.*` keys | New `tenant-branches.*` keys added; existing role grants seeded to include them |
| `Tenant.php`, `TenantBranch.php`, `BranchVendorAccess.php`, `TenantRepository.php`, `TenantService.php`, `Contracts/TenantServiceInterface.php` | No `strict_types` | `declare(strict_types=1);` added |

## Documentation Changes (not code, tracked as tasks)

| File | Before | After |
|---|---|---|
| `documentation/modules/tenant.md` | Describes `stancl/tenancy`, `HasDomains`, domain-based resolution, `status` suspend/activate | Describes `ResolvesTenantContext` guard-based resolution, `is_active` boolean lifecycle |
| `documentation/multitenancy.md` | Same | Same correction |
| `documentation/workflows/tenant-management.md` | Documents a suspend/activate workflow with no corresponding route | Removes/corrects the nonexistent workflow section |

## State Transitions

None — `is_active` remains a simple boolean toggle (`toggleIsActive`), unchanged by this audit.
