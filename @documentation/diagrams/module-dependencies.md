# Module Dependencies

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

```mermaid
flowchart TD
  Commerce[Future commerce modules] --> Core
  Commerce --> Tenant
  Commerce --> User[Customer/User]
  Commerce --> Area
  Commerce --> Notification
  Admin --> Tenant
  Admin --> Core
  User --> Tenant
  Notification --> User
  Notification --> Tenant
  Core --> Area
  Driver[Legacy Driver] -. legacy .-> Vehicle[Legacy Vehicle]
  Maintenance[Removed Maintenance] -. removed .-> LegacyCleanup[Legacy cleanup]
  HR[Legacy HR] -. legacy .-> Driver
  TenantRoute[Missing Legacy TenantRoute] -. unresolved .-> User
  Trip[Missing Legacy Trip] -. unresolved .-> LegacyCleanup
```
