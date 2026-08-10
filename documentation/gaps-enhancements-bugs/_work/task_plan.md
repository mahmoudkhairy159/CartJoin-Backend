# Task Plan: Module-by-Module Gaps, Bugs, and Enhancements Audit

## Goal

Complete the evidence-backed audit defined in `documentation/Goal_Build_a_Module-by-Module_Gaps_Bugs_and_Enhancements_Audit.md` for every live module, with all output confined to `documentation/gaps-enhancements-bugs/` and no production-code changes.

## Current Phase

Phase 3

## Phases

### Phase 1: Grounding and inventory

- [x] Reconcile live modules with the stated 50-module inventory and `modules_statuses.json`
- [x] Read the constitution, required architecture/business/tenancy documentation, backlog, and tenancy-adoption spec
- [x] Inspect shared auth, tenant-context, response, scope, permission, package, and PHPUnit configuration
- [x] Record authoritative baselines and audit coverage matrix
- **Status:** complete

### Phase 2: Tenancy and identity modules

- [x] Audit Tenant
- [x] Audit TenantAdmin
- [x] Audit Vendor
- [x] Audit VendorAdmin
- [x] Audit User
- [x] Audit Admin
- [x] Audit Auth
- [x] Audit Core
- [x] Complete each module README and verified finding files before moving on
- **Status:** complete

### Phase 3: Money modules

- [x] Audit Payment
- [x] Audit Refund
- [x] Audit Wallet
- [x] Audit Commission
- [ ] Audit SettlementPayout (current), GiftCard, Loyalty, Pricing, PriceList, Tax, and Currency
- [ ] Trace monetary invariants, atomicity, concurrency, idempotency, and state transitions
- **Status:** in_progress

### Phase 4: Commerce-flow modules

- [ ] Audit Cart, Order, OrderReturn, Inventory, Shipping, ShippingProvider, Coupon, Promotion, and FlashSale
- [ ] Trace checkout, order, cancellation/refund, and settlement workflows end to end
- **Status:** pending

### Phase 5: Catalog and content modules

- [ ] Audit Product, Category, Brand, Search, Storefront, Seo, Cms, Banner, Review, Wishlist, and RecommendationEngine
- [ ] Trace vendor-to-publish catalog workflow and customer-facing access boundaries
- **Status:** pending

### Phase 6: Platform operations modules

- [ ] Audit Webhook, Notification, Reports, Dashboard, AuditLog, Settings, Area, SupportTicket, ContactMessage, Faqs, and BaseModule
- [ ] Verify queue, cache, export/import, operational, and support boundaries
- **Status:** pending

### Phase 7: Consolidation and final verification

- [ ] Re-read every issue, verify paths/lines/links, merge duplicates, and normalize classification
- [ ] Ensure every live module has an auditable README
- [ ] Generate root statistics from actual finding files
- [ ] Verify tenancy, vendor-tenant, vendor-admin, guard boundaries, and cross-module workflows are explicitly covered
- [ ] Run only the permitted final `git status` and `git diff --stat` checks
- [ ] Confirm every task-created change is confined to the audit folder
- **Status:** pending

## Key Questions

1. Which documented requirements are still unresolved in live code after accounting for existing specs and protections elsewhere?
2. Which concrete defects create security, tenant-isolation, monetary, data-integrity, workflow, API, performance, or test-execution risk?
3. Can every finding be supported by a complete execution-path trace and real file/line evidence?
4. Are all live module test directories registered in `phpunit.xml`?

## Decisions Made

| Decision | Rationale |
|----------|-----------|
| Keep planning files in `documentation/gaps-enhancements-bugs/_work/` | The audit brief permits writes only inside the audit folder, overriding the skill template's default root location. |
| Do not run PHPUnit, migrations, seeders, Spec-Kit implementation/convergence, or GitHub issue creation | Explicit audit constraints. |
| Finish module artifacts in the prescribed risk order | Leaves useful, self-contained output even if work spans multiple sessions. |
| Prefer fewer high-confidence findings | The brief explicitly prioritizes verified findings over speculative volume. |

## Errors Encountered

