# Frontend Review & Refactor — CartJoin Admin Dashboard

## Discovery summary (Phase 0, read-only — complete)

**Stack**: Angular 22 standalone + zoneless, OnPush + signals everywhere, Angular Material 22 (M3), SCSS with Tagus-template tokens, ngx-translate (en/ar, 100% coverage, parity-enforced), apexcharts, vitest via `@angular/build:unit-test`, esbuild, TypeScript 6 strict + strictTemplates. Path aliases `@core/@shared/@features/@domain/@layout`. **No ESLint** (Prettier only), **no CI**. npm is the package manager (both `bun.lock` and `package-lock.json` exist).

**Architecture (≤15 lines)**: `src/app/core` (ApiClient + CrudApiService, 5 interceptors, auth/session/refresh-scheduler, guards, token.storage) → `domain` (53 hand-written models + 132 generated enum files) → `features` (61 areas, ~110 services extending CrudApiService) → `shared` (47 components: data-table, filter-bar, detail-page, confirm-dialog, status-chip, export/import…, plus ListPageController, form-error mappers) → `layout` (Tagus-ported sidebar/header). All routes lazy + permission-guarded; `appHasPermission` directive in 89 files. ~108k lines TS, 332 spec files (~62k lines), zero `any`, zero console.log debt.

**API contract**: verified aligned — envelope `{data, success, statusCode, message?}`, pagination `{data: {data, pagination}}` (+2 `items` outliers, normalized), 422 `{errors, message, statusCode}` mapped onto forms, refresh-token outside auth middleware handled. Enums/permission keys are **generated** from the in-repo backend checkout. No functional mismatches found.

**Key repo rules I will honor** (frontend AGENTS.md): design comes **only from Tagus** (no new design system — the 47 shared components already ARE the UI library; we evolve them); backend contract read only from `Laravel-Multitenancy-Ecommerce-Single-DB/`; never run builds/tests unless asked — **you explicitly asked**, so baselines are authorized.

## Findings already confirmed (feed the audit)

- **Critical**: real Google Maps API key committed in `src/environments/environment.ts:15` (production file, contradicts its own comment).
- **Bug**: duplicate route entries `banners` (L469/L538) and `flash-sales` (L479/L549) in `app.routes.ts` — later silently wins.
- **Duplication**: 18 near-identical `*-actions.ts` factories (~1,100 lines; verified banner vs brand ≈95% identical); ~44 detail pages repeat a load scaffold (~1.5–2k lines) with no `DetailPageController` counterpart to `ListPageController`.
- **Debt**: ~17k lines vendored Tagus SCSS (741 `!important`, ~470 raw hex); 4 oversized components (815/711/689/653 lines); missing specs for status-chip & confirm-dialog; tracked junk (`({`, `type`, `findings.md`, `progress.md`, `task_plan.md`, `prompt.md`, `MEMORY.md`, `.claude-flow` state, dual lockfiles); `per_page: 100` hardcoded in `CrudApiService.listDropdown`; 8 unguarded subscribes (low risk).

## Step 1 — Baseline runs (completes Phase 0)

In the frontend repo: `npm install` → `npx prettier --check .` → `npm run gen:types:check` (codegen drift) → `ng build` (prod; strictTemplates type-check + bundle size vs budgets) → `ng test` (332 specs). Record every result. Read-only git facts noted (branch `master`; 2 dirty `.claude-flow` files will be left untouched and never committed).

## Step 2 — Audit report (Phase 1) → then STOP for your approval

Deepen the verified findings (exact counts/line numbers, measure Tagus dead-CSS by class-usage analysis), then write **`AUDIT-REPORT.md`** at repo root + chat summary: Critical/High/Medium/Low across a) duplication, b) styling, c) UX/a11y/i18n, d) code quality, e) performance, f) security, g) API layer — each with paths, impact, proposed fix, effort S/M/L. Honest calibration: many generic audit categories (tokens, shared table/modal/form components, central API client, lazy routes, i18n, a11y, typed responses) are **already in excellent shape** — the report will say so rather than inventing work.

## Step 3 — Phase 2 refactor (only after you approve the audit)

Branch `refactor/shared-components` from `master`. One concern per Conventional Commit; after every step: prettier + build + tests green before continuing:

1. `chore`: remove tracked junk files, drop `bun.lock` (npm is declared), untrack `.claude-flow`.
2. `security`: empty `googleMapsApiKey` default + gitignored local dev override (fallback to lat/lng inputs already built). **You must rotate the key in GCP** — flagged in report.
3. `build`: add ESLint (angular-eslint, strict) + `lint` scripts; fix violations. (Only new devDeps in the whole engagement.)
4. `refactor(shared)`: one `createResourceActions()` factory replacing the 18 `*-actions.ts` files; migrate + delete old.
5. `refactor(shared)`: `DetailPageController` for the ~44 detail pages; migrate incrementally.
6. `refactor(features)`: split the 4 oversized components into presentational children.
7. `style`: prune measured-dead Tagus SCSS + safest `!important` reductions (no visual change; verified against specs/dev style guide).
8. `fix(routes)`: dedupe `banners`/`flash-sales` entries.
9. `api`: `listDropdown` page-size constant; teardown guards for the 8 subscribe sites.
10. `test`: specs for status-chip, confirm-dialog, and the new shared factories/controllers.
11. `ci`: GitHub Actions (lint → gen:types:check → build → test).
12. `docs`: **REFACTOR.md** (architecture, shared-component catalog with examples, conventions, "how to add a page") + final before/after metrics and remaining risks.

No new runtime dependencies; Tagus remains the only design source; existing Angular conventions (signals, OnPush, standalone, i18n parity) preserved throughout.