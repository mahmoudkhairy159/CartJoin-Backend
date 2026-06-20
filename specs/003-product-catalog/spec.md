# Product Catalog

> **Status**: Draft
> **Phase**: 1
> **Feature ID**: 003

## Overview

The product catalog enables each tenant to build and manage their complete range of sellable items. It covers category trees (supporting up to five levels of nesting), brand management, products in both simple and variable forms, product variants with attribute combinations, product media, multi-language content, a publication workflow, bulk import and export, and a price resolution engine that correctly applies flash sale prices, customer group price lists, and regular prices in priority order.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | View and moderate catalog across all tenants |
| Tenant Admin | auth:tenant-admin | Build and manage their store's categories, brands, and products |
| Vendor Admin | auth:vendor | Create and manage their vendor-owned products on approved tenants |
| Customer | auth:api | Browse and discover products |
| Public Visitor | none | Browse the storefront catalog without an account |

## User Stories

- As a **Tenant Admin**, I want to organize products into a category tree so that customers can navigate my store intuitively.
- As a **Tenant Admin**, I want to create a variable product with size and color options so that each combination has its own SKU, price, and stock level.
- As a **Tenant Admin**, I want to publish a product on a scheduled date so that my catalog goes live at the right time.
- As a **Tenant Admin**, I want to import products from a spreadsheet so that I can set up my catalog quickly.
- As a **Vendor Admin**, I want to create products assigned to my vendor so that customers know who sells them.
- As a **Customer**, I want to browse products filtered by category, brand, and price range so that I find what I need quickly.
- As a **Platform Admin**, I want to view all products across tenants so that I can moderate catalog content.

## Functional Requirements

### Categories

**REQ-003-001**: Tenant Admins can create, update, and delete product categories arranged in a tree structure supporting up to five levels of nesting.
- Acceptance: A Tenant Admin creates a "Women's Shoes" category under "Shoes" under "Fashion," and the tree displays all three levels correctly in the storefront navigation.

**REQ-003-002**: Each category supports translated names, slugs, descriptions, and SEO metadata in every locale the tenant has enabled.
- Acceptance: A category named "Shoes" in English displays as "أحذية" in Arabic when a customer switches to the Arabic locale.

**REQ-003-003**: Category slugs are unique per tenant. Slug collisions within the same tenant are prevented automatically by appending a numeric suffix.
- Acceptance: Creating a second category with slug "shoes" in the same tenant results in the new category receiving the slug "shoes-2" automatically.

**REQ-003-004**: Deleting a parent category is prevented when it has child categories or assigned products.
- Acceptance: Attempting to delete a category containing three sub-categories returns an error listing the blocking children.

### Brands

**REQ-003-005**: Tenant Admins can create, update, and delete brands with a name, logo, description, and SEO metadata.
- Acceptance: A Tenant Admin creates the brand "Nike" with a logo image; the brand appears in the storefront brand listing and can be filtered on the product listing.

**REQ-003-006**: Brand slugs are unique per tenant.
- Acceptance: Two tenants can both have a brand slug "nike" with no conflict; a single tenant cannot have two brands with the same slug.

### Product Types

**REQ-003-007**: A simple product is a single purchasable item with one SKU, one price, and one inventory balance.
- Acceptance: A Tenant Admin creates a book product with a single price and single stock level; customers can add it to the cart directly.

**REQ-003-008**: A variable product has multiple purchasable variants generated from combinations of attribute values (for example, Size × Color), where each variant has its own SKU, price, and inventory balance.
- Acceptance: A Tenant Admin selects attributes "Size: S, M, L" and "Color: Red, Blue," and the system generates six variants; the Tenant Admin then sets a unique price and SKU for each.

### Product Attributes

**REQ-003-009**: Attributes are organized into groups (such as "Dimensions" or "Color") and each attribute has a set of allowed values.
- Acceptance: A Tenant Admin creates an attribute group "Clothing" containing attribute "Size" with values "XS, S, M, L, XL" and assigns it to a product.

**REQ-003-010**: The system automatically generates all variant combinations from the selected attribute values, which the Tenant Admin can then customize individually.
- Acceptance: Selecting three sizes and two colors produces exactly six variant rows pre-populated with a default price; the admin adjusts each individually.

### SKU and Slug Uniqueness

**REQ-003-011**: Product SKUs are unique per tenant. Attempting to save a duplicate SKU within the same tenant is rejected with a descriptive error.
- Acceptance: Creating two products with SKU "SHOES-001" in the same tenant fails for the second attempt with a message explaining the conflict.

**REQ-003-012**: Product and category slugs are unique per tenant and are auto-generated from the product name with conflict resolution.
- Acceptance: Two products named "Red Shoes" in the same tenant receive slugs "red-shoes" and "red-shoes-2" respectively.

### Product Media

**REQ-003-013**: Each product can have multiple media items with a designated primary image shown in listings.
- Acceptance: A product with five images shows the primary image on the product card and all five images in the product detail gallery.

**REQ-003-014**: Individual product variants can override the product's default image with a variant-specific image.
- Acceptance: Selecting the "Red" color variant shows the red product image; selecting "Blue" shows the blue product image.

### Publication Workflow

**REQ-003-015**: Products follow a publication lifecycle: Draft, Active (published), Inactive (manually deactivated), and Archived.
- Acceptance: A product in Draft status does not appear in the storefront. A Tenant Admin publishes it; it becomes visible immediately. Setting it to Inactive hides it without deleting it.

**REQ-003-016**: Tenant Admins can schedule a product to become visible at a future date and time.
- Acceptance: A product set to publish at midnight on the first of next month is invisible until that moment, then becomes visible in the storefront automatically.

