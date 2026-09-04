# CMS Moderation — Support

## Scope

Platform-admin **cross-tenant oversight** of tenant-owned CMS content: static **pages**,
**navigation menus** and **content blocks**. Three sibling resources, one shape each: `index`,
`show`, and a single `POST /{id}/moderate` takedown action — **9 requests total**
(`frontend-implementation-plan.md:983`).

This surface is **read + moderate only, by deliberate backend design**. The route file states it
outright: "There is deliberately no create/update/delete here — CMS content is tenant-owned and the
platform never authors it" (`Modules/Cms/routes/admin-api.php:13-16`), and the ACL config repeats
it: "Read + moderate only: the platform never authors tenant content, so there are deliberately no
create/update/destroy keys here" (`Modules/Cms/config/acl.php:4-7`). **Do not build a create form,
an edit form, a delete button, a publish button, a status-select, a translations editor, or a
sort/reorder control on this surface.** Only `show` and `moderate` permission keys exist
(`Modules/Cms/config/acl.php:10-55`); authoring lives on the `tenant-api` guard
(`Modules/Cms/routes/tenant-api.php`), which is a different application (§3.5,
`frontend-implementation-plan.md:283-292`).

Cross-tenant surface per §5: `?tenantId=` is a legitimate list filter
(`frontend-implementation-plan.md:439-441`), every row needs an owning-tenant column
(`frontend-implementation-plan.md:456-458`) — see Constraint 6 for the backend gap that makes that
column harder than it should be — and **`X-Tenant-ID` is never sent**
(`frontend-implementation-plan.md:442`).

Build phase: **Phase 8** — Layer 4 (`Cms`) (`frontend-implementation-plan.md:1029`,
`:1142-1154`).

