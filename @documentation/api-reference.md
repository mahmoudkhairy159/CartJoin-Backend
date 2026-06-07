# API Reference

This is a source-oriented API summary. Run `php artisan route:list` after local database setup for a complete runtime route inventory.

## Active API Surfaces

- Admin API: platform auth, admins, roles, permissions, tenants, users, area data, core configuration, support, contact messages, reports, imports, exports, uploads, and notifications.
- Tenant API: tenant auth, tenant profile, tenant admins, tenant roles, tenant branches, tenant users, configuration, uploads, and notifications.
- User API: user auth, profile, password reset, account deletion, notification settings, support tickets, and notifications.
- Public API: shared configuration, public location data, contact messages, and future catalog endpoints.

## Response Shape

The project uses `ApiResponseTrait` for consistent envelopes:

- Success: `success`, `statusCode`, `data`, and optional `message`.
- Error: `success`, `statusCode`, `message`, and optional `errors`.

## Commerce API Additions

Add future endpoints under the owning module and API surface:

- **Admin API**: Manage catalog setup, configure global commerce settings, moderate tenant commerce activity, and access platform-wide commerce reports.
- **Tenant API**: Manage tenant products, categories, inventory, orders, coupons, shipping/shipping methods, and view tenant-specific commerce reports.
- **User API**: Browse catalog, manage cart and checkout, view order history, confirm payments, manage addresses, and request returns.
