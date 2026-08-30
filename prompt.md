# Prompt: Integrate `Modules/Core` Admin API into the Angular Platform Admin Dashboard

You are implementing **Phase 6 — Core (Configs, Tags, Colors)** for the Platform Admin Angular app. The backend lives in this repository (`Laravel-Multitenancy-Ecommerce-Single-DB`). Your job is to wire the **`admin-api`** surface of `Modules/Core` into the existing Angular project while keeping the UI visually and structurally consistent with every other admin screen, reusing shared building blocks, and avoiding duplicated HTTP/UI logic.

---

## 1. Scope

### In scope (this task)

| Resource | Base path | Screens |
| -------- | --------- | ------- |
| **Platform configs** (singleton) | `/configs` | Settings form (sectioned, not CRUD) |
| **Tags** | `/tags` | List, create, edit, optional detail |
| **Colors** | `/colors` | Swatch list, create, edit, optional detail |

All routes use guard **`admin-api`**, prefix **`/api/admin/v1`**, nav group **Platform**.

### Out of scope (same module, separate tasks)

- `/import-templates` — separate feature
- `/presigned-upload` — shared core service (wire only if a form needs uploads; configs `logo`/`logo_light` are **read-only** until backend adds multipart support)

### Hard rules

1. **The backend is the contract.** Read route files, controllers, Form Requests, and API Resources — never invent fields, endpoints, or permission keys.
2. **Do not duplicate code.** One API service per resource; one set of shared UI primitives; one list/form pattern reused from earlier phases (Admins, Geo, Currencies).
3. **UI consistency is mandatory.** Every screen must use the same layout shell, page header, table/filter patterns, form spacing, loading/error/empty states, and permission gating as existing features.
4. **Components never call `HttpClient` directly.** All server access goes through typed feature API services extending core abstractions.

---

## 2. Backend sources of truth (read before coding)

Inspect these paths in **this repo** — they override any prose documentation:

| Purpose | Path |
| ------- | ---- |
| Routes | `Modules/Core/routes/admin-api.php` |
| Controllers | `Modules/Core/App/Http/Controllers/Admin/{CoreConfigController,TagController,ColorController}.php` |
| Form Requests | `Modules/Core/App/Http/Requests/Admin/{CoreConfig,Tags,Color}/` |
| API Resources | `Modules/Core/App/resources/Admin/{CoreConfig,Tag,Color}/` |
| Filters | `Modules/Core/App/Filters/{TagFilter,ColorFilter}.php` |
| ACL keys | `Modules/Core/config/acl.php` |
| Config registry (48 keys) | `Modules/Core/config/core_config.php` |
| Base CRUD behaviour | `Modules/BaseModule/App/Http/Controllers/BaseController.php` |
| Response envelope | `app/Traits/ApiResponseTrait.php` |
| Postman (sanity check) | `documentation/postman/Admin APIs.postman_collection.json` |

### Verified frontend spec (follow every constraint)

Read **`frontend-documentation/features/core-config.md`** end-to-end. It documents 20 verified contract constraints. The most important ones for implementation:

| # | Constraint | Frontend impact |
| - | ---------- | --------------- |
| 1 | Configs is a **singleton**, not CRUD | Do **not** extend `CrudApiService` for configs |
| 2 | `PUT /configs` is a **sparse patch**; unknown keys → 422 | Send **only dirty keys** |
| 3 | `GET /configs` response **is the form schema** | Build settings UI generically from `type`, `section`, `validation` |
| 4 | Config `value` types are heterogeneous (`"0"` vs `0`) | Normalize at DTO boundary by `type` |
| 5 | `/configs/tenant-terms` and `/client-terms` are **unauthenticated** | Exempt from auth interceptor expectations |
| 6 | File configs (`logo`, `logo_light`) are **read-only** on admin | Preview only; never include in patch |
| 9 | Tag update: never send `id` in body | Payload = `{ name, is_active }` only |
| 10 | Color `code` has no server format/uniqueness | Client-side hex validation |
| 11 | Colors have no `is_active` or timestamps | No status chips or date columns |
| 13 | Tag filters: `search`, `isActive`; Color filters: `title`, `code` (no `search`) | Wire filter bar accordingly |
| 14 | Dropdowns paginate (default 10) | Always pass explicit `per_page` |
| 15 | Never send `sortBy` on colors | Whitelist lacks usable columns |
| 16 | Mutations return message-only (no `data`) | Refetch after success |
| 17 | Cache reference data with `shareReplay(1)` | Invalidate on mutation |