Source: `Modules/Cms/routes/admin-api.php`,
`Modules/Cms/App/Http/Controllers/Admin/{CmsPageController,ContentBlockController,NavigationMenuController}.php`,
`Modules/Cms/App/resources/{BaseCmsPageResource,BaseContentBlockResource,BaseNavigationMenuResource,NavigationMenuItemResource}.php`,
`Modules/Cms/App/resources/Admin/**`,
`Modules/Cms/App/Services/{CmsPageService,ContentBlockService,NavigationMenuService}.php`,
`Modules/Cms/App/Models/*.php`, `Modules/Cms/App/Enums/*.php`, `Modules/Cms/App/Filters/*.php`,
`Modules/Cms/config/acl.php`, `Modules/Cms/Database/migrations/*`, `Modules/Cms/lang/{en,ar}/app.php`,
`Modules/BaseModule/App/Http/Controllers/BaseController.php`.

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Cms/routes/admin-api.php:19-46` (all three groups nested under a `cms` prefix,
`:21`).

| Operation             | Method | Path                                  | Permission middleware       | Frontend method            |
| --------------------- | ------ | ------------------------------------- | --------------------------- | -------------------------- |
| List pages            | `GET`  | `/cms/pages`                          | `cms-pages.show`            | `pages.list(query)`        |
| Show page             | `GET`  | `/cms/pages/{id}`                     | `cms-pages.show`            | `pages.show(id)`           |
| **Moderate page**     | `POST` | `/cms/pages/{id}/moderate`            | `cms-pages.moderate`        | `pages.moderate(id)`       |
| List navigation menus | `GET`  | `/cms/navigation-menus`               | `navigation-menus.show`     | `menus.list(query)`        |
| Show navigation menu  | `GET`  | `/cms/navigation-menus/{id}`          | `navigation-menus.show`     | `menus.show(id)`           |
| **Moderate menu**     | `POST` | `/cms/navigation-menus/{id}/moderate` | `navigation-menus.moderate` | `menus.moderate(id)`       |
| List content blocks   | `GET`  | `/cms/content-blocks`                 | `content-blocks.show`       | `blocks.list(query)`       |
| Show content block    | `GET`  | `/cms/content-blocks/{id}`            | `content-blocks.show`       | `blocks.show(id)`          |
| **Moderate block**    | `POST` | `/cms/content-blocks/{id}/moderate`   | `content-blocks.moderate`   | `blocks.moderate(id)`      |

Middleware is declared per action in each controller constructor:
`CmsPageController.php:38-41`, `ContentBlockController.php:35-37`,
`NavigationMenuController.php:34-36`.

**Endpoints that do NOT exist on this guard** — verified by reading the whole route file
(`Modules/Cms/routes/admin-api.php`, 46 lines, 9 routes): no `POST /cms/pages`, no `PUT`/`PATCH`
of any kind, no `DELETE`, no `/publish`, no `/toggle-is-active`, no `/reorder`, no
`/list-dropdown`, no `/export`, no `/import`, no media upload, no navigation-item CRUD. Also **no
policy-template endpoint** — see Known Limitations, `documentation/modules/cms.md:194` claims the
platform admin manages "Policy templates" and that is not in the code.

Three separate `CrudApiService` subclasses (one per path) is the right modelling; they share
nothing but the moderate verb. Note the module prefix `cms/` — the same trap flagged for
`/category/categories` and `/product/products` in §6.3
(`frontend-implementation-plan.md:546-550`).

## Screens

Sidebar group **Support → CMS Moderation** (`frontend-implementation-plan.md:280-282`) with three
entries. Each entry hidden when its own `*.show` key is missing; the whole group hidden when none
of the three is permitted. Routes lazy-loaded; a `permissionGuard` failure redirects to
`/forbidden` and never ends the session (§7, `frontend-implementation-plan.md:667-676`;
`frontend-implementation-plan.md:418`).

| Route                          | Screen      | Route permission            | Other guards |
| ------------------------------ | ----------- | --------------------------- | ------------ |
| `/cms/pages`                   | List        | `cms-pages.show`            | —            |
| `/cms/pages/:id`               | Detail      | `cms-pages.show`            | —            |
| `/cms/navigation-menus`        | List        | `navigation-menus.show`     | —            |
| `/cms/navigation-menus/:id`    | Detail      | `navigation-menus.show`     | —            |
| `/cms/content-blocks`          | List        | `content-blocks.show`       | —            |
| `/cms/content-blocks/:id`      | Detail      | `content-blocks.show`       | —            |

**No `create` or `:id/edit` route** on any of the three — this feature deviates from the standard
four-route feature shape in §7 (`frontend-implementation-plan.md:657-664`), and there is no
`unsavedChangesGuard` anywhere because there is no form. The moderate action lives on the detail
screen (and optionally as a row action on the list), gated by the resource's own `*.moderate` key.

All three lists carry the **"All tenants" badge** and a `<app-tenant-select>` bound to `?tenantId=`,
persisted in the URL query (§5.2, `frontend-implementation-plan.md:446-458`).

## Models

Three read models plus one nested item model. No write payload types exist for this surface.

- **`CmsPage`** — `status` is `CmsPageStatus` (int-backed: 1 draft / 2 published / 3 archived —
  `Modules/Cms/App/Enums/CmsPageStatus.php:16-20`, persisted as `unsignedTinyInteger` default `1`,
  `2026_06_20_130000_create_cms_pages_table.php:19`).
- **`ContentBlock`** — `type` is `ContentBlockType` (1 html / 2 text / 3 markdown —
  `Modules/Cms/App/Enums/ContentBlockType.php:15-19`); `is_active` is a `0|1` tinyint
  (`2026_06_20_130400_create_content_blocks_table.php:20`).
- **`NavigationMenu`** — `location` is a free-form `string` column, **not an enum** (unique per
  tenant: `2026_06_20_130200_create_navigation_menus_table.php:17,24`). `is_active` is a `0|1`
  tinyint (`:18`).
- **`NavigationMenuItem`** — `link_type` is `NavigationMenuItemLinkType` (1 cms_page / 2 category /
  3 external / 4 none — `Modules/Cms/App/Enums/NavigationMenuItemLinkType.php:22-27`). Only `1`
  and `2` are ever *persisted* in `entity_type`; `3`/`4` are **derived at read time** from whether
  a `url` is present (`NavigationMenuItemLinkType.php:60-75`,
  `2026_06_20_130300_create_navigation_menu_items_table.php:20-23`).

All four enums are int-backed (C3, `frontend-implementation-plan.md:553`) — render via the
generated enums and `status-chip`/`enumLabel`, never a literal.

## Payload and Response Shapes

### Moderate — no request body at all

```jsonc
// POST /cms/pages/{id}/moderate
// POST /cms/navigation-menus/{id}/moderate
// POST /cms/content-blocks/{id}/moderate
// (no body, no query params, no path params beyond {id})
```

The controller methods take **only `int $id`** and never touch the `Request`
(`CmsPageController.php:99`, `ContentBlockController.php:90`,
`NavigationMenuController.php:101`). There is **no FormRequest** for any admin moderate action —
`Modules/Cms/App/Http/Requests/` contains only `Tenant/` subfolders. See Constraints 1–3 for the
full semantics; the short version is: **the endpoint you call is the entire instruction. Send an
empty body.** Sending `{}` is safest; anything you send is ignored, and no 422 is reachable.

Response is **message-only** — `messageResponse(...)`, no `data`
(`CmsPageController.php:104-108`, `ContentBlockController.php:99-103`,
`NavigationMenuController.php:110-114`):

```jsonc
{ "success": true, "statusCode": 200, "message": "CMS page archived by platform moderation" }
```

Treat `undefined` as success and **re-fetch** the entity to observe the new state (Constraint 4).

### List query

Common to all three (`BaseController::handleIndex`, `BaseController.php:166-185`):
`page`, `per_page` (**default 10**, `BaseController.php:176`), `sortBy`/`sort_by` +
`sortDirection`/`sort_direction` (`BaseController.php:86-111`). None of the three controllers
overrides `indexSortableColumns()`, so the sortable whitelist is the base default **`id`,
`created_at`, `updated_at` only** (`BaseController.php:77-80`) — an out-of-whitelist `sortBy` is
silently dropped to `null`, not rejected. Do not offer a "sort by title/status/key/location"
column header; it will do nothing.

Filters, per controller whitelist:

| Resource         | Whitelisted filters (`indexFilters`)                   | All implemented in the Filter class? |
| ---------------- | ------------------------------------------------------ | ------------------------------------ |
| Pages            | `search`, `status`, `tenantId`, `dateRange` (`CmsPageController.php:62-65`) | ✅ yes (`CmsPageFilter.php:11,24,29,34`) |
| Navigation menus | `search`, `location`, `isActive`, `tenantId`, `dateRange` (`NavigationMenuController.php:54-57`) | ✅ yes (`NavigationMenuFilter.php:11,24,29,34,39`) |
| Content blocks   | `search`, `type`, `isActive`, `tenantId`, `dateRange` (`ContentBlockController.php:55-58`) | ✅ yes (`ContentBlockFilter.php:11,24,29,34,39`) |

**This module is clean** — unlike `vendor-documents` (whose `search` key is whitelisted with no
matching filter method), every whitelisted key here has a real method. Verified by reading all
three Filter classes end to end. `dateRange` must be a **two-element array** or it is silently
ignored (`CmsPageFilter.php:34-41` and identically in the other two) — serialize as
`dateRange[0]=…&dateRange[1]=…`, not `dateRange[from]`/`[to]`.

`search` on all three joins through the **tenant** relation as well as the entity's own columns
(`CmsPageFilter.php:13-21`), so typing a tenant name or tenant code into the search box is a
supported way to narrow to one tenant even before `tenantId` is set.

### CMS page — list and detail row

`CmsPageResource` = `BaseCmsPageResource` **+ `translations`** (`CmsPageResource.php:15-20`), used
for **both** index and show (`CmsPageController.php:48-56`) — no list/detail split.

```jsonc
{
  "id": 12,
  "tenant_id": 3,                                  // int; see Constraint 6 — no nested tenant object
  "slug": "returns-policy",                        // canonical, tenant-unique
  "status": 2,                                     // CmsPageStatus int
  "status_label": "Published",                     // server-rendered label — see i18n note
  "published_at": "2026-07-01T09:00:00+00:00",     // ISO-8601, nullable
  "sort_order": 1,
  "title": "Returns Policy",                       // current request locale (Accept-Language)
  "content": "<p>…</p>",                           // RICH TEXT / HTML — see Constraint 7
  "meta_title": "Returns",
  "meta_description": "…",
  "media": [                                       // only when the `media` relation is loaded (it is)
    { "id": 5, "url": "https://…", "file_name": "a.png", "mime_type": "image/png",
      "size": 20481, "alt_text": "…", "sort_order": 1 }
  ],
  "translations": {                                // full per-locale bundle
    "en": { "title": "…", "content": "…", "meta_title": "…", "meta_description": "…" },
    "ar": { "title": "…", "content": "…", "meta_title": "…", "meta_description": "…" }
  },
  "created_at": "2026-06-20T…", "updated_at": "2026-07-01T…"
}
```

`translations` keys are exactly the model's `$translatedAttributes`
(`Translatable.php:264-275` in `astrotomic/laravel-translatable`), i.e. **`slug` is NOT in the
page's translations bundle** even though `cms_page_translations` stores one — `CmsPage` omits it
from `$translatedAttributes` on purpose (`Modules/Cms/App/Models/CmsPage.php:40-57`). Do not
expect a per-locale slug here.

`media[].url` comes from an appended accessor (`Modules/Cms/App/Models/CmsPageMedia.php:40,47`) —
treat it the same way as any other storage URL: render, don't persist.

### Navigation menu — list and detail row

```jsonc
{
  "id": 4,
  "tenant_id": 3,
  "location": "header",            // free-form string, unique per tenant — NOT an enum
  "is_active": 1,                  // 0 | 1 tinyint
  "name": "Main menu",             // current locale
  "slug": "main-menu",             // current locale (this one IS translated)
  "items": [ … ],                  // only when the `items` relation is loaded (it is)
  "translations": { "en": { "name": "…", "slug": "…" }, "ar": { "name": "…", "slug": "…" } },
  "created_at": "…", "updated_at": "…"
}
```

Item shape (`NavigationMenuItemResource.php:25-39`):

```jsonc
{
  "id": 9, "parent_id": null, "label": "Shop", "sort_order": 1,
  "target": "_self",                 // string column, default "_self"
  "is_active": 1,
  "link_type": 1,                    // derived NavigationMenuItemLinkType
  "link_type_label": "CMS page",
  "entity_type": 1, "entity_id": 12, // raw columns; entity_type null ⇒ external or plain label
  "url": null,
  "link_target": "returns-policy"    // resolved slug / raw URL / null — see Constraint 5
}
```

Items are already ordered by the relation ("Ordering is guaranteed by the items() relation
itself", `BaseNavigationMenuResource.php:23`) — do not re-sort client-side. `parent_id` means the
list is a **tree**: build the hierarchy client-side from `parent_id`; there is no nested
`children` array.

### Content block — list and detail row

```jsonc
{
  "id": 7,
  "tenant_id": 3,
  "key": "homepage-hero",          // unique per tenant
  "type": 1,                       // ContentBlockType int (1 html)
  "type_label": "HTML",
  "is_active": 1,
  "content": "<section>…</section>",   // RICH TEXT when type === 1 — see Constraint 7
  "translations": { "en": { "content": "…" }, "ar": { "content": "…" } },
  "created_at": "…", "updated_at": "…"
}
```

## Validation Rules

**None on this surface.** There are no admin FormRequests in this module —
`Modules/Cms/App/Http/Requests/` contains only `Tenant/CmsPage/`, `Tenant/ContentBlock/` and
`Tenant/NavigationMenu/`. The three moderate actions accept no input, so **422 is unreachable on
every one of the 9 endpoints**. Do not build a reactive form, a `setErrors` mapping, or a
validation-summary panel for this feature.

The only client-side "validation" worth having is a **confirm dialog** before moderating, because
the action is a state change with no undo on this guard (Constraint 3).

## Verified Contract Constraints

1. **`/moderate` takes no request body, and each of the three does something different.** This is
   the core of the feature, so state it precisely:

   | Resource         | What `/moderate` does                                     | Backend call                                                                                  |
   | ---------------- | --------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
   | Pages            | Forces `status` → `3` (archived)                          | `CmsPageService::moderateArchive()` → `transitionStatus($id, ARCHIVED, force: true)` (`CmsPageService.php:138-141`) |
   | Navigation menus | Forces `is_active` → `0` (only if currently `1`)          | `if ($menu->is_active) { toggleIsActive($id); }` (`NavigationMenuController.php:104-108`)      |
   | Content blocks   | Forces `is_active` → `0` (only if currently `1`)          | `if ($block->is_active) { toggleIsActive($id); }` (`ContentBlockController.php:93-97`)         |

   There is **no `status` field, no `reason` field, no `note` field** in the request — nothing to
   collect from the operator. The moderate action is **one-directional: it can only take content
   down, never put it back.** There is no un-moderate, no restore, no re-publish, no re-activate
   endpoint on the admin guard. Recovery is the tenant's job (see Constraint 2).

2. **Pages: the state machine exists but moderation deliberately bypasses it.** `CmsPageStatus`
   defines real transitions — draft → {published, archived}, published → {archived},
   archived → {draft} (`CmsPageStatus.php:42-49`) — and `transitionStatus()` throws on an illegal
   edge (`CmsPageService.php:116-121`). But `moderateArchive()` passes **`force: true`**
   (`CmsPageService.php:140`), which skips the `canTransitionTo()` check entirely
   (`CmsPageService.php:116`). So **any page in any state can be archived by the platform in one
   call** — including one already archived, which short-circuits as an idempotent no-op success
   (`CmsPageService.php:110-114`). Consequence for the UI: **a moderate button is never invalid**
   and can never produce a transition error. The archived → draft restore path exists precisely so
   force-archived content is recoverable — but only *by the tenant*, on the `tenant-api` guard
   (`CmsPageStatus.php:34-39`).

3. **Menus and blocks: `toggleIsActive` is a blind flip, guarded only by an `if` in the
   controller.** The services literally do `is_active ? 0 : 1`
   (`ContentBlockService.php:95`, `NavigationMenuService.php:132`) — a *toggle*, not a *set*. The
   only thing that keeps `/moderate` from re-activating an already-deactivated block is the
   controller's `if ($block->is_active)` pre-check
   (`ContentBlockController.php:95-97`, `NavigationMenuController.php:106-108`). That check reads
   and writes in **two separate statements with no lock and no transaction**, so the operation is
   idempotent under normal use but is **not atomic under concurrency**: two admins moderating the
   same block in the same instant could in principle both observe `is_active === 1` and both
   toggle, leaving it *active*. The UI cannot compensate for this — always re-fetch after
   moderating and render the value the server returns, never an optimistic local flip
   (Constraint 4). Flagged in Known Limitations for the backend.

4. **All three moderate responses are message-only — no entity, no status echo.**
   `messageResponse()` with a translated string and `200`
   (`CmsPageController.php:104-108`, `ContentBlockController.php:99-103`,
   `NavigationMenuController.php:110-114`). You cannot learn the resulting `status`/`is_active`
   from the response. **Always re-fetch `show` (or the list) after a successful moderate.** Do not
   apply an optimistic update — see Constraint 3 for why it can be wrong.

5. **`link_target` on menu items is only populated on `show`, not on `index`.**
   `NavigationMenuController::show()` is hand-written (it does **not** delegate to
   `handleShow`) specifically so it can run
   `$this->navigationMenuService->resolveItemTargets($menu)` before serialising
   (`NavigationMenuController.php:79-95`). `index()` delegates to `handleIndex`
   (`NavigationMenuController.php:74-77`) and therefore **never** runs that resolution step. On a
   list response, `link_target` falls back to the raw `url` for `EXTERNAL` items and is `null` for
   everything else (`NavigationMenuItemResource.php:46-55`) — including for `cms_page`/`category`
   items that do have a valid target. Do not render a resolved-destination column on the menus
   list; show it only on the detail screen. A `null` `link_target` on detail with
   `link_type ∈ {1,2}` means the linked entity has been deleted (`NavigationMenuItemResource.php:12-17`)
   — render that as a "broken link" warning, which is exactly the kind of thing a moderator wants
   to see.

6. **`tenant` is eager-loaded but NOT serialised — the owning-tenant column cannot be filled from
   these responses.** All three controllers append `'tenant'` to their `with()`
   (`CmsPageController.php:67-75`, `ContentBlockController.php:60-68`,
   `NavigationMenuController.php:59-67`), so the relation is hydrated and paid for on every
   request — but none of the three Base resources emits it. `BaseCmsPageResource.php:17-44`,
   `BaseContentBlockResource.php:13-26` and `BaseNavigationMenuResource.php:13-32` expose
   **`tenant_id` only**; there is no `'tenant' => $this->whenLoaded('tenant', …)` key anywhere.
   This is the confirmed repo-wide gap. **Frontend workaround:** resolve names client-side from
   the cached `GET /tenants/list-dropdown` map that `<app-tenant-select>` already loads
   (`frontend-implementation-plan.md:449-450`, cached per §6.7 `:626-628`) and render
   `tenantName(row.tenant_id) ?? '#' + row.tenant_id`. Raise the missing serialisation as a
   backend fix — the query cost is already being paid.

7. **`content` is server-supplied rich text and must never be `innerHTML`'d.** For pages,
   `content` is the page body; for content blocks with `type === 1 (HTML)` it is raw markup
   (`ContentBlockType.php:13,17`). §4.3 states the mitigation for the token-in-`localStorage`
   exposure explicitly: "a strict CSP, **no `innerHTML` of server content**, and short-lived
   tokens" (`frontend-implementation-plan.md:386-388`). Because this is a *moderation* surface,
   the content being rendered is by definition suspected of being policy-violating, possibly
   hostile, and authored by a **different tenant** than the operator. Treatment, by type:
   - `type === 1 (html)` and page `content`: render through Angular's `DomSanitizer` +
     `bypassSecurityTrustHtml` **only after** sanitising, or preferably render inside a
     `sandbox="allow-same-origin"` `<iframe srcdoc>` so no script, form or navigation from the
     content can touch the admin session. A "view raw source" toggle (`<pre>` with text
     interpolation) is the safest default for a moderator and should be the primary view.
   - `type === 2 (text)`: plain `{{ }}` interpolation, `white-space: pre-wrap`.
   - `type === 3 (markdown)`: render with a markdown library configured to disable raw HTML
     pass-through, then sanitise the output.

   There is **no editor** on this surface (no write endpoint), so no rich-text editor component is
   needed — only a **viewer/sanitiser**. Never use `[innerHTML]` with unsanitised server strings,
   and never interpolate this content into a template string.

8. **Cross-tenant reads work because tenancy is never initialised on this guard.** All three
   models use `BelongsToCurrentTenant` (`CmsPage.php:31`, and likewise `ContentBlock`,
   `NavigationMenu`), which wraps `Stancl\Tenancy\…\BelongsToTenant`
   (`app/Models/Concerns/BelongsToCurrentTenant.php:9-13`); its scope only binds when a tenant is
   initialised, which the `admin-api` guard never does. The trait's own boot hook only guards
   *creates* (`:15-22`) — irrelevant here, since this surface never creates. Hence a genuine
   all-tenants list, and hence `tenantId` being an explicit, deliberate filter: the controller
   comments say so — "Admin is global — `tenantId` is an allowed filter here, not an injection
   risk, because this guard is the platform operator" (`CmsPageController.php:58-61`).

9. **`per_page` defaults to 10, not 15.** `(int) $request->get('per_page', 10)`
   (`BaseController.php:176`). §6.3's `CrudApiService` signature defaults to `15`
   (`frontend-implementation-plan.md:534`) — pass `per_page` explicitly so the page size the UI
   shows matches what it asked for.

10. **Gating is UX only.** All six permission keys are generated from
    `Modules/Cms/config/acl.php:10-55` (`cms-pages.show`, `cms-pages.moderate`,
    `content-blocks.show`, `content-blocks.moderate`, `navigation-menus.show`,
    `navigation-menus.moderate`). The server re-checks each on every request via `permission:`
    middleware (`CmsPageController.php:39-40` etc.). A hidden moderate button is not access
    control (`frontend-implementation-plan.md:377-379`).

## Error Handling

| Status | Where it occurs                                        | Rendering                                                                                                          |
| ------ | -------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `404`  | unknown id on any `show` or any `/moderate`               | `handleNotFoundException` maps `ModelNotFoundException` (or a message containing "not found") to a 404 with the module's own message (`BaseController.php:321-336`; messages at `CmsPageController.php:77-80`, `ContentBlockController.php:70-73`, `NavigationMenuController.php:69-72`). Not-found state on detail, toast on a list row action. **Never log out** (`frontend-implementation-plan.md:422`). |
| `403`  | permission denied at the route middleware                 | Toast "You don't have permission"; route-level failure → `/forbidden`. Never ends the session.                     |
| `401`  | expired/invalid token                                     | One refresh + replay, then `/auth/login?returnUrl=…` (§4.5)                                                        |
| `500`  | any non-not-found exception on `show`/`moderate`; **any** exception on `index` | `handleIndex` wraps everything in `internalServerErrorResponse` (`BaseController.php:182-184`) — a malformed filter that throws surfaces as a 500, not a 422. Error state + retry. |

**Never happens on this surface:** `422` (no FormRequest, no request body anywhere — see Validation
Rules); a transition/"already archived" domain error (Constraint 2 — `force: true` and the
idempotent short-circuit remove every failure edge); a returned entity or status after moderate
(Constraint 4); `429` (no throttle middleware in `Modules/Cms/routes/admin-api.php`); `413`
(no uploads on this guard).

## Screen States

| Screen                  | States                                                                                                                                                                                                                                                       |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Pages list              | loading · error + retry · ready: table (owning tenant [Constraint 6], `title`, `slug`, `status` chip, `published_at`, `updated_at`, moderate action) · filtered by `search`/`status`/`tenantId`/`dateRange` · sort limited to id/created_at/updated_at (Constraint 9 note) · plain empty state — **no "create" CTA, the platform cannot author** · out-of-range page recovery |
| Page detail             | loading · error + retry · not-found · ready: metadata summary, per-locale tabs from `translations`, **sanitised/raw-source content viewer** (Constraint 7), media strip, moderate button hidden when `status === 3` (courtesy only — the call is idempotent either way, Constraint 2) |
| Menus list              | loading · error + retry · ready: table (owning tenant, `name`, `location`, `is_active` chip, item count, moderate action) · filters `search`/`location`/`isActive`/`tenantId`/`dateRange` · empty · **no create CTA** |
| Menu detail             | loading · error + retry · not-found · ready: tree of items built from `parent_id`, per item `label` + `link_type` chip + `link_target` (with **broken-link warning when `link_target` is null and `link_type ∈ {1,2}`**, Constraint 5), per-locale name/slug, moderate button hidden when `is_active === 0` |
| Content blocks list     | loading · error + retry · ready: table (owning tenant, `key`, `type` chip, `is_active` chip, `updated_at`, moderate action) · filters `search`/`type`/`isActive`/`tenantId`/`dateRange` · empty · **no create CTA** |
| Content block detail    | loading · error + retry · not-found · ready: `key`/`type`/`is_active` summary, per-locale content viewer rendered per `type` (html → sandboxed/sanitised, text → `pre-wrap`, markdown → HTML-disabled renderer), moderate button hidden when `is_active === 0` |
| Moderate action (all 3) | idle → **confirm dialog** (destructive, one-way — no un-moderate endpoint) → submitting (button disabled) → success (**re-fetch**, toast with the server message) → failure (404 → not-found/toast; 403 → permission toast)                                   |

## i18n and RTL

- All UI strings from `public/i18n/{en,ar}.json`. Server copy already exists for this feature in
  both locales at `Modules/Cms/lang/{en,ar}/app.php` — `cms-pages.*`, `content-blocks.*`,
  `navigation-menus.*` including `show`, `moderate`, `moderated-successfully`, `not-found`, and the
  `statuses`/`types`/`link-types` label groups (`Modules/Cms/lang/en/app.php:5-69`). Reuse those
  en/ar pairs rather than inventing copy. Note the moderation success messages are usefully
  specific and worth surfacing verbatim: "CMS page archived by platform moderation"
  (`lang/en/app.php:18`), "Content block deactivated by platform moderation" (`:40`), "Navigation
  menu deactivated by platform moderation" (`:60`) — Arabic equivalents at
  `Modules/Cms/lang/ar/app.php:18,40,60`.
- **Unlike `vendor-documents`/`roles`, these enums' `label()` methods are properly localised** —
  they call `__('cms::app…')` against real `en`/`ar` entries
  (`CmsPageStatus.php:22-29`, `ContentBlockType.php:21-28`,
  `NavigationMenuItemLinkType.php:29-37`). So `status_label` / `type_label` /
  `link_type_label` in the payload **do** respect the `Accept-Language` header the locale
  interceptor sends (§4.4, `frontend-implementation-plan.md:407`). Even so, prefer mapping the int
  through the frontend's own dictionary so chips stay consistent with the rest of the app and
  don't depend on a round trip; treat the `_label` fields as a fallback.
- Content `title`/`content`/`name`/`slug` are **current-request-locale** values resolved by
  astrotomic; the full bundle is in `translations`. Give the detail screen explicit **per-locale
  tabs** driven by `translations` keys rather than relying on the ambient locale — a moderator
  reviewing an Arabic page while running the UI in English must be able to see the Arabic body.
- **RTL is a real concern here, not a formality:** tenant content may be Arabic regardless of the
  operator's UI locale. Set `dir` on the content-viewer container **per the locale of the
  translation being displayed**, not per the app locale, and isolate it (`unicode-bidi: isolate`)
  so RTL body text cannot reorder the surrounding LTR chrome.
- Layout uses logical CSS properties; verify light/dark, LTR/RTL and narrow-width (stacked cards)
  per §15 (`frontend-implementation-plan.md:1382`).

## Shared Building Blocks

- `data-table`, `filter-bar`, `status-chip`/`enumLabel`, `not-found-state`, `ConfirmDialog`
  (mandatory for the moderate action — destructive and one-way), `<app-tenant-select>` for
  `?tenantId=` (§5.2).
- **New for this feature — a `content-viewer` component.** Not exercised by any prior doc. Takes
  `(content, type, locale)` and renders sanitised HTML / `pre-wrap` text / HTML-disabled markdown
  with a raw-source toggle and locale-correct `dir` (Constraint 7). Reused by the pages detail and
  the content-blocks detail. **Not** a rich-text editor — this surface has no write path.
- **New — a `menu-item-tree` renderer** that assembles the flat `items[]` into a tree via
  `parent_id`, preserving server order, and badges broken links (Constraint 5).
- Not used: `entity-select`, `image-upload`/file-uploader, `<app-translatable-input>`,
  `<app-export-button>`, `unsavedChangesGuard` — none of them has anything to bind to here.

## Verification

- `cms-*-api.service.spec.ts` (three services) should assert: exact path and verb for all 9 calls
  against `Modules/Cms/routes/admin-api.php:19-46`, including the `cms/` module prefix; `moderate`
  issues a `POST` with **no body**; message-only responses (`undefined` data) are treated as
  success; `X-Tenant-ID` is never attached to any request; `dateRange` serialises as a two-element
  indexed array; an out-of-whitelist `sortBy` is not sent (or is documented as inert);
  `per_page` is always sent explicitly.
- Component specs should cover: **no create/edit/delete affordance is rendered on any of the six
  screens** (regression test against someone "helpfully" adding one); moderate is behind a confirm
  dialog and triggers a re-fetch rather than an optimistic flip (Constraint 4); owning-tenant
  column resolves via the dropdown map and degrades to `#<id>` when unknown (Constraint 6);
  `link_target` is not rendered as a column on the menus list (Constraint 5); the content viewer
  never binds `[innerHTML]` to an unsanitised string and escapes a `<script>`/`onerror` payload in
  a fixture (Constraint 7); locale tabs render the non-active-locale translation with the correct
  `dir`.

