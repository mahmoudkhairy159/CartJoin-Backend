# API Contracts: Cms Module — Implementation

## Admin surface (`api/admin/v1/cms/...`)

| Route | Method | Description |
|---|---|---|
| `/cms/pages`, `/cms/content-blocks`, `/cms/navigation-menus` | GET | Cross-tenant view for moderation |
| `/cms/pages/{id}/moderate` | POST | Force a page to `archived` regardless of tenant's transition rules |

## Tenant surface (`api/tenant/v1/cms/...`)

| Route | Method | Description |
|---|---|---|
| `/cms/pages` | GET/POST | List/create own-tenant pages |
| `/cms/pages/{id}` | GET/PUT/DELETE | Own-tenant scoped |
| `/cms/pages/{id}/publish`, `/archive` | POST | Lifecycle transitions |
| `/cms/content-blocks` | GET/POST/PUT/DELETE | Own-tenant content blocks |
| `/cms/navigation-menus` | GET/POST/PUT/DELETE | Own-tenant menus, with nested item management |

## Public surface (`api/user/v1/cms/...`, guard-free)

| Route | Method | Description |
|---|---|---|
| `/cms/pages/{slug}` | GET | Published page by slug, tenant resolved via domain/subdomain |
| `/cms/content-blocks/{key}` | GET | Published content block by key |
| `/cms/navigation-menus/{name}` | GET | Menu by name, with resolved/translated items |

## Response shape

`CmsPageResource` fields: `id`, `tenant_id`, `status`, `slug`, `title`, `content`, `meta_title`, `meta_description`, `media`, `translations`.
`ContentBlockResource` fields: `id`, `tenant_id`, `key`, `content`, `translations`.
`NavigationMenuResource` fields: `id`, `tenant_id`, `name`, `items: [{sort_order, label, link_type, link_target}]`.
