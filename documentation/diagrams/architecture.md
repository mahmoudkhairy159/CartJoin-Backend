# Architecture Diagram

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Full System Architecture

```mermaid
flowchart TD
  subgraph Clients
    AC[Admin Client]
    TC[Tenant Client]
    VC[Vendor Client]
    UC[User Client]
    PC[Public / Storefront]
  end

  subgraph API_Layer["API Layer"]
    AR[admin-api.php\n/api/admin/]
    TR[tenant-api.php\n/api/tenant/]
    VR[vendor-api.php\n/api/vendor/]
    UR[api.php\n/api/user/]
    PR[public-api.php\n/api/public/]
    WR[webhooks/\npayment + shipping]
  end

  subgraph Middleware_Stack["Middleware Stack"]
    TRes[TenancyMiddleware]
    Auth[Auth Guard\nadmin / tenant-admin / api]
    Perm[PermissionMiddleware]
    Rate[RateLimiter]
  end

  subgraph App_Layer["Application Layer"]
    Ctrl[Controller\nthin orchestrator]
    Req[FormRequest\nvalidation + authz]
    Svc[Service\nbusiness logic]
    Repo[Repository\nDB queries]
    Mdl[Eloquent Model\n+ BelongsToTenant]
    Res[JsonResource\nAPI output shaping]
  end

  subgraph Async["Async Infrastructure"]
    Jobs[Background Jobs\ncritical / default / exports / imports]
    Events[Domain Events\nOrderPlaced, PaymentSucceeded...]
    Notif[Notification Channels\nemail / push / SMS / database]
  end

  subgraph Storage["Storage Layer"]
    DB[(MySQL / PostgreSQL\nSingle Shared DB)]
    Cache[(Redis Cache\ndashboard, catalog)]
    Queue[(Redis Queue\njob processing)]
    Files[File Storage\nS3 / local disk]
  end

  AC --> AR --> TRes --> Auth --> Perm --> Ctrl
  TC --> TR --> TRes --> Auth --> Perm --> Ctrl
  VC --> VR --> VRes[ResolveVendorTenant\n validates tenant_vendors] --> Auth --> Perm --> Ctrl
  UC --> UR --> TRes --> Auth --> Ctrl
  PC --> PR --> Rate --> Ctrl
  WR --> Rate --> Ctrl

  Ctrl --> Req
  Ctrl --> Svc
  Svc --> Repo
  Repo --> Mdl
  Mdl --> DB
  Ctrl --> Res

  Svc --> Events
  Events --> Jobs
  Jobs --> Queue
  Jobs --> Notif
  Notif --> Notif

  Svc --> Cache
  Mdl --> Files
```

## Request Path (Simplified)

```
HTTP Request
  → Tenancy initialization middleware (calls tenancy()->initialize($tenant))
  → Auth guard (validates token, loads actor)
  → Permission middleware (checks ACL key)
  → Controller (delegates to service)
  → FormRequest (validates input)
  → Service (business logic + transaction)
  → Repository (Eloquent queries, filtered by BelongsToTenant trait)
  → Model → Database
  → JsonResource (shapes output)
  → ApiResponseTrait envelope
  → JSON response
```

## Tenant Isolation in Architecture

```mermaid
flowchart LR
  Request --> ResolveTenant[Resolve Tenant\nfrom domain/header/auth]
  ResolveTenant --> SetContext[tenancy initialize Tenant]
  SetContext --> BelongsToTenant[BelongsToTenant trait active]
  BelongsToTenant --> Query[All tenant-model queries\nauto-add WHERE tenant_id = ?]
  Query --> DB[(Shared DB)]
```