Also read **`frontend-documentation/frontend-implementation-plan.md`** for architecture (§1–§9), shared components (§9), route/guard shape (§7), and Phase 6 exit criteria (§11).

---

## 3. Angular architecture (do not reinvent)

Follow the established layered structure:

```
Feature components (smart)  →  inject feature API services + signals
Shared UI (dumb)          →  page-header, data-table, filter-bar, dialogs, …
Feature API services      →  extend CrudApiService<T> (except configs)
Core                      →  ApiClient, interceptors, auth, permissions, guards
Generated                 →  permission-keys.ts (use configs.*, tags.*, colors.*)
```

### Decisions already settled

- Angular **22**, standalone, **zoneless**, **CSR SPA** (no SSR)
- **Signals** for component state; **RxJS** only at HTTP boundary
- **Angular Material 22** + Tagus-derived SCSS tokens
- Runtime **i18n** (`en`/`ar`) + RTL — not `@angular/localize`
- Pagination envelope: normalize to `Paginated<T>.items` via `ApiClient` (backend uses `data.data[]` + `pagination`, not `items[]`)

### Environment

```ts
apiBaseUrl: 'http://localhost:8000/api/admin/v1'
```

---

## 4. Folder structure to add

Place new code under `src/app/features/core/` (or split as `core-config/`, `tags/`, `colors/` if that matches existing features):

```
src/app/features/core/
├── core.routes.ts                    # lazy routes for /configs, /tags, /colors
├── models/
│   ├── core-config.models.ts         # CoreConfigEntry, CoreConfigMap, TermsDocument
│   ├── tag.models.ts                 # Tag, TagPayload, TagListQuery
│   └── color.models.ts               # Color, ColorPayload, ColorListQuery
├── services/
│   ├── core-config-api.service.ts    # NOT CrudApiService — singleton settings API
│   ├── tags-api.service.ts           # extends CrudApiService<Tag, TagPayload, TagListQuery>
│   └── colors-api.service.ts         # extends CrudApiService<Color, ColorPayload, ColorListQuery>
├── configs/
│   ├── configs-page.component.ts     # registry-driven settings form
│   └── configs-page.component.html
├── tags/
│   ├── tag-list.component.ts
│   ├── tag-form.component.ts         # create + edit (shared)
│   └── tag-detail.component.ts       # optional
└── colors/
    ├── color-list.component.ts       # swatch grid, not plain table
    ├── color-form.component.ts
    └── color-detail.component.ts     # optional
```

Register routes in `app.routes.ts` and sidebar entries in `layout/navigation/nav.config.ts` under **Platform**, each gated by `*.show` permission.

---

## 5. API services (no duplication)

### 5.1 `CoreConfigApiService` — singleton pattern

```ts
@Injectable({ providedIn: 'root' })
export class CoreConfigApiService {
  private cache$?: Observable<CoreConfigMap>;

  getConfigs(): Observable<CoreConfigMap> { /* GET /configs; normalize values by type */ }
  saveConfigs(patch: Record<string, unknown>): Observable<void> { /* PUT /configs; invalidate cache */ }
  getTenantTerms(): Observable<TermsDocument> { /* GET /configs/tenant-terms; cache per locale */ }
  getClientTerms(): Observable<TermsDocument> { /* GET /configs/client-terms; cache per locale */ }
}
```

- Map boolean `0|1`, number, string, file URL at the service boundary (Constraint 4).
- After every successful `saveConfigs`, invalidate config + terms caches (Constraint 17).

### 5.2 `TagsApiService` / `ColorsApiService` — extend `CrudApiService`

```ts
@Injectable({ providedIn: 'root' })
export class TagsApiService extends CrudApiService<Tag, TagPayload, TagListQuery> {
  protected readonly path = 'tags';
  // listDropdown(perPage): GET /tags/list-dropdown?per_page=N
}
```

