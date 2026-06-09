# 13 — Gap Analysis: Missing Features vs Real E-Commerce Platforms

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Reference Platforms Analysed
Amazon, Shopify, WooCommerce, Magento, Salla, Zid, Youcan

---

## What Is Already Planned (Covered)

| Area | Modules |
|---|---|
| Identity & access | Auth, Admin, Tenant, Vendor, VendorAdmin, User |
| Marketplace relationships | Tenant, Vendor, VendorAdmin, Branch, MarketplaceOperations |
| Catalog | Category, Brand, Product, ProductVariant, Pricing, PriceList, MediaUpload |
| Promotions | Banner, FlashSale, Coupon, Promotion |
| Content | CMS, Storefront, SEO, FAQs, ContactMessage |
| Shopping | Wishlist, Cart |
| Fulfillment | Order, Inventory, Payment, Refund, Shipping, ShippingProvider, Address |
| Finance | Tax, Commission, SettlementPayout, StoreCreditWallet, GiftCard, Loyalty |
| Trust & support | Review, Return/RMA, SupportTicket, Notification, AuditLog |
| Operations | Dashboard, CommerceReport, ImportExport, Localization, Search, RecommendationEngine, Webhook |

## Documentation Remediation Completed

This documentation pass closes the previous planning gaps by adding first-class
module references for Vendor Admin, Branch, Product Variant, Pricing, Address,
Promotion, Refund, Shipping Provider, CMS, Support Ticket, Dashboard,
Media/Upload, Import/Export, Localization, Settings, Commission,
Settlement/Payout, Store Credit/Wallet, Search, Recommendation Engine, and
Marketplace Operations.

Remaining implementation gaps are now tracked as TODOs inside the module files
and roadmap documents; they are no longer undocumented architectural unknowns.

---

## Identified Gaps by Domain

### 1. Customer Trust & Engagement
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Product reviews & star ratings | **Review** | P1 | Core to purchase decisions on every real platform |
| Verified purchase badge on reviews | Review | P1 | Only buyers can post verified reviews |
| Review photo uploads | Review | P2 | Social proof |
| Helpful votes on reviews | Review | P2 | Amazon-style helpfulness ranking |
| Review moderation / spam filter | Review | P1 | Admin/tenant can approve or reject |
| Q&A on product pages | Review | P2 | Customers ask questions; others answer |

### 2. Post-Order Management
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Return requests (RMA) | **Return** | P1 | Customers request returns; tenant approves/rejects |
| Return policy per tenant | Return | P1 | Configurable return window, conditions |
| Return shipping label generation | Return | P2 | Carrier API integration |
| Restocking on confirmed return | Return | P1 | Add stock back to inventory |
| Exchange instead of refund | Return | P2 | Replace with different variant |
| Partial return of an order | Return | P1 | Return individual items |

### 3. Tax Management
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Tax class assignment per product | **Tax** | P1 | Standard / reduced / zero / exempt |
| Tax zone rules (country/state) | Tax | P1 | Different rates per geographic zone |
| Tax-inclusive vs exclusive pricing | Tax | P1 | Currently a field in tenant_settings but no Tax module |
| Tax calculation at checkout | Tax | P1 | VAT, GST, sales tax — jurisdiction-based |
| Tax report / breakdown in order | Tax | P1 | Item-level tax amount shown in invoice |
| Tax exemption for B2B customers | Tax | P2 | Customer group tax override |

### 4. Store Credit & Gifting
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Gift cards (digital) | **GiftCard** | P1 | Purchase, send, redeem at checkout |
| Gift card balance management | GiftCard | P1 | Partial redemption, balance enquiry |
| Store credit / refund credit | GiftCard | P1 | Issue credit instead of cash refund |
| Gift card expiry | GiftCard | P2 | Optional expiry date |
| Gift message on order | GiftCard | P2 | Text message for recipient |
| Gift wrapping option | Order | P2 | Upsell at checkout |

