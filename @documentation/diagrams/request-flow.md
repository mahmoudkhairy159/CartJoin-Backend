# Request Flow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Standard Request Lifecycle

```mermaid
sequenceDiagram
  participant Client
  participant Router
  participant TenantMiddleware as ResolveTenantMiddleware
  participant AuthMiddleware as AuthMiddleware
  participant PermMiddleware as PermissionMiddleware
  participant Controller
  participant FormRequest
  participant Service
  participant Repository
  participant Model
  participant DB as Database
  participant Resource as JsonResource

  Client->>Router: HTTP Request
  Router->>TenantMiddleware: Match route

  TenantMiddleware->>TenantMiddleware: Resolve tenant from subdomain/header/auth
  TenantMiddleware->>TenantMiddleware: app('current_tenant') = Tenant
  TenantMiddleware->>TenantMiddleware: TenantScope::setCurrentTenantId(id)
  TenantMiddleware->>AuthMiddleware: Forward

  AuthMiddleware->>AuthMiddleware: Validate Sanctum token
  AuthMiddleware->>AuthMiddleware: Load Admin / TenantAdmin / User
  AuthMiddleware->>PermMiddleware: Forward

  PermMiddleware->>PermMiddleware: Check permission key on actor
  PermMiddleware->>Controller: Authorized request

  Controller->>FormRequest: Validate input
  FormRequest->>FormRequest: authorize() check
  FormRequest->>FormRequest: rules() validation
  FormRequest-->>Controller: Validated data (or 422)

  Controller->>Service: businessAction(validatedData)
  Service->>Service: Business logic + DB::transaction()
  Service->>Repository: query / persist
  Repository->>Model: Eloquent operation
  Model->>Model: TenantScope appends WHERE tenant_id = ?
  Model->>DB: Execute query
  DB-->>Model: Result
  Model-->>Repository: Eloquent model(s)
  Repository-->>Service: Result
  Service->>Service: Fire domain events
  Service-->>Controller: Model or DTO

  Controller->>Resource: Make resource from model
  Resource-->>Controller: Shaped array
  Controller-->>Client: JSON { success, statusCode, data }
```

## Webhook Request Flow

```mermaid
sequenceDiagram
  participant Provider as Payment Provider
  participant WebhookRoute
  participant SigMiddleware as VerifySignatureMiddleware
  participant Controller
  participant PaymentEventRepo as PaymentEventRepository
  participant Job as ProcessPaymentWebhookJob
  participant Queue

  Provider->>WebhookRoute: POST /webhooks/stripe
  WebhookRoute->>SigMiddleware: Verify HMAC signature
  SigMiddleware-->>Provider: 403 if invalid
  SigMiddleware->>Controller: Valid request

  Controller->>PaymentEventRepo: Store raw event (idempotency_key check)
  PaymentEventRepo-->>Controller: Stored or duplicate detected
  Controller->>Job: dispatch(event) on critical queue
  Job->>Queue: Queued
  Controller-->>Provider: 200 OK (immediate)

  Queue->>Job: Process async
  Job->>Job: Parse event type
  Job->>Job: Update payment_intent / payment / order
  Job->>Job: Fire domain events
```

## Error Response Flow

```mermaid
flowchart TD
  Exception --> Handler[App Exception Handler]
  Handler --> T{Exception type}
  T -->|ValidationException| V422[422 + errors object]
  T -->|AuthenticationException| V401[401 Unauthenticated]
  T -->|AuthorizationException| V403[403 Forbidden]
  T -->|ModelNotFoundException| V404[404 Not found]
  T -->|ThrottleRequestsException| V429[429 Too many requests]
  T -->|PaymentGatewayException| V502[502 Payment gateway error]
  T -->|Other| V500[500 Internal server error\nlog details, hide from client]
```
