# Laravel Backend Rules

Backend-only Cursor rules for Laravel API development. All frontend concerns (UI, CSS, JavaScript, accessibility, client-side rendering) have been removed. Rules are tailored to Laravel’s architecture, conventions, and ecosystem.

## How to Use

- **Option A**: Copy the contents of `laravel-backend/` into `.cursor/rules/` (replacing or alongside existing rules).
- **Option B**: Configure Cursor to use `laravel-backend/` as the rules directory.
- **Option C**: Copy individual rule files into your project's `.cursor/rules/` structure as needed.

## Directory Structure

```
laravel-backend/
├── README.md
├── _common/
│   ├── code-comments.mdc      # Code commenting standards
│   ├── context7-docs.mdc      # Context7 MCP for Laravel/PHP docs
│   └── version-checking.mdc   # composer.json, PHP/Laravel versions
├── core/
│   ├── master-guide.mdc       # Laravel app overview, stack, structure
│   ├── cursor_rules.mdc       # Rule format and style
│   ├── rule-updates.mdc       # Rule maintenance
│   └── self_improve.mdc       # Rule improvement process
├── api/
│   ├── restful-api.mdc        # RESTful design, versioning, API Resources
│   └── controllers.mdc        # Controllers, services, response patterns
├── data-layer/
│   ├── eloquent-migrations.mdc # Eloquent ORM, migrations, seeders, repositories
│   └── backend-modules.mdc    # Module layout, finding backend files
├── feature-development/
│   ├── module-structure.mdc   # Feature/module organization
│   └── permissions-system.mdc # Policies, Gates, middleware
├── security/
│   └── auth-and-security.mdc  # Sanctum/Passport, CSRF, rate limiting
├── validation/
│   └── form-requests.mdc      # Form Requests, validation rules
├── quality/
│   ├── exceptions-logging.mdc # Exception handling, logging, error responses
│   └── testing.mdc            # Feature, Unit, Pest/PHPUnit
├── performance/
│   └── optimization.mdc       # Queries, caching, queues, jobs
├── workflow/
│   ├── change-analysis.mdc
│   ├── commit-workflow.mdc
│   ├── conventional-commits.mdc
│   └── pr-analysis.mdc
└── meta/
    └── refactor-prompts.mdc
```

## Quick Reference

### Adding a New API Resource

1. **Module layout**: [backend-modules.mdc](data-layer/backend-modules.mdc)
2. **Migrations & models**: [eloquent-migrations.mdc](data-layer/eloquent-migrations.mdc)
3. **Form Requests**: [form-requests.mdc](validation/form-requests.mdc)
4. **Controllers & Resources**: [controllers.mdc](api/controllers.mdc), [restful-api.mdc](api/restful-api.mdc)
5. **Policies**: [permissions-system.mdc](feature-development/permissions-system.mdc)
6. **Tests**: [testing.mdc](quality/testing.mdc)

### Common Workflows

**New CRUD module**

- [module-structure.mdc](feature-development/module-structure.mdc) → [eloquent-migrations.mdc](data-layer/eloquent-migrations.mdc) → [form-requests.mdc](validation/form-requests.mdc) → [controllers.mdc](api/controllers.mdc) → [permissions-system.mdc](feature-development/permissions-system.mdc)

**Auth & security**

- [auth-and-security.mdc](security/auth-and-security.mdc)

**Performance & reliability**

- [optimization.mdc](performance/optimization.mdc) → [exceptions-logging.mdc](quality/exceptions-logging.mdc)

## Rule Dependencies

- **module-structure** → backend-modules, eloquent-migrations, controllers
- **controllers** → form-requests, restful-api, permissions-system
- **permissions-system** → auth-and-security
- **testing** → form-requests, controllers, permissions-system

## References

- [Laravel Documentation](https://laravel.com/docs)
- Version pinning: `composer.json`, [version-checking.mdc](_common/version-checking.mdc)
- Docs lookup: [context7-docs.mdc](_common/context7-docs.mdc)
