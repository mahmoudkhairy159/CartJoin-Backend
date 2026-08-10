# Nullable Tenant-ID Decisions

**Resolved:** 2026-08-10

| Table/set | Decision | Rationale |
|---|---|---|
| `feature_flags` | Permanently hybrid (`T?`) | `NULL` is the platform default overridden by a tenant row. |
| `support_tickets` and children | Permanently hybrid (`T?`) | Platform support and tenant support share the workflow. |
| `audit_logs` | Permanently hybrid (`T?`) | Platform actor events legitimately have no tenant. |
| `payment_events` | Permanently hybrid (`T?`) | Unattributed provider events remain quarantined until a trusted payment mapping exists. |
| `upload_sessions` | Permanently hybrid (`T?`) | Platform and tenant imports use the same staging mechanism. |
| `dashboard_widget_snapshots` | Permanently hybrid (`T?`) | Platform, tenant, and vendor dashboards coexist. |
| `commerce_report_snapshots` | Permanently hybrid (`T?`) | Platform aggregates and tenant snapshots coexist. |
| `vendor_addresses` | Permanently hybrid (`T?`) | Vendor headquarters may be global; marketplace addresses may be tenant-specific. |
| `loyalty_tiers` | Backfill and tighten to `T-FIN` | A tier belongs to a single loyalty program; tenant identity is inherited from `loyalty_programs.tenant_id`. |
| `order_gift_card_redemptions` | Backfill and tighten to `T-FIN` | Every redemption belongs to one order and inherits `orders.tenant_id`. |

Both tightening paths are dry-run capable, report counts/checksums, delete no
rows, and have reversible migrations.
