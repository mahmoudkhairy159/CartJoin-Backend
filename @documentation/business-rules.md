# Business Rules

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.

Only rules evidenced by source are listed. For the target e-commerce domain, existing transport rules are legacy unless explicitly refactored.

## Reusable Platform Rules

- Admin APIs use JWT admin auth and permission middleware.
- Tenant APIs derive tenant scope from the authenticated tenant admin where implemented.
- User APIs provide a reusable customer account foundation with OTP, social auth, FCM token, language, profile image, notifications, import, export, and restoration flows.
- Tenant admins belong to tenants; tenant admin uniqueness is tenant-scoped for username, email, and phone.
- Branches belong to tenants and branch request rules validate tenant-scoped uniqueness.
- Restricted admins can access only supervised tenant contracts unless role can_control_any_contract is true.
- Notifications support multiple audiences through topics, subscriptions, FCM tokens, and tenant targeting.
- Area/location data provides country, state, and city hierarchy with translations.

## Requires Refactoring For E-Commerce

- Users currently contain passenger and route-shift assumptions; refactor into Customer/Account semantics.
- TenantContract tables/services can become plans, subscriptions, tenant agreements, or store entitlements, but the model drift must be fixed first.
- Core dashboards and reports reference transport activity and should be replaced with commerce metrics.
- Notification targeting currently includes driver surfaces; retarget to customer/vendor/order events.

## Legacy Transport Rules

- Driver self-service auth, driver licenses, driver sessions, and driver notification settings are transport-specific.
- Vehicles have brand/model/type, images, special options, fuel/gear/body/status enums, and fleet availability validation.
- HR leave, resignation, and payslip workflows are driver-scoped.
- Maintenance manages offices, service centers, gas stations, fuel brands, car washes, emergencies, service routes, and maintenance routes.
- Route assignment, trip, route shift, reroute, dispatching, driver assignment, and vehicle assignment behavior is legacy or unresolved.

## Missing E-Commerce Rules

- Product status, visibility, variant, pricing, media, and category rules.
- Cart merge, quantity, pricing snapshot, and expiration rules.
- Order lifecycle, payment authorization/capture, cancellation, refund, and return rules.
- Inventory reservation, stock adjustment, low-stock, and oversell prevention rules.
- Coupon eligibility, stacking, usage limits, date windows, and tenant scoping.
- Shipping zone, method, rate, fulfillment, and tracking rules.
