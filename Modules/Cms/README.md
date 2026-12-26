# CMS

Tenant operators manage pages, reusable blocks, and navigation. Platform administrators can place a record on moderation hold and release it. Public reads use resolved tenant context and return published or active content. An unknown or unavailable public page returns 404.

## Publication and recovery

The tenant writes the editor's revision with updates. Page edits and versioned block or menu edits update a working copy. Publishing promotes the selected revision. Restoring a page revision creates a new working copy. A platform hold removes a record from public delivery and prevents tenant publication until it is released. Release leaves the record private for tenant review. CMS mutations use AuditLog and advance the tenant's cache generation on commit.

Editing or retiring a published page that predates revision history preserves its original contents in a baseline revision. If that revision cannot be saved, the page stays public. Draft deletion and moderation holds or releases must also succeed before CMS advances the tenant’s cache generation or records an audit event. See [publication rollback tests](Tests/Feature/CmsPublicationPersistenceTest.php).

Page previews are short-lived links to the configured storefront origin. The storefront proxy should send `/preview/cms/:token` to the Node HTML renderer. Preview responses are private and excluded from indexing. The scheduler queues publication of the pinned page revision, evaluates the current hold and operator permission, and exposes failures on the page detail. Keep the Laravel scheduler and applicable queue worker running.

## Editorial API validation

Tenant block and menu publish and restore actions require the current nonnegative integer `revision`. The restore URL identifies the historical revision to copy. Permission checks run first. The controllers register the ownership check before Laravel resolves the form request so a missing or foreign record returns 404 even when the body is invalid. An invalid revision returns 422 for an owned record and a stale revision returns 409. Page actions retain their separate optional revision rules.

The editor preview accepts a known content kind. Platform admins must supply a record ID. Tenant editors may omit it when previewing a new record with create permission. The tenant block preview accepts up to 12 distinct IDs in display order. The Journal update accepts an explicit list of up to 12 placements, each with a block ID and optional sort order. An empty list clears the placement.

Platform moderation accepts an optional reason up to 1,000 characters. For compatibility, platform page moderation, release and preview return Laravel's native JSON validation fields `message` and `errors`. Block and menu moderation, tenant revision actions, block preview, Journal updates and both editor preview routes also return `success: false` and `statusCode: 422` with the localized validation summary. See `Tests/Feature/CmsEditorialValidationTest.php` for the HTTP contracts.

## Public delivery

The existing `/api/user/v1/cms` routes serve pages, blocks, and menus. The page resource has safe HTML, effective locale and SEO fields, localized paths, media, and ordered block placements. CMS paths resolve within the tenant and published renames use the SEO redirect service. The renderer checks the CMS redirect endpoint to return a real HTTP redirect on the storefront origin.

Menus resolve hrefs for visible destinations and provide a tree, with mobile use falling back to the header if no mobile menu is configured. Unavailable destinations remain visible for dashboard review. Journal requests use the named placement instead of every active block. Page and Journal placements accept a bounded ordered list of published blocks.

## Rollout

Run the additive CMS migrations before enabling the new endpoints. The page path migration reports collisions and ambiguous translations for cleanup. Review that output before editing affected legacy paths. Configure the preview origin, CMS media disk, queue worker, and storefront renderer routes for each deployment. Verify the English and Arabic public page, private preview, cache refresh after moderation, and the previous public URL after a slug change.

## Storefront block placement

`GET /api/user/v1/cms/content-blocks` returns active blocks for the resolved
store. Use `?placement=journal` for the journal layout. An unsupported
placement returns the same private 404 as an unknown block, including when
the query supplies an array. [Public route tests](Tests/Feature/CmsPublicReadTest.php)
cover this contract.
