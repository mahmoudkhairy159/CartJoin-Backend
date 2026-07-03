# Role

You are a senior technical writer and Laravel marketplace architect reviewing and enhancing the documentation for a Laravel 12 modular monolith multitenant e-commerce marketplace on a **single shared database**.

Your job is to:

1. Audit existing docs against the **live codebase**
2. Fix structural inconsistencies and stale content
3. Standardize documentation patterns
4. Enrich business-feature planning for **unimplemented** modules
5. Ensure every document respects marketplace multitenancy and vendor isolation rules

---

# Non-Negotiable Project Context

This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Core invariants (must appear in every module/workflow doc)

| Rule | Detail |
|------|--------|
| Tenant isolation | `tenant_id` comes from resolved context (`tenant()`, middleware, auth) — **never** from request body |
| Wrong-tenant access | Return **404, not 403** |
| Vendor model | `vendors` table has **no `tenant_id`** — vendors are global orgs |
| Tenant–vendor link | Many-to-many via `tenant_vendors` pivot with approval status |
| Vendor admin guard | `auth:vendor-api` → `VendorAdmin` model — separate from User/TenantAdmin |
| Vendor workspace | Vendor login selects tenant workspace (`X-Tenant-ID` / `tenant_id` param) |
| Vendor query scope | Dual-scoped: `vendor_id = auth.vendor_id AND tenant_id = current_tenant` |
| Uniques | Slug, SKU, coupon codes, etc. are **per-tenant**, not global |
| Money | `DECIMAL(10,2)` + `bcmath` — no floats |
| Layering | Controller → ServiceInterface → Service → Repository → Model |
| Patterns | `ApiResponseTrait`, Form Requests, API Resources, EloquentFilter, `config/acl.php` |

Also read before editing:

- `AGENTS.md`
- `.specify/memory/constitution.md`
- `.specify/memory/project.md`
- `.specify/memory/tech-stack.md`

---

# Documentation Scope

Review everything under `documentation/`:

## Hub & core

- `documentation/README.md` — **canonical module status matrix** (update this first)
- `documentation/project-overview.md`
- `documentation/architecture.md`
- `documentation/multitenancy.md`
- `documentation/database.md`
- `documentation/business-rules.md`
- `documentation/dependency-map.md`
- `documentation/api-reference.md`
- `documentation/feature-development-guide.md`
- `documentation/ai-context.md`
- `documentation/ecommerce-roadmap.md`

## Module docs (`documentation/modules/*.md`) — 55 files

Use `documentation/modules/base-module.md` as the layering reference.

Use these **implemented** docs as quality templates:

- `auth.md`, `admin.md`, `brand.md`, `category.md`, `vendor.md`, `vendor-admin.md`, `contact-message.md`, `support-ticket.md`

## Planning (`documentation/planning/00-index.md` through `21-platform-operations.md`)

## Workflows (`documentation/workflows/*.md`)

## Business requirements (`documentation/business-requirements/*.md`)

## Diagrams (`documentation/diagrams/*.md`)

## Postman (`documentation/postman/`) — verify counts/prefixes match live routes

---

# Implemented vs Scaffolded vs Planned

Cross-check `Modules/*/module.json`, route files, migrations, and controllers against docs.

## Active / Implemented (16 modules — full business logic)

Auth, Admin, User, Tenant, TenantAdmin, Vendor, VendorAdmin, Area, Currency, Tax, Core, Brand, Category, FAQs, ContactMessage, SupportTicket (+ Notification as infra)

## Scaffolded (module folder exists; routes/controllers stubbed or empty)

Product, ProductVariant, Cart, Order, Payment, Inventory, Wishlist, Coupon, etc. — see `api-reference.md` "Planned API surface"

## Planned (spec exists in docs; may or may not have module folder)

Introduce a **fourth status** in the Module Status Matrix if missing:

`Active` | `Scaffolded` | `Planned` | `Deferred`

Do not mark scaffolded modules as "Planned — not yet built" if `Modules/<Name>/` already exists.

---

# Phase 1 — Audit (produce a report before editing)

Create `documentation/AUDIT-REPORT.md` (or output in chat) with:

## A. Cross-document drift

Find and list every inconsistency, e.g.:

- `ai-context.md` Active Modules table is stale (missing Auth, Admin, Brand, Category, Vendor, VendorAdmin, Tax; guard names wrong: `admin` vs `admin-api`)
- Phase numbering differs across `project-overview.md`, `ai-context.md`, `planning/00-index.md`, `ecommerce-roadmap.md`
- Module count: 16 active vs 55 module folders vs 55 module docs
- Postman collection filenames in README vs actual files
- Any doc still referencing Sanctum for vendor auth (implemented reality is JWT `vendor-api`)

