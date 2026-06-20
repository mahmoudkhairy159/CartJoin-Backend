# Reviews & Returns

> **Status**: Draft
> **Phase**: 9
> **Feature ID**: 012

## Overview

This feature enables customers to share feedback on purchased products and to request the return of items they are not satisfied with. Product reviews include star ratings, photos, a verified purchase badge for confirmed buyers, merchant replies, moderation controls, and automatically updated product rating summaries. Post-delivery review request emails are sent automatically. The returns (RMA) system allows item-level selection, a structured approval workflow, carrier tracking for the physical return, automatic restocking to inventory, and a refund or exchange resolution.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | Moderate harmful review content across all tenants |
| Tenant Admin | auth:tenant-admin | Moderate reviews, reply to customers, manage return requests |
| Vendor Admin | auth:vendor | View and respond to return/refund requests for their vendor's items |
| Customer | auth:api | Submit reviews and request returns for delivered orders |
| Public Visitor | none | Read published reviews and product rating summaries |

## User Stories

- As a **Customer**, I want to submit a star rating and written review after receiving my order so that I can share my experience.
- As a **Customer**, I want my review to show a "verified purchase" badge so that other shoppers know I actually bought the product.
- As a **Tenant Admin**, I want to approve or reject customer reviews so that my storefront only shows appropriate content.
- As a **Tenant Admin**, I want to reply to a review so that I can address customer feedback publicly.
- As a **Customer**, I want to request a return for items I received that were wrong or defective so that I can get a refund or replacement.
- As a **Tenant Admin**, I want to approve a return and issue a refund or store credit so that the customer's issue is resolved.

## Functional Requirements

### Product Reviews

**REQ-012-001**: Authenticated customers can submit one review per product per tenant. A review includes a star rating (1–5), an optional title, and optional written feedback.
- Acceptance: A customer submitting a second review for the same product on the same store receives an error that they have already reviewed this product.

**REQ-012-002**: Customers who have purchased and received a product receive a verified purchase badge on their review. The verified status is determined by checking whether the customer has a delivered order containing that product.
- Acceptance: A customer who purchased a product sees a "Verified Purchase" badge on their review; a customer who reviewed without purchasing does not see the badge.

**REQ-012-003**: Customers can upload up to five photos with their review.
- Acceptance: A customer attaches five photos to a review successfully; attempting to attach a sixth returns a validation error.

**REQ-012-004**: Reviews are submitted with a "pending" status by default and are not publicly visible until a Tenant Admin approves them. Tenants with auto-approve enabled skip moderation.
- Acceptance: On a tenant without auto-approve, a submitted review does not appear in the public review list until the Tenant Admin approves it. On a tenant with auto-approve, the review appears immediately.

**REQ-012-005**: Customers can only submit a review after the associated order reaches "delivered" status.
- Acceptance: A customer with an in-transit order who attempts to leave a review receives a message that reviews are available after delivery.

**REQ-012-006**: Tenant Admins can approve, reject, or hide any review. A rejected review receives a reason; a hidden review is temporarily removed from public view without deletion.
- Acceptance: A Tenant Admin rejects a review with the reason "off-topic"; the customer's review is not shown publicly and they can see the rejection reason in their account.

**REQ-012-007**: Tenant Admins can post one official merchant reply to any published review. The reply is publicly visible alongside the customer's review.
- Acceptance: A Tenant Admin replies to a 2-star review; the reply appears below the customer's review on the product page with a "Store Reply" label.

**REQ-012-008**: Authenticated customers can vote a review as "helpful" or "not helpful." Each customer can vote once per review.
- Acceptance: A customer votes a review as helpful; the helpful count increments by one. The same customer attempting to vote again is told they have already voted.

### Product Rating Summaries

**REQ-012-009**: Each product has a rating summary record showing the average star rating, total review count, and count per rating level (1 through 5 stars). This summary is updated automatically whenever a review is approved, rejected, or deleted.
- Acceptance: When a fourth 5-star review is approved for a product, the product's average rating updates immediately to reflect the new average.

**REQ-012-010**: Public product listing and detail responses include the product's average rating and review count.
- Acceptance: A product in the search results shows "4.5 stars (120 reviews)" alongside its price and name.

### Post-Delivery Review Requests

**REQ-012-011**: Three days after an order reaches "delivered" status, the customer automatically receives an email inviting them to review the products they received.
- Acceptance: A test order marked as delivered triggers a review request email to the customer after three days. If the customer has already submitted all reviews, no email is sent.

**REQ-012-012**: Review request emails respect the customer's notification preferences. Customers who have opted out of marketing or product emails do not receive review requests.
- Acceptance: A customer who has disabled email notifications does not receive the review request email.

### Returns (RMA)

**REQ-012-013**: Customers can request a return for one or more items from a delivered order, selecting specific items and quantities and providing a reason for each.
- Acceptance: A customer with an order of three items can request a return for just two of them, specifying "defective" for one and "wrong size" for the other, without affecting the third item.

**REQ-012-014**: Return requests can only be submitted within the tenant's configured return window (default 30 days from delivery).
- Acceptance: A customer attempting to return an item 35 days after delivery on a tenant with a 30-day window receives a message that the return window has expired.

