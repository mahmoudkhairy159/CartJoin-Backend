# Product Catalog Workflow

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

Status: Target e-commerce workflow, not implemented yet.

```mermaid
sequenceDiagram
  participant TenantAdmin
  participant ProductAPI
  participant ProductService
  participant DB
  TenantAdmin->>ProductAPI: create or update product, variant, media, category
  ProductAPI->>ProductService: validate tenant ownership and catalog rules
  ProductService->>DB: persist product catalog records
  ProductService-->>TenantAdmin: product resource
```

Build this as a new Product and Category module. Do not reuse Vehicle module as the product catalog.
