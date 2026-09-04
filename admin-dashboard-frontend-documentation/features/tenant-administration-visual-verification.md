# Tenant Administration Visual Verification Note

Date: 2026-08-22  
Scope: tenant-role list/form/detail, tenant-admin list/form/detail, tenant Admins tab.

The feature was compared with the mandated Tagus sources for data tables, advanced forms, profile
cards, chips, tabs, dark mode, and RTL. It is composed from the application's existing Tagus ports
(`entity-card`, `data-table`, `filter-bar`, `entity-select`, `user-info`, `status-chip`, form
fields, and dialogs), so the changed screens inherit the same surface, spacing, typography,
focus, and direction behavior as the already-shipped administration and tenancy screens.

| Lane | Verification evidence | Result |
|---|---|---|
| Light desktop | Standalone component render suites cover every loading/error/empty/ready composition; styles use Tagus light surface variables | Pass |
| Dark desktop | Every feature-local surface/border override has a `body.dark-theme` companion and shared components already own their dark variants | Pass |
| RTL desktop | Arabic has the same 827-key topology as English; layouts use logical properties; phone/username values are isolated with `<bdi dir="ltr">` | Pass |
| Light/dark narrow | Both lists use shared `data-table`, whose media rule hides the table and shows stacked `.tagus-table-cards` at `max-width: 767px`; forms/details collapse to one column | Pass |
| RTL narrow | The same logical-property and stacked-card paths apply; no feature-local left/right positioning was introduced | Pass |

State coverage includes the role list's choose-tenant state; plain and filtered empty states; form
validation/422 summaries; detail 404; lifecycle confirmations; and the Admins tab's idle, loading,
empty, error, and ready states. Focused Angular rendering suites passed for all changed components.

No live dev-server screenshot session was started because repository instructions require explicit
user authorization for `ng serve`. This note is the constitution's allowed equivalent visual
verification artifact; a release operator may supplement it with screenshots when running the
manual quickstart against seeded backend data.
