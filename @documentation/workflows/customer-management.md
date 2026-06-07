# Customer Management Workflow

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

Status: Target e-commerce workflow, partially supported by the current User module.

```mermaid
sequenceDiagram
  participant Customer
  participant UserAPI
  participant CustomerService
  participant DB
  Customer->>UserAPI: register, login, update profile, manage addresses
  UserAPI->>CustomerService: validate account and tenant context
  CustomerService->>DB: users plus future customer profile/address tables
  UserAPI-->>Customer: account resource
```

Refactor the current User module away from passenger and route-shift assumptions before treating it as a complete customer module.
