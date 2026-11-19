# FlashSale Module

Flash sales are tenant-owned campaigns that offer a fixed decimal price on selected variants for a limited window. A campaign can limit promotional units independently of physical stock and can cap units per signed-in buyer.

## Campaign management

- Staff create drafts and enroll eligible variants. The existing activate action publishes a draft immediately or schedules it using the configured start. Complete UTC start and end timestamps are required to publish. The storefront labels phases as draft, scheduled, active, ended, cancelled, or archived while the API retains the existing numeric status values.
- Published eligibility uses an inclusive start and exclusive end. Scheduler workers record lifecycle transitions and events. Visibility and pricing use the timestamps, so a late worker does not move the promotion window.
- Published windows for the same tenant and variant cannot overlap. Adjacent windows are allowed. Legacy overlaps use the earliest start and then campaign ID while staff review them.
- Tenant operators can edit or bulk-enroll variants and preview the changes. Quota edits cannot reduce a cap below accepted, held, and sold units. Published or referenced campaigns and enrollments are retained when removed. Ending or cancelling stops new allocations and preserves existing orders and accepted holds.
- New campaigns default to merchandise discount stacking off. Staff can enable combinations for the campaign. Eligible shipping discounts still follow the coupon's own requirements. The flash price must beat the effective eligible price before flash is applied.
- Platform admins can inspect and edit permitted metadata. The separate flash-sales.moderate permission allows an audited stop or cancellation with a reason.

## Buyer experience

The storefront shows active and upcoming campaign pages scoped to the resolved storefront tenant. An offer points to the actual discounted variant and carries its effective price and currency. A null allocation means unlimited promotional units. An exhausted allocation can coexist with stock available at the ordinary price.

An optional per-buyer cap counts the signed-in customer's open holds and consumed units during the campaign. Guests can purchase unrestricted offers and can continue at the next eligible price for account-limited offers. The entire quantity on a line must fit both limits to receive the flash price. Buyers can reduce quantity to seek the remaining discounted units.

A cart quote previews the deal. Scarce units are reserved only when the order is placed. Checkout recalculates the quote and validates quote_revision before creating an invoice. A rejected stale quote requires the buyer to review the new amounts and confirm again. The order line and allocation preserve the source and exact discount for later settlement and reporting.

Authenticated customers can subscribe to upcoming campaigns in their active storefront. Launch reminders produce one localized in-app notice for an eligible campaign. Staff with campaign visibility receive lifecycle notices.

## Checkout and payment

- Promotional allocations and physical stock are reserved in the same order transaction. A captured allocation counts toward sold units once. Held and COD-accepted allocations count against the remaining campaign limit.
- An unpaid order holds units for the configured inventory reservation interval, 15 minutes by default. Cash on delivery commits capacity when acceptance is recorded. Bank transfer buyers have 24 hours to submit proof, and a timely proof under review keeps the reservation.
- If one vendor order is cancelled before any physical handoff on a flash-sale COD invoice, the uncollected payment follows the exact amount due for the surviving orders. The payment retains the originally accepted amount for audit. Captured payments stay immutable.
- A gateway attempt that can still capture keeps both allocations reserved. When an overdue attempt cannot be classified from local evidence, the invoice needs reconciliation before those units can be offered again.
- Failure, expiry without a payable attempt, or eligible pre-capture cancellation releases the allocation. A refund after capture is reported separately and does not replenish the original promotional budget. Replays reuse existing checkout or settlement receipts.
- Historical attributed lines can still be counted through the legacy listener. The allocation ledger covers newly placed orders. Older lines without reliable attribution cannot be identified from prices alone.

## Marketplace proposals

An approved vendor workspace can submit terms for its own eligible variant when a tenant opens proposals. The vendor proposes the sale price, total units, optional per-buyer cap, maximum markdown per unit, and whether merchandise stacking is allowed. The proposal shows the maximum discount exposure before approval.

A tenant approver accepts or rejects a specific proposal revision. A replacement keeps the same enrollment history and requires fresh review. Withdrawal and vendor relationship revocation stop new offers. Existing allocations retain their accepted terms. The vendor funds the flash markdown and the existing commission and settlement workflow starts from the frozen paid pricing facts. The campaign does not add a tenant-funded subsidy.

Tenant reports include held, COD-accepted, paid, released, refunded, and legacy-counted units, plus paid promotional merchandise and flash markdown by currency. The vendor report is restricted to the vendor's own approved offers. The report identifies legacy units and unreconciled money separately.

## API endpoints

Paths in this table are relative to the guard's API v1 prefix.

| Guard | Endpoints |
|---|---|
| Admin | GET /flash-sales, GET and PUT /flash-sales/{id}, POST /flash-sales/{id}/moderate |
| Tenant campaigns | GET and POST /flash-sales, GET /flash-sales/schedule-options, GET, PUT and DELETE /flash-sales/{id}, POST /flash-sales/{id}/activate, /end, /cancel |
| Tenant enrollments | GET and POST /flash-sales/{id}/products, POST /flash-sales/{id}/products/bulk, PATCH and DELETE /flash-sales/{id}/products/{variantId} |
| Tenant marketplace | GET /flash-sales/{id}/proposals, POST /flash-sales/{id}/proposals/{proposalId}/approve or /reject, GET /flash-sales/{id}/report |
| Vendor | GET /flash-sales, GET and POST /flash-sales/{id}/proposals, DELETE /flash-sales/{id}/proposals/{proposalId}, GET /flash-sales/{id}/report |
| User | GET /flash-sales/active, /upcoming, /{slug} and authenticated GET, PUT and DELETE /flash-sales/{id}/reminder |

Tenant and storefront scope comes from the tenancy context. The vendor surface additionally requires the authenticated vendor and an approved link in the selected X-Tenant-ID workspace. Separate approval and reporting permissions apply to staff. Cross-tenant and cross-vendor resources return 404.

## Counter repair and staged rollout

Deploy the grouped quota predicate to every confirmation writer before repairing data. Run a read-only reconciliation for the selected tenant. Compare the stored count and provable count before using apply with the reviewed count.

~~~shell
php artisan flash-sales:reconcile 12
php artisan flash-sales:reconcile 12 --enrollment=45
php artisan flash-sales:reconcile 12 --enrollment=45 --apply --expect=120
~~~

The command uses confirmation history and immutable enrollment attribution. It reports orphaned, mismatched, and unprovable rows for manual review and never changes order prices. Apply records the reviewed difference and marks the proven legacy lines to keep confirmation replay idempotent. Existing over-cap history remains visible.

Roll out the additive migrations and compatible readers before moving checkout writers to the allocation path. To stage by tenant, set FLASH_SALE_ENABLED_TENANT_IDS to the comma-separated allowlist of reconciled tenants. The default is * for all tenants. An empty value disables new flash prices. Existing accepted claims can still settle or release. Monitor quote revisions, allocation mismatches and expiry, unresolved gateway payments, and reminder failures during rollout.