**REQ-003-017**: A product is visible in the storefront only when it is Active, its publication date has passed, and it has at least one active variant with a price greater than zero.
- Acceptance: An Active product with all variants set to zero price does not appear in the storefront; adding a non-zero price to one variant makes it visible.

**REQ-003-018**: Vendor-owned products on tenants that require approval before publication remain invisible until a Tenant Admin approves them.
- Acceptance: A Vendor Admin publishes a product on a tenant with auto-approve disabled; the product appears in a "pending approval" queue for the Tenant Admin and does not appear on the storefront until approved.

### Translations

**REQ-003-019**: All customer-facing product fields — name, description, short description, and SEO metadata — support translations for every active locale.
- Acceptance: A Tenant Admin enters an English product name and an Arabic product name; customers browsing in Arabic see the Arabic name, English customers see the English name.

**REQ-003-020**: Missing translations fall back to the tenant's default locale, then to the platform default locale.
- Acceptance: A product with only an English name is displayed in English to French-speaking customers if no French translation exists.

### Price Resolution

**REQ-003-021**: Product prices are always resolved server-side in the following priority order: (1) active flash sale price, (2) customer group price list, (3) regular variant price.
- Acceptance: A variant with a regular price of $100, a wholesale price list at $80 for VIP customers, and an active flash sale at $70 is displayed at $70 to all customers, $70 to VIP customers (since flash sale takes priority), and $100 to regular customers when no flash sale is active.

**REQ-003-022**: Client-submitted prices are always ignored. Prices are recalculated server-side at every checkout step.
- Acceptance: A tampered request submitting a lower price at checkout results in the order being charged the server-calculated price.

### Import and Export

**REQ-003-023**: Tenant Admins can import products from a structured file (such as a spreadsheet), including variants, pricing, and inventory starting quantities, processed in the background for large files.
- Acceptance: A Tenant Admin uploads a 5,000-row product file; the system processes it in the background, shows a progress indicator, and notifies the admin when complete with a summary of successes and errors.

**REQ-003-024**: Tenant Admins can export their entire product catalog to a file that can be re-imported or opened in a spreadsheet application.
- Acceptance: A Tenant Admin exports the catalog; the resulting file contains all products, variants, prices, and stock levels and can be re-imported without modification.

### Platform Moderation

**REQ-003-025**: Platform Admins can view all products across all tenants with cross-tenant filtering and can remove content that violates platform policies.
- Acceptance: A Platform Admin searches for products containing a prohibited keyword and sees results across all tenants; they can delete a policy-violating product from any tenant.

## Success Criteria

- A Tenant Admin can create a complete variable product with five attribute combinations, unique SKUs, individual prices, images per variant, and translations in two locales, and have it appear correctly on the storefront in under ten minutes.
- SKU uniqueness is enforced within a tenant and verified before saving — duplicate SKU attempts are rejected immediately.
- The price resolution order is applied correctly: flash sale beats price list beats regular price, confirmed by browsing as different customer types.
- A product import of 1,000 rows completes in the background without timing out and reports the number of rows imported and any errors.

## Tenant Isolation Rules

- All categories, brands, products, and variants belong to exactly one tenant. Queries are automatically scoped to the resolved tenant.
- Product slugs and SKUs are unique per tenant, not globally.
- Vendor-owned products carry both `tenant_id` and `vendor_id`. A vendor admin's catalog queries are always dual-scoped by vendor identity and current tenant.
- A Vendor Admin can only see and manage products belonging to their vendor within the current approved tenant.
- Cross-tenant product browsing is available only to Platform Admins.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Category | Hierarchical tree node for organizing products | Yes |
| Brand | Product manufacturer or label | Yes |
| Product | A sellable item (simple or variable) | Yes |
| ProductVariant | A purchasable configuration of a variable product | Yes |
| Attribute | A product property with defined values (e.g. Size) | Yes |
| AttributeValue | A specific value of an attribute (e.g. "Medium") | Yes |
| ProductImage | Media item attached to a product or variant | Yes |

## Edge Cases

- Deleting a category reassigns its products to no category (uncategorized) rather than deleting the products.
- Archiving a product with active cart items leaves the cart items intact but marks those items as unavailable at checkout.
- A flash sale that expires mid-session does not update the customer's view until they refresh; the server recalculates at checkout.
- Importing a product with a duplicate SKU replaces the existing product record rather than creating a duplicate.
- A variable product with all variants inactive is treated as invisible on the storefront even if the parent product is Active.

## Assumptions

- Maximum category tree depth is five levels.
- Maximum five images per review; maximum twenty images per product.
- Auto-generated variant SKU format is `{TENANT_CODE}-{PRODUCT_CODE}-{VARIANT_SUFFIX}`.
- Product bulk import processes in chunks of 500 rows per background job to prevent timeouts.
- Vendor products require tenant admin approval before storefront visibility when the tenant's auto-publish setting is disabled; auto-publish is disabled by default for new tenant-vendor relationships.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization
- **Enables**: 004-vendor-marketplace (vendor product ownership), 005-promotions-content (flash sale price resolution), 006-shopping-cart (cart items reference variants), 007-orders-inventory (order items reference variants), 010-storefront-discovery (search indexes products), 011-reporting-analytics (product revenue reports), 012-reviews-returns (reviews linked to products), 014-advanced-products (pre-orders, bulk pricing)

## Out of Scope

- Digital downloadable products (covered in 014-advanced-products)
- Product bundles (covered in 014-advanced-products)
- Subscription products (covered in 016-platform-operations)
- AI-generated product descriptions
- Video product media