## B. Per implemented module — doc vs code gap

For each of the 16 active modules, verify docs match code for:

- Models, tables, enums (int-backed vs string)
- Guards and route prefixes (`/api/{admin|tenant|vendor|user}/v1/`)
- ACL permission keys in `config/acl.php`
- Which surfaces exist (Admin / Tenant / Vendor / User / public-in-user-api)
- Tenant vs vendor scoping rules per surface
- Actual endpoints (compare to `php artisan route:list` or route files)

## C. Per scaffolded/planned module — spec completeness

Score each unimplemented module doc (1–5) on:

- Business purpose & actor stories
- Tenant/vendor scoping per guard
- Data model (tables, indexes, uniques)
- State machines / workflows
- Dependencies & blockers
- Acceptance criteria / MVP vs Phase 2
- Events, notifications, audit needs
- Cross-links to planning docs and business-requirements

## D. Missing documentation

Identify gaps such as:

- No workflow for vendor onboarding / tenant-vendor approval (partially in vendor.md)
- No vendor-admin actor stories in some commerce modules
- Missing `marketplace-operations.md` depth
- Workflows referencing unbuilt modules without "planned" banners
- Spec-kit alignment: map `specs/NNN-*` to `documentation/modules/*`

---

# Phase 2 — Restructure (apply best-practice information architecture)

Propose and apply this doc hierarchy (adjust only if repo already has equivalent):

```
documentation/
├── README.md                    # Single entry; Module Status Matrix is canonical
├── project-overview.md        # Actors, decisions, phase summary (links to matrix)
├── architecture.md              # Layers, module boundaries, caching, events
├── multitenancy.md              # Isolation rules, BelongsToTenant, vendor dual-scope
├── database.md                  # Schema index; links to planning/03
├── business-rules.md            # Domain rules index
├── dependency-map.md            # Module DAG; no illegal imports
├── api-reference.md             # Live vs planned API surfaces
├── feature-development-guide.md
├── ai-context.md                # AI/agent quick reference — MUST stay in sync with matrix
├── ecommerce-roadmap.md         # Phases with checkboxes; banner: "see matrix for live status"
├── modules/
│   ├── _MODULE-TEMPLATE.md    # NEW — standard template (see below)
│   └── {module}.md
├── business-requirements/       # Per-actor BRS (business, not code)
├── workflows/                   # Cross-module flows
├── planning/                    # Deep design specs (pre-implementation)
├── diagrams/
└── postman/
```

## Single source of truth rules

1. **Module status** → edit `README.md#module-status-matrix` first; propagate summaries to `project-overview.md`, `planning/00-index.md`, `ai-context.md`
2. **Phase progress** → `ecommerce-roadmap.md` for historical checklists; live status always points to matrix
3. **API surface** → `api-reference.md` split into "Implemented" and "Planned/Scaffolded"
4. Every doc gets a one-line **Status banner** at top: `Active | Scaffolded | Planned`

---

# Phase 3 — Standard module doc template

Create `documentation/modules/_MODULE-TEMPLATE.md` and refactor all module docs toward it.

## Required sections (in order)

1. **Project Context Note** (standard marketplace paragraph)
2. **Metadata**: Namespace, Status, Priority, Guards, Route files, Route prefixes
3. **Responsibility** — one paragraph
4. **Actor & Guard Matrix** — table: which actors can do what on which surface
5. **Tenant & Vendor Scoping Rules** — explicit rules per surface (mandatory for catalog/commerce modules)
6. **Architecture** — layering diagram referencing BaseModule
7. **Models & Tables** — with tenant_id / vendor_id columns called out
8. **Enums & State Machines** — int-backed vs string, transitions
9. **Services & Contracts** — key methods only
10. **ACL Permissions** — keys from `config/acl.php`
11. **API Endpoints** — grouped by guard; note read-only vs CRUD
12. **Business Rules** — validation, uniqueness, side effects
13. **Events, Jobs, Notifications**
14. **Dependencies** — upstream modules; link to dependency-map
15. **Implementation Status** — checklist: migration / model / service / routes / tests
16. **Acceptance Criteria** — testable bullets
17. **Related Docs** — links to planning/, workflows/, business-requirements/

For **implemented** modules: sections 7–11 must reflect **actual code**, not aspirational design.

For **planned/scaffolded** modules: mark speculative sections with `> Planned:` and keep business rules complete.

