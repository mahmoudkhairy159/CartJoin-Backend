# Multi-Currency & Internationalization

> **Status**: Draft
> **Phase**: 12
> **Feature ID**: 015

## Overview

This feature allows tenants to serve customers in multiple languages and display prices in multiple currencies. Each tenant configures their supported locales and active currencies. Exchange rates are updated daily from an external source or entered manually. Customers set a language and currency preference that persists across their session. All API price responses include a converted price field alongside the base price. Locale-sensitive content uses a fallback chain so content is never missing. RTL (right-to-left) layout support is declared in API responses for Arabic, Hebrew, and other RTL scripts.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | Configure global currency list and exchange rate sources |
| Tenant Admin | auth:tenant-admin | Enable supported locales and currencies for their store |
| Customer | auth:api | Set their preferred language and currency |
| Public Visitor | none | Browse the storefront in their preferred language and currency |

## User Stories

- As a **Tenant Admin**, I want to enable Arabic and English so that my store serves both language communities equally.
- As a **Tenant Admin**, I want to enable USD and EUR in addition to my base currency so that international customers can see prices in familiar currencies.
- As a **Customer**, I want to switch the storefront to Arabic so that I can read all content in my language.
- As a **Customer**, I want to see prices in my local currency so that I understand the cost without mental conversion.
- As a **Platform Admin**, I want exchange rates to update daily automatically so that displayed prices are accurate.

## Functional Requirements

### Currency Configuration

**REQ-015-001**: The platform maintains a global list of supported currencies (ISO 4217 codes). Platform Admins manage which currencies are available for tenants to activate.
- Acceptance: A Platform Admin adds a new currency to the global list; all Tenant Admins can then activate that currency for their store.

**REQ-015-002**: Tenant Admins can activate one or more currencies for their store. One currency is designated as the base currency. All prices are stored and calculated in the base currency.
- Acceptance: A Tenant Admin activates USD (base), EUR, and GBP; customers can switch between these three currencies. All internal accounting, order totals, and refund calculations use USD.

**REQ-015-003**: A tenant must have exactly one base currency. The base currency cannot be removed while the tenant has active price records.
- Acceptance: A Tenant Admin attempting to deactivate their base currency while products with prices exist receives a validation error.

### Exchange Rates

**REQ-015-004**: Exchange rates between currencies are updated daily via an automated job that fetches current rates from a configured external source.
- Acceptance: At the start of each day, the exchange rates in the system reflect the previous day's closing rates. A Tenant Admin can see the "last updated" timestamp for exchange rates.

**REQ-015-005**: Tenant Admins can manually override an exchange rate for any currency pair. Manual rates take precedence over automatically fetched rates until the manual rate is removed.
- Acceptance: A Tenant Admin sets a manual rate of 1 USD = 0.90 EUR; the storefront uses this rate regardless of what the automatic rate service returns, until the manual rate is cleared.

**REQ-015-006**: When the external rate source is unavailable, the system uses the most recently stored rate and logs the failure. No price display is blocked by rate source unavailability.
- Acceptance: If the exchange rate service is down on Monday, the storefront continues to display prices using Sunday's rates; an error is logged for the Platform Admin.

### Price Display with Conversion

**REQ-015-007**: All product price fields in API responses include both the base currency amount and a converted amount in the customer's selected display currency.
- Acceptance: A product priced at EGP 500 (base currency) returns `price: 500, currency: "EGP", price_converted: { amount: 10.25, currency: "USD" }` to a customer with USD selected as their display currency.

**REQ-015-008**: Converted prices are rounded according to the target currency's decimal convention (2 decimal places for most currencies, 0 for Japanese Yen).
- Acceptance: A price converted to Japanese Yen is returned as a whole number with no decimal places; a price in USD shows exactly two decimal places.

**REQ-015-009**: Order totals, invoices, and email notifications always display amounts in the tenant's base currency to ensure accounting accuracy. The converted display is for browsing only.
- Acceptance: An order confirmation email to a customer who was browsing in USD on an EGP store shows the order total in EGP, not USD.

**REQ-015-010**: Customers can select their preferred display currency. Authenticated customers have their preference saved to their profile; guest preferences are stored in their session.
- Acceptance: A logged-in customer selects EUR; logging out and back in shows their EUR preference is retained. A guest's currency preference persists for the duration of their session.

### Locale Configuration

**REQ-015-011**: Each tenant configures a list of supported locales (language codes) and designates one as the default locale.
- Acceptance: A Tenant Admin enables `en` (English, default) and `ar` (Arabic); the storefront serves content in both languages. Requests with an unsupported locale receive the default locale's content.

