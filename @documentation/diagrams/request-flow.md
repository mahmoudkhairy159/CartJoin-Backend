# Request Flow

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

```mermaid
sequenceDiagram
  participant Client as Admin/Tenant/Customer Client
  participant Middleware as API Middleware
  participant Controller as Module Controller
  participant Request as Form Request
  participant Service as Service
  participant Repo as Repository
  participant DB as Single Database
  Client->>Middleware: API request
  Middleware->>Middleware: language, timezone, auth, permissions
  Middleware->>Controller: routed module action
  Controller->>Request: validate payload and tenant ownership
  Controller->>Service: execute use case
  Service->>Repo: query or persist
  Repo->>DB: tenant-scoped data access
  Service-->>Controller: result
  Controller-->>Client: ApiResponseTrait envelope
```