```ts
@Injectable({ providedIn: 'root' })
export class ColorsApiService extends CrudApiService<Color, ColorPayload, ColorListQuery> {
  protected readonly path = 'colors';
  // Override filter serialization: title + code, never search
  // Never append sortBy
}
```

**Reuse** `query-params.util.ts` for camelCase filters. **Reuse** `ApiClient` envelope unwrapping. Do not copy-paste HTTP logic from other features — extend the base class and override only where the contract differs.

---

## 6. Shared UI components (mandatory reuse)

Do **not** build one-off tables, dialogs, or form layouts. Use existing shared components from `src/app/shared/components/`:

| Component | Use in Core feature |
| --------- | ------------------- |
| `page-header` | Every screen — title, breadcrumb, primary action (Create / Save) |
| `data-table` | Tags list (columns: name, active chip, created_at, actions) |
| `filter-bar` | Tags (`search`, `isActive`); Colors (`title`, `code`) |
| `status-chip` | Tags `is_active` only |
| `confirm-dialog` | Tag/color delete |
| `translatable-input` | Colors — bind to **`title`**, not `name` (`en.title`, `ar.title`) |
| `empty-state` / `error-state` / skeleton loaders | All list and form loading paths |
| `not-found-state` | Edit/detail when API returns 404 |
| `has-permission` directive | Hide Create / Edit / Delete / Save when lacking permission |

### New shared components to introduce (generalize for reuse)

Build these in `src/app/shared/components/` so **Platform Settings** and **Feature Flags** can reuse them later:

1. **`<app-settings-form>`** — registry-driven renderer:
   - Groups entries by `section`
   - Picks control by `type`: `string` → text/textarea/rich-text, `boolean` → switch, `number` → numeric, `file` → read-only preview
   - Derives client validators from Laravel `validation` array
   - Tracks dirty keys; emits sparse patch on save
   - Rich-text override for `*_policy_*` and `terms_of_services_*` keys in `terms` / `client_terms` sections

2. **`<app-color-swatch>`** — renders `code` as a chip + optional hex-validating picker (reused by Products later)

3. **`tag-select` / `color-select`** — thin wrappers around `<app-entity-select>` bound to `/list-dropdown` with `shareReplay(1)` cache and explicit `per_page`

---

## 7. Routes, guards, permissions

Follow the standard child-route shape used by Admins, Geo, Currencies:

```
/configs              → settings form     permission: configs.show; Save gated on configs.update
/tags                 → list              permission: tags.show
/tags/create          → form              permission: tags.create; canDeactivate: unsavedChangesGuard
/tags/:id             → detail (optional) permission: tags.show
/tags/:id/edit        → form              permission: tags.update; canDeactivate: unsavedChangesGuard
/colors               → list              permission: colors.show
/colors/create        → form              permission: colors.create
/colors/:id/edit      → form              permission: colors.update
```

Permission keys (from `Modules/Core/config/acl.php`):

- `configs.show`, `configs.update`
- `tags.show`, `tags.create`, `tags.update`, `tags.destroy`
- `colors.show`, `colors.create`, `colors.update`, `colors.destroy`

When user has `configs.show` but not `configs.update`, render the settings form **read-only** (not hidden). Route-level 403 → `/forbidden`; action-level 403 → disable controls.

---

## 8. Screen behaviour (match existing app pages)

Every screen must implement the same state machine as documented in `core-config.md` § Screen States:

| Screen | Required states |
| ------ | --------------- |
| Configs | loading · error+retry · read-only · ready · dirty-tracking · submitting · 422 per-key · 500 preserving form · unsaved-changes guard |
| Tags list | loading · error+retry · ready table · filters · empty · page recovery |
| Tag form | loading (edit) · not-found · ready · submitting · 422 · unsaved-changes |
| Colors list | loading · error+retry · swatch grid · filters · empty |
| Color form | loading · not-found · picker+translatable tabs · submitting · 422 |

**Visual consistency checklist** (compare side-by-side with an existing CRUD feature, e.g. Currencies or Geo):

- Same `DashboardLayoutComponent` shell (sidebar + header + footer)
- Same `page-header` spacing, button placement, and Material button variants
- Same table row height, action icon buttons, and pagination footer
- Same form field density, `mat-form-field` appearance, and section card borders
- Same toast/snackbar pattern for mutation success messages
- Same light/dark theme tokens from `_tokens.scss`
- Same RTL behaviour: isolate LTR strings (`#FF5733`, URLs, phone numbers) with `dir="ltr"`

