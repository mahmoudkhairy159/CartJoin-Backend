# Customer Business Requirement Specification

> **Marketplace Context:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Tenant isolation and vendor isolation are mandatory. Vendor admins have their own authentication guard. Vendors can belong to multiple tenants. Vendor admins can belong to multiple vendors and tenants. No actor may access data outside their authorized scope.

## 1. Actor Overview

The Customer is a central authenticated buyer who can use the same account across eligible tenant storefronts. The customer browses products, manages profile and store-owned addresses, uses wishlist/cart, places orders, tracks fulfillment, requests returns/refunds, writes reviews, receives notifications, and interacts with support. The global CartJoin Platform also offers verified phone-first registration, neutral account recovery and the customer's allowlisted cross-store purchase summary.

Relationship to tenants: identity and credentials are global; commerce, addresses and local access restrictions remain tenant-owned. `users.tenant_id` is immutable nullable first-registration attribution only. Platform registration leaves it null permanently. Later store visits create `tenant_customers` relationships idempotently, preserving local blocks. No store membership or purchase ownership is inferred merely from registration. See [global signup and recovery](../global-customer-registration.md).

Relationship to vendors: customers may buy products supplied by multiple vendors inside the same tenant marketplace but do not directly manage vendor relationships.

Relationship to customers: can access only self-owned data.

Authentication guard: `auth:user-api`.

## 2. Access Scope

| Data Area | Scope |
|---|---|
| Profile | Central self-owned identity; store access and private commerce still require the active store context |
| Addresses | Self-owned addresses in active tenant |
| Wishlist/cart | Self-owned cart and wishlist in active tenant (authenticated users only) |
| Orders | Self-owned orders in active tenant |
| Payments/refunds/wallet | Self-owned financial records in active tenant |
| Reviews/support tickets | Self-created records in active tenant |
| Catalog/CMS/search | Public tenant-visible data |

## 3. Business Capabilities

- Register, login, logout, reset password, manage profile.
- Manage billing and shipping addresses.
- Browse catalog, search products, view recommendations, compare options.
- Add products to wishlist and cart.
- Apply coupons, select shipping, checkout, and pay.
- Track orders, shipments, refunds, returns, wallet, loyalty, and notifications.
- Submit reviews, ratings, support tickets, return requests, and refund requests.
- Manage notification preferences and marketing consent.

## 4. Managed Modules

Auth, Customer/User, Address, Product (incl. variants), Category, Brand, Pricing, Cart, Wishlist, Order, Payment, Refund, Shipment, Shipping Provider tracking, Coupon, Promotion, Flash Sale, Review & Rating, CMS, Banner, FAQ, Notification, Support Ticket, Store Credit/Wallet, Loyalty & Rewards, Returns & RMA, Recommendation Engine, Search.

## 5. Business Workflows

### Account Registration and Login
1. Customer selects active tenant storefront.
2. Customer registers or logs in with supported credentials.
3. System validates tenant context and account status.
4. Customer receives authenticated session for active tenant only.

Expected outcome: customer can access only their own tenant-scoped data.

### Checkout
1. Customer reviews cart items and quantities.
2. System recalculates price, promotions, coupons, taxes, shipping, inventory availability, and vendor visibility.
3. Customer selects address, shipping method, payment method, and confirms order.
4. System creates order, reservations, payment intent, and notifications.
5. Customer receives order confirmation or actionable failure message.

Expected outcome: order is placed with immutable financial snapshots.

### Return and Refund Request
1. Customer selects eligible order item.
2. System validates return window, item status, refundable amount, and tenant policy.
3. Customer submits reason and evidence if required.
4. Tenant or vendor responds according to workflow.
5. Customer receives approval, rejection, refund, wallet credit, or shipping instructions.

Expected outcome: post-order issue is resolved with traceable status.

## 6. Dashboard Requirements

KPIs and widgets:
- Active orders and shipment status.
- Recent purchases.
- Wallet/store credit balance.
- Loyalty points and rewards.
- Wishlist items with price drop or back-in-stock indicators.
- Open support tickets and return/refund requests.

Notifications:
- Order status changes.
- Payment success/failure.
- Shipment tracking updates.
- Refund/return updates.
- Coupon, loyalty, restock, and price drop alerts.

Quick actions:
- Reorder.
- Track shipment.
- Request return.
- Contact support.
- Update address.
- Pay pending order.

## 7. Business Rules

- Customer cannot access another customer's data.
- Customer cannot access another tenant's data.
- Customer cannot submit trusted prices, discounts, taxes, shipping totals, or inventory status.
- Customer can review only products they purchased when verified-review policy applies.
- Customer can request returns/refunds only for eligible own order items.
- Customer wallet and loyalty balances are tenant-scoped.
- Carts are authenticated-user only (no guest carts); cart data is tenant-scoped.

## 8. Permissions Matrix

| Resource | Action | Allowed | Scope |
|---|---|---|---|
| Profile | View/update/delete request | Yes | Self |
| Addresses | Create/update/delete | Yes | Self and tenant |
| Catalog/CMS | View | Yes | Active tenant public data |
| Wishlist/cart | Manage | Yes | Self and tenant |
| Orders | View/cancel where allowed | Yes | Self and tenant |
| Payments | Initiate/view status | Yes | Own orders |
| Refunds/returns | Request/view | Yes | Own eligible order items |
| Reviews | Create/update/delete own review | Conditional | Purchased product policy |
| Support tickets | Create/respond | Yes | Self and tenant |
| Vendor data | Manage | No | Not allowed |
| Tenant admin data | Any | No | Not allowed |

## 9. Notifications

| Event | Channel | Priority | Escalation |
|---|---|---|---|
| Order placed | Email, database, push | High | Support if payment inconsistency |
| Payment failed | Email, database | High | Customer retry prompt |
| Shipment updated | Email, push, database | Medium | Support if delayed |
| Refund processed | Email, database | High | Finance if mismatch |
| Return decision | Email, database | High | Support if disputed |
| Wishlist restock/price drop | Push, email | Low | None |

## 10. Reports & Analytics

Customer-accessible analytics are personal views, not business reports:
- Order history.
- Wallet ledger.
- Loyalty history.
- Refund and return history.
- Support ticket history.
- Downloadable invoices where available.

## 11. Audit Requirements

Must audit:
- Login, logout, password reset, account deletion request.
- Address changes.
- Checkout confirmation.
- Payment initiation.
- Cancellation, refund, and return requests.
- Review submissions and edits.
- Support messages.
- Consent and notification preference changes.

## 12. Future Enhancements

- Customer household/business accounts.
- Subscription and recurring order management.
- Advanced recommendation preferences.
- Saved carts and shared wishlists.
- Customer data export and privacy self-service.
