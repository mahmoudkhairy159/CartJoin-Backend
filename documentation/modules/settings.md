# Settings Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: Shared `Tenant` and platform settings services
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P0 - platform and tenant configuration foundation

## Responsibility

Stores and validates platform, tenant, vendor, storefront, payment, shipping, tax, notification, localization, and feature-flag configuration. Settings are typed, validated, cached, and audited.

## Settings Scopes

| Scope | Examples |
|---|---|
| Platform | allowed locales, payment provider registry, global maintenance, limits |
| Tenant | currency, timezone, tax mode, marketplace enabled, guest checkout, return policy |
| Vendor-Tenant | commission rate, payout schedule, auto-publish rules, branch access |
| User | notification preferences, locale, marketing consent |

## Rules

- Settings that affect tenant-owned behavior include `tenant_id` or validated vendor-tenant relationship.
- Sensitive settings such as gateway credentials and payout references are encrypted.
- Runtime settings are cached with explicit invalidation on update.
- Every setting write is audit logged with old and new values when safe to record.

## TODOs

- [ ] Define typed settings registry with defaults and validation rules.
- [ ] Add feature flag evaluation per tenant and actor.
- [ ] Add settings export/import for tenant onboarding.
