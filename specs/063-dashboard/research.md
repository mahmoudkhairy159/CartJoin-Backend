# Research: Dashboard Module

## Decisions

1. Order and Payment are live and replace the old unavailable-widget plan.
2. Initial widgets use indexed live aggregates plus five-minute cache; snapshots remain forward-compatible storage only.
3. Aggregate SQL belongs in DashboardRepository. This preserves the required layering and avoids importing producer Eloquent models.
4. Vendor sales use `order_items → products` because order-item snapshots do not carry `vendor_id`; tenant predicates are applied to both sides of the join.
5. Vendor workspace authorization is delegated to the shared `ResolveVendorTenantMiddleware`, then repeated as query scoping in the repository.
6. Money is returned as decimal strings. Unknown or surface-incompatible widget keys return 404; valid empty metrics return zero.

## Rejected Alternatives

- Placeholder/unavailable commerce widgets: obsolete now that producers exist.
- Cross-module Model imports: weakens module boundaries.
- Scheduled snapshots immediately: unnecessary complexity before aggregate cost is measured.
- Customer dashboard: undocumented and out of scope.
