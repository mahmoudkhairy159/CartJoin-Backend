# Orders & Inventory

> **Status**: Draft
> **Phase**: 4
> **Feature ID**: 007

## Overview

This feature covers the complete purchase lifecycle from checkout initiation to order delivery. Checkout is an eight-step orchestrated flow that validates the cart, collects addresses, selects shipping, calculates server-side totals, atomically reserves stock, creates an immutable order record, and initiates payment. The order lifecycle is governed by a strict state machine with a full history trail. Inventory tracks stock balances, reservations, and movements per variant per location, with atomic reservation logic that prevents any oversell scenario.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | View orders and inventory across all tenants |
| Tenant Admin | auth:tenant-admin | Manage orders, update status, run manual stock adjustments, export data |
| Vendor Admin | auth:vendor | View and fulfill orders containing their vendor's items on the current tenant |
| Customer | auth:api | Place orders, view order history, cancel eligible orders |
| Public Visitor | none | Complete guest checkout when tenant allows it |

## User Stories

- As a **Customer**, I want to complete checkout in a guided flow so that I can pay for my cart and receive an order confirmation.
- As a **Customer**, I want to view my order history so that I can track what I have purchased.
- As a **Customer**, I want to cancel an order that has not yet shipped so that I can change my mind.
- As a **Tenant Admin**, I want to see all orders placed on my store with status filters so that I can manage fulfillment efficiently.
- As a **Tenant Admin**, I want to manually adjust stock levels and record the reason so that my inventory records match physical reality.
- As a **Tenant Admin**, I want to receive a notification when a product's stock falls below a threshold so that I can reorder before running out.
- As a **Vendor Admin**, I want to view and fulfill orders containing my vendor's products so that I can manage my own fulfillment pipeline.

## Functional Requirements

### Checkout Flow

**REQ-007-001**: Checkout begins with a full cart validation confirming all variants are active, all quantities are available in inventory, the applied coupon is still valid, and the cart has not expired.
- Acceptance: If any variant in the cart has become out-of-stock between adding to the cart and starting checkout, the customer receives a specific error identifying which items are unavailable before proceeding.

**REQ-007-002**: The customer provides or confirms a billing address and a shipping address during checkout.
- Acceptance: A customer who already has saved addresses can select one from their address book; a new customer enters their address during this step.

**REQ-007-003**: The system resolves available shipping methods and rates based on the delivery address and presents them to the customer for selection.
- Acceptance: A customer in Cairo sees the shipping methods and rates configured for the Egypt zone; a customer in London sees UK shipping options.

**REQ-007-004**: The final order totals are calculated entirely server-side immediately before inventory is reserved. The calculation covers subtotal, flash sale adjustments, coupon discount, automatic promotion discounts, tax, and shipping.
- Acceptance: A customer submitting manipulated totals in the checkout request is charged the server-calculated amount; the submitted amounts are ignored entirely.

**REQ-007-005**: Inventory is reserved atomically for all cart items simultaneously as a single step. If any single item's reservation fails due to insufficient stock, the entire checkout is aborted and all partially-reserved items are released.
- Acceptance: A cart with three items where one item has no available stock fails checkout entirely; no reservations are created for the other two items.

**REQ-007-006**: A reservation holds the stock for 15 minutes. If payment is not completed within this window, the reservation expires and the stock is released automatically.
- Acceptance: A customer who starts checkout but abandons it after 15 minutes sees their items become available to other customers; if they return after the window, they must restart checkout.

**REQ-007-007**: The order is created with a status of "pending" after inventory is successfully reserved. Order totals and item details are immutable once the order is created.
- Acceptance: An order created with a subtotal of $95.00 cannot have that total modified by any subsequent action; refunds and adjustments are tracked in separate records.

**REQ-007-008**: Guest checkout is supported when the tenant has enabled the guest checkout setting. Guest orders capture email and phone instead of a user account reference.
- Acceptance: A visitor completes checkout on a tenant with guest checkout enabled; an order is created without requiring registration, and an order confirmation email is sent to the provided email address.

**REQ-007-009**: Each order receives a unique, human-readable order number in the format `{TENANT_CODE}-{YEAR}{MONTH}-{SEQUENCE}` where the sequence is tenant-specific and increments atomically.
- Acceptance: The first order in January 2026 on the "ACME" tenant receives order number `ACME-202601-00001`; the second order receives `ACME-202601-00002`.