## Known Limitations and Open Questions

- **No un-moderate on the admin guard.** Moderation is strictly one-way here: force-archive a
  page, force-deactivate a menu/block, and that's it. Recovery requires the *tenant* to act on the
  `tenant-api` surface (archived → draft is the intended restore path,
  `CmsPageStatus.php:34-39`). If platform operators need to reverse an incorrect takedown, that
  endpoint does not exist and must be raised with the backend. Make the confirm dialog say so.
- **The menu/block moderate pre-check is a read-then-toggle race** (Constraint 3). `toggleIsActive`
  is a flip, and only a non-transactional `if` in the controller prevents `/moderate` from
  *re-activating* content. A `setIsActive(int $id, bool $value)` service method (or a
  `where('is_active', 1)->update(…)` conditional write) would make it genuinely atomic and
  idempotent. Backend follow-up; no client-side compensation is possible.
- **No moderation reason, no audit trail exposed.** Nothing in the request captures *why* content
  was taken down, and nothing in the response or the read model reports who moderated it or when
  (`cms_pages` has `created_by`/`updated_by` morphs —
  `2026_06_20_130000_create_cms_pages_table.php:23-24` — but neither is serialised by
  `BaseCmsPageResource`, and `content_blocks`/`navigation_menus` have no such columns at all).
  Moderators cannot see prior actions on this screen. If takedown accountability is required,
  it is a backend gap.
