# CMS

Tenant operators manage pages, reusable blocks, and navigation. Platform administrators can place a record on moderation hold and release it. Public reads use resolved tenant context and return published or active content. An unknown or unavailable public page returns 404.

## Publication and recovery

The tenant writes the editor's revision with updates. Page edits and versioned block or menu edits update a working copy. Publishing promotes the selected revision. Restoring a page revision creates a new working copy. A platform hold removes a record from public delivery and prevents tenant publication until it is released. Release leaves the record private for tenant review. CMS mutations use AuditLog and advance the tenant's cache generation on commit.

Page previews are short-lived links to the configured storefront origin. The storefront proxy should send `/preview/cms/:token` to the Node HTML renderer. Preview responses are private and excluded from indexing. The scheduler queues publication of the pinned page revision, evaluates the current hold and operator permission, and exposes failures on the page detail. Keep the Laravel scheduler and applicable queue worker running.

## Public delivery

The existing `/api/user/v1/cms` routes serve pages, blocks, and menus. The page resource has safe HTML, effective locale and SEO fields, localized paths, media, and ordered block placements. CMS paths resolve within the tenant and published renames use the SEO redirect service. The renderer checks the CMS redirect endpoint to return a real HTTP redirect on the storefront origin.

Menus resolve hrefs for visible destinations and provide a tree, with mobile use falling back to the header if no mobile menu is configured. Unavailable destinations remain visible for dashboard review. Journal requests use the named placement instead of every active block. Page and Journal placements accept a bounded ordered list of published blocks.

## Rollout

Run the additive CMS migrations before enabling the new endpoints. The page path migration reports collisions and ambiguous translations for cleanup. Review that output before editing affected legacy paths. Configure the preview origin, CMS media disk, queue worker, and storefront renderer routes for each deployment. Verify the English and Arabic public page, private preview, cache refresh after moderation, and the previous public URL after a slug change.
