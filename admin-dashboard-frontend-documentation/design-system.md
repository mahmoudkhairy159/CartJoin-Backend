# Design system — Tagus port (first-party)

This app's entire visual language is ported from the **Tagus** Angular admin
template (`/tagus`, git-ignored, read-only) as first-party code. There is no
second palette, type scale, radius, or shadow system. Plan reference:
`frontend-implementation-plan.md` §8; rules: `CLAUDE.md` "Tagus template usage".

## What lives where

| Layer | File(s) | Origin |
|---|---|---|
| Global theme, tokens, `.tagus-card`, dropdowns, `.tagus-mat-table`, dark/RTL/card-theme blocks | `src/styles.scss` | `/tagus/src/styles.scss` (trimmed: ngx-editor, fullcalendar, owl-carousel blocks removed) |
| Utilities (flex/grid/spacing/typography helpers, `.row/.col-lg-*`) | `src/styles/_utilities.scss` | verbatim port |
| Material component overrides (buttons, fields, table, chips, badges, pagination, dialogs…) | `src/styles/_ui-kit.scss` | verbatim port; 3 flaticon glyphs swapped for Remix Icon codepoints (`\EA6E` arrow-right-s, `\EA13` add) |
| Form fields (`.tagus-form-group` label + filled field + absolute icon) | `src/styles/_form.scss` | verbatim port |
| Sidebar (`.sidebar-area`, accordion nav, dark/bordered/radius themes, breakpoints) | `src/styles/_sidebar.scss` | verbatim port |
| Header / horizontal navbar (`.header-area`, burger, search pill, circular icon buttons, date chip, profile) | `src/styles/_header.scss` | `/tagus/src/app/common/header/header.component.scss` (flaticon chevron → Remix `\EA4E`) |
| Semantic status colors Tagus ships only as utilities | `src/styles/_tokens.scss` | extension tokens `--successColor/--warningColor/--dangerColor/--infoColor/--secondaryColor`, values lifted from Tagus `.text-bg-*` |
| Server-side table pagination + mobile stacked-card fallback | `src/styles/_tables.scss` | app addition composed from Tagus card tokens |

Fonts are self-hosted via `@fontsource/open-sans` (400/500/600/700) and
`@fontsource/raleway` (600/700), wired in `angular.json` — no Google Fonts CDN.
The only icon font shipped is **Remix Icon** (`ri-*` classes); where Tagus
markup used `flaticon-*` or `mat-icon` ligatures, substitute the closest
`ri-*` glyph. Charts (apexcharts/ng-apexcharts) and rich text (ngx-quill) are
installed but not wired into any screen yet (Phases 7/12).

## Class conventions (adopted, not invented)

- Cards: `mat-card.tagus-card` (or plain `.tagus-card` surface divs).
- Page header: **never hand-written in feature screens** —
  `PageHeaderComponent` renders Tagus's `.breadcrumb-card` (title + breadcrumb
  trail) from route `data.title`; screens start below it.
- List filters: Tagus card-header `.search-box` plus `.tagus-form-group.without-icon` selects, via `FilterBarComponent` in the card header action row (products / products-orders).
- Forms: `.tagus-form-group` (label above, filled `mat-form-field`, optional
  absolute `ri-*` icon; `without-icon` variant), laid out on `.row` /
  `col-lg-*` utilities.
- Tables: `mat-table` inside `.tagus-mat-table` chrome with server-side
  paging/sorting from `Paginated<T>` — never Tagus's client-side
  `MatTableDataSource` demo data.
- Status: `.badge` with Tagus variants (`.delivered` green, `.outOfStock` /
  `.pending` pink, default hera-blue) driven by generated enum maps.
- Dialogs: `MatDialog` content styled as Tagus `.create-dialog-box`.
- Buttons: Tagus `mat-flat-button.tagus` / `.gray` / `.default-btn` classes.
- Identity cells: `UserInfoComponent` (`.user-info`) — Tagus products-customers
  avatar + two-line name block; initials stand in for demo photography.
- List cards: `EntityCardComponent` wraps `mat-card.tagus-card` with the
  recent-orders header (title + count + `[entityCardActions]`).
- Definition rows: `.tagus-dl` — Tagus personal-info hairline list.
- Overflow menus: `.dot-btn` from `_tables.scss` (products-customers).

## Theme modes

Tagus's model, driven by `ThemeService` / `I18nService`:

- Dark mode: `body.dark-theme` (+ `html { color-scheme }`); single light
  `mat.theme()`, per-component dark overrides live in the ported SCSS.
- RTL: `body.rtl-enabled` + `dir`, applied automatically when the UI language
  is Arabic — not a separate user toggle.
- Customizer flags (`ThemeService.state()`): `sidebarDark`, `headerDark`,
  `sidebarRight`, `sidebarHidden` (`.hide-sidebar`), `cardBorder`
  (`.card-borderd-theme`), `cardRounded` (off ⇒ `.card-border-radius`, which is
  Tagus's *square corners* theme). The burger collapse
  (`SidebarCollapseService`, `.active`) is session-only and not persisted.

Component styles written by us use CSS **logical properties** so Tagus's
mirrored `.rtl-enabled` copies collapse into single rules; global ported SCSS
keeps Tagus's own RTL blocks as shipped.

## Licensing (ThemeForest Regular License)

Porting markup/SCSS/patterns into this app as first-party code is covered.
The `/tagus` folder stays git-ignored and unpublished; demo photography and
demo content (social-login buttons, flag images, sample users, "Buy Tagus"
links) are never copied into production. The exact license variant must be
confirmed before this repo goes public — plan open question **OPEN-7**; keep
the purchase record private.

## Screen mapping (our feature → closest Tagus source)

| Our screen | Port from `/tagus/src/app/` |
|---|---|
| Dashboard shell | `app.html` + `app.scss` (`.main-content`) + `common/sidebar|header|footer` + `customizer-settings/` |
| Sidebar nav | `common/sidebar/` accordion rebuilt data-driven over `NavItem[]` + permission filter |
| Auth screens | `authentication/login` / `forgot-password` / `reset-password` (centered `.tagus-form`; no social buttons) |
| Lists (roles/admins) | `tables/data-table/dt-tasks` + `dashboard/ecommerce/recent-orders` chrome; `pages/ecommerce-page/products-customers` cell pattern |
| Create/edit forms | `forms/basic-form/` |
| Detail pages | `pages/profile/` + `pages/account/` cards |
| Permission matrix | composed: `ui-kit/checkbox` + `ui-kit/expansion` (no Tagus equivalent, plan §8.5) |
| Profile | `pages/profile/personal-info` + `pages/account` tabs |
| 404 / 500 / 403 | `common/not-found`, `common/internal-error` |
| Empty/blank states | `pages/blank-page/` + typography utilities (no invented illustrations) |
| Dashboard (placeholder) | `pages/blank-page` + `ecommerce-stats` card skeleton; real widgets are Phase 12 |