- **`tenant` eager-loaded but not serialised** (Constraint 6) — repo-wide gap, costs a join on
  every list request and delivers nothing. Cheapest possible backend fix.
- **`link_target` unresolved on index** (Constraint 5) — an asymmetry between the hand-written
  `show` and the inherited `index`. If a resolved-destination column is ever wanted on the list,
  `NavigationMenuController::index()` would need the same `resolveItemTargets()` treatment (with a
  batching cost across the page).
- **Prose docs disagree with the code — follow the code.** `documentation/modules/cms.md:194` gives
  Platform Admin "Policy templates, cross-tenant view", and `:207` says "Policy pages
  (returns/terms) can be tenant-overridden platform templates." **No platform-template endpoint,
  model, table or permission key exists** — `Modules/Cms/routes/admin-api.php` declares 9 routes,
  all read-or-moderate, and `config/acl.php` declares 6 keys, none of them template-related. The
  route file's own comment contradicts the prose directly (`:13-16`). Build to the code; treat the
  template idea as unbuilt future scope.
- **Content blocks: `type` is a rendering *hint*, not an enforced contract.** Nothing on this
  surface guarantees a `type === 2 (text)` block's `content` is free of markup — the type is a
  tenant-set column. Sanitise unconditionally regardless of `type` (Constraint 7); use `type` to
  choose the *renderer*, never to skip escaping.
- **No bulk moderation, no queue/inbox view.** Each takedown is one request against one id. If a
  "pending moderation" queue is expected by product, there is no backing state for it — nothing
  flags content as *reported* or *awaiting review*; the lists are simply all content, all tenants.
