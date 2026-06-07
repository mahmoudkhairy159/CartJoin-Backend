# Architecture Diagram

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

```mermaid
flowchart LR
  Admin[Admin client] --> API[Laravel API]
  Tenant[Tenant admin client] --> API
  Customer[Customer client] --> API
  API --> Auth[JWT guards and permissions]
  Auth --> Modules[Reusable foundation modules]
  Modules --> AdminM[Admin]
  Modules --> TenantM[Tenant]
  Modules --> UserM[Customer from User]
  Modules --> CoreM[Core]
  Modules --> AreaM[Area]
  Modules --> NotificationM[Notification]
  Modules --> DB[(Single shared database)]
  Modules -. future .-> Commerce[Product, cart, order, inventory, payment, shipping]
  Legacy[Driver, Vehicle, HR, Trip, TenantRoute; Maintenance removed] -. remove/refactor .-> Modules
```
