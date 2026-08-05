# Specification Quality Checklist: Commission Module — Implementation

**Purpose**: Validate specification completeness and quality before proceeding to planning
**Created**: 2026-07-10 · **Re-planned**: 2026-08-05
**Feature**: [spec.md](../spec.md)

## Content Quality

- [x] No implementation details leaked into requirements (class and column names appear only where they *are* the contract — the shipped `commission.refund-clawback` port, the existing frozen snapshot columns — because a spec that omitted them would be unimplementable without re-deriving them)
- [x] Focused on user value and business needs
- [x] Written for a reader who has not read the code
- [x] All mandatory sections completed

## Requirement Completeness

- [x] No `[NEEDS CLARIFICATION]` markers remain
- [x] Requirements are testable and unambiguous — 23 requirements, each with acceptance criteria
- [x] Success criteria are measurable
- [x] All acceptance scenarios are defined and mapped in quickstart.md
- [x] Edge cases identified (zero-rate vendor, zero base, fixed-over-base, deleted product, multi-vendor refund, double settle, rounding remainder, rule change mid-flight, currency mismatch)
- [x] Scope is clearly bounded, with an explicit Out of Scope section
- [x] Dependencies and assumptions identified, each traced to a verified file

## Grounding (added for this re-plan)

- [x] Every claim about the repository was verified against the code on 2026-08-05, not against documentation
- [x] Every conflict between `prompt.md` and the repository is listed with its resolution (Schema conflicts table in spec.md)
- [x] The integration contract with the shipped `Modules/Refund` is quoted from the shipped source, not assumed
- [x] The capture event chain is traced end to end (`PaymentSucceeded` → listener → `confirmOrder()` → `OrderConfirmed`), including the fact that the event fires **inside** a transaction — which changes the listener's required configuration
- [x] Schema changes are justified per column, and none touches another module's table
- [x] Constraints that the database can enforce are enforced there; the one that cannot (rule ambiguity over nullable scope columns) is documented with the reason and given a concurrency test

## Feature Readiness

- [x] All functional requirements have clear acceptance criteria
- [x] User scenarios cover primary flows across all three actor surfaces
- [x] Feature meets the measurable outcomes in Success Criteria
- [x] Test matrix from `prompt.md` (rule resolution, calculation, capture, refunds/returns, authorization, settlement integrity) is fully represented in tasks.md

## Open items (deliberate, not blocking)

These are recorded in spec.md's **Open Business Decisions**, each behind a
policy value that can change without touching the commission domain:

1. Commission on shipping (default: excluded)
2. Tax treatment (default: exclusive; `inherit` available)
3. Tenant-wide rule vs. vendor contract precedence (implemented per `prompt.md`; flagged for product review)
4. Order-level coupon discount is not line-allocated anywhere upstream
5. Whether a `correction` adjustment may exceed the original commission (implemented: yes for `correction`/`manual`, no for `refund`/`return`)

## Notes

- This checklist covers the **2026-08-05 re-plan**, which reverses the 2026-07-10 Clarification that dropped product-level rules. The reversal is recorded in spec.md § Clarifications with its rationale (the schema gap it rested on is closable by a Commission-owned migration, and the "no dependencies exist yet" premise is obsolete now that Order/Payment/Refund have shipped).
- GitHub issues **#843–#875** predate this re-plan and are superseded in scope. `/speckit.taskstoissues` must be re-run for T001–T074 before implementation; see tasks.md § Re-issue note.
- `/speckit.implement` remains human-only per `CLAUDE.md`. No application code was written or modified while producing this spec set.
