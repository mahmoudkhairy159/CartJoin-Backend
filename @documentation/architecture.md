# Architecture

The application uses `nwidart/laravel-modules` with a module per bounded area. Controllers delegate to requests, services, repositories, models, resources, jobs, events, and observers.

```mermaid
flowchart LR
  AdminAPI["Admin API"] --> Middleware["Auth, locale, timezone, permissions"]
  TenantAPI["Tenant API"] --> Middleware
  UserAPI["User API"] --> Middleware
  Middleware --> Routes["Module routes"]
  Routes --> Controllers
  Controllers --> Requests["Form requests"]
  Controllers --> Services
  Services --> Repositories
  Repositories --> Models
  Models --> Database[("Single shared database")]
  Services --> Jobs["Queued jobs"]
  Services --> Notifications["Notification channels"]
```

## Module Responsibilities

- **Admin**: Handles platform operators, user role management, permission assignments, authentication, audit logs, imports, and exports.
- **Area**: Provides country, state, and city lookup tables and geographic reference data.
- **Core**: Manages shared configuration, file uploads, reusable components, contact/support tickets, tags, colors, localization resources, and import template definitions.
- **Notification**: Manages notification topics, user subscription preferences, notification delivery logs, and distribution across different channels.
- **Tenant**: Manages tenant organizations, administrators, branches/locations, owner records, business hours, and tenant-specific role definitions.
- **User**: Customer registration, authentication, user profiles, notification preferences, and full account lifecycle (onboarding to deactivation).

## Recommended New Modules

The current foundation should evolve by adding commerce modules with clear ownership boundaries. Recommended modules are:

- **Vendor**: Marketplace seller/vendor profiles, tenant vendor onboarding, approval status, payout metadata, and vendor-specific permissions.
- **Category**: Product category trees, category translations, storefront visibility, sorting, and category-level SEO metadata.
- **Brand**: Product brands, localized brand content, brand media, status controls, and storefront brand discovery.
- **Product**: Product records, variants, attributes, media, pricing metadata, publication workflow, and tenant-scoped catalog management.
- **Banner**: Storefront promotional banners, placements, scheduling windows, tenant-specific campaign media, and click targets.
- **FlashSale**: Time-bound sale campaigns, discounted product assignments, sale inventory limits, and campaign status lifecycle.
- **Wishlist**: Customer saved products, tenant-scoped wishlist entries, wishlist sync, and product availability checks.
- **Cart**: Customer carts, cart items, price snapshots, quantity validation, coupon attachment, and checkout preparation.
- **Order**: Order placement, order items, order statuses, customer history, tenant order management, and fulfillment lifecycle.
- **Inventory**: Stock records, reservations, inventory movements, low-stock thresholds, and stock adjustment workflows.
- **Coupon**: Coupon definitions, usage rules, eligibility validation, redemption limits, and discount calculation inputs.
- **Payment**: Payment intents, payment methods, transaction logs, refunds, reconciliation metadata, and gateway integration boundaries.
- **Shipping**: Shipping zones, rates, methods, shipment records, tracking numbers, delivery status, and carrier integration boundaries.
- **CommerceReport**: Revenue, orders, inventory, coupon, payment, customer, and product performance reports.
- **FAQs**: Storefront and tenant help content, categorized questions, translations, publishing controls, and ordering.
- **ContactMessage**: Customer inquiries, public contact form submissions, tenant support routing, status tracking, and admin responses.

## Extension Guidelines

When introducing new commerce capabilities, implement them as separate modules. Each module is responsible for encapsulating its own migrations, routes, controllers, form requests, services, repositories, Eloquent models, API resources, domain events, jobs, policies, permissions, and seeders.