| Error | Attempt | Resolution |
|-------|---------|------------|
| Initial combined read was truncated | 1 | Re-read the goal in targeted line ranges and read templates separately. |
| `rg` rejected `Modules/*/App/Providers` on Windows | 1 | Use explicit roots with `--glob` filters for future repository-wide searches. |
| Planning-file patch context mismatch | 2 | Re-read current files and split the update into small, file-specific patches. |
| Broad Tenant evidence command timed out | 1 | Narrowed the search roots to Tenant and the two relevant specs. |
| Tenant issue path validation found a stale Settings service path | 1 | Replaced it with the existing `TenantSettingService.php` path. |
| Broad TenantAdmin inventory output was truncated | 1 | Switched to separate inventory, specification, and focused code-path reads. |
| A focused TenantAdmin `rg` reused a Windows-incompatible `*.php` path | 1 | Read both job files explicitly with numbered line ranges. |
| First TenantAdmin validation script had an unmatched PowerShell brace | 1 | Re-ran it as a readable multiline script. |
| First line-range validator interpolated `$path:` ambiguously | 1 | Used PowerShell's format operator and re-ran successfully. |
| Combined TenantAdmin progress patch had stale context | 1 | Re-read exact anchors and split the bookkeeping update by file. |
| Broad Vendor exact-line scan output was truncated | 1 | Re-ran the evidence collection in small, finding-specific groups before authoring artifacts. |
| Combined planning-state read was truncated after compaction | 1 | Retained the complete task-plan portion and switched back to narrow file reads. |
| Vendor evidence read referenced a stale user-address resource path | 1 | Located the live Admin resource reused by the user controller and cited that real path. |
| Vendor transition evidence read referenced a nonexistent test filename | 1 | Located the live state-machine and event test files and used those as coverage evidence. |
| Vendor authorization evidence read referenced an obsolete permission middleware filename | 1 | Located and read `Modules/Admin/App/Http/Middleware/CheckPermission.php`. |
| Vendor artifact line validator found one out-of-bounds controller range | 1 | Corrected the citation from line 208 to the file's real final line 204. |
| Broad VendorAdmin ownership/auth search output was truncated | 1 | Replaced it with narrow reads of the actor model, seeders, auth service, requests, import pipeline, ACLs, and migrations. |
| Broad User controller and import reads were truncated | 1 | Re-read every candidate path in narrow, numbered ranges; no finding relies on the truncated output. |
| User documentation range helper produced malformed singleton ranges | 1 | Re-ran the two affected workflow files with a simple numbered read. |
| Repository-wide `setFcmToken` search timed out | 1 | Restricted the retry to `app/` and `Modules/`, which proved the User repository has no implementation. |
| Queue-documentation range helper repeated the singleton-range type error | 1 | Re-ran constitution, architecture, and AI-context ranges with explicit numeric loops. |
| Admin platform-BRS range helper repeated the singleton-range type error | 1 | Re-read the platform-admin requirements with a direct numbered loop. |
| Broad Admin evidence read was truncated | 1 | Re-read requests, services, jobs, import concerns, routes, migrations, seeders, and tests in narrow numbered groups. |
| Auth request inspection referenced the stale missing User reset-request path | 1 | Confirmed the path truly does not exist and filed the resulting runtime type-contract defect using the live Auth request path. |
| First Auth artifact validator compressed `foreach` syntax incorrectly | 1 | Re-ran the same checks as a readable multiline PowerShell script; all validations passed. |
| Broad Core config search output was truncated | 1 | Retained only the visible path/index leads and switched to narrow registry, migration, and caller reads before classification. |
| Broad Core history search output was truncated | 1 | Used only the short Core-specific backlog/AUDIT-REPORT lines and ignored the truncated unrelated module history. |
| Core S3 configuration search used a Windows-incompatible `docker-compose*.yml` path | 1 | Kept the successful `filesystems.php`/`.env.example` evidence and will use `--glob` or explicit files if deployment configuration needs further review. |
| Core template read referenced a stale Tenant finding filename | 1 | Used the successfully read Auth finding/README as the artifact template and will locate real files before any additional examples. |
| First Core artifact validator attempted to read an empty pipeline input | 1 | Re-ran the validator as a direct multiline PowerShell command. |
| Second Core validator treated bare related-finding filenames as repository-root paths | 1 | Resolved bare `.md` citations relative to the finding directory. |
| Third Core validator also resolved root `AGENTS.md` as a relative finding | 1 | Special-cased repository-root control files; the complete validator then passed. |
| Full Payment module documentation read was truncated | 1 | Re-read the missing middle ranges explicitly; retained only fully visible sections. |
| Payment reconciliation patches used stale working-file anchors | 2 | Re-read exact tails, split the bookkeeping by file, and applied only against live anchors. |
| Full 868-line PaymentService read was truncated | 1 | Retained only fully visible ranges and will re-read omitted/mangled middle sections narrowly before relying on them. |
| Broad Payment consumer/scheduler search was truncated | 1 | Retained only path/line leads and will re-read each relevant Order/Refund/scheduler/test range narrowly. |
| Broad event-listener registration search was truncated | 1 | Replaced with exact Laravel provider and cached-event-map reads; no finding relies on truncated output. |
| Broad Payment business-requirements search was truncated | 1 | Re-read exact API reference, payment rules, and relevant actor BRS ranges before using them. |
| Broad Payment event/proof consumer search was truncated | 1 | Re-read exact workflow/routes/service evidence and used a bounded proof-code scan. |
| Payment artifact-template read referenced a stale Core filename | 1 | Used the valid Core artifact plus the canonical goal format; no output depends on the missing stale name. |
| First Payment validator interpolated `$field:` as an invalid PowerShell variable reference | 1 | Rewrote the metadata pattern with the format operator before rerunning validation. |
| Second Payment validator imposed long-form category/status values and a table-shaped summary not used by the canonical artifacts | 1 | Compared against the validated Core format and revised the validator to accept lowercase category codes, `open`, and the prose summary line; retained its one genuine out-of-range citation result. |
| Payment template comparison referenced a nonexistent Core API filename | 1 | Used the successfully read Core README and the live Payment issue format; no validation depends on the stale example path. |
| Initial Refund inventory/documentation search output was truncated | 1 | Retained the complete live file inventory and backlog/core requirement lines, then switched to narrow source/spec/documentation reads before classification. |
| Refund cross-module read referenced a stale OrderReturn resource path | 1 | Located the live `Resources/Tenant/OrderReturn/` tree with `rg --files`; no Refund finding relies on the missing path. |
| GiftCard refund search exited 1 after the documentation matches because the requested test-root casing/path produced no matches | 1 | Retained the successful spec/documentation evidence and will locate live GiftCard tests with `rg --files` before citing test coverage. |
| First live GiftCard test search exited 1 after listing files because the second grep found no refund-integration matches | 1 | Read the discovered `GiftCardRestorationTest.php` directly; it contains only a bounded direct-restoration test and no Refund integration coverage. |
| First Refund validator wrapper failed on a literal Markdown backtick in JavaScript | 1 | Replaced the literal delimiter with `[char]96`; the validator then executed normally. |
| Second Refund validator assumed citation metadata must be inline and exposed one stale user-route filename | 1 | Updated the validator to accept the established multiline metadata format and corrected `api.php` to the live `user-api.php`. |
| Broad Wallet migration constraint scan was truncated | 1 | Retained only fully visible lines as leads and switched to narrow reads of each authoritative corrective/workflow migration before classification. |
| Wallet-to-Order listener search included a nonexistent `Modules/Order/App/Listeners` directory | 1 | Kept the valid `OrderService` matches and direct numbered read; no finding relies on the missing directory. |
| Payment listener registration search used a Windows-incompatible wildcard path | 1 | Retained the successfully read listener and cached-event matches; future provider scans use `rg --files` or explicit paths. |
| Broad Wallet event/notification usage scan timed out after returning partial results | 1 | Retained the complete direct provider/listener/notification reads, then reran bounded searches only for the named event, notification, and export-retention symbols. |
| Wallet exception-handler search exited 1 after successfully reading exception classes because no renderer/handler matches exist | 1 | Treated the bounded absence as evidence and will verify `bootstrap/app.php` directly before filing the HTTP-semantics finding. |
| Queue-tenancy inspection referenced a nonexistent custom `CurrentTenantScope.php` | 1 | Read the actual `BelongsToCurrentTenant` composition and Laravel model-restoration path; next check targets stancl's real `BelongsToTenant` implementation. |
| Wallet route/Postman-builder scan used a Windows-incompatible wildcard | 1 | Retained the direct RouteServiceProvider/module/test output and will inspect builder files through explicit paths only if needed. |
| Tenant ACL merge scan repeated a Windows-incompatible module wildcard | 1 | Switched to `--glob` against the Modules root and direct middleware reads. |
| Narrow Tenant ACL follow-up output was truncated after combining middleware and provider scans | 1 | Discarded the truncated result and will read only the exact middleware and Wallet provider files in separate bounded commands. |
| Wallet checkpoint read exited 1 because the not-yet-created output directory was included | 1 | Retained the successful working-file tails; future existence checks use `Test-Path` without making a missing planned directory an error. |
| Wallet format comparison referenced a guessed Refund BUG-001 filename | 1 | Used the successfully listed canonical filename and discarded only the stale guessed-path read. |
| Wallet financial-range read referenced a stale `DTOs/SuccessfulWalletRefundData.php` path | 1 | Retained the successful service/listener ranges and located the live DTO with `rg --files` before citing it. |
| Wallet schema evidence batch guessed three migration timestamps incorrectly | 1 | Retained the successful payment migration/spec ranges and located exact migration filenames with `rg --files`. |
| Wallet request/tenancy batch guessed two request paths and the `TenantAwareJob` location | 1 | Retained all successful model/audit/provider/config reads and located the three live files by basename. |
| Exact basename search found none of the three guessed request/tenancy filenames | 1 | Switched to listing the Wallet request tree and searching for the `trait TenantAwareJob` declaration by symbol. |
| First Wallet artifact validator used invalid PowerShell interpolation and the unsupported null-coalescing operator | 1 | Rewrote the diagnostic with the format operator and explicit hashtable initialization before rerunning the same checks. |
| Second Wallet validator found five overlong citation ranges in event/notification and test findings | 1 | Corrected each citation to the live file's exact final line, then reran the full validator. |
| Combined Commission module-doc/spec read was truncated | 1 | Retained the complete inventory and file-size/status output, discarded omitted spec text, and switched to requirement-specific numbered ranges. |
| Commission export/query batch timed out before returning output | 1 | No evidence was retained; split exact job/query reads from the bounded usage search. |
| Commission-to-SettlementPayout read guessed two stale service/migration paths | 1 | Retained the successful generation-service/model ranges, discarded missing paths, and will locate exact files before any later citation. |
| Combined Commission migrations/controllers/documentation scan was truncated | 1 | Retained the complete migration output, discarded the truncated controller/documentation portion, and split later evidence reads by exact file or bounded search. |
| Parallel Commission controller/settlement/action read was truncated | 1 | Retained only complete controller and export/rule-service sections; all truncated action and settlement evidence is being re-read from exact files or narrow line ranges. |
| Commission mutation search treated a leading `->` pattern as an rg flag | 1 | Re-ran the bounded search with `rg --` so the pattern is parsed literally. |
| Parallel Commission request/event/spec/Postman batch failed on spaced Postman paths | 1 | No batch output was retained; rerunning source/spec reads separately and searching the Postman directory with `--glob` filters. |
| Combined Commission completion bookkeeping patch used a stale multi-file anchor | 1 | No bookkeeping changes were applied; re-read exact sections and split the update into small file-specific patches. |
| Initial SettlementPayout inventory/module-doc/spec read was truncated | 1 | Retained the complete inventory/status output and visible requirement leads, discarded omitted prose, and switched to narrow source/spec reads before classification. |
| Settlement semantic search used a Windows-incompatible `Feature*` path and nonexistent module README | 1 | Retained successful spec/module/BRS matches, located the live baseline by file inventory, and discarded only failed paths. |

## Notes

- Before filing a finding, trace route through middleware, request, controller, service, repository, model/query, async work, resource, DB constraints, tests, docs, and relevant specs.
- Do not restate the known global missing tenant-scope issue from `specs/077-stancl-tenancy-adoption`.
- Record discoveries in `_work/findings.md` and actions in `_work/progress.md` throughout the audit.
