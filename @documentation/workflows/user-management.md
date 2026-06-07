# User Management Workflow

```mermaid
sequenceDiagram
  participant Actor
  participant UserController
  participant Request
  participant UserService
  participant DB
  Actor->>UserController: create/update/import/assign parent-child
  UserController->>Request: validate tenant and contract fields
  UserController->>UserService: enforce user rules
  UserService->>DB: users, OTPs, auth providers, parent_child_relationships
```

Parent-child operations require records to belong to the same tenant.