### Order State Machine

**REQ-007-010**: Orders follow a defined set of allowed status transitions. The system rejects any transition that is not in the allowed set.
- Acceptance: Attempting to move an order directly from "pending" to "shipped" without going through "confirmed" and "processing" returns an error.

**REQ-007-011**: The valid transition path is: pending → confirmed (payment succeeds) or cancelled (payment fails or times out); confirmed → processing or cancelled (admin action before shipment); processing → shipped; shipped → delivered; delivered → refund_requested; refund_requested → refunded or back to delivered (if rejected).
- Acceptance: An order that has been shipped cannot be cancelled through the normal cancellation flow; it must go through the return/refund workflow instead.

**REQ-007-012**: Every order status transition is recorded in a history log capturing the new status, the timestamp, and the actor who triggered the change.
- Acceptance: Viewing an order's history shows a chronological record of every status change with who made it and when.

**REQ-007-013**: Cancelling an order that has already had payment confirmed triggers an automatic refund initiation.
- Acceptance: A Tenant Admin cancels a confirmed, paid order; a refund record is automatically created for the full order amount and the payment module processes the refund.

**REQ-007-014**: Tenant Admins can add internal notes to any order visible only to staff, not to the customer.
- Acceptance: A Tenant Admin adds a note "Customer requested gift wrapping" to an order; the note appears in the admin order detail but not in the customer-facing order view.

### Order Snapshots (Immutability)

**REQ-007-015**: Each order item captures an immutable snapshot of the product name, variant details, unit price, quantity, tax amount, and any discount applied at the time of purchase.
- Acceptance: A product's price changes after an order is placed. The existing order still shows the original purchase price in all views and reports.

**REQ-007-016**: Delivery addresses are snapshotted into the order record at the time of placement and are not affected by subsequent changes to the customer's address book.
- Acceptance: A customer changes their address after placing an order; the order's delivery address remains what it was when the order was placed.

### Inventory Balances

**REQ-007-017**: Inventory is tracked per product variant per location. Each location has three figures: on-hand (total physical stock), reserved (held for pending orders), and available (on-hand minus reserved).
- Acceptance: A variant with 20 units on-hand and 3 reserved by pending orders shows 17 available; a new customer can add up to 17 units to their cart.

**REQ-007-018**: Tenant Admins can configure one or more inventory locations (warehouses, branches) and manage stock balances per location.
- Acceptance: A Tenant Admin with two warehouse locations can view the available stock at each location independently and transfer stock between them.

**REQ-007-019**: Atomic inventory reservation prevents overselling. The reservation operation uses a database-level update that only succeeds if the available quantity is sufficient; concurrent attempts for the same stock race safely and the loser is rejected.
- Acceptance: Two customers simultaneously attempt to reserve the last unit of a variant; exactly one succeeds and completes checkout, the other receives an "out of stock" message.

**REQ-007-020**: Every stock change (purchase receipt, order fulfillment, manual adjustment, transfer, return) creates an inventory movement record that serves as the permanent audit trail.
- Acceptance: Looking at the movement history for a variant shows every inflow and outflow with the reason, quantity, date, and the actor who triggered it.

### Manual Inventory Adjustments

**REQ-007-021**: Tenant Admins can perform manual stock adjustments (increase or decrease) and must provide a reason for each adjustment.
- Acceptance: A Tenant Admin records a +10 adjustment for receiving new stock with the reason "PO receipt"; the adjustment appears in the movement history with the Tenant Admin's name and timestamp.

**REQ-007-022**: Vendor Admins can view inventory levels for their vendor's products and may perform adjustments for those variants, subject to their permissions.
- Acceptance: A Vendor Admin viewing inventory for their product line can see on-hand, reserved, and available quantities per location, but cannot see inventory for another vendor's products.

### Low-Stock Alerts

**REQ-007-023**: When a variant's available quantity drops to or below the low-stock threshold (configured per tenant), an alert notification is sent to the Tenant Admin.
- Acceptance: A variant with a low-stock threshold of 5 triggers an alert when the available quantity reaches 5 or fewer; the alert shows the product name, variant details, and current available count.

