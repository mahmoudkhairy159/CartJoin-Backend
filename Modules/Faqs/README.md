# FAQs and FAQ categories

Admin and Tenant APIs manage store help content. Vendor staff with FAQ permissions see published content in the approved workspace. Guests and customers see published content for the storefront resolved from the verified tenant request context.

## Editing and publication

- `PATCH /api/{admin|tenant}/v1/faqs/{id}/publication` and the equivalent `faq-categories` route accept `{ "is_active": 0 }` or `{ "is_active": 1 }`. Repeating the same valid command leaves publication unchanged. Existing toggle routes still accept their original requests.
- `GET /api/{admin|tenant}/v1/faqs/{id}/preview` and the equivalent category route return the editor detail, including both translations and `translation_status.en` and `translation_status.ar`. Staff can save incomplete drafts. Publication requires an actual English and Arabic translation, with visible text in each question and answer or category name. The language fallback does not count toward completeness.
- A published FAQ has an active category from its own tenant. An omitted category on publication assigns the tenant’s General category, creating it with English and Arabic names if needed. The General category stays active and cannot be deleted. Staff can reassign/uncategorize drafts. A platform-admin move with an existing category requires a destination category choice or explicit `null` to use General when published.
- Deactivating an ordinary category hides its articles from guest and vendor reads. Reactivating it restores articles whose own publication flag is active. Deleting a category with any linked article returns `409` until the linked articles are moved or deleted.
- Clearing optional `sort_order` keeps the stored position during edit and uses the database default during create. Category ordering is per record. FAQ ordering supports a tenant-wide ordered set or a subset that is rearranged in its original slots.
- FAQ answers are sanitized HTML. Questions and category names are plain text. The Admin XLSX exports write user-authored strings as literal text cells.

## Storefront reads and helpfulness

Customer FAQ search uses `category_id`. Vendor FAQ search uses `faqCategoryId` in the approved workspace. Both accept camelCase and snake_case spellings. Zero clears the category filter. Search preserves the existing 150-character display limit. Customer category lists accept pagination only, and Vendor category lists also support search.

Use positive `page` and `per_page` values. Page size is capped at 100. Admin category dropdowns default to 10 rows and support `search`, `isActive` and `tenantId`. Invalid query inputs return 422 after access checks. See [query and permission tests](Tests/Feature/FaqVendorPermissionTest.php).

Use `GET /api/user/v1/faqs` for a paginated list. It accepts `category_id` and `search`, which searches the selected locale. Use `GET /api/user/v1/faqs/{id}` for a shareable article detail. Use `Accept-Language` for locale selection. `?locale=en` and `?locale=ar` are accepted when that header is absent.

`PUT /api/user/v1/faqs/{id}/helpfulness` accepts `{ "helpful": 0 }` or `{ "helpful": 1 }`. A signed-in customer uses their account. A guest supplies `X-Session-Id`. The API stores a tenant-scoped hash of the viewer identity and one vote per viewer and article. A retry keeps one vote, and a changed vote replaces the previous choice. The response and article detail include `helpful_count`, `not_helpful_count`, and `viewer_vote`, which is `null` until that viewer votes.

## Existing data rollout

Apply the Faqs module migrations before using the new endpoints. The migration adds one General category marker per tenant, creates helpfulness votes, and archives duplicate category translations before enforcing one row per category and locale. Archived translations remain in `archived_faq_category_translations` for review.

Run `php artisan faqs:repair-content` to review the legacy changes, optionally with `--tenant=ID`. Review the report before using `--apply`. The apply command sends publication-ready FAQs with missing or foreign categories to their tenant’s General category, clears invalid category links on drafts, and unpublishes incomplete legacy translations without inventing content. FAQs under intentionally inactive categories remain there. Existing uncategorized FAQs are hidden from public reads until their category links are repaired.
