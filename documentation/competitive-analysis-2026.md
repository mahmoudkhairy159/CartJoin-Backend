# CartJoin competitive review

Reviewed on 18 November 2026. CartJoin's immediate operational risk is the interval between payment capture and fulfillment of each vendor order. Closing that gap matters for Egyptian cash-on-delivery orders as well as online payments. The next acquisition opportunity is to make the existing tenant SEO data visible on storefront URLs. The payment expansion depends on merchant country, currency and processor eligibility.

## Method

The technical assessment follows source paths in the backend, three staff dashboards, customer storefront, platform site and bilingual client guides. Each row describes a capability or an acceptance measure. Product documentation establishes that a competitor offers a feature. It cannot establish merchant conversion, churn, implementation quality or isolation guarantees. The proposed approval-to-first-listing target is 48 hours. Measure it from approval to a publicly visible, purchasable listing and report the median and 90th percentile separately by tenant.

## Capability and merchant interaction matrix

| Dimension | CartJoin assessment | Comparison and next measure |
|---|---|---|
| Activation | The platform reads plans and submits merchant applications. | Follow a merchant from application reference to first published listing. Compare the storefront setup journey with [YouCan](https://youcan.shop/en). |
| Vendor workflow | Order detail has scoped transitions and a frozen vendor owner. | Measure clicks from order list to dispatch and back. Compare the seller workspace with [Dokan](https://dokan.co/docs/wordpress/vendor-dashboard/). |
| Checkout and payment | Checkout splits one invoice across vendors. Egypt Paymob, bank transfer and COD are implemented. | Gate additional methods by the merchant's enrollment and settlement currency. Salla documents different methods and eligibility in the [UAE](https://help.salla.sa/en/article/enable-payment-methods-in-your-store-uae/z2mys3spo71u3yovhs7lhii4). |
| Catalog and pricing | The pricing and promotion modules feed immutable checkout lines. Cart and order lines retain their FlashSale product reference. | Replay an order confirmation and verify that only the purchased campaign line increments once. |
| Shipping and RMA | Availability is destination-dependent. Stock, payment and physical dispatch have separate lifecycles. | Verify the quote again at placement and test weight bands. [Zid delivery options](https://help.zid.sa/ar/logistics/local-delivery) |
| Commission and payouts | Refund, Commission and SettlementPayout own different parts of the financial trail. | Trace a partial refund from vendor order to payout adjustment. [CS-Cart vendor accounting](https://docs.cs-cart.com/latest/user_guide/users/vendors/account_balance.html) |
| SEO and acquisition | Seo serves tenant sitemaps and robots rules. Public page rendering and indexability require storefront-host verification. | Inspect raw HTML, canonical links and product structured data for two tenant hosts in both locales. Compare acquisition tools with [ExpandCart](https://expandcart.com/en/). |
| Isolation | Customer credentials are global. Orders, private commerce data and vendor permissions are scoped. | Repeat customer and vendor access checks across two tenants, including identical product slugs. [CartJoin tenancy](multitenancy.md) |
| Localization | Staff and customer surfaces support Arabic and English. Locale changes must preserve in-progress forms. | Exercise a dirty form and check translated data, focus, numbers and direction after switching. |
| Reporting | CartJoin has a Reports module. City and channel coverage needs a field-by-field comparison. | Reconcile city and channel totals against order totals using the same filters. [Zid merchant reports](https://help.zid.sa/ar/analytics/reports) |
| Extensibility | Modules expose API contracts and queued jobs. | Verify replay handling and credential scoping for each integration. Compare the developer experience with [Sharetribe](https://www.sharetribe.com/docs/). |
| Operations | Staff dashboards have role-based screens. Some moderation surfaces intentionally allow only single-record actions. | Pilot multi-select in an ACL-enabled catalog list. Show how many records succeeded or failed. [Shopify bulk actions](https://help.shopify.com/en/manual/shopify-admin/productivity-tools/bulk-actions) |

## Market coverage and priorities

Salla and Zid provide the regional payment and operator comparisons above. YouCan and ExpandCart provide storefront and acquisition comparisons. Mirakl targets enterprise marketplace and dropship operations. CS-Cart documents vendor accounting and Sharetribe documents marketplace customization. Dokan supplies the seller dashboard reference for the plugin segment. WCFM documents a seller bulk-add workflow for multi-vendor products. [WCFM multi-vendor catalog](https://docs.wclovers.com/single-product-multiple-vendor/) Merchant counts, rankings, dashboard duplication percentages and churn comparisons require reproducible evidence. [Mirakl marketplace overview](https://www.mirakl.com/)

P0 covers serialized order transitions, recoverable per-order settlement, refund authority and validated shipping prices. P1 covers storefront indexability, payment-method eligibility, dashboard list workflows and measured shared-code extraction. P2 covers additional discovery filters, saved views, platform acquisition pages and separately versioned schema modernization. The [implementation plan](planning/competitive-enhancement-2026.md) lists work by surface.


## Evidence scorecard

“Tested” means a named CartJoin workflow was exercised locally. “Implemented” means source or documentation establishes the capability. “Market validation needed” means adoption, eligibility or commercial results require evidence from a deployed merchant.

| Dimension | Assessment | Evidence |
| --- | --- | --- |
| Activation | Implemented, market validation needed | Application wizard and protected status lookup. Measure approval to first live listing from production events. |
| Vendor experience | Tested | Product saved views and order actions run with vendor permissions. |
| Payment breadth | Tested locally, market validation needed | COD, manual proof, hosted Paymob Intention fixtures, verified callbacks and refund ledger. Each additional method requires merchant enrollment. |
| Catalog and pricing | Tested | Immutable campaign attribution and typed promotion conditions and rewards in checkout pricing. |
| Shipping and returns | Tested for checkout and dispatch | Selected quote, free quote, expired reservations, sale movement and refund status guards have focused coverage. |
| Commission and payout | Implemented | Separate settlement, commission and refund records. Merchant payout reconciliation remains an operating measure. |
| Storefront acquisition | Implemented locally | Tenant-aware public HTML, sitemaps and structured data. Check deployed crawler reachability on each live host. |
| Tenant isolation | Tested on changed surfaces | Scope order locks, saved-card lookup and guest tracking to the tenant and owner. |
| Arabic and English | Tested | Both languages have captured checkout and operator paths. Staff locale switching preserves the form. |
| Reporting | Implemented, coverage varies | Sales reports exist. City/channel detail requires an equivalent field and period before scoring parity with Zid. |
| Extensibility | Implemented | Per-tenant encrypted gateway configuration, webhook subscriptions and versioned API collections. |
| Operations | Tested | Bulk publication verifies permissions and revision evidence. Stock shortfalls appear on staff order detail. |

### Merchant interaction patterns

Egyptian merchants can compare CartJoin’s COD collection and delivery workflow with local providers that document both cash collection and courier operations. The regional comparison is distinct from Salla’s UAE payment eligibility. [Dukkan](https://www.dukkanapp.net/en/facts) · [EasyOrders Egypt](https://www.easyorders.eg/en/)

For a global three-portal comparison, Arcadier documents buyer, operator and merchant experiences over a common API. The useful comparison with CartJoin is whether each actor can complete a task without crossing an authorization boundary. [Arcadier marketplace portals](https://support.arcadier.com/hc/en-us/articles/55721925903641-Marketplace-Platform-Basics)

| Merchant task | Reference pattern | CartJoin acceptance measure |
| --- | --- | --- |
| Publish several reviewed listings | Shopify list selection and bulk actions | Publish only eligible selected rows and report skipped or failed rows. |
| Start selling | MENA merchant setup and activation checklists | Measure the elapsed time between approval and the first public, purchasable listing. |
| Follow up on orders | Dokan and WCFM seller workspaces | Restore the operator’s saved filters and sort. Keep rows visible during refetch and clear row selections when a new page arrives. |
| Understand net earnings | CS-Cart vendor accounting | Trace gross sales, adjustments and payout to the same vendor order. |
| Compare sales by region | Zid reporting filters | Compare city/channel subtotals to order totals for the same date range. |
| Enable another payment method | Salla’s country-specific eligibility and Paymob merchant enrollment | Offer configured methods only and confirm a signed provider callback for the purchase. |


### Staff dashboard measurements

Production Angular builds measured on 18 November 2026. Raw size reflects the CLI initial chunk set. Later route downloads and browser caches have separate costs.

| Dashboard | Initial raw | Estimated transfer | Verified workflows |
| --- | ---: | ---: | --- |
| Admin | 657.50 kB | 141.21 kB | Direct dashboard navigation loads shell CSS and renders the revenue chart. Login retains typed input during an English-to-Arabic switch. |
| Tenant | 1.19 MB | 230.74 kB | Saved product views, selected CSV download, eligible publication, blocked product and settlement hold. |
| Vendor | 1.19 MB | 233.30 kB | Saved product views, localized refetch and RTL within the selected workspace. |

Admin warns above 680 kB and rejects a production build above 700 kB raw. Its authenticated route loads a separate 130.04 kB chrome stylesheet. The chart loads one browser engine when mounted. The Remixicon generator retained 215 referenced icon rules from 3,229 candidates during the initial audit. That count concerns icons only. The previously suggested 41% dead Tagus CSS estimate has no equivalent selector-coverage measurement.

Across the three repositories, 260 of 518 non-test TypeScript files under `src/app/core` and `src/app/shared` had an identical counterpart at the same relative path after normalizing line endings. Counting one original per identical set yields 161 additional copies. This file-level comparison cannot estimate the proportion of duplicated logic. Version 1.2.0 of the shared dashboard package supplies query parsing, the cancellable list controller, route focus and the saved-view control. Domain permissions, data tables and role-specific API clients remain application-owned. Each app uses the versioned local package artifact and its own dependency lock.

Tenant and Vendor now have ESLint, jscpd, Knip, Playwright and line-ending attributes alongside Admin. Focused Angular verification passed 60 Admin, 40 Tenant and 40 Vendor tests. Chromium also exercised nine Admin cases and one end-to-end scenario on each merchant dashboard. These browser tests use synthetic API fixtures.

ESLint passed all 38 changed Admin, 23 Tenant and 18 Vendor TypeScript or template files checked, including the shared package sources and browser tests. A full source scan still finds existing errors outside those paths, with 1 in Admin, 125 in Tenant and 42 in Vendor.
