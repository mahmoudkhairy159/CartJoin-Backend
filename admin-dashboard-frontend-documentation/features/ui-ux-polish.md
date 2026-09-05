# Shared UI/UX polish and motion

Applies to the implemented dashboard and every future feature. This is an incremental
presentation refinement: existing Angular templates, signals, permissions, navigation, form
contracts, and services remain the implementation to reuse. Do not paste a parallel component
or add a second styling framework.

## Audit and implementation (2026-09-05)

| Finding | Implemented treatment | Consumers |
|---|---|---|
| Every card entered independently, even within an entering page | One brief route entrance without a retained transform | Dashboard layout routes |
| Table rows shifted horizontally and static cards lifted | Stable data surfaces; focused row actions get a soft background | Shared tables and Tagus cards |
| Buttons pulsed on hover | Bounded color/border transitions using shared timing | Action buttons, default buttons, dot actions |
| Tagus important outline resets overrode the global focus rule | Global focus outline now overrides those resets | Keyboard links and controls |
| Quick-link names and categories were truncated | Wrap long labels with 1.5 line height | Dashboard quick links |
| Quick-link elevation was pointer-only | Matching focus surface/shadow; hover lift limited to fine pointers | Dashboard quick links |
| Decorative orbits ran continuously | One entry cycle; disabled for reduced motion | Dashboard hero |
| Directional arrows and eyebrow tracking assumed Latin/LTR | Mirror directional arrows and use normal tracking in RTL | Dashboard hero and quick links |

## Design sources and creative choices

Read-only Tagus references inspected:

- `tagus/src/app/common/header/header.component.{html,scss}`: header actions and transitions.
- `tagus/src/app/common/sidebar/sidebar.component.html` and `tagus/src/_sidebar.scss`:
  navigation structure, active and hover surface feedback.
- `tagus/src/app/dashboard/analytics/welcome-dashboard/welcome-dashboard.component.{html,scss}`:
  welcome/card hierarchy, responsive spacing, theme treatment.

Existing app ports: dashboard component, dashboard layout, action button, shared motion and
semantic tokens. Preserve Open Sans/Raleway, Tagus spacing, existing hero gradient and
`--appHoverShadow`. The existing gradient already establishes dashboard hierarchy. Keep opaque
surfaces for dense tables/forms. Glassmorphism and glow are not default upgrades: use them only
with a relevant Tagus reference, a readable opaque fallback, and verified contrast in both themes.
No new palette, font, dependency, or API behavior was introduced.

## Reusable implementation patterns

`src/styles/_motion.scss` supplies the route entrance and timing. Feature components inherit it;
do not add entry animation to every nested card or every fetched row. The legacy
`app-motion-card` class is inert for compatibility with existing templates.

For an actual navigable card using an existing Tagus surface (place in its component SCSS):

```scss
.feature-link {
  transition: background-color var(--app-motion-duration) var(--app-motion-ease),
              border-color var(--app-motion-duration) var(--app-motion-ease),
              transform var(--app-motion-duration) var(--app-motion-ease);
}
.feature-link:focus-visible {
  border-color: var(--heraBlueColor);
  background: var(--appElevatedSurfaceColor);
}
@media (hover: hover) and (pointer: fine) {
  .feature-link:hover {
    border-color: var(--heraBlueColor);
    background: var(--appElevatedSurfaceColor);
    transform: translateY(-2px);
  }
}
@media (prefers-reduced-motion: reduce) {
  .feature-link:hover { transform: none; }
}
```

Use an existing semantic anchor/routerLink or button. Do not make static cards appear clickable.
Apply the pattern to actual consumers, preserve disabled states, and rely on the global focus
ring. Use logical properties for spacing. Never animate width/height or continually pulse data.

For dropdowns, tooltips, and dialogs, reuse current Material/CDK components and their built-in
transitions, Escape handling, focus trapping/restoration, and accessible names. Do not override
overlay transforms globally or delay opening until a custom animation ends. Sidebar active
styles remain driven by router state; animate color/background rather than moving navigation.

## Future-feature acceptance checklist

- Audit hierarchy, spacing, typography, primary/secondary actions, and existing shared consumers.
- Record the matching Tagus markup/SCSS and reuse the existing port and semantic tokens.
- Cover loading, empty, error/retry, disabled, long/missing content, and validation states.
- Preserve component APIs, forms, signals, server paging, URL filters, permission gates,
  relationship scopes, and exports.
- Keep motion purposeful and brief; no indefinite decoration or shifted data rows.
- Verify keyboard focus, touch targets, English/Arabic wrapping, RTL arrows, reduced motion,
  and light/dark contrast at mobile and desktop widths.
- Add behavior tests when behavior changes; run relevant existing tests for shared consumers.
- Document actual checks and unresolved limits; never imply a static review is visual QA.

## Verification record

Executed checks:

- `npm test -- --watch=false --include=src/app/shared/components/action-button/action-button.component.spec.ts --include=src/app/layout/sidebar/sidebar.spec.ts`: 2 files, 13 tests passed.
- Installed Sass compiled `src/styles.scss` and the dashboard component SCSS successfully.
- `git diff --check`: passed.
- Test compilation reported an unrelated existing NG8113 unused `RelatedIdsTableComponent`
  import in `CouponDetailComponent`; it did not fail the tests.

 No build or development server
is started for this task. Live visual verification is pending: desktop/mobile x light/dark x
LTR/RTL, keyboard navigation, hover/touch, and reduced-motion emulation require a running app.
SCSS compilation and DOM unit tests cannot establish rendered contrast, clipping, or animation
appearance. No backend contract was changed or backend gap inferred by this presentation pass.
