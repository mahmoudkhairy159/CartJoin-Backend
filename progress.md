# Progress

## 17 November 2026
- Read current backend governance, memory, User/Auth documentation and docs diff.
- Docs check and whitespace check pass. Remote docs main matches local published base.
- User authorized focused backend tests and relevant regression suites.
- Starting source audit before central customer migration.

- Published docs e798aee to origin/master as requested; original main publication also preserved.
- Added foundation audit, tenant relationship migration/model/service/repository and origin immutability. Initial 18 tests pass; added API/global restriction tests bring focused total to 20 passing.
- User/Auth regression baseline: 86 passed, 227 assertions. Current code now has 20 foundation tests; this replaces the earlier 18-test class run.
- All four frontend TypeScript checks pass. Focused suites: admin 177, tenant 85, vendor 86, storefront 2 tests pass.
- Admin edit-origin safeguard added; new component assertion initially omitted existing HttpContext third parameter, corrected assertion and rechecking.
- Existing environment edits, bun.lock and guest-build.log belong to other work and are excluded from staging. Other work also generated guest confirmation screenshots; do not assume ownership.

- Real configured MySQL audit unavailable at 127.0.0.1:3306 (connection refused); no readiness conclusion or working DB mutation. Adding sanitized exit-2 machine-readable failure handling and a regression test.
- Admin edit component suite passes after correction: 18 tests.

- MySQL restored on 3306. Reviewed pending migrations; prechecked staff phone collisions (none). Applied six pending migrations without reset/reseed. Live MySQL identity audit: four customer accounts, zero data blockers, authorization cutover still false. Preview SQLite data preflight also clean.
- Expanded foundation suite: 21 passed / 53 assertions, including sanitized database failure. Six tenancy architecture/scoping/financial checks pass / 12,262 assertions.
- Admin development build succeeds. Browser confirms store picker disabled with actual EN/AR text; captured both languages in docs. Tenant customer list, vendor orders and tenant storefront shop smoke checks pass with no captured console errors. Original admin English preference restored.

- Implemented central identity cutover across auth/context/schema, tenant CRM, local defaults, notifications, reporting/groups/imports/exports and verified cross-store guest claims. MySQL and preview SQLite migrated without reset/reseed. Four registered candidates/zero audit blockers.
- Broad regression280pass/one acquisition timestamp failure; fixed forceFill handling and focused regression passes. Added merchant-local edit/delete and global guest claim checks:24pass/72assertions. Final tenant/financial boundary run ongoing.
- Admin customer frontend61tests pass; tenant build passes; affected TypeScript checks pass. Four EN/AR screenshots captured. Updated bilingual customer/roadmap guides.

- Final boundary suite34pass/12,398assertions; legacy CrossModuleIsolation fixture lacked required payable_total and failed before scope assertions. Fixed fixture, rerun passes6assertions. Source policy still under active review; not full roadmap completion.