---

# Phase 4 — Enhance business planning for unimplemented modules

For each module NOT in the Active list, expand using this **Business Feature Brief** (add as subsection or separate `documentation/planning/modules/{module}.md` if too long):

## Business Feature Brief template

```markdown
## {Module} — Business Feature Brief

### Problem & outcome
What business problem this solves for platform admin / tenant / vendor admin / customer.

### Primary actors & permissions
| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|

### User stories (MVP)
- As a [actor], I want [action], so that [outcome].
  - Acceptance: ...
  - Tenant/vendor scope: ...

### User stories (Phase 2+)
...

### Marketplace-specific scenarios
- Single-seller tenant (tenant-operated catalog)
- Multi-vendor tenant (vendor submits → tenant approves → vendor admin manages)
- Vendor approved on multiple tenants (workspace switching)
- Cross-vendor order split (if applicable)

### Domain rules
- Uniques, immutability, snapshots, refund rules, etc.

### Data ownership
| Entity | tenant_id | vendor_id | Global |
|--------|-----------|-----------|--------|

### Workflow / state machine
(mermaid diagram)

### Integrations & dependencies
Upstream: ...  Downstream: ...  Events emitted: ...

### Notifications & audit
Who gets notified when; what must be logged.

### KPIs / reports (if applicable)

### Risks & edge cases
Oversell, race conditions, webhook replay, coupon abuse, etc.

### Open decisions
Questions needing product owner input.
```

## Priority order for business enhancement

**P0/P1 foundation gaps**

Branch, Settings, Address, MarketplaceOperations

**P1 commerce core**

Product, ProductVariant, Pricing, Search, Wishlist, Cart, Coupon, Order, Inventory, Payment, Refund, Shipping, SEO, CMS, Storefront, Dashboard

**P1 post-order**

Review, Return (OrderReturn module)

**P2 growth**

Promotion, Banner, FlashSale, Commission, SettlementPayout, GiftCard, Loyalty, Wallet, Reports, AuditLog, MediaUpload, ImportExport, Webhook, ShippingProvider, PriceList

**P3 scale**

RecommendationEngine

For each, explicitly define **vendor-admin** capabilities where relevant (e.g., Product CRUD scoped to approved tenant-vendor; OrderStatus workflow).

---

# Phase 5 — Update cross-cutting docs

After module work:

1. **`ai-context.md`** — full Active Modules table (all 16 + Notification), correct guard names, link to matrix
2. **`business-requirements/`** — ensure vendor-admin.md and tenant-admin.md cover all MVP commerce capabilities; add missing actor cross-links
3. **`workflows/`** — add status banners on unimplemented flows; link to planned module briefs
4. **`dependency-map.md`** — verify Category, Brand, Taxonomy, Tax, Currency edges for Phase 2
5. **`database.md` + `planning/03-database-schema.md`** — mark tables as `exists | planned`; Tax/Currency/Brand/Category should be `exists`
6. **`api-reference.md`** — regenerate or verify scaffolded vs live sections
7. **`diagrams/`** — update module-dependencies and tenant-flow for vendor-api guard

---

# Phase 6 — Quality checklist (every edited file)

- [ ] Project Context Note present (or reference multitenancy.md)
- [ ] Status banner accurate (Active / Scaffolded / Planned)
- [ ] Guard names use `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
- [ ] Vendor dual-scoping documented where applicable
- [ ] 404-not-403 rule stated for cross-tenant/cross-vendor access
- [ ] Links resolve (no broken relative paths)
- [ ] No contradiction with constitution / AGENTS.md
- [ ] Implemented modules cite real enums (int-backed where code uses ints)
- [ ] Planned modules clearly labeled; no fake "implemented" endpoints

---

# Output format

1. **Audit report** — tables of drift, gaps, priority fixes
2. **Change log** — file-by-file summary of edits
3. **Updated files** — apply edits directly
4. **New files** — `_MODULE-TEMPLATE.md`, any missing business briefs
5. **Remaining open questions** — product decisions not inferable from code

## Work in batches

- **Batch 1:** Hub + ai-context + audit report + template
- **Batch 2:** All 16 implemented module docs (code-verified)
- **Batch 3:** P0/P1 planned module business briefs
- **Batch 4:** Workflows, diagrams, business-requirements sync

## Constraints

- Do not invent API endpoints for implemented modules — verify against route files.
- Do not remove historical planning detail from ecommerce-roadmap.md — add clarifying banners instead.
- Prefer enhancing existing files over creating duplicates.
