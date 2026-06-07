# Dependency Map

## Active Dependency Direction

```mermaid
flowchart LR
  Admin --> Core
  Admin --> Tenant
  Admin --> User
  Admin --> Notification
  Tenant --> Core
  Tenant --> User
  Tenant --> Notification
  User --> Tenant
  User --> Notification
  Core --> Admin
  Core --> Tenant
  Core --> User
  Notification --> Admin
  Notification --> Tenant
  Notification --> User
  Area --> Tenant
  Area --> User
```

## Shared Infrastructure

- `app/Traits`: response, uploads, export formatting.
- `app/Support`: import preview, phone normalization, datetime normalization.
- `bootstrap/app.php`: middleware aliases, providers, scheduler, exception rendering.
- `config`: auth, cache, queue, filesystems, modules, notifications, services.

## Commerce Dependency Rule

Future commerce modules should depend on shared infrastructure modules. Shared infrastructure should not depend on commerce modules unless a deliberate integration point is introduced through events, contracts, or configuration.
