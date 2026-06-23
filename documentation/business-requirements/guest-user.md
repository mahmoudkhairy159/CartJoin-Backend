# Guest User Business Requirement Specification

> **Marketplace Context:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Tenant isolation and vendor isolation are mandatory. Vendor admins have their own authentication guard. Vendors can belong to multiple tenants. Vendor admins can belong to multiple vendors and tenants. No actor may access data outside their authorized scope.

## 1. Actor Overview

The Guest User is an unauthenticated visitor browsing a tenant storefront. Guest users can discover products, view public content, use a temporary cart, submit limited inquiries, and checkout only if guest checkout is enabled by tenant policy.

Relationship to tenants: resolved to one tenant storefront by domain, subdomain, route, or header.

Relationship to vendors: can view public vendor/product information only when vendor is approved for the active tenant.

Relationship to Users: has no access to User accounts until authenticated or checkout identity is captured.

Authentication guard: none.

## 2. Access Scope

| Data Area | Scope |
|---|---|
| Public catalog | Published products for active tenant |
| CMS/FAQ/banners | Published content for active tenant |
| Search/recommendations | Public tenant-visible data |
| Cart | Anonymous tenant-scoped cart/session |
| Checkout | Conditional on tenant allowing guest checkout |
| Support/contact | Public inquiry only |

## 3. Business Capabilities

- Browse categories, brands, products, vendor storefront summaries, reviews, CMS pages, FAQs, and banners.
- Search and filter public catalog.
- Estimate shipping where allowed (no cart until authenticated).
- Apply coupon for validation preview where tenant permits.
- Complete guest checkout if enabled (cart created at checkout for the guest order).
- Submit contact messages or pre-sale inquiries.
- Register or log in to create a cart and begin shopping.

## 4. Managed Modules

Product, Product Variant, Category, Brand, Pricing, Cart, Coupon validation preview, Promotion, Flash Sale, Review & Rating public view, CMS, Banner, FAQ, ContactMessage, Search, Recommendation Engine, Shipping estimate, Guest Checkout.

## 5. Business Workflows

### Public Product Discovery
1. Guest enters tenant storefront.
2. System resolves tenant and locale.
3. Guest browses/searches published catalog.
4. System filters inactive products, unapproved vendor products, restricted content, and unavailable public content.

Expected outcome: guest sees only public tenant-visible information.

### Cart (authenticated only)
1. Guest registers or logs in.
2. Authenticated user adds variant to cart.
3. System validates tenant, product visibility, price, stock, and variant status.
4. Cart is stored scoped to the authenticated user and active tenant.

Expected outcome: cart remains isolated to the active tenant and owned by the authenticated user.

### Guest Checkout
1. Guest chooses checkout.
2. System confirms tenant allows guest checkout.
3. Guest provides contact, shipping, billing, and payment details.
4. System creates order with guest identity snapshot.
5. Guest receives tracking link or optional account creation prompt.

Expected outcome: order is created without granting account-level access.

## 6. Dashboard Requirements

Guest users do not have a persistent dashboard. Public storefront should provide:
- Cart summary.
- Recently viewed products.
- Order lookup link when supported.
- Contact inquiry status only through secure link or email.
- Login/register prompts.

## 7. Business Rules

- Guest cannot access authenticated User, tenant, vendor, or admin data.
- Carts require authentication — guests cannot create or hold a cart.
- Guest checkout is allowed only when tenant setting permits.
- Guest cannot view private prices, wholesale price lists, wallet, loyalty, support history, or order history.
- Guest order lookup must require secure token, email verification, or equivalent proof.
- Guest reviews are not allowed unless tenant explicitly enables moderated guest reviews.

## 8. Permissions Matrix

| Resource | Action | Allowed | Scope |
|---|---|---|---|
| Public catalog | View/search/filter | Yes | Active tenant |
| Public CMS/FAQ/banner | View | Yes | Active tenant |
| Cart | — | No | Requires authentication |
| Coupon | Preview/apply to cart | Conditional | Active tenant rules |
| Checkout | Place order | Conditional | Tenant guest checkout enabled |
| Contact message | Create | Yes | Active tenant |
| User account data | View/update | No | Not allowed |
| Orders | View history | No | Auth required or secure lookup |
| Vendor/admin data | Any | No | Not allowed |

## 9. Notifications

| Event | Channel | Priority | Escalation |
|---|---|---|---|
| Guest order placed | Email | High | Support if delivery email bounces |
| Guest payment failed | Email or on-screen | High | User retry prompt |
| Contact message received | Email confirmation | Medium | Support SLA |
| Cart abandonment | Email only if consent captured | Low | Marketing rules |

## 10. Reports & Analytics

Guest users do not access reports. Their anonymized behavior may contribute to:
- Storefront traffic analytics.
- Search analytics.
- Abandoned cart reporting.
- Conversion funnel reporting.
- Recommendation signals, subject to privacy policy.

## 11. Audit Requirements

Must audit:
- Guest checkout creation.
- Payment initiation and webhook status.
- Contact message submission.
- Suspicious rate-limit or abuse events.
- Guest-to-User cart merge.

## 12. Future Enhancements

- Secure guest order tracking portal.
- Guest saved cart via email token.
- Progressive account creation after checkout.
- Consent-based personalized recommendations.
- Fraud/risk scoring for guest checkout.
