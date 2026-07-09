# Phase 0 Research: Core Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain in the Technical Context — this is an audit of existing, working code, not a greenfield feature, so there is no technology selection to research. This document instead records the pattern research used to shape each fix.

## Decision: CoreConfigService follows the Color/Tag Service pattern, not a new pattern

- **Rationale**: `ColorService`/`TagService` extend `BaseService` and inject their Repository, exposing CRUD through a thin interface. `CoreConfigService` should do the same — wrap `CoreConfigRepository::getConfigs()`/`updateConfigs()` — rather than inventing a different shape for "settings-like" services.
- **Alternatives considered**: A static config-accessor helper (rejected — violates Principle II's Controller→ServiceInterface→Service→Repository→Model layering, and doesn't support DI-based testing per Principle VII).

## Decision: `uploads.generate` as a dedicated permission key

- **Rationale**: Constitution Principle IV requires `{resource-key}.{action}` keys per module ACL. Presigned uploads aren't tied to one entity (colors, tags, products all use the same upload endpoint), so a dedicated `uploads` resource key is more correct than borrowing e.g. `colors.create`.
- **Alternatives considered**: Reusing the permission of whatever entity the upload is "for" (rejected — the endpoint has no entity context at generation time; it's a generic pre-upload step, so a generic permission is the honest model).

## Decision: Remove user-api guest access to presigned uploads

- **Rationale**: see spec.md Clarifications — presigned URLs grant real write access to storage and have a cost; every other module's upload-adjacent action requires authentication. Resolved during `/speckit.clarify`.
- **Alternatives considered**: Keep guest access but rate-limit it (rejected as unnecessarily complex for a gap that has a simpler fix — just require auth, consistent with the rest of the platform).

## Decision: `CoreConfigRepository` extends `CustomBaseRepository`

- **Rationale**: Every other Core repository (`ColorRepository`, `TagRepository`) extends the project's `CustomBaseRepository` (itself extending Prettus `BaseRepository`), which provides shared file-upload/query helpers. `CoreConfigRepository` extending the raw Prettus class is an inconsistency, not a deliberate design choice — no functional reason found for the divergence during audit.
- **Alternatives considered**: Leave as-is and only add the Service layer on top (rejected — would leave a silent inconsistency that could resurface as a bug if someone assumes `CustomBaseRepository` behavior is present).

## Decision: `WeekDay` enum gains standard helpers without touching existing custom methods

- **Rationale**: Constitution Principle III's convention requires the standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`) alongside `label()`. `WeekDay` already has `label()`, `options()`, `fromCarbonDayOfWeek()` — those stay; the standard set is additive.
- **Alternatives considered**: Replace `options()` with `toArray()` (rejected — `options()` has a different, Carbon-specific shape used by existing callers; removing it would be a behavior change outside this audit's scope).

## Decision: Colors admin show-route — add the route

- **Rationale**: Every other admin entity in Core (Tags) has a full CRUD set including `show`. The absence for Colors has no documented rationale in `documentation/modules/core.md` and no code comment explaining it — treated as an oversight, not a deliberate omission, so the fix is to add the missing route rather than merely document its absence.
- **Alternatives considered**: Document as intentional (rejected — no evidence found during audit that Colors show was deliberately excluded; adding it is lower-risk and matches sibling-entity parity).