**REQ-007-024**: The low-stock threshold is configurable per tenant with a platform default of 5 units.
- Acceptance: A Tenant Admin sets their low-stock threshold to 10; variants that drop to 10 or fewer available units trigger the alert.

### Vendor Order Views

**REQ-007-025**: Vendor Admins can view orders that contain items sold by their vendor, scoped to the current tenant. They see only their own vendor's line items within each order.
- Acceptance: An order containing items from Vendor A and Vendor B is visible to both vendors' admins, but each vendor admin sees only their own items, not the other vendor's items or pricing.

**REQ-007-026**: Vendor Admins can update the fulfillment status for their order items (such as marking items as picked, packed, or dispatched).
- Acceptance: A Vendor Admin marks their items in order ACME-202601-00042 as "dispatched"; this appears in the order's fulfillment activity for the Tenant Admin to review.

## Success Criteria

- Two customers simultaneously attempting to buy the last unit of a product results in exactly one successful checkout and one rejection.
- An order's totals, item prices, and delivery address are the same when viewed one year after the order was placed as they were at the moment of placement.
- The checkout flow completes in the correct sequence: cart validation → address → shipping selection → total calculation → inventory reservation → order creation → payment initiation.
- A low-stock notification is received by the Tenant Admin within one minute of the stock dropping to the threshold level.

## Tenant Isolation Rules

- All orders, order items, inventory balances, reservations, and movements are scoped to the tenant. A Tenant Admin from one tenant cannot access another tenant's orders or inventory.
- Inventory reservations are tenant-scoped; a reservation on Tenant A does not affect stock visibility on Tenant B even for the same physical product.
- Vendor Admin order queries are dual-scoped: vendor identity AND current tenant. Vendor Admins see only their vendor's items within the current tenant's orders.
- Guest checkout orders belong to the tenant where the checkout occurred; the guest's email is not linked to other tenants.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Order | The immutable record of a purchase transaction | Yes |
| OrderItem | An immutable snapshot of a purchased variant with price and quantity | Yes |
| OrderAddress | A snapshotted billing or shipping address for an order | Yes |
| OrderStatusHistory | A log entry for each order status transition | Yes |
| InventoryLocation | A physical or virtual stock location (warehouse, store) | Yes |
| InventoryBalance | The on-hand, reserved, and available quantities per variant per location | Yes |
| InventoryReservation | A temporary hold on stock during an active checkout | Yes |
| InventoryMovement | An immutable record of every stock change | Yes |
| InventoryAdjustment | A manually recorded stock correction with reason and actor | Yes |

## Edge Cases

- If payment initiation fails after inventory is reserved, the reservation is released and the order is cancelled.
- If a customer's reservation expires and they return to complete checkout, they must restart from the cart validation step.
- A Tenant Admin cancelling an order that is in "processing" status but payment has already been captured must trigger a refund; the system enforces this automatically.
- An inventory adjustment that would result in a negative on-hand count is rejected with an error.
- An order placed during a flash sale campaign captures the flash sale price in the order snapshot; the flash sale sold_count is incremented atomically when payment is confirmed.

## Assumptions

- Inventory reservations expire after 15 minutes by default; this is configurable per tenant.
- Cart expiry and reservation release background jobs run every minute.
- The order number sequence resets at the start of each month per tenant.
- Vendor Admin order access is limited to read and fulfillment-status updates; they cannot change payment status, cancel orders, or modify pricing.
- Platform Admin order access is read-only for cross-tenant visibility; they can escalate to Tenant Admins for any mutations.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 003-product-catalog (variants and pricing), 004-vendor-marketplace (vendor order scope), 006-shopping-cart (cart consumed by checkout), 009-shipping-fulfillment (shipping rate applied at checkout)
- **Enables**: 008-payments-finance (order record required for payment), 009-shipping-fulfillment (shipment linked to order), 011-reporting-analytics (order data drives revenue reports), 012-reviews-returns (reviews and returns linked to orders), 013-gift-cards-loyalty (loyalty points earned on confirmed orders)

## Out of Scope

- Order splitting across multiple vendors (multi-vendor orders are fulfilled by each vendor independently, but the order record is unified)
- B2B purchase orders and quote workflows
- Subscription repeat orders (covered in 016-platform-operations)
- Multi-location inventory transfer automation
