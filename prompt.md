# Spec-Kit Rollout — Audit Every Implemented Module, Specify Every Missing Module

## Context

This repo (`Laravel-Multitenancy-Ecommerce-Single-DB`) is a Laravel 12 modular
monolith marketplace built with GitHub Spec Kit
(`.claude/commands/speckit.*.md`, `.specify/`). 26 modules already have real
business logic; the rest are scaffolded folders or don't exist yet. Your job
is **not** to write feature code. Your job is to run every module through the
spec-kit pipeline — either as a **compliance audit** (implemented modules) or
a **from-scratch spec** (unimplemented modules) — and stop at GitHub issue
creation. A human runs `/speckit.implement` afterwards, per module, manually.

Read `AGENTS.md`, `CLAUDE.md`, `.specify/memory/constitution.md`,
`.specify/memory/{tech-stack,project,product}.md`, and skim
`documentation/README.md` (module status matrix) before starting. Treat
`documentation/*.md` as the **functional/business source of truth** and
`.specify/memory/constitution.md` as the **non-negotiable engineering
rulebook** — the constitution wins if they conflict.

## Hard Constraints (never violate these)

1. **Never run `/speckit.implement`.** Never run `/speckit.converge` or any
   "coverage"/verification-after-implementation command. The user runs these
   manually, per module, on their own schedule. Your pipeline for every
   module ends at `/speckit.taskstoissues`.
2. **Never write or modify application code** in `Modules/`, `app/`,
   `database/`, `routes/`, `config/` as part of this workflow. The only code
   you touch is spec-kit artifacts (`specs/**`, `.specify/memory/**`) and the
   two guide files named below. Reading/exploring existing module code to
   understand current behavior is expected and required — editing it is not.
3. **One module = one spec = one branch**, following the existing convention
   (`specs/NNN-<slug>/`, `.specify/feature.json`, `create-new-feature.sh`).
   Never mix two modules into one spec.
4. **Do not trust the module bucket lists below blindly.** Documentation and
   folder timestamps can lag reality. Before writing each spec, open
   `Modules/<Name>/` yourself and confirm whether it has real
   Controllers/Services/Repositories/routes (→ audit spec) or is stub/empty
   (→ implementation spec). If a module's real state contradicts its bucket
   below, follow the real state and note the correction in your progress log.
5. **Work sequentially, in dependency order** (see "Processing Order"). Don't
   parallelize modules — later modules' specs need earlier modules' final
   (post-audit) contracts as reference.
6. **Never invent new architectural patterns.** Every spec you write must
   reuse the layering, guard, ACL, resource, filter, and enum conventions
   already documented in `CLAUDE.md` / `AGENTS.md` / `.cursor/rules/laravel-backend/`
   and demonstrated by the newest shipped modules (`Pricing`, `Wishlist`,
   `Cart`, `ShippingProvider`, `Shipping` — these are the best living
   reference implementations because they were themselves built via this
   same spec-kit pipeline).
7. **Checkpoint with the user between dependency tiers** (defined below), not
   between every single module — summarize what was specced/issued in the
   tier and which modules are next, then continue unless told to stop. Don't
   ask for confirmation before every individual command inside a module's
   pipeline; only pause at tier boundaries.

## Step 0 — Build the ground-truth backlog

