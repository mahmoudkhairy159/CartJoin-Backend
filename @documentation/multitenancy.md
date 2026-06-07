# Multitenancy

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.


## E-Commerce Multitenancy Posture

The target system is single-database multitenancy. Tenant-owned commerce records should be scoped by tenant_id, with additional commerce boundaries such as store_id, vendor_id, customer_id, order_id, product_id, cart_id, and inventory_location_id where appropriate.

Existing tenant contracts and admin contract supervision are reusable only as a pattern for scoped administration. The current TenantContract implementation requires manual review because model classes are missing and several contract-related relationships are tied to transport concepts such as vehicles and routes. For e-commerce, refactor this boundary into tenant plans, subscriptions, agreements, store entitlements, or a simpler tenant scope.
## Tenant Architecture

This is single-database multitenancy. Tenant identity is stored with tenant_id, and operational contract scope is stored with tenant_contract_id. Tenant admins authenticate through tenant-api and carry tenant_id. Restricted admins are limited through tenant_contract_supervisors and contract-supervisor scopes.

```mermaid
flowchart TD
  Tenant[Tenant] --> TenantAdmin[Tenant admins]
  Tenant --> Branches[Tenant branches]
  Tenant --> Contracts[Tenant contracts]
  Contracts --> Users[Users / passengers]
  Contracts --> Supervisors[tenant_contract_supervisors]
  Admins[Admins] --> Supervisors
  TenantAdmin -->|tenant_id from JWT actor| Tenant
  Users -->|tenant_id and tenant_contract_id| Tenant
```

## Isolation Mechanisms

- Tenant admin controllers derive or verify tenant_id from auth(tenant-api)->user()->tenant_id.
- AdminTenantContractAccessService calculates supervised tenant contract IDs.
- AdminTenantContractSupervisorScope filters models with direct tenant_contract_id for restricted admins.
- AdminTenantContractSupervisorRelationScope filters through parent relationships.
- Form requests validate tenant_contract_id against tenant_id where implemented.

## Tenant-Aware Models

| Module | Model | Evidence | Path |
| --- | --- | --- | --- |
| Admin | Admin | supervisedContracts: belongsToMany(\Modules\Tenant\App\Models\TenantContract::class, 'tenant_contract_supervisors', 'admin_id', 'tenant_contract_id') ->withTimestamps() | Modules/Admin/App/Models/Admin.php |
| Tenant | Tenant | owners: hasMany(TenantOwner::class, 'tenant_id'), users: hasMany(User::class, 'tenant_id') | Modules/Tenant/App/Models/Tenant.php |
| Tenant | TenantAdmin | tenant_id, tenant: belongsTo(Tenant::class), role: belongsTo(TenantRole::class, 'role_id') | Modules/Tenant/App/Models/TenantAdmin.php |
| Tenant | TenantAdminFcmToken | tenantAdmin: belongsTo(TenantAdmin::class) | Modules/Tenant/App/Models/TenantAdminFcmToken.php |
| Tenant | TenantAdminNotificationSetting | tenantAdmin: belongsTo(TenantAdmin::class, 'tenant_admin_id') | Modules/Tenant/App/Models/TenantAdminNotificationSetting.php |
| Tenant | TenantAdminProfile | admin: belongsTo(TenantAdmin::class, 'admin_id') | Modules/Tenant/App/Models/TenantAdminProfile.php |
| Tenant | TenantBranch | tenant_id, tenant: belongsTo(Tenant::class) | Modules/Tenant/App/Models/TenantBranch.php |
| Tenant | TenantBranchTranslation | tenant reference | Modules/Tenant/App/Models/TenantBranchTranslation.php |
| Tenant | TenantContractBranch | tenant_contract_id, tenantContract: belongsTo(TenantContract::class, 'tenant_contract_id'), tenantBranch: belongsTo(TenantBranch::class, 'tenant_branch_id') | Modules/Tenant/App/Models/TenantContractBranch.php |
| Tenant | TenantOTP | admin: belongsTo(TenantAdmin::class, 'admin_id') | Modules/Tenant/App/Models/TenantOTP.php |
| Tenant | TenantOwner | tenant_id, tenant: belongsTo(Tenant::class) | Modules/Tenant/App/Models/TenantOwner.php |
| Tenant | TenantRole | tenantAdmins: hasMany(TenantAdmin::class, 'role_id') | Modules/Tenant/App/Models/TenantRole.php |
| Tenant | TenantRoleTranslation | tenant reference | Modules/Tenant/App/Models/TenantRoleTranslation.php |
| Tenant | TenantTranslation | tenant_id | Modules/Tenant/App/Models/TenantTranslation.php |
| User | User | tenant_id, tenant: belongsTo(Tenant::class) | Modules/User/App/Models/User.php |

## Risks

- Requires Manual Review: TenantContract and ContractAdditionalRequest are referenced by providers/services but model files are missing.
- Requires Manual Review: driver-api routes use an auth guard absent from config/auth.php.
- Requires Manual Review: admin contract middleware references absent TenantRoute and Trip modules.
- Isolation is distributed across controllers, requests, services, middleware, and scopes, so future code must apply the correct checks deliberately.