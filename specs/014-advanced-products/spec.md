# Advanced Products

> **Status**: Draft
> **Phase**: 11
> **Feature ID**: 014

## Overview

This feature extends the product catalog with capabilities that address B2B and specialty commerce scenarios. It adds customer groups and price lists for wholesale and VIP pricing, pre-order support for products not yet in stock, backorder support to continue selling when stock is exhausted, volume and bulk pricing tiers for quantity-based discounts, minimum and maximum order quantity enforcement per variant, restock notification subscriptions for out-of-stock items, and price-drop alerts for products on a customer's wishlist.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Tenant Admin | auth:tenant-admin | Configure customer groups, price lists, pre-order settings, bulk pricing tiers |
| Vendor Admin | auth:vendor | Manage advanced pricing and availability settings for their vendor's products |
| Customer | auth:api | Shop at group-specific prices, subscribe for restock and price drop notifications |
| Public Visitor | none | Browse products with accurate availability status (pre-order, backorder, in stock) |

## User Stories

- As a **Tenant Admin**, I want to create a wholesale customer group with a dedicated price list so that my B2B buyers see their negotiated prices automatically.
- As a **Tenant Admin**, I want to enable pre-orders for a product so that customers can purchase before it arrives in stock.
- As a **Tenant Admin**, I want to set a minimum order quantity of 5 for a variant so that I do not sell at a loss on small quantities.
- As a **Customer**, I want to subscribe to a restock notification for a sold-out product so that I am notified as soon as it is available again.
- As a **Customer**, I want to receive an alert when a product I wishlist drops in price so that I know the best time to buy.
- As a **Customer** in a wholesale group, I want to see my negotiated prices automatically at checkout without needing a coupon code.

## Functional Requirements

### Customer Groups and Price Lists

**REQ-014-001**: Tenant Admins can create named customer groups (such as Retail, Wholesale, and VIP) and assign customers to groups.
- Acceptance: A Tenant Admin creates a "Wholesale" group, adds 10 business customers to it; those customers see wholesale pricing in the storefront.

**REQ-014-002**: Tenant Admins can create price lists linked to customer groups, with specific prices per product variant and optional validity windows.
- Acceptance: A price list for the Wholesale group sets product A's variant at $80 instead of the regular $100; Wholesale customers see $80 and Regular customers see $100 when browsing.

**REQ-014-003**: Price list prices take precedence over the regular product price but are overridden by an active flash sale price.
- Acceptance: A Wholesale customer browsing a product with a flash sale sees the flash sale price ($70), not their group's price list price ($80), until the flash sale ends.

**REQ-014-004**: Price lists can have validity dates. An expired price list reverts customers to the regular product price.
- Acceptance: A quarterly price list that expires on March 31 causes Wholesale customers to see regular prices starting April 1 without any manual action.

**REQ-014-005**: The full price resolution order is: (1) active flash sale, (2) active customer group price list, (3) bulk pricing tier based on quantity, (4) regular variant price.
- Acceptance: A customer in no group, purchasing 10 units of a product, qualifies for the bulk pricing tier and sees the volume discount rather than the regular price.

### Pre-Orders

**REQ-014-006**: Tenant Admins can enable pre-order mode for a product variant, specifying an optional expected availability date and a custom "pre-order" message.
- Acceptance: A variant with pre-order enabled and an expected date of "March 1" displays "Pre-order — Ships March 1" on the product page and allows customers to add it to their cart.

**REQ-014-007**: Pre-order items are purchasable even when inventory on-hand is zero. Inventory reservations for pre-order items are flagged as "backorder" type to distinguish them from regular reservations.
- Acceptance: A pre-order variant with zero on-hand stock can be added to the cart and completed through checkout; the order item shows the expected availability date.

**REQ-014-008**: Order confirmation communications for orders containing pre-order items include a notice about the pre-order items and their expected ship dates.
- Acceptance: A customer who places an order with one in-stock item and one pre-order item receives a confirmation email clearly identifying the pre-order item and its expected availability.

### Backorders

**REQ-014-009**: Tenant Admins can enable backorder mode for a product variant, optionally setting a maximum number of units that can be on backorder simultaneously.
- Acceptance: A variant with backorder enabled and a limit of 20 units can be purchased by up to 20 customers when stock is zero; the 21st customer sees "out of stock."

**REQ-014-010**: Product availability labels accurately reflect the variant's state: "In Stock" for available inventory, "Ships in X days" for backorder, "Pre-order" for pre-order, and "Out of Stock" when backorder is disabled and stock is zero.
- Acceptance: A visitor browsing four variants of the same product sees different availability labels on each based on their respective stock and backorder settings.

### Volume and Bulk Pricing Tiers

**REQ-014-011**: Tenant Admins can configure quantity-based pricing tiers for any product variant, where purchasing more units results in a lower unit price.
- Acceptance: A variant configured with bulk pricing (1–4 units at $100, 5–9 units at $90, 10+ units at $80) shows the $90 price when a customer adds 6 units to their cart.

**REQ-014-012**: Bulk pricing tiers are applied automatically based on the quantity in the cart at the time of checkout. The tier is recalculated server-side and never taken from the client.
- Acceptance: A customer who changes their quantity from 3 to 8 units sees the cart total recalculate automatically to reflect the 5+ unit tier price.

### Minimum and Maximum Order Quantities

**REQ-014-013**: Tenant Admins can set a minimum order quantity per variant. Customers adding fewer than the minimum are shown an error and the cart is not updated.
- Acceptance: A variant with a minimum of 3 units shows an error when a customer tries to add 2; the cart remains unchanged.

**REQ-014-014**: Tenant Admins can set a maximum order quantity per variant. Customers attempting to add more than the maximum are limited to the maximum.
- Acceptance: A variant with a maximum of 10 units silently caps the quantity at 10 when a customer attempts to add 15.

**REQ-014-015**: Minimum and maximum quantity constraints are enforced both at cart entry and rechecked at checkout.
- Acceptance: If a customer somehow has a cart item below the minimum quantity (for example, after a rule change), checkout rejects the cart with a specific message about the quantity constraint.

### Restock Notifications

**REQ-014-016**: Customers and public visitors can subscribe to a restock notification for an out-of-stock product variant using their email address.
- Acceptance: A visitor on an out-of-stock product page enters their email and submits a restock notification request; they are told they will be notified when the item is back in stock.

**REQ-014-017**: When a variant's available inventory increases from zero to greater than zero, all subscribers to that variant's restock notification are sent an email notification.
- Acceptance: A Tenant Admin receives new stock and records it; all customers who subscribed to restock notifications for that variant receive an email within five minutes.

**REQ-014-018**: Each subscriber is notified only once per restock event. If stock sells out again after restocking, customers must re-subscribe if they want another notification.
- Acceptance: A customer notified of a restock does not receive a second notification when the same item is restocked a second time unless they subscribe again.

### Price-Drop Alerts

**REQ-014-019**: Authenticated customers can subscribe to a price-drop alert for any product variant on their wishlist. The subscription records the price at the time of subscribing.
- Acceptance: A customer subscribes to a price alert for a $120 variant; when the price drops below $120, they receive an email notification.

**REQ-014-020**: When a product variant's price is reduced, all customers who subscribed at a price higher than the new price receive a notification.
- Acceptance: A variant's price is reduced from $120 to $95; all customers who subscribed at prices above $95 receive a price-drop alert with the old and new prices.

## Success Criteria

- A wholesale customer browsing the storefront sees their group's price list prices without any manual action; switching a customer from Retail to Wholesale group updates their visible prices on the next page load.
- A pre-order product can be purchased through checkout to completion despite having zero on-hand stock.
- A restock notification email is sent to all subscribers within five minutes of a variant's inventory being updated from zero to a positive quantity.
- Bulk pricing tier is applied correctly when a customer changes their cart quantity, verified by checking that the server-side total uses the tier price.

## Tenant Isolation Rules

- Customer groups, price lists, restock subscriptions, and price-drop subscriptions are all scoped to the tenant.
- A customer's group membership on Tenant A does not affect their price experience on Tenant B.
- Vendor Admin management of pre-order, backorder, and bulk pricing settings for their products is dual-scoped: vendor identity AND current tenant.
- Price lists created on one tenant cannot be applied to products on another tenant.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| CustomerGroup | A named segment of customers with shared pricing | Yes |
| CustomerGroupMember | A customer's membership in a group | Yes |
| PriceList | A set of price overrides for a customer group | Yes |
| PriceListItem | A specific variant price within a price list | Yes |
| RestockSubscription | A customer's request to be notified when a variant is restocked | Yes |
| PriceDropSubscription | A customer's alert for when a variant's price drops | Yes |

## Edge Cases

- A customer in multiple groups sees the lowest price across all their active price lists.
- A pre-order item in a cart that reaches its pre-order release date before checkout behaves like a regular in-stock item at checkout.
- If a variant's minimum order quantity is raised after a cart item was added with a lower quantity, the customer is notified at checkout and must update their quantity.
- A price alert subscriber whose subscribed price equals the current price does not receive a notification when the price drops; only strict reductions below the subscribed price trigger the notification.

## Assumptions

- Customer group assignment is manual by Tenant Admins in Phase 1; automatic group assignment based on lifetime spend or order count is a future enhancement.
- Bulk pricing tiers apply per variant line in the cart independently; a customer buying 5 units of Variant A and 5 units of Variant B each qualify for the 5-unit tier on their respective variants.
- A variant can have pre-order and backorder modes enabled simultaneously; the pre-order label and message take precedence when both are active and stock is zero.
- Maximum of 10 price-drop subscriptions per customer per tenant in Phase 1 to prevent notification spam.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 003-product-catalog (variants and regular pricing), 006-shopping-cart (bulk pricing and quantity enforcement at cart stage), 007-orders-inventory (pre-order and backorder reservation handling)
- **Enables**: No direct feature dependencies; enhances existing catalog and cart flows

## Out of Scope

- Product bundles with component pricing
- Digital downloadable products
- Subscription product plans
- AI-based customer segmentation for automatic group assignment
