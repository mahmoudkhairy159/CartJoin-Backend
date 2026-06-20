# Promotions & Content

> **Status**: Draft
> **Phase**: 2
> **Feature ID**: 005

## Overview

This feature covers the content and promotional tools that Tenant Admins use to drive engagement and conversions on their storefronts. It includes Banners with scheduled display and placement targeting, Flash Sales with time-limited discounted pricing and atomic stock limits, FAQs to answer common customer questions, a Contact Message system to capture and route customer inquiries, static CMS pages for store content, and Storefront menus for navigation. All features are fully scoped to each tenant.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | View and moderate content across all tenants |
| Tenant Admin | auth:tenant-admin | Create and manage promotional content and customer support workflows |
| Customer | auth:api | Submit contact inquiries |
| Public Visitor | none | View active banners, FAQs, CMS pages, and storefront menus |

## User Stories

- As a **Tenant Admin**, I want to create a promotional banner with a start and end date so that it appears on the homepage only during the promotion period.
- As a **Tenant Admin**, I want to run a flash sale on selected products for 24 hours so that I can drive urgency and clear inventory.
- As a **Tenant Admin**, I want to create FAQ entries so that customers can find answers without contacting support.
- As a **Customer**, I want to submit a contact inquiry so that I can get help with my order.
- As a **Tenant Admin**, I want to assign contact messages to staff members and reply directly so that customer inquiries are tracked and resolved.
- As a **Tenant Admin**, I want to create a custom "About Us" page so that my storefront feels complete.
- As a **Tenant Admin**, I want to manage navigation menus so that customers can find key sections of my store easily.

## Functional Requirements

### Banners

**REQ-005-001**: Tenant Admins can create banners with a title, subtitle, call-to-action text, link, image, start date, end date, placement identifier, and sort order.
- Acceptance: A Tenant Admin creates a banner for the homepage hero with a start date of next Monday and end date of next Sunday; the banner does not appear before Monday, appears on Monday, and disappears automatically after Sunday.

**REQ-005-002**: Banners are displayed on the storefront only when they are active and the current time falls within their scheduled window.
- Acceptance: A banner with `starts_at = tomorrow` is not returned by the public banner API today; tomorrow it is returned correctly.

**REQ-005-003**: Multiple banners can be assigned to the same placement and are returned ordered by sort order.
- Acceptance: Three homepage hero banners with different sort orders are returned in the correct sequence to the storefront.

**REQ-005-004**: Supported banner placements include at minimum: homepage hero, secondary promo section, category top, product page sidebar, popup overlay, and sticky sidebar.
- Acceptance: A Tenant Admin selects "popup overlay" placement; the banner appears only in the popup position, not in the hero banner area.

### Flash Sales

**REQ-005-005**: Tenant Admins can create a flash sale campaign with a name, start time, end time, and a list of participating product variants with their sale prices and optional stock limits.
- Acceptance: A Tenant Admin creates a 24-hour flash sale for five product variants; the variants display at their sale prices starting at the configured time and revert to regular prices at the end time.

**REQ-005-006**: A flash sale price must be strictly lower than the variant's regular price.
- Acceptance: Attempting to set a flash sale price equal to or higher than the regular price returns a validation error.

**REQ-005-007**: Only one active flash sale can apply to a given product variant at any moment.
- Acceptance: Attempting to add a variant that already has an active flash sale to a second flash sale returns a conflict error.

**REQ-005-008**: Flash sale stock limits are enforced atomically. When the number of units sold through the flash sale reaches the stock limit, the sale price no longer applies for that variant, even if the campaign window is still active.
- Acceptance: A flash sale variant with a stock limit of 50 displays the sale price for the first 50 units sold; the 51st customer sees the regular price even though the campaign clock has not expired.

**REQ-005-009**: Flash sales follow a lifecycle: Draft, Active, Ended, and Cancelled. The system transitions campaigns from Active to Ended automatically at the end time.
- Acceptance: A flash sale set to end at noon transitions to "Ended" at noon; its sale prices are no longer applied.

**REQ-005-010**: The active flash sale price is applied before coupons and promotions in the price resolution order and is always calculated server-side.
- Acceptance: A product with a regular price of $100, a flash sale price of $70, and a 10% coupon results in a final price of $63 (10% off $70), not $63 of the original $100.

### FAQs

**REQ-005-011**: Tenant Admins can create FAQ categories and individual FAQ items with questions and answers supporting translations in all active locales.
- Acceptance: A Tenant Admin creates an FAQ category "Shipping" with three questions in both English and Arabic; customers browsing in Arabic see the Arabic questions and answers.

**REQ-005-012**: Public visitors can browse FAQs organized by category without authentication.
- Acceptance: The public FAQ endpoint returns all published FAQ categories and their items for the current tenant without requiring a login.

### Contact Messages

**REQ-005-013**: Any visitor (authenticated or anonymous) can submit a contact inquiry through the public contact form with a name, email, subject, and message body.
- Acceptance: A visitor submits a contact form on the storefront; a contact message record is created and appears in the Tenant Admin's contact inbox.

