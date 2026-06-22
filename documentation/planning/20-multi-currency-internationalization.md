# 20 — Multi-Currency & Internationalization

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

---

## Multi-Currency Strategy

### Phase 1 — Single Currency per Tenant (current plan)
Each tenant configures one base currency in `tenant_settings.currency`.
All prices stored, calculated, and displayed in that currency.

### Phase 2 — Multi-Currency Display (recommended for international stores)
Prices stored in base currency. Display currency chosen by the User.
Exchange rates updated daily via API or manual entry.

### Phase 3 — Multi-Currency Transactions (advanced)
Users actually pay in their local currency. Requires gateway support
(Stripe supports this natively). Out of scope for MVP.

---

## Module: `Currency`
**Namespace**: `Modules\Currency`
**Dependencies**: Core, Tenant

### Data Model

```
currencies
  id, code (varchar 3, e.g. USD)  -- ISO 4217
  name, symbol (varchar)
  decimal_places (int, default 2)
  is_active (unsignedTinyInteger, default 1)
  PRIMARY KEY(code)               -- global shared table, no tenant_id

tenant_currencies
  id, tenant_id, currency_code (FK currencies)
  is_base (unsignedTinyInteger, default 0)      -- one base currency per tenant
  is_active (unsignedTinyInteger, default 1)
  created_at, updated_at
  UNIQUE(tenant_id, currency_code)

exchange_rates
  id, from_currency, to_currency,
  rate (decimal 12,6)
  source (manual|api_openexchange|api_fixer)
  valid_at (timestamp)
  created_at
  UNIQUE(from_currency, to_currency, valid_at)
  INDEX(from_currency, to_currency)
```

### Exchange Rate Update Job

`UpdateExchangeRatesJob` runs daily at 00:00:
- Calls Open Exchange Rates / Fixer.io API (tenant configures their API key)
- Stores new rates in `exchange_rates`
- Tenant can override with manual rates

### Price Display with Currency Conversion

```php
CurrencyService::convert(
    float $amount,
    string $from,   // tenant base currency
    string $to,     // User selected currency
    int $tenantId
): float
```

Rounded per currency rules (USD to 2dp, JPY to 0dp, etc.).

### User Currency Selection

```
GET  /api/user/currencies        (active currencies for this tenant)
POST /api/user/preferences/currency     { currency_code }  (store in session/cookie)
```

The selected currency is stored in:
- `X-Currency` response header
- User preference in `user_preferences` (if logged in)
- Session for guests

All API price fields return a `price_formatted` object:
```json
{
  "price": 299.00,
  "currency": "EGP",
  "price_display": "EGP 299.00",
  "price_converted": {
    "amount": 9.50,
    "currency": "USD",
    "display": "$9.50"
  }
}
```

Payment is always charged in the tenant base currency (Phase 2).

---

## Internationalization Strategy

### Current State
The project already uses `astrotomic/laravel-translatable` for translatable
model fields (product name, category name, etc.) and the `locale` field on
translation tables. This is solid.

### Missing I18n Pieces

#### 1. Locale Switcher per Tenant

```sql
-- Add to tenant_settings:
default_locale     VARCHAR(10) DEFAULT 'en'
supported_locales  JSON        -- ["en", "ar"]
rtl_locales        JSON        -- ["ar", "he", "ur"]  (RTL rendering)
```

User sends `Accept-Language: ar` header or `?lang=ar` param.
`LocaleMiddleware` resolves and sets `App::setLocale($locale)`.

Fallback chain: requested locale → tenant default locale → platform default (`en`).

#### 2. RTL Support

When `locale` is in `rtl_locales`:
- API response includes `"rtl": true` in storefront settings
- Frontend renders RTL layout

#### 3. Localised Date/Time Formatting

All timestamps in API responses are UTC ISO 8601.
Frontend formats using the User's timezone (`tenant_settings.timezone` or
browser timezone).

#### 4. Number & Currency Formatting

Handled by frontend using `Intl.NumberFormat(locale, { style: 'currency', currency: code })`.
Backend sends raw numeric values, not pre-formatted strings (except `price_display`).

#### 5. Email Notifications in User Locale

`SendOrderConfirmationEmail` uses the User's `preferred_locale`
(stored in `users.preferred_locale`) to select the right email template.

```sql
-- Add to users table:
preferred_locale  VARCHAR(10) NULLABLE
preferred_currency VARCHAR(3) NULLABLE
timezone          VARCHAR(50) NULLABLE
```

---

## Phone Number Normalization (Already Exists)

The existing `app/Support/PhoneNormalizer` handles phone formatting.
Extend it to be locale-aware for display.

---

## Subscription / Recurring Orders (Phase 13)

### Module: `Subscription`
**Namespace**: `Modules\Subscription`
**Dependencies**: Product, Order, Payment, User, Notification

### Data Model

```
subscription_plans
  id, tenant_id, product_id (or variant_id for specific variant)
  name, description
  frequency_type (daily|weekly|monthly|quarterly|yearly)
  frequency_interval (int)  -- e.g. interval=2, type=weekly → every 2 weeks
  discount_percentage (decimal, default 0)  -- subscribe & save discount
  is_active (unsignedTinyInteger, default 1)
  created_at, updated_at

User_subscriptions
  id, tenant_id, user_id, subscription_plan_id, variant_id
  status (active|paused|cancelled|expired)
  billing_address_id, shipping_address_id
  payment_gateway, payment_method_reference (encrypted token from gateway)
  quantity (int, default 1)
  next_billing_at (timestamp)
  last_billed_at (timestamp, nullable)
  cancelled_at (timestamp, nullable)
  pause_until (timestamp, nullable)
  created_at, updated_at
  INDEX(tenant_id, status, next_billing_at)

subscription_orders
  subscription_id, order_id
```

### Recurring Billing Job

`ProcessSubscriptionBillingsJob` runs every hour:
```
Find active subscriptions WHERE next_billing_at <= NOW()
For each:
  1. Check product is still available
  2. Check inventory available
  3. Create order (mark as subscription_order)
  4. Charge saved payment method via gateway
  5. Update next_billing_at
  6. On failure: retry 3× then pause subscription, notify User
```

### User Self-Service

```
GET    /api/user/subscriptions
POST   /api/user/subscriptions              { plan_id, variant_id, ... }
PUT    /api/user/subscriptions/{sub}        (update address, quantity)
POST   /api/user/subscriptions/{sub}/pause  { pause_until }
POST   /api/user/subscriptions/{sub}/resume
DELETE /api/user/subscriptions/{sub}        (cancel)
GET    /api/user/subscriptions/{sub}/orders (order history)
```
