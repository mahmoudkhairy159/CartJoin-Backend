# [Feature Name]

> **Status**: Draft | In Review | Approved
> **Phase**: [Phase number from ecommerce-roadmap.md]
> **Feature ID**: [NNN]

## Overview

[2–4 sentences. What the feature does, who benefits, and why it matters to the business. No implementation details.]

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| [Actor] | [auth:xxx] | [What they need from this feature] |

## User Stories

- As a **[actor]**, I want to **[action]** so that **[business outcome]**.

## Functional Requirements

### [Requirement Group]

**REQ-[NNN]-001**: [Requirement — written as an observable outcome, not a technical step]
- Acceptance: [How a non-technical person verifies this works]

## Success Criteria

[Each criterion must be measurable and technology-agnostic]

- [e.g. "A tenant admin can create and publish a product in under 2 minutes"]
- [e.g. "Customers from different tenants never see each other's data"]

## Tenant Isolation Rules

[State explicitly how this feature respects tenant boundaries]

- All [entity] records are scoped to a single tenant and invisible to others.
- [Any vendor-specific dual-scoping rules]

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| [Name] | [What it represents] | Yes / No |

## Edge Cases

- [What happens when ...]
- [What happens if ...]

## Assumptions

- [Reasonable default assumed; document so it can be challenged]

## Dependencies

- **Requires**: [Other feature specs that must be complete first]
- **Enables**: [What future features this unlocks]

## Out of Scope

- [Explicitly excluded — prevents scope creep]
