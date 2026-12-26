# Report query scope

Customer cohorts, merchant lifecycle, order operations and shopping funnel use the route guard for snapshot generation, reads, status and exports. An admin can select one store with a positive `tenantId` in the URL. Omit it for a platform-wide snapshot. A body selector or `tenant_id` cannot select a store. Tenant and vendor reports always use the authenticated workspace.

`reports/export-operations` accepts a status and the unchanged `next_cursor` or `prev_cursor` received in `data.pagination`. The response lists up to 25 operations in descending creation ID order. Pagination uses the database key while each operation exposes its public UUID for follow-up requests.

## Revenue and report periods

Tenant and platform revenue use captured payments. Seller revenue uses the seller's captured orders for both headline totals and currency rows. Seller provider totals and payment counts include direct payments and frozen allocations that match the payment, intent, tenant, invoice, currency and order. Shared legacy payments without an attributable share contribute no provider amount. Wallet and gift card amounts reduce the external balance. Checkout version 4 onward also deducts loyalty discounts. Earlier order totals already include those discounts. Only external refunds reduce the external balance.

Seller revenue definition 2 excludes older currency breakdowns from reads and downloads. Regenerate the affected period or request a new export. The operations list marks outdated revenue and profit exports as failed. Failed and cancelled operations allow a retry until expiry. Repeating a retry returns the same child operation.

Generic activity reports count events from the first local midnight through the last day, ending immediately before the next local midnight. Customer registration in a store follows the tenant membership timestamp.

## Persistence and worker recovery

Commerce, coupon campaign and profit repositories query the underlying facts. Profit sales and refunds stream in batches of 200. Inventory totals and low stock counts use a single aggregate query. The snapshot repository selects approved sellers for scheduled reports and prunes snapshots for one store after 90 days.

Workers require a saved work record before dispatch and a successful claim before generation. A rejected cohort completion rolls back the snapshot and retains the existing retry policy. Private export cleanup only removes files belonging to an unaccepted attempt.
