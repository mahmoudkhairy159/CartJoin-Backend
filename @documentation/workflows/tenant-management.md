# Tenant Management Workflow

```mermaid
sequenceDiagram
  participant Admin
  participant TenantController
  participant Request
  participant TenantService
  participant Repo
  participant DB
  Admin->>TenantController: create/update tenant, branch, owner, admin, contract
  TenantController->>Request: validate tenant ownership and unique fields
  TenantController->>TenantService: orchestrate operation
  TenantService->>Repo: persist tenant aggregate data
  Repo->>DB: tenant-related tables
```

Contract flows require manual review until missing TenantContract model drift is fixed.