# Database ERD

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

```mermaid
erDiagram
  TENANTS ||--o{ TENANT_ADMINS : has
  TENANTS ||--o{ TENANT_BRANCHES : has
  TENANTS ||--o{ USERS : has
  COUNTRIES ||--o{ STATES : has
  STATES ||--o{ CITIES : has
  USERS ||--o{ NOTIFICATIONS : receives
  TENANTS ||--o{ FUTURE_PRODUCTS : owns
  TENANTS ||--o{ FUTURE_ORDERS : owns
  FUTURE_PRODUCTS ||--o{ FUTURE_ORDER_ITEMS : sold_as
  FUTURE_ORDERS ||--o{ FUTURE_ORDER_ITEMS : contains
  FUTURE_ORDERS ||--o{ FUTURE_PAYMENTS : paid_by
  FUTURE_ORDERS ||--o{ FUTURE_SHIPMENTS : fulfilled_by
  DRIVERS ||--o{ VEHICLES : legacy_transport
  DRIVERS ||--o{ LEAVE_REQUESTS : legacy_transport
```

This ERD is a migration view, not a complete generated schema. The full table inventory remains in ../database.md.