### 5. Customer Loyalty
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Earn points on purchase | **Loyalty** | P2 | X points per currency unit spent |
| Redeem points at checkout | Loyalty | P2 | Discount applied as points value |
| Loyalty tiers (Silver/Gold/Platinum) | Loyalty | P3 | Tier-based earn multipliers and benefits |
| Points expiry | Loyalty | P2 | Scheduled job expires stale points |
| Referral rewards | Loyalty | P2 | Earn points for referring new customers |
| Birthday bonus | Loyalty | P3 | Auto-award points on customer birthday |

### 6. SEO & Discoverability
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| XML sitemap generation | **SEO** | P1 | Auto-generated for products, categories, pages |
| Robots.txt management | SEO | P1 | Configurable per tenant |
| Canonical URL support | SEO | P1 | Prevent duplicate content |
| Open Graph / Twitter Card meta | SEO | P1 | Social sharing preview |
| Structured data / JSON-LD | SEO | P2 | Product schema, breadcrumb schema |
| URL redirects management | SEO | P2 | 301/302 redirects for moved content |
| SEO score per product | SEO | P3 | Content quality hints in admin |

### 7. Storefront / CMS
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Custom static pages (About, Terms, Privacy) | **Storefront** | P1 | Every store needs these |
| Homepage section builder | Storefront | P2 | Configurable sections: hero, featured, etc. |
| Navigation menus (header/footer) | Storefront | P1 | Manageable links and structure |
| Announcement bar | Storefront | P2 | Sitewide top banner text |
| Cookie consent banner | Storefront | P2 | GDPR compliance |
| Popup/lightbox campaigns | Storefront | P2 | Email capture, promotion popup |

### 8. Advanced Product Features
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Product bundles (kit/combo) | **ProductBundle** | P2 | Sell grouped products at bundle price |
| Digital/downloadable products | **DigitalProduct** | P2 | File delivery after purchase |
| License key delivery | DigitalProduct | P2 | Auto-generate and send license keys |
| Pre-order support | Product | P1 | Allow purchase before stock arrival |
| Backorder support | Product | P1 | Allow purchase when stock is zero |
| Product tags for filtering | Product | P1 | Already has Tags in Core — wire up |
| Recently viewed products | Product | P2 | Per-user browsing history (Redis) |
| Product comparison | Product | P2 | Compare up to 4 products |
| Min/max order quantity per product | Product | P1 | Limit how much one customer can buy |
| Stock status display (in/out/low) | Product/Inventory | P1 | Storefront availability indicator |
| Volume / bulk pricing | **PriceList** | P2 | Buy 10+ get 20% off |

### 9. Customer Segmentation & Groups
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Customer groups (retail / wholesale) | **PriceList** | P2 | B2B vs B2C pricing |
| Group-specific pricing | PriceList | P2 | Wholesale price list per group |
| Group-specific shipping rates | Shipping | P2 | Free shipping for premium members |
| Group-specific coupon access | Coupon | P2 | Coupon only for VIP group |

### 10. Search & Discovery
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Full-text product search | Product | P1 | Already planned (Phase 8 Scout) — make P1 |
| Faceted / attribute filtering | Product | P1 | Filter by color, size, price range |
| Search autocomplete / suggestions | Product | P2 | Typeahead from search index |
| Search analytics (top queries, zero results) | **SearchAnalytics** | P3 | Improve catalog based on search data |
| "You may also like" recommendations | Product | P2 | Frequently bought together, co-purchase |
| Recently viewed | Product | P2 | Per-session browsing history |

### 11. Retention & Re-Engagement
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Abandoned cart recovery emails | Cart | P1 | Fire after cart idle for X hours |
| Restock notifications | Inventory | P1 | Notify wishlist users when item is back |
| Back-in-stock alert subscription | Inventory/Wishlist | P1 | Customer subscribes to out-of-stock item |
| Price drop alerts | Product | P2 | Notify when price decreases |
| Win-back campaigns | Loyalty | P3 | Inactive customer re-engagement |

