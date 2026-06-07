# Payment Workflow

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

Status: Target e-commerce workflow, not implemented yet. Composer dependencies include Stripe, but a dedicated Payment module is still missing.

```mermaid
sequenceDiagram
  participant Customer
  participant PaymentAPI
  participant Stripe
  participant Webhook
  participant OrderService
  Customer->>PaymentAPI: request payment intent for order
  PaymentAPI->>Stripe: create intent
  Stripe-->>PaymentAPI: client secret/status
  Stripe->>Webhook: payment event
  Webhook->>OrderService: mark order paid or failed
```
