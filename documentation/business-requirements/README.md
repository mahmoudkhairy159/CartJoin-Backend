# Business Requirement Specifications by Actor

> **Marketplace Context:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Tenant isolation and vendor isolation are mandatory. Vendor admins have their own authentication guard. Vendors can belong to multiple tenants. Vendor admins can belong to multiple vendors and tenants. No actor may access data outside their authorized scope.

This folder contains business-oriented requirement specifications for every major guard and actor before implementation begins. These documents define responsibilities, permissions, workflows, dashboards, reports, notifications, audit requirements, and future planning needs without prescribing code-level implementation.

## Required Actor Specifications

| Actor | File | Primary Guard |
|---|---|---|
| Platform Admin | [platform-admin.md](platform-admin.md) | `auth:admin` |
| Tenant Owner | [tenant-owner.md](tenant-owner.md) | `auth:tenant-admin` |
| Tenant Admin | [tenant-admin.md](tenant-admin.md) | `auth:tenant-admin` |
| Vendor Admin | [vendor-admin.md](vendor-admin.md) | `auth:vendor` |
| User (Customer) | [customer.md](customer.md) | `auth:api` |
| Guest User | [guest-user.md](guest-user.md) | none |
| Support Agent | [support-agent.md](support-agent.md) | `auth:admin` or `auth:tenant-admin` |
| Finance Admin | [finance-admin.md](finance-admin.md) | `auth:admin` or `auth:tenant-admin` |
| Operations Admin | [operations-admin.md](operations-admin.md) | `auth:admin` or `auth:tenant-admin` |
| Warehouse Manager | [warehouse-manager.md](warehouse-manager.md) | `auth:tenant-admin` |
| Marketing Manager | [marketing-manager.md](marketing-manager.md) | `auth:tenant-admin` |
| Content Manager | [content-manager.md](content-manager.md) | `auth:tenant-admin` |

## Shared Business Principles

- Requirements are business-focused and implementation-agnostic.
- Every actor must be constrained by explicit data ownership rules.
- Platform-level roles may view cross-tenant data only when their permission and job function require it.
- Tenant roles operate inside one tenant unless explicitly delegated by the platform.
- Vendor-admin roles require both vendor assignment and approved tenant-vendor relationship.
- User and guest capabilities are limited to the active storefront tenant.
- All sensitive actions require audit logging, notification rules, and clear approval outcomes.
