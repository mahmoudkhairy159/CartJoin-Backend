# Reporting & Analytics

> **Status**: Draft
> **Phase**: 8
> **Feature ID**: 011

## Overview

This feature provides structured business intelligence to all relevant actors: Tenant Admins see their store's performance across revenue, orders, inventory, coupons, and payments. Vendor Admins see their own revenue and order metrics scoped to the current tenant. Platform Admins see aggregate metrics across all tenants. All reports support period filters and are exportable to spreadsheet format. Dashboard widgets provide a cached real-time summary that refreshes every five minutes. Heavy aggregations are precomputed daily to keep report queries fast.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | View aggregate metrics across all tenants |
| Tenant Admin | auth:tenant-admin | Analyze their store's performance and export data for accounting |
| Vendor Admin | auth:vendor | View their revenue and order performance on the current tenant |

## User Stories

- As a **Tenant Admin**, I want to see my store's total revenue for this month compared to last month so that I can track growth.
- As a **Tenant Admin**, I want to export my order list to a spreadsheet so that I can use it in my accounting software.
- As a **Tenant Admin**, I want to see which products are low in stock and running out fast so that I can reorder in time.
- As a **Vendor Admin**, I want to see how many orders I fulfilled this month and my total earnings so that I can reconcile with my settlement payout.
- As a **Platform Admin**, I want to see combined revenue across all tenants for the last 30 days so that I can monitor platform health.

## Functional Requirements

### Revenue Reports

**REQ-011-001**: Tenant Admins can view a revenue report for any configurable period showing gross revenue, refunds, net revenue, average order value, and order count.
- Acceptance: A Tenant Admin selects "last 30 days" and sees a chart and table showing daily gross and net revenue, total refunds, and the average order value for the period.

**REQ-011-002**: Revenue reports can be broken down by product category, by vendor, or by payment method.
- Acceptance: A Tenant Admin views revenue broken down by category and sees "Electronics: $12,000, Clothing: $5,400" for the selected period.

**REQ-011-003**: Revenue comparisons show the selected period versus the prior equivalent period (for example, this month versus last month).
- Acceptance: The revenue report shows this month's $18,000 alongside last month's $15,000 and a "+20%" comparison indicator.

### Order Reports

**REQ-011-004**: Tenant Admins can view an order report showing order count, fulfilment rate, cancellation rate, and return rate for a configurable period.
- Acceptance: A Tenant Admin views the order report for the current quarter and sees total orders, the percentage fulfilled on time, and the percentage cancelled or returned.

**REQ-011-005**: Tenant Admins can view a list of all orders with filters for status, date range, customer, product, and payment method, and can sort the results.
- Acceptance: A Tenant Admin filters for all "cancelled" orders in the last 7 days; the list shows only those orders sorted by date.

### Inventory Reports

**REQ-011-006**: Tenant Admins can view an inventory report showing current stock levels, low-stock variants, and out-of-stock variants across all locations.
- Acceptance: An inventory report shows a list of all variants below the low-stock threshold, with their current available quantity and reorder urgency.

**REQ-011-007**: Tenant Admins can view an inventory movement history report for any variant or location over a configurable period.
- Acceptance: A Tenant Admin views the movement history for a specific variant and sees every inflow and outflow with date, reason, and quantity.

### Coupon Reports

**REQ-011-008**: Tenant Admins can view a coupon performance report showing each coupon's redemption count, total discount given, and revenue attributed to coupon-using orders.
- Acceptance: A Tenant Admin's coupon report shows "SAVE20 was redeemed 150 times, giving $3,000 in total discounts, on orders worth $25,000 combined."

### Payment Reports

**REQ-011-009**: Tenant Admins can view a payment report showing payment counts by status (paid, pending, failed, refunded) and payment method for a configurable period.
- Acceptance: A Tenant Admin views the payment report for last month and sees 420 successful payments, 12 failures, and 8 refunds broken down by gateway.

**REQ-011-010**: Tenant Admins can view a tax collected report showing total tax collected by tax zone and tax class for any period.
- Acceptance: A Tenant Admin's tax report shows "Egypt VAT 14%: $2,100 collected from 150 orders" for the selected month.

### Vendor-Scoped Reports

**REQ-011-011**: Vendor Admins can view a revenue report and an order report scoped to their vendor's sales on the current tenant.
- Acceptance: A Vendor Admin sees only orders containing their vendor's products; their revenue figures reflect only their items' totals, not the full order value.

**REQ-011-012**: Vendor Admin reports are always dual-scoped by their vendor identity and the current tenant.
- Acceptance: A Vendor Admin switching to a different tenant workspace sees a different set of orders and revenue figures for that tenant.

### Platform Aggregate Reports

