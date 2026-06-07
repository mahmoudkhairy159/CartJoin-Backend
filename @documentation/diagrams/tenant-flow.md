# Tenant Flow

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

```mermaid
flowchart TD
  Tenant[Tenant organization] --> TenantAdmin[Tenant admin]
  Tenant --> Branches[Tenant branches]
  Tenant --> Customers[Customer accounts from User module]
  Tenant --> Products[Future products]
  Tenant --> Orders[Future orders]
  Tenant --> Inventory[Future inventory]
  Tenant --> Notifications[Notifications]
  TenantContract[TenantContract legacy/refactor point] -. Requires Manual Review .-> Tenant
```