**REQ-015-012**: The active locale is determined from the request in the following priority order: (1) the customer's saved preference, (2) the `Accept-Language` header, (3) the tenant's default locale.
- Acceptance: A customer with Arabic saved as their preference receives Arabic content even if their browser sends an English `Accept-Language` header.

**REQ-015-013**: When a translation is missing for the requested locale, the system falls back first to the tenant's default locale, then to the platform default locale (`en`). A missing translation never causes an error or blank field.
- Acceptance: A product with an English name but no French translation displays the English name to a French-speaking customer with a clear, predictable behavior rather than an empty name field.

### RTL Support

**REQ-015-014**: API responses include an RTL direction indicator for locales that use right-to-left scripts. The list of RTL locales is configured per tenant.
- Acceptance: A storefront settings response for a tenant with Arabic enabled includes `"rtl": true` when the active locale is `ar`; the same response includes `"rtl": false` when the locale is `en`.

**REQ-015-015**: All customer-facing content returned by the API — product names, descriptions, category names, CMS pages, menus — is returned in the active locale.
- Acceptance: A storefront API request with `Accept-Language: ar` returns Arabic product names, descriptions, and category labels for all content that has Arabic translations.

### Customer Preferences

**REQ-015-016**: Authenticated customers can set and update their preferred locale and display currency from their account settings.
- Acceptance: A customer sets their preference to French / EUR; all subsequent API responses serve French content and EUR-converted prices until the preference is changed.

**REQ-015-017**: Authenticated customers can also specify a preferred timezone. Dates and times in order confirmations, shipment notifications, and loyalty point expiry warnings are presented in this timezone.
- Acceptance: A customer in the Gulf Standard Time (UTC+4) timezone sees shipment delivery dates displayed in their local timezone rather than UTC.

### Translation Management

**REQ-015-018**: Tenant Admins can view and update the translations for all translatable content (products, categories, brands, CMS pages, FAQs) through a translation management interface.
- Acceptance: A Tenant Admin opens the translation interface, selects "Arabic," and updates the Arabic name and description for 10 products; the changes are immediately reflected in storefront responses for Arabic-speaking customers.

## Success Criteria

- A customer browsing in Arabic on an RTL-configured tenant receives all content in Arabic with the `rtl: true` indicator in the settings response.
- A converted price for a product updates within one day of a new exchange rate being fetched, verified by checking the `price_converted` value before and after the daily rate update.
- A missing translation for a product in the requested locale gracefully falls back to the default locale rather than showing an empty field.
- A customer's currency preference persists across logout and re-login.

## Tenant Isolation Rules

- Tenant currency configurations, supported locales, and exchange rate manual overrides are fully scoped to the tenant.
- A tenant's translation content is scoped to their records; one tenant's French translations do not interfere with another tenant's French translations.
- Customer locale and currency preferences are scoped to the tenant-customer relationship; a customer's preference on Tenant A does not affect their experience on Tenant B.
- Platform Admin management of the global currency list and rate sources does not expose tenant-specific pricing or configuration.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Currency | A global ISO 4217 currency definition | No (global reference) |
| TenantCurrency | A currency activated for a specific tenant, with base designation | Yes |
| ExchangeRate | A rate between two currencies at a point in time | No (global, shared) |
| UserPreference | A customer's saved locale, currency, and timezone preferences | Yes |

## Edge Cases

- If a tenant deactivates a currency while customers have that currency set as their preference, those customers are silently served the tenant's default currency on their next session.
- An exchange rate of zero is rejected; a minimum rate greater than zero is enforced to prevent division-by-zero errors in price conversion.
- If the tenant's default locale is changed, existing content without a translation in the new default locale falls back to the platform default locale rather than showing empty content.

## Assumptions

- Exchange rates are fetched in the early hours of the morning (00:00 UTC) so that the day's rates are available for the full business day.
- Displaying prices in non-base currencies is for informational purposes; actual orders, invoices, commissions, and payouts use the tenant's base currency only.
- The RTL locale list defaults to Arabic (`ar`), Hebrew (`he`), and Urdu (`ur`); Tenant Admins can extend this list.
- Content translation is entered manually by Tenant Admins; machine translation is out of scope.
- A maximum of 10 currencies and 10 locales per tenant is enforced to prevent performance issues.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 003-product-catalog (translatable product content), 010-storefront-discovery (locale-aware search and CMS content)
- **Enables**: No direct feature dependencies; enhances all customer-facing content and price responses globally

## Out of Scope

- Transaction-level multi-currency (customers paying in a non-base currency at the gateway level)
- Machine translation or AI content localization
- Currency-specific product pricing (prices set independently per currency, not converted)
- Locale-specific promotions or pricing
