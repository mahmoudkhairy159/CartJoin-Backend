# Order Checkout Workflow

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

Status: Target e-commerce workflow, not implemented yet.

```mermaid
sequenceDiagram
  participant Customer
  participant CartAPI
  participant OrderService
  participant PaymentService
  participant InventoryService
  participant DB
  Customer->>CartAPI: checkout cart
  CartAPI->>OrderService: create order draft
  OrderService->>InventoryService: reserve stock
  OrderService->>PaymentService: create payment intent
  PaymentService-->>Customer: payment confirmation data
  OrderService->>DB: store order, items, reservation, payment state
```