---

## 9. i18n

- UI labels: `public/i18n/{en,ar}.json` — add keys for section headings (`general`, `contacts`, `mobile`, …) and config keys (keyed by backend `key`, fallback to English `display_name`)
- Server toast messages: map from `core::app.{configs,tags,colors}.*` in `Modules/Core/lang/{en,ar}/app.php`
- Do **not** render backend `display_name` directly in Arabic UI — it is English-only

---

## 10. Caching

Implement per `frontend-implementation-plan.md` §6.7 and `core-config.md` Constraint 17:

| Cache (shareReplay(1)) | Invalidate when |
| ---------------------- | --------------- |
| `GET /configs` map | Any `PUT /configs` |
| Terms documents (per locale) | Config save affecting terms keys |
| `GET /tags/list-dropdown` | Tag create/update/delete |
| `GET /colors/list-dropdown` | Color create/update/delete |

**Never cache** paginated `GET /tags` or `GET /colors` list responses.

---

## 11. Verification (before marking done)

### Live backend smoke tests (first step)

1. `GET /api/admin/v1/colors` returns **200** (sorted by `id`) — if 500, stop and report backend bug
2. `GET /api/admin/v1/configs` returns full registry map
3. Authenticated CRUD on tags works end-to-end

### Unit tests (Vitest)

- `core-config-api.service.spec.ts` — map shape, value normalization, sparse patch, terms caching
- `tags-api.service.spec.ts` — paths, no `id` in update payload, filter keys
- `colors-api.service.spec.ts` — `title`/`code` filters, no `sortBy`, `{locale}.title` payload

### Component specs

- Settings form: read-only without `configs.update`; boolean `"0"` renders off
- Color form: rejects non-hex before submit
- Unsaved-changes guard fires on dirty config key

### Manual UI checklist

- [ ] All three resources visible in sidebar under Platform (permission-filtered)
- [ ] Tags list matches Currencies/Geo table UX
- [ ] Colors list uses swatch grid (not a plain text table)
- [ ] Config settings grouped by section with correct control types
- [ ] Light + dark + RTL layouts verified
- [ ] No duplicated HTTP or table markup vs sibling features

---

## 12. Anti-patterns (do NOT do these)

- ❌ Copy-paste `HttpClient.get/post` into components
- ❌ Hardcode the 48 config keys in templates — use registry-driven form
- ❌ Extend `CrudApiService` for `/configs`
- ❌ Send `id` in tag update body
- ❌ Send `search` query param on colors
- ❌ Send `sortBy` on colors
- ❌ Include `logo` / `logo_light` in config patch
- ❌ Build a custom table when `data-table` already exists
- ❌ Create separate create/edit form components when one form component with route mode suffices
- ❌ Invent permission keys not in `acl.php`

---

## 13. Reference implementations to mirror

Before writing new code, **read** these existing feature implementations in the Angular app (same patterns, different domain):

| Pattern | Mirror from |
| ------- | ----------- |
| CRUD list + filters + pagination | Geo or Currencies feature |
| Create/edit shared form | Admins or Brands feature |
| Permission-gated actions | Roles feature |
| Dropdown select with cache | Currencies `/list-dropdown` usage |
| Translatable fields | Any feature using `<app-translatable-input>` |

If Phase 4 (Geo/Currencies) is not yet built, implement Core using the **documented** shared component APIs in `frontend-implementation-plan.md` §9 — do not fork alternate patterns.

---

## 14. Deliverables

1. Feature routes registered and sidebar entries added (Platform group)
2. Three API services with models and DTO normalization
3. All screens listed in §1 with consistent UI/UX
4. Three new reusable shared components (`settings-form`, `color-swatch`, tag/color selects)
5. i18n keys for en/ar
6. Vitest specs for services and critical component behaviour
7. No duplicated HTTP, permission, or table logic vs existing features

Work incrementally: **Tags first** (simplest CRUD, validates the pattern) → **Colors** (translatable + swatch) → **Configs** (singleton settings form). After each resource, compare visually against an existing admin page and fix any layout drift before proceeding.