**REQ-012-015**: Items from categories marked as non-returnable (for example, perishables or intimate wear) cannot be included in a return request.
- Acceptance: A customer attempting to include a product from a non-returnable category receives an error listing the ineligible items.

**REQ-012-016**: Each return request receives a unique, human-readable return number in the format `{TENANT_CODE}-RTN-{YYYYMM}-{SEQUENCE}`.
- Acceptance: The first return request in March 2026 on the "ACME" tenant receives the return number `ACME-RTN-202603-00001`.

**REQ-012-017**: Tenant Admins can view all return requests for their tenant, filter by status, and individually approve or reject each request. Rejected requests include a mandatory rejection reason.
- Acceptance: A Tenant Admin filters return requests to show only "pending" status; they see the waiting requests with customer details and items. They approve one and reject another with a reason.

**REQ-012-018**: When the physical returned items are received by the tenant, the Tenant Admin marks the return as received and records the condition of each returned item.
- Acceptance: A Tenant Admin marks a return as received, sets two items as "good condition" and one as "damaged"; the condition is recorded on the return item records.

**REQ-012-019**: Items in acceptable condition are automatically restocked to inventory when the Tenant Admin confirms restocking. Unusable items create a write-off movement record instead.
- Acceptance: After confirming restock for two good-condition items, the inventory available count for those variants increases by the returned quantities. The damaged item shows a write-off movement in the inventory history.

**REQ-012-020**: Tenant Admins can resolve a return by issuing a cash refund, a store credit, or an exchange. The refund or credit reflects the returned items' value minus any applicable restocking fee.
- Acceptance: A Tenant Admin resolves a return with a store credit of $45 (original price $50 minus 10% restocking fee); the customer sees $45 added to their store credit balance.

**REQ-012-021**: Vendor Admins can view return requests containing their vendor's items for the current tenant and can respond to those specific line items.
- Acceptance: A Vendor Admin sees return requests that include their products and can view the return reason and condition for their items, but cannot see or act on items belonging to other vendors.

**REQ-012-022**: Return carrier tracking numbers can be added to the return request so that the inbound return shipment can be monitored.
- Acceptance: A Tenant Admin adds a tracking number for the return shipment; the return detail view shows the carrier and tracking number.

## Success Criteria

- A customer cannot submit a review for a product they have not purchased in a delivered order.
- The product rating summary updates within one page load after a review is approved by a Tenant Admin.
- A return request submitted within the return window is processed through the full workflow (submitted → approved → received → restocked → refunded) with inventory and wallet balances updating correctly at each step.
- A customer receives a review request email exactly three days after their order is delivered, not before.

## Tenant Isolation Rules

- Reviews, return requests, and rating summaries are fully scoped to the tenant. A product review on Store A is not visible on Store B even if the same physical product exists on both.
- Verified purchase status is checked against the customer's order history on the current tenant only.
- Vendor Admin access to return requests is dual-scoped: vendor identity AND current tenant. A Vendor Admin can only view return items that belong to their vendor's products on the current tenant.
- Rating summaries are tenant-specific; a product's average rating on Tenant A is independent of the same product's rating on Tenant B.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Review | A customer's star rating and written feedback for a product | Yes |
| ReviewImage | A photo attached to a review | Yes |
| ReviewVote | A helpful/not-helpful vote on a review | Yes |
| ReviewResponse | A merchant's official reply to a review | Yes |
| ProductRatingSummary | Precomputed average rating and distribution for a product | Yes |
| ReturnRequest | A customer's request to return one or more order items | Yes |
| ReturnItem | A specific order item within a return request with condition and quantity | Yes |
| ReturnShipment | Carrier tracking information for the inbound return package | Yes |

## Edge Cases

- If a customer places two separate orders containing the same product, they can review the product only once (the unique constraint is per customer per product per tenant, not per order).
- If a review is deleted after the rating summary has been computed, the summary is immediately recalculated to remove the deleted review's contribution.
- A return request where all items are rejected by the Tenant Admin results in no inventory changes and no refund.
- An exchange resolution creates a new zero-payment order for the replacement items; if those replacement items are out of stock, the Tenant Admin is alerted before confirming the exchange.

## Assumptions

- Tenants can configure auto-approve for reviews in their settings; auto-approve is disabled by default.
- Unverified (non-purchaser) reviews are allowed when the tenant has enabled the `allow_unverified_reviews` setting; this is disabled by default.
- Restocking fee is a percentage configured per tenant in their return policy settings; default is 0%.
- Non-returnable product categories are configured by the Tenant Admin in their return policy settings.
- The review request email is sent three days after delivery; this delay is configurable per tenant.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 003-product-catalog (reviews linked to products), 007-orders-inventory (verified purchase check against order history; return restocking updates inventory), 008-payments-finance (refund issued for returns)
- **Enables**: 010-storefront-discovery (product rating in search results), 011-reporting-analytics (review and return rate reports)

## Out of Scope

- Product Q&A (questions and answers from customers — noted as a future extension to this module)
- Seller ratings separate from product ratings
- Review incentives or reward points for submitting reviews
- Third-party review platform integrations
