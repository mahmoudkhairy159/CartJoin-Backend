# [Feature Name]

> **Status**: Draft | In Review | Approved
> **Spec Type**: AUDIT | IMPLEMENT
> **Phase**: [Phase number from `documentation/ecommerce-roadmap.md`]
> **Feature ID**: [NNN]
> **Module**: [Modules/<Name>/]

## Overview

[2–4 sentences. What the feature does, who benefits, and why it matters to the business. No implementation details.]

## Problem / Current State

> **AUDIT specs only.** Describe what exists in `Modules/<Name>/` today — routes,
> controllers, services, migrations, tests. Summarize actual behavior before listing gaps.

[For IMPLEMENT specs: state that the module is scaffolded/missing and what business
capability is blocked without it.]

## Outcome

[What "done" looks like after this spec is implemented or audited. Measurable,
technology-agnostic where possible.]

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| [Actor] | [admin-api / tenant-api / vendor-api / user-api] | [What they can do] | [Own tenant / cross-tenant / dual-scoped] |

## User Stories

- As a **[actor]**, I want to **[action]** so that **[business outcome]**.

## Functional Requirements

### [Requirement Group]

**REQ-[NNN]-001**: [Requirement — observable outcome, not a technical step]
- Acceptance: [How a non-technical person verifies this works]

## Compliance Gaps

> **AUDIT specs only.** List each gap between current code and `documentation/`,
> the constitution (Principles I–VII), and reference-module conventions.
> Reference the doc file and principle for each gap.

| Gap | Source | Severity |
|---|---|---|
| [e.g. Missing vendor_acl.php] | constitution IV | High |

## Success Criteria

- [Measurable, technology-agnostic outcomes]
- [e.g. "Wrong-tenant access returns 404, not 403"]

## Tenant Isolation Rules

- All [entity] records are scoped to a single tenant and invisible to others.
- `tenant_id` comes from resolved context — never the request body.
- [Vendor dual-scoping rules if applicable]

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| [Name] | [What it represents] | Yes / No / Dual (vendor + tenant) |

## Reference Modules

> Modules whose patterns this feature should mirror. Read their code before planning.

- [e.g. `Pricing` — service/repository split, enum helpers, ACL config]
- [e.g. `Cart` — cross-module contract binding]

## Documentation Sources

> Read these before `/speckit.plan`. Constitution wins on engineering rules.

- `documentation/modules/[module-slug].md`
- `documentation/business-rules.md` (relevant sections)
- `documentation/api-reference.md` (relevant endpoints)
- `documentation/dependency-map.md` (upstream/downstream modules)
- [Planning docs, workflows, business-requirements as needed]

## Edge Cases

- [What happens when ...]

## Assumptions

- [Reasonable defaults; document so they can be challenged in `/speckit.clarify`]

## Dependencies

- **Requires**: [Other modules/specs that must be complete first]
- **Enables**: [What future features this unlocks]

## Out of Scope

- [Explicitly excluded — prevents scope creep]

## Clarifications

> Populated by `/speckit.clarify`. Do not plan until ambiguities here are resolved.

_(none yet)_