**REQ-005-014**: The system deduplicates contact submissions to prevent spam. Identical submissions from the same source within a short window are accepted once and silently discarded thereafter.
- Acceptance: A visitor submits the same contact form twice within 30 seconds; only one message appears in the admin inbox.

**REQ-005-015**: Tenant Admins can view all contact messages for their tenant, assign them to staff members, update the status (new, in progress, resolved), and add an internal note.
- Acceptance: A Tenant Admin assigns a message to a support staff member; the staff member sees the message in their queue and can mark it resolved.

**REQ-005-016**: Tenant Admins and assigned staff can reply to a contact message, sending the reply to the customer's email.
- Acceptance: A staff member clicks "Reply" on a contact message, types a response, and submits it; the customer receives the response by email with the original message quoted.

### CMS Static Pages

**REQ-005-017**: Tenant Admins can create custom static pages (About Us, Terms of Service, Privacy Policy, and other content pages) with a slug, template, and translated content.
- Acceptance: A Tenant Admin creates a "Terms of Service" page with the slug `terms`; public visitors can access it at the tenant's storefront URL for that slug.

**REQ-005-018**: Static pages support translations for all active tenant locales.
- Acceptance: An "About Us" page with English and French content displays the French version to French-speaking visitors.

**REQ-005-019**: Draft pages are not publicly visible. Only published pages appear on the storefront.
- Acceptance: A draft page is invisible to public visitors but accessible in preview mode to authenticated Tenant Admins.

### Storefront Menus

**REQ-005-020**: Tenant Admins can create named navigation menus (header menu, footer menu) and manage their items including labels, links, and nested sub-items.
- Acceptance: A Tenant Admin creates a main header menu with five top-level items, two of which have dropdown sub-items; the storefront renders all levels correctly.

**REQ-005-021**: Menu items can be reordered by drag-and-drop or by specifying a sort order.
- Acceptance: A Tenant Admin changes the sort order of menu items; the next public request for the menu returns items in the updated order.

## Success Criteria

- A flash sale created for 10 product variants activates precisely at the scheduled start time and all ten variants display sale prices on the next storefront page load.
- The flash sale stock limit prevents more than the configured number of discounted units from being sold, verified by simulating concurrent purchases.
- A contact message submitted by a visitor appears in the Tenant Admin inbox within seconds, can be assigned to a staff member, and a reply is delivered to the customer's email.
- CMS pages and FAQ content display the correct locale translation based on the visitor's language setting.

## Tenant Isolation Rules

- All banners, flash sales, FAQs, contact messages, CMS pages, and menus are fully scoped to their tenant. Public APIs resolve the tenant from domain or header and serve only that tenant's content.
- Contact messages submitted on a tenant's storefront belong to that tenant; Tenant Admins from other tenants cannot access them.
- Flash sale sold_count increments are scoped per tenant-variant pair to prevent cross-tenant interference.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Banner | A promotional content block with scheduling and placement | Yes |
| FlashSale | A timed campaign with discounted prices and optional stock limits | Yes |
| FlashSaleProduct | A variant enrolled in a flash sale with its sale price and stock limit | Yes |
| FaqCategory | A grouping for FAQ items | Yes |
| FaqItem | A question and answer pair | Yes |
| ContactMessage | A customer inquiry captured from the storefront | Yes |
| StorefrontPage | A custom CMS static page | Yes |
| StorefrontMenu | A named navigation menu | Yes |
| StorefrontMenuItem | An item within a storefront menu | Yes |

## Edge Cases

- When a flash sale stock limit is reached mid-purchase (another customer bought the last discounted unit during checkout), the current customer's cart price is recalculated at checkout and they are shown the regular price.
- A banner with no start date is shown immediately from creation. A banner with no end date continues to show until manually deactivated.
- Deleting an FAQ category that contains items is prevented; the admin must reassign or delete the items first.
- A contact message reply to a visitor who provided an invalid email silently fails delivery but marks the reply as sent; the admin is not notified of delivery failure in Phase 1.

## Assumptions

- Flash sale campaign status transitions (Draft → Active, Active → Ended) are handled by scheduled background jobs running at least every minute.
- Contact message deduplication uses a hash of the IP address, subject, and message body; duplicate window is 30 minutes.
- Default banner placements are configurable by the platform and cannot be added by individual tenants in Phase 1.
- CMS page templates (about, terms, policy, blank) are defined by the platform; tenants choose a template when creating a page.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 003-product-catalog (flash sales reference product variants)
- **Enables**: 006-shopping-cart (flash sale price feeds into cart total), 010-storefront-discovery (CMS pages and menus feed into storefront), 011-reporting-analytics (flash sale performance reports)

## Out of Scope

- Email marketing campaigns and newsletters
- A/B testing for banners or content
- Live chat widget (distinct from contact message form)
- Pop-up timing triggers based on customer behavior (scroll depth, exit intent)
