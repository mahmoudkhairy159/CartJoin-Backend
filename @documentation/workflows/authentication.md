# Authentication Workflow

```mermaid
sequenceDiagram
  participant Client
  participant Controller
  participant Request
  participant Service
  participant Guard as JWT Guard
  participant DB
  Client->>Controller: login / OTP / reset request
  Controller->>Request: validate credentials or OTP payload
  Controller->>Service: authenticate or issue OTP
  Service->>DB: read actor and OTP records
  Service->>Guard: issue or refresh token
  Guard-->>Client: JWT response
```

Admin, tenant, user, and driver surfaces implement separate auth controllers. Driver guard configuration requires manual review.