# Shopping Cart

> **Status**: Draft
> **Phase**: 3
> **Feature ID**: 006

## Overview

The shopping cart enables customers to collect desired products before purchase. This feature covers the customer Wishlist for saving items for later, the Cart for active purchase intent (supporting both guest and authenticated customers with merge on login), a coupon eligibility engine that re-validates codes at checkout, an automatic promotion evaluator that applies rules like buy-X-get-Y without requiring a coupon code, and shipping estimation from the cart before checkout begins.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Tenant Admin | auth:tenant-admin | Configure coupon rules and automatic promotions |
| Customer | auth:api | Manage wishlist, build a cart, apply coupons, and estimate shipping |
| Public Visitor | none | Maintain a guest cart tied to their session |

## User Stories

- As a **Customer**, I want to save a product to my wishlist so that I can buy it later.
- As a **Customer**, I want to move a wishlist item into my cart so that I do not have to search for it again.
- As a **Customer**, I want to add products to my cart and see an accurate running total so that I know what I will be charged.
- As a **Customer**, I want my guest cart to merge with my account cart when I log in so that I do not lose items I selected before logging in.
- As a **Customer**, I want to apply a coupon code to my cart so that I get the discount I have earned.
- As a **Customer**, I want to see an estimated shipping cost before I begin checkout so that I know the full cost upfront.
- As a **Tenant Admin**, I want to create automatic promotions (buy two get one free, spend over a threshold to save) that apply without requiring a coupon code.

## Functional Requirements

### Wishlist

**REQ-006-001**: Authenticated customers can add and remove product variants from their wishlist. Each customer has one wishlist per tenant.
- Acceptance: A customer adds three products to their wishlist; the wishlist returns exactly three items. Removing one item leaves two. Adding the same item a second time does not create a duplicate.

**REQ-006-002**: Customers can move a wishlist item directly into their cart.
- Acceptance: A customer clicks "Add to cart" on a wishlist item; the item appears in the cart and is optionally removed from the wishlist.

**REQ-006-003**: Wishlist items persist across sessions for authenticated customers.
- Acceptance: A customer adds items to their wishlist, logs out, logs back in, and sees the same wishlist items.

### Cart — Guest and Authenticated

**REQ-006-004**: Both authenticated customers and unauthenticated visitors can maintain a cart within a tenant. Guest carts are tied to a session identifier.
- Acceptance: A visitor adds two products to their cart; the cart persists for subsequent requests in the same session without requiring login.

**REQ-006-005**: Cart items reference specific product variants, not parent products.
- Acceptance: Adding "Red Shoes, Size 42" to the cart creates a cart item for that exact variant, not the general "Shoes" product.

**REQ-006-006**: When a guest visitor logs in, their guest cart items are merged into their authenticated cart. If the same variant exists in both carts, quantities are combined up to the available stock limit.
- Acceptance: A visitor with 2 units of a variant in their guest cart logs in to an account that already has 1 unit of the same variant; the merged cart shows 3 units (or the available stock limit if lower).

**REQ-006-007**: Cart totals are calculated server-side every time the cart is retrieved. The total includes subtotal, applied coupon discount, automatic promotion discounts, applicable tax estimate, and shipping estimate if a destination is known.
- Acceptance: A customer viewing their cart sees a breakdown showing subtotal, discount, tax, shipping estimate, and grand total. Changing an item quantity refreshes all values automatically.

**REQ-006-008**: Carts expire after a configurable period. Guest carts expire after 24 hours; authenticated customer carts expire after 7 days.
- Acceptance: A guest cart older than 24 hours is no longer accessible; a returning visitor sees an empty cart. The expiry window for authenticated carts is configurable per tenant.

### Price Snapshots and Validation

**REQ-006-009**: When an item is added to the cart, the current price is captured as a snapshot. However, the price is always recalculated server-side at checkout and is never taken from the stored snapshot.
- Acceptance: A product price changes after a customer adds it to their cart. When the customer proceeds to checkout, the total reflects the current price and a notice is displayed that the price has changed.

### Coupon Eligibility Engine

**REQ-006-010**: Customers can apply one coupon code to their cart. The coupon is validated server-side against all eligibility rules at the time of application.
- Acceptance: A customer applies a coupon that requires a minimum order of $50; with a cart total of $30, the system rejects the coupon with a message explaining the minimum order requirement.

**REQ-006-011**: All coupon eligibility rules are evaluated server-side and never rely on client-submitted discount values. The eligibility check covers: active status, validity window, global usage limit, per-customer usage limit, minimum order amount, product or category restrictions, and first-order-only constraint.
- Acceptance: A coupon limited to first-time customers is rejected for a customer who has one prior completed order, regardless of what the client submits.

**REQ-006-012**: Coupon eligibility is fully re-validated at checkout regardless of the validation result at cart application time. A coupon that becomes invalid between cart application and checkout (expired, limit reached) causes checkout to be rejected.
- Acceptance: A customer applies a valid coupon at cart stage; between then and checkout, the global usage limit is reached by other customers. The customer's checkout is rejected with a message that the coupon is no longer valid.

**REQ-006-013**: Coupon discount types are: percentage discount (capped at a maximum amount), fixed amount discount, and free shipping.
- Acceptance: A 20% coupon with a $50 maximum discount applied to a $400 cart gives a $50 discount (the cap), not $80 (the uncapped 20%).

**REQ-006-014**: Only one coupon code can be applied per cart at a time. Applying a new code replaces the previous one.
- Acceptance: A customer who has applied coupon "SAVE10" applies "FREESHIP"; the cart now reflects only the "FREESHIP" discount and "SAVE10" is removed.

### Automatic Promotions

**REQ-006-015**: Tenant Admins can create automatic promotion rules that apply to eligible carts without requiring a coupon code. Supported promotion types include buy-X-get-Y, spend-and-save thresholds, and free gift with purchase.
- Acceptance: A "Buy 2 Get 1 Free" promotion is active; a customer with 2 qualifying products in their cart sees the third qualifying item automatically discounted to zero.

**REQ-006-016**: Automatic promotions are evaluated after coupon discounts and before tax in the total calculation.
- Acceptance: A cart with a coupon discount applied shows the coupon savings first; the promotion discount is then applied to the post-coupon subtotal.

**REQ-006-017**: Promotion stacking behavior is tenant-configured: exclusive (only the best promotion applies), combinable (all eligible promotions stack), or priority-ordered (promotions apply in defined priority order).
- Acceptance: A tenant configured for exclusive promotions shows only the single highest-discount promotion on a qualifying cart, not multiple overlapping promotions.

### Shipping Estimation

**REQ-006-018**: Customers can request a shipping cost estimate from the cart by providing a destination address (at minimum a country and state). Available shipping methods and their rates are returned.
- Acceptance: A customer enters their city in the shipping estimate field; the cart displays the available shipping options with their respective costs and delivery estimates.

**REQ-006-019**: When no shipping zone matches the customer's destination address, the system returns an explicit "shipping not available to this location" response rather than a zero or default rate.
- Acceptance: A customer entering a city that falls outside any configured shipping zone sees a message that shipping is not available to their location.

## Success Criteria

- A guest cart is maintained correctly across multiple browser requests using the session identifier.
- Guest cart items survive a login event and are correctly merged with the authenticated cart, respecting stock limits.
- An expired coupon code is rejected at checkout even if it was valid when applied to the cart.
- An automatic "Buy 2 Get 1 Free" promotion applies correctly to a qualifying cart without requiring any coupon code.
- Cart totals always reflect the current server-calculated price, never a stale client value.

## Tenant Isolation Rules

- Carts and wishlist items are fully scoped to the tenant. A customer's cart on Tenant A is completely separate from any cart on Tenant B.
- Coupon codes are unique per tenant; applying a code from a different tenant's promotion returns "not found."
- Automatic promotions are defined and applied within a single tenant's scope.
- Shipping estimation resolves shipping zones configured by the current tenant only.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Wishlist | A saved list of product variants for later purchase | Yes |
| WishlistItem | A single variant on a customer's wishlist | Yes |
| Cart | An active or pending set of items for purchase | Yes |
| CartItem | A single variant with quantity and price snapshot in a cart | Yes |
| Coupon | A discount code with eligibility rules | Yes |
| CouponRedemption | A record of a coupon being used on an order | Yes |
| Promotion | An automatic discount rule without a code | Yes |

## Edge Cases

- When a product goes out of stock after being added to the cart, the item remains in the cart but is flagged as unavailable at checkout; the customer is prevented from completing checkout until they remove the unavailable item or reduce quantity.
- A cart item's variant that is deactivated or deleted after being added to the cart is flagged as invalid at the next cart retrieval.
- Merging a guest cart where a variant's combined quantity exceeds the available stock caps the merged quantity at the available stock, not the sum.
- A free-gift promotion adding a zero-price item to the cart should not count toward minimum order amount calculations.

## Assumptions

- Automatic promotions in Phase 1 support buy-X-get-Y, spend-and-save, and free-gift-with-purchase types. Additional promotion types may be added in later phases.
- The cart is single-tenant; a cart cannot contain items from more than one tenant.
- Cart cleanup (expired carts and released reservations) runs as a background job every 15 minutes for expired carts.
- Per-customer coupon usage tracking counts all historical redemptions including pending and confirmed, not just completed orders.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 003-product-catalog (cart items reference variants and current prices), 005-promotions-content (flash sale prices fed into cart totals), 009-shipping-fulfillment (shipping zone estimation)
- **Enables**: 007-orders-inventory (checkout consumes cart), 013-gift-cards-loyalty (gift cards and loyalty points applied at cart stage)

## Out of Scope

- Saved carts or named cart lists
- Multiple simultaneous carts per customer
- Cart sharing or collaborative carts
- Abandoned cart recovery emails (covered in 014-advanced-products)
- Price drop alerts for wishlist items (covered in 014-advanced-products)
