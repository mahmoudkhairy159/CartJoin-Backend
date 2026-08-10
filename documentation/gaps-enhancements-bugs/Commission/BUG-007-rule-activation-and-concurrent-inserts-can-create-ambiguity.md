# [BUG] Rule activation and concurrent inserts can create ambiguity

**Module:** Commission
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Repositories/CommissionRuleRepository.php:65-88`
- `Modules/Commission/App/Services/CommissionRuleService.php:52-81`

**Related code:**
- `Modules/Commission/App/Services/CommissionRuleService.php:133-138`
- `Modules/Commission/App/Resolvers/CommissionRuleResolver.php:50-60`

**Related specs:**
- `specs/057-commission/spec.md:115-119`

## Description

The ambiguity guard locks existing active candidates, but an empty candidate set supplies no row to lock. Concurrent first inserts can both succeed. Inactive duplicates are ignored and activation performs no ambiguity check.

## Evidence

The nullable scope schema has no unique constraint. `activate()` directly updates status; the existing test explicitly expects deactivate/reactivate to work without testing a conflicting active peer.

## Expected behavior

At most one active rule may exist for a tenant/scope/priority, including concurrent creation, update, and activation.

## Actual behavior

Ambiguous active rules can exist; the resolver then throws and capture converts that failure into a skipped commission.

## Why it matters

A routine rule-management race or reactivation can halt revenue recognition for affected orders.

## Root cause

Candidate-row locking cannot serialize the empty-set case, and lifecycle activation bypasses the guard.

## Reproduction / Failure scenario

Create two inactive identical rules, then activate both. Both become active and the next resolution raises ambiguity.

## Suggested direction

Serialize writes on a stable tenant/scope key or advisory/guard row, validate every transition to active, and handle existing ambiguous data explicitly.

## Tests required

- Two-connection concurrent identical creates allow one winner.
- Conflicting inactive rule cannot activate.
- Scope/priority updates serialize with activation.

## Affected modules

- Order, Settings, and Tenant.

## Dependencies / Related findings

- `BUG-005-capture-failures-are-logged-and-permanently-acknowledged.md`

## Recommendation

Make active-rule uniqueness a serialized invariant.

## Acceptance criteria

- No create/update/activate race can leave two identical active candidates.
- Domain errors identify the conflicting rule without tenant leakage.
