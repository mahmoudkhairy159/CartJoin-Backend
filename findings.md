# Implementation findings

- Backend starts on master with unrelated untracked bun.lock; preserve it.
- Existing User has BelongsToCurrentTenant, and user auth credentials include tenant_id. A safe centralization needs every consumer reviewed; removing one scope is insufficient.
- Historical memory files lag live code. Live code includes phone-first and guest checkout changes from 17 November 2026.
- Docs repository has 226 bilingual pages and reviewed roadmap; existing guest checkout updates/screenshots are included in the requested publication.