**REQ-011-013**: Platform Admins can view aggregate metrics across all tenants for a configurable period, including total platform revenue, active tenants, total orders, and top-performing tenants.
- Acceptance: A Platform Admin views a monthly summary showing "$1.2M total platform GMV across 35 active tenants; top three tenants accounted for 60%."

**REQ-011-014**: Platform Admin reports aggregate data across all tenants simultaneously without revealing tenant-identifying details to inappropriate parties.
- Acceptance: The platform aggregate report shows totals; a Tenant Admin from Tenant A cannot access this report and cannot see Tenant B's numbers.

### Export

**REQ-011-015**: All reports can be exported to a spreadsheet file. Exports are processed in the background for large datasets; the Tenant Admin receives a notification with a download link when the export is ready.
- Acceptance: A Tenant Admin requests an export of 12 months of order data; they see a "generating export" message and receive a notification with a download link within a few minutes.

**REQ-011-016**: Export files are stored privately and are accessible only via a time-limited download link. The link expires after 24 hours.
- Acceptance: An export download link shared with an unauthorized person after 24 hours returns "link expired" rather than the file.

### Dashboard Widgets

**REQ-011-017**: Each actor sees a dashboard with widgets showing their most relevant metrics: Tenant Admins see today's orders, revenue, and low-stock alerts; Vendor Admins see their pending orders and earnings; Platform Admins see new tenants, total platform revenue, and flagged issues.
- Acceptance: A Tenant Admin opening their dashboard sees today's order count and revenue without needing to navigate to any report.

**REQ-011-018**: Dashboard widget data is cached and refreshes automatically at a maximum interval of five minutes. The cache is invalidated immediately when a relevant business event occurs (new order, payment confirmed, stock change).
- Acceptance: A Tenant Admin places a test order; the dashboard order count updates within five minutes (and typically much sooner if the cache was recently invalidated by the order event).

### Daily Snapshot Precomputation

**REQ-011-019**: A background job runs daily to precompute summary statistics (revenue, order count, average order value, refund total) for each completed day and stores them in a snapshot table.
- Acceptance: Accessing a revenue report for a date three months ago loads in under two seconds because the data is precomputed, not recalculated on demand.

## Success Criteria

- A 12-month revenue report for a tenant with 50,000 orders loads in under three seconds.
- An export of 10,000 order rows completes in the background and delivers a valid spreadsheet file via a download link.
- Dashboard widget data is never older than five minutes for any tenant.
- A Vendor Admin's reports never contain data from another vendor or another tenant, verified by checking the underlying query scope.

## Tenant Isolation Rules

- All report data is scoped to the tenant for Tenant Admin endpoints. No cross-tenant data leaks into tenant-level reports.
- Vendor Admin report queries are dual-scoped: vendor identity AND current tenant. A Vendor Admin cannot request reports for a different vendor or a tenant where their vendor is not approved.
- Platform Admin aggregate reports bypass the tenant scope explicitly and are protected by the admin guard and appropriate platform-level permissions.
- Export files are stored with tenant-scoped access controls; a file generated for Tenant A cannot be downloaded using a Tenant B session.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| CommerceReportSnapshot | A precomputed daily summary of key metrics | Yes |
| DashboardWidgetCache | Cached widget data per actor per tenant | Yes |
| AsyncJob | Background export or snapshot job tracker | Yes |

## Edge Cases

- A report requested for a future date range returns an empty result, not an error.
- The daily snapshot job skips the current day and only finalizes data for completed days to avoid including partial-day data.
- If the snapshot job fails for a day, that day's report loads using live query fallback rather than showing incorrect precomputed data.
- An export job that runs out of time due to extremely large data volumes is marked as failed; the admin can retry with a smaller date range.

## Assumptions

- Report data reads from confirmed transactional records only; pending or draft states are not included in revenue or order counts.
- The daily snapshot job runs at 01:00 in the platform's UTC timezone.
- Dashboard widgets are cached per actor type, actor ID, and tenant ID; different staff members on the same tenant share the same widget cache.
- Export file format is spreadsheet (XLSX) by default; CSV is also supported as an option.
- Reports are read-only; no business record is ever modified by a report or export request.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 007-orders-inventory (order and inventory data), 008-payments-finance (payment and refund data), 006-shopping-cart (coupon redemption data)
- **Enables**: No direct feature dependencies; supports operational decision-making for all other features

## Out of Scope

- Real-time streaming analytics dashboards
- Custom report builder allowing arbitrary query construction
- Business intelligence integrations (Data Warehouse, BI tools)
- Search query analytics (noted as a Phase 2 extension in 010-storefront-discovery)
- Customer behavior analytics and cohort analysis
