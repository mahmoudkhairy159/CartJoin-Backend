# Quickstart: Verifying the Cms Module Implementation

## Scenario 1: Page lifecycle

1. As a Tenant Admin, create a page in `draft` — confirm it's invisible on the public read surface.
2. Publish it — confirm it's now visible.
3. Archive it — confirm it's invisible again.

## Scenario 2: Guest access

1. Without any authentication, request a published page by slug — expect 200.
2. Request a draft/archived page — expect 404.
3. Request a page belonging to a different tenant (via a different resolved domain) — expect 404.

## Scenario 3: Content blocks

1. Create a content block with key `footer_text` in two locales.
2. Request it by key with each locale — confirm the correct translation is returned.

## Scenario 4: Navigation menus

1. Build a menu with items linking to a page, a category, and an external URL, in a specific order.
2. Request the menu — confirm items render in the configured order with resolved link targets and translated labels.

## Scenario 5: Platform moderation

1. As a Platform Admin, force-archive a tenant's published page.
2. Confirm the page is no longer publicly readable, and the tenant sees the status change on their next view.

## Scenario 6: No regression / RBAC

1. Run `Modules/Cms/tests/Feature` (`php artisan test Modules/Cms`) — all cases pass.
2. Confirm every `permission:`/`tenantPermission:` key used in routes appears in `config/acl.php`/`tenant_acl.php`.
