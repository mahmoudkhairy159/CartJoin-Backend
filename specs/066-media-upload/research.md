# Research: MediaUpload Module Implementation

## R1 — Confirming the duplicate-ownership doc conflict

**Decision**: Treat the Business Feature Brief as authoritative; the main
section's job-tracking tables are a documentation error, not a second
requirement.

**Evidence**: `documentation/modules/media-upload.md`'s main section lists
`UploadSession`/`ImportJob`/`ImportRowError`/`ExportJob`.
`documentation/modules/import-export.md`'s own main section lists the
*identical* `ImportJob`/`ImportRowError`/`ExportJob` table schemas
(same columns, same indexes) as its own models. Two different module docs
cannot both correctly own the same physical tables.

**Rationale**: The Brief's content — a media registry — is unique to
MediaUpload and doesn't appear anywhere in ImportExport's doc. The
job-tracking tables, by contrast, are legitimately and consistently
described in ImportExport's own doc (067, next in this tier) with no
internal contradiction there. This strongly suggests MediaUpload's main
section is copy-paste bleed from ImportExport's planning material, not a
second real responsibility for MediaUpload itself.

**Alternatives considered**: Build both sets of tables in this spec, since
the doc technically lists them — rejected; this would either duplicate
ImportExport's own upcoming implementation or create two independent,
conflicting implementations of the same conceptual tables, a strictly worse
outcome than picking the one genuinely-MediaUpload-specific responsibility.

## R2 — Building on Core's PresignedUploadService, not duplicating it

**Decision**: `MediaService` calls Core's existing
`PresignedUploadService::generateSingle()`/`generateBatch()` directly (a
real, hard dependency) rather than reimplementing S3 presigning.

**Evidence**: `Modules/Core/App/Services/PresignedUpload/PresignedUploadService.php`
is real, already-shipped code with a `ModelRegistry` directory-mapping
mechanism.

**Rationale**: Matches this rollout's established "genuinely-real producer
= hard dependency" rule (mirrors OrderReturn's 053 consumption of
Inventory). Reimplementing presigned-URL generation would duplicate working
infrastructure and risk drift between two S3-key-generation strategies.

## R3 — MIME sniffing, never trusting extension/client-declared type

**Decision**: `registerUpload()` verifies the actual uploaded file's content
type server-side (`finfo`-backed detection reading real file bytes), never
trusting the client-supplied `Content-Type` header or the file's extension.

**Rationale**: Directly matches the doc's own MVP acceptance criterion
("MIME sniffed server-side (not extension-trusted)") and its own listed
risk ("malicious file upload (sniff + re-encode images)").

## R4 — Quota checked before presigning, not after upload

**Decision**: `checkQuota()` runs before Core's `PresignedUploadService` is
even called — a client whose upload would exceed quota never receives a
presigned URL at all.

**Rationale**: Checking quota only after the client has already uploaded a
file to S3 wastes storage/bandwidth for a request that will be rejected
anyway, and matches the doc's own explicit wording: "per-tenant quota
enforced at presign time."

## R5 — Image variant format (no next-gen conversion in MVP)

**Decision**: Variants (thumb/medium/large) are generated in the source
image's own format; no WebP/AVIF conversion.

**Rationale**: Per the doc's own listed open decision, deferring next-gen
format conversion is the smaller, faster-to-ship option — adding format
conversion now would require picking and validating a conversion library
and browser-compatibility fallback strategy, a larger scope than this
gap-closing spec needs to resolve.
