# Feature documentation index

Per-feature integration guides for the Angular **Platform Admin Dashboard**. Every doc is
verified against backend source (route files, controllers, resources, filters, ACL configs) —
where `documentation/` (backend prose) and the code disagree, these files follow the **code**
and say so. The planning source for the whole app is
[`frontend-implementation-plan.md`](frontend-implementation-plan.md).

Contract conventions referenced everywhere (defined in the plan): the `{data, success,
statusCode}` envelope, the C1 pagination normalizer, the 404-not-403 policy, money-as-string,
generated enums/permission keys, and the never-send-`X-Tenant-ID` rule.

**Build status** is recorded inside each doc (some features are implemented and say so with
specs/screens; others are pre-build integration guides written from source). The two 🚧 rows
below are **blocked by verified backend bugs** — read those docs before planning the screens.

## Identity & access

- [auth.md](features/auth.md) — login, OTP reset, session
- [roles.md](features/roles.md) — permissions & roles
- [admins.md](features/admins.md) — admins
- [users.md](features/users.md) — users (buyers)

## Tenancy

- [tenants.md](features/tenants.md) — tenants
- [tenant-admins.md](features/tenant-admins.md) — tenant admins
- [tenant-roles.md](features/tenant-roles.md) — tenant permissions & roles
- [tenant-branches.md](features/tenant-branches.md) — tenant branches
- [tenant-settings.md](features/tenant-settings.md) — tenant settings
- [tenant-administration-visual-verification.md](features/tenant-administration-visual-verification.md) — visual QA record

## Marketplace

- [vendors.md](features/vendors.md) — vendors
- [vendor-admins.md](features/vendor-admins.md) — vendor admins
- [vendor-roles.md](features/vendor-roles.md) — vendor roles & permissions
- [tenant-vendors.md](features/tenant-vendors.md) — tenant-vendor approval state machine
- [vendor-documents.md](features/vendor-documents.md) — vendor documents
- [vendor-payout-accounts.md](features/vendor-payout-accounts.md) — vendor payout accounts
- [vendor-addresses.md](features/vendor-addresses.md) — vendor addresses

## Catalog

- [products.md](features/products.md) — products
- [categories.md](features/categories.md) — categories
- [brands.md](features/brands.md) — brands
- [taxes.md](features/taxes.md) — taxes
- [coupons.md](features/coupons.md) — coupons
- [banners.md](features/banners.md) — banners
- [flash-sales.md](features/flash-sales.md) — flash sales (moderation only)

## Commerce oversight

- [orders.md](features/orders.md) — orders (rev 3: 079 invoice/payments/currency embeds)
- [invoices.md](features/invoices.md) — invoices & credit notes
- [payments.md](features/payments.md) — payments (rev 2: `?invoiceId=`)
- [refunds.md](features/refunds.md) — refunds
- [returns.md](features/returns.md) — returns (RMA)
- [shipments.md](features/shipments.md) — shipments 🚧 backend blocker
- [inventory.md](features/inventory.md) — inventory balances
- [shipping-providers.md](features/shipping-providers.md) — shipping providers (full CRUD) 🚧 backend blocker

## Finance

- [commissions.md](features/commissions.md) — commissions (+ adjustments)
- [settlements.md](features/settlements.md) — settlements & payouts (+ hold/release)
- [wallet.md](features/wallet.md) — wallet compliance view (+ freeze/unfreeze)
- [gift-cards.md](features/gift-cards.md) — gift card aggregates
- [loyalty.md](features/loyalty.md) — loyalty oversight
- [price-lists.md](features/price-lists.md) — price lists & user groups

## Platform & reference data

- [area.md](features/area.md) — geo / areas
- [currencies.md](features/currencies.md) — currencies
- [core-config.md](features/core-config.md) — configs, tags, colors, import templates, presigned upload
- [platform-settings.md](features/platform-settings.md) — platform settings & feature flags

## Ops & support

- [notifications.md](features/notifications.md) — notifications (+ broadcast composer, `/me` inbox)
- [audit-logs.md](features/audit-logs.md) — audit logs (JSON-capped export)
- [webhooks.md](features/webhooks.md) — webhooks (+ block/unblock kill-switch)
- [search-query-log.md](features/search-query-log.md) — search query log
- [reports.md](features/reports.md) — reports (snapshots + queued JSON exports)
- [dashboard-widgets.md](features/dashboard-widgets.md) — dashboard widgets
- [support-tickets.md](features/support-tickets.md) — support tickets
- [faqs.md](features/faqs.md) — FAQs + categories
- [cms-moderation.md](features/cms-moderation.md) — CMS moderation
- [reviews.md](features/reviews.md) — reviews (+ platform hide)
- [seo.md](features/seo.md) — SEO oversight
- [storefront-settings.md](features/storefront-settings.md) — storefront settings (read-only)

## Cross-cutting

- [ui-ux-polish.md](features/ui-ux-polish.md) — required UX audit, Tagus polish, motion patterns, and verification

- [relationship-navigation.md](features/relationship-navigation.md) — the related-detail-tabs / entity-link system

Out of scope everywhere: tenant (`tenant-api`), vendor (`vendor-api`) and customer (`user-api`)
guards — separate applications (plan §3.5).