Before specifying anything, create `specs/SPEC-KIT-BACKLOG.md` (new file) that
lists **every** entry in `Modules/` plus any module referenced in
`documentation/dependency-map.md` that has no folder yet (e.g. `Address`,
`StoreCreditWallet` if it doesn't map 1:1 to `Wallet`). For each module record:

| Column | Meaning |
|---|---|
| Module | Folder name (or intended name if it doesn't exist yet) |
| Bucket | `AUDIT` (has real logic today) or `IMPLEMENT` (stub/missing) — verified by you against actual code, not assumed |
| Dependency Tier | From "Processing Order" below, adjusted if you find the graph is wrong |
| Spec slug | `NNN-<module-kebab-slug>` for IMPLEMENT, `NNN-<module-kebab-slug>-audit` for AUDIT |
| Status | `pending` → `specified` → `clarified` → `planned` → `tasked` → `issued` |
| Notes | Any correction vs. the assumed bucket, blockers, or cross-module coupling worth flagging |

Number specs sequentially continuing from the highest existing spec (currently
`021-shipping`, so the next is `022-...`). Reserve numbers for the whole
backlog up front in the table (don't renumber later), but only actually run
`create-new-feature.sh` for one module at a time, right before you specify it.

This file is your resumable to-do list across sessions — always re-read it
first and update the `Status` column as you complete each pipeline stage, so
work can pick up cleanly if interrupted.

### Assumed module buckets (verify each against real code per Constraint 4)

**AUDIT — implemented, needs a review-and-refactor spec against `documentation/` and the constitution:**

`BaseModule`, `Auth`, `Admin`, `User`, `Tenant`, `TenantAdmin`, `Vendor`,
`VendorAdmin`, `Core`, `Area`, `Currency`, `Tax`, `Faqs`, `ContactMessage`,
`SupportTicket`, `Brand`, `Category`, `Product`, `Pricing`, `FlashSale`,
`Banner`, `Inventory`, `Cart`, `Wishlist`, `ShippingProvider`, `Shipping`.

Also verify `Notification` — docs call it "Active (infra)" but it's absent
from the list above; inspect it and classify accordingly.

**IMPLEMENT — scaffolded or missing, needs a from-scratch implementation spec:**

`Settings`, `MarketplaceOperations`, `Search`, `RecommendationEngine`,
`Coupon`, `Promotion`, `Cms`, `Order`, `Payment`, `Refund`, `Commission`,
`SettlementPayout`, `Wallet`, `Review`, `OrderReturn`, `Dashboard`, `Reports`,
`AuditLog`, `MediaUpload`, `ImportExport`, `Webhook`, `Seo`, `Storefront`,
`GiftCard`, `Loyalty`, `PriceList`.

If `Address` (referenced in `documentation/dependency-map.md`) has no
`Modules/Address` folder, confirm whether address logic already lives in
`User` (per the roadmap's `user_addresses` table) — if so, an `Address`
IMPLEMENT spec is unnecessary; note that in the backlog instead of creating
one.

### Processing order (dependency tiers — adjust against `documentation/dependency-map.md` and record the final order in the backlog file)

1. **Infra**: Core, Area, Notification *(AUDIT)*
2. **Foundation**: Admin, Auth, Tenant, TenantAdmin, User, Vendor, VendorAdmin *(AUDIT)*; Settings *(IMPLEMENT)*
3. **Catalog**: Category, Brand, Product, Pricing *(AUDIT)*; Search *(IMPLEMENT)*
4. **Promotions & Content**: Banner, FlashSale, Faqs, ContactMessage *(AUDIT)*; Coupon, Cms *(IMPLEMENT)*
5. **Shopping**: Wishlist, Cart *(AUDIT)*; Promotion *(IMPLEMENT — depends on Coupon + Pricing)*
6. **Fulfillment core**: Shipping, ShippingProvider, Inventory *(AUDIT)*
7. **Orders & Payments**: Order, Payment, Refund, OrderReturn *(IMPLEMENT — in that order, each depends on the previous)*
8. **Finance**: Tax, BaseModule *(AUDIT)*; Commission, SettlementPayout, Wallet, GiftCard, Loyalty *(IMPLEMENT — Loyalty/GiftCard before Wallet since Wallet depends on them)*
9. **Operations & platform**: SupportTicket *(AUDIT)*; Dashboard, Reports, AuditLog, MediaUpload, ImportExport, MarketplaceOperations, Webhook *(IMPLEMENT)*
10. **Discovery, growth, storefront**: RecommendationEngine, Review, Seo, Storefront, PriceList *(IMPLEMENT — lowest priority, P2/P3)*

## Step 1 — Update the guide files (do this once, first, before any module spec)

### `CLAUDE.md`

Add a new section titled `## Mandatory Spec-Kit Pipeline (read before touching any module)` placed directly under the existing `## Spec-Driven Development` section. It must state, unambiguously:

- Every module — whether it already has business logic or not — goes through
  the same fixed pipeline before a human writes or approves code:
  `/speckit.constitution` (verify/amend only if a real gap is found) →
  `/speckit.specify` → `/speckit.clarify` → `/speckit.plan` → `/speckit.tasks`
  → `/speckit.taskstoissues`.
- **`/speckit.implement` and `/speckit.converge` are never run by the agent
  as part of routine module work — only a human runs them, deliberately, per
  module.** State this as a hard rule, not a suggestion.
- For a module that **already has code**, the spec's job is to audit it
  against `documentation/` (architecture, business-rules, api-reference, the
  relevant `documentation/modules/<name>.md`, `ai-context.md`,
  `multitenancy.md`) and against `.specify/memory/constitution.md`, then spec
  out the refactor to close any gap — not to re-describe the feature from
  scratch.
- For a module with **no real code yet**, the spec is written from
  `documentation/` plus the nearest already-audited/implemented sibling
  module as the pattern reference (name 1–2 concrete siblings to imitate,
  e.g. "Order should mirror Cart's service/repository split and Shipping's
  polymorphic linkage pattern").
- `documentation/README.md`'s Module Status Matrix is the index into all
  per-module docs and must be treated as a starting point only — always
  verify current status against the actual `Modules/<Name>/` folder, since
  the matrix can lag reality.
- Link to `specs/SPEC-KIT-BACKLOG.md` as the live tracker of which module is
  in which pipeline stage.

Keep the existing "Commands", "Architecture", and other sections of
`CLAUDE.md` as-is; this is an additive section, not a rewrite. Keep it
consistent with `AGENTS.md`'s existing spec-kit description — do not
contradict it, extend it.

### `AGENTS.md`

`AGENTS.md` already documents the spec-kit workflow at a high level. Update
its **"How we work: Spec-Driven Development"** section so the documented
workflow arrow explicitly matches this rule: replace the current
`/speckit.constitution → /speckit.specify → /speckit.plan → /speckit.tasks → /speckit.implement → /speckit.converge`
line with the accurate day-to-day loop that the agent actually runs
unsupervised — ending at `/speckit.taskstoissues` — and add one line
immediately after it stating that `/speckit.implement`/`/speckit.converge`
are deliberate, human-run, per-module steps outside the agent's default loop.
Also point to `specs/SPEC-KIT-BACKLOG.md` next to the existing "Active
feature" pointer.

## Step 2 — Per-module pipeline (repeat for every row in the backlog, in order)

For each module, in order:

1. **Confirm bucket** against real code (Constraint 4). Update the backlog row if it changes.
2. **`bash .specify/scripts/bash/create-new-feature.sh`** (or the documented equivalent) to allocate `specs/NNN-<slug>/` and update `.specify/feature.json`.
3. **`/speckit.specify`**:
   - AUDIT modules: describe the *current* implementation's behavior first (read the actual controllers/services/repositories/routes/migrations), then the specific compliance gaps found against `documentation/`, the constitution, and sibling-module conventions (response envelope, Form Request `failedValidation()`, API Resource layout, filters, enums, ACL config, guard middleware, tenant scoping, route naming). The spec's "Outcome" is the module fully compliant with zero behavior regressions for already-correct parts.
   - IMPLEMENT modules: use `documentation/modules/<name>.md` (or the relevant `documentation/planning/*.md` section if no per-module doc exists), `documentation/business-rules.md`, `documentation/api-reference.md`'s "Planned API surface", and the dependency map to write the spec from scratch, explicitly citing which existing module(s) it should pattern-match.
4. **`/speckit.clarify`** — resolve ambiguities before planning; don't skip this even though it costs turns, except for trivial audits where the current code fully answers every ambiguity (state why you skipped it in the backlog Notes if you do).
5. **`/speckit.plan`** — must pass the Constitution Check gate. If a plan would violate Principle I, II, or IV, stop and fix the plan, don't proceed with a violating plan.
6. **`/speckit.tasks`** — atomic, dependency-ordered, one commit-sized unit each.
7. **`/speckit.taskstoissues`** — verify the git remote check passes, then create the issues. Prefix each created issue's title with `[NNN-<slug>]` for traceability back to the spec if the command doesn't already do so.
8. Update `specs/SPEC-KIT-BACKLOG.md`: mark the module `issued`, note the spec folder and (if easy to capture) the created issue numbers/range.
9. Move to the next module in the tier. At the end of a tier, post a short summary to the user (modules completed, spec folders, issue counts) and continue into the next tier without waiting unless the user interjects.

## Deliverables when this task is done

- `specs/SPEC-KIT-BACKLOG.md` fully populated and up to date.
- One `specs/NNN-<slug>/` (or `NNN-<slug>-audit/`) directory per module with `spec.md`, `plan.md`, `tasks.md`, and supporting artifacts (`research.md`, `data-model.md`, `contracts/`, `quickstart.md` as produced by `/speckit.plan`).
- GitHub issues created for every module's tasks.
- Updated `CLAUDE.md` and `AGENTS.md` per Step 1.
- No changes to any application code.