### 12. Multi-Currency & Internationalisation
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Multiple currencies per tenant | **Currency** | P2 | Display and transact in local currency |
| Exchange rate management | Currency | P2 | Manual or API-fed rates |
| Currency rounding rules | Currency | P2 | Round to .99, .95, etc. |
| Multi-locale per tenant | Tenant | P1 | Already translatable; add locale switcher |
| RTL storefront support | Tenant | P1 | Arabic, Hebrew, Urdu |
| Country-based price display | Currency | P3 | Different prices per country |

### 13. Subscriptions & Recurring Commerce
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Subscribe & save (recurring orders) | **Subscription** | P3 | Repeat orders on schedule |
| Subscription billing | Subscription | P3 | Automatic charge on renewal |
| Pause / cancel subscription | Subscription | P3 | Customer self-service |
| Subscription analytics | Subscription | P3 | MRR, churn rate |

### 14. Delivery & Fulfilment Enhancements
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Click & collect / in-store pickup | Shipping | P2 | Customer picks up at branch |
| Delivery time slots | Shipping | P2 | Customer chooses date+time window |
| Multi-warehouse routing | Inventory | P2 | Ship from nearest / cheapest location |
| Dropshipping (auto PO to supplier) | Vendor | P3 | Vendor fulfils directly |
| Split shipments | Shipping | P2 | Multi-package for one order |
| Estimated delivery date | Shipping | P1 | Show ETA on product and checkout |

### 15. Platform Operations
| Missing Feature | Module | Priority | Notes |
|---|---|---|---|
| Outbound webhooks (tenant-configured) | **Webhook** | P2 | Tenant receives order/payment events |
| Audit log | **AuditLog** | P2 | Who changed what, when |
| Activity log per admin/tenant-admin | AuditLog | P2 | Traceable actions |
| Feature flags per tenant | Tenant | P1 | Enable/disable module features |
| Maintenance mode per tenant | Tenant | P1 | Storefront shows maintenance page |
| Rate limiting per tenant | Core | P1 | Prevent API abuse per tenant |
| Media library / CDN integration | Core | P1 | Centralized asset management |
| Export jobs status tracker | Core | P1 | Already partially planned; formalize |

---

## Priority Summary for New Modules

| Module | Priority | Depends On |
|---|---|---|
| Review | P1 | Product, User, Order |
| Return | P1 | Order, Inventory, Payment |
| Tax | P1 | Product, Order, Area |
| GiftCard | P1 | Payment, Order, User |
| SEO | P1 | Product, Category, Brand, Storefront |
| Storefront | P1 | Core, Tenant |
| PriceList | P2 | Product, User, Coupon |
| Loyalty | P2 | User, Order, Notification |
| ProductBundle | P2 | Product, Cart, Order |
| DigitalProduct | P2 | Product, Order, Payment |
| Currency | P2 | Tenant, Product, Order |
| Subscription | P3 | Order, Payment, User |

---

## Revised Module Build Order (Full Platform)

```
Phase 0:  Foundation cleanup
Phase 1:  Category, Brand, Product
Phase 2:  Promotions (Banner, FlashSale, FAQs, ContactMessage, Vendor)
Phase 3:  Shopping (Wishlist, Cart, Coupon)
Phase 4:  Orders & Inventory
Phase 5:  Payments & Tax
Phase 6:  Shipping
Phase 7:  Reporting
Phase 8:  Review & Return              ← new
Phase 9:  GiftCard & Loyalty           ← new
Phase 10: SEO & Storefront CMS         ← new
Phase 11: Advanced Products (Bundle, Digital, PreOrder, PriceList)  ← new
Phase 12: Currency & Internationalisation  ← new
Phase 13: Subscriptions               ← new
Phase 14: Hardening & Scale
```
