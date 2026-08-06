# Research: MediaUpload

1. Core already owns presigned S3 URL generation and has four authenticated
   surfaces. MediaUpload must inject that contract and add quota gating before
   invocation.
2. The old MediaUpload document duplicates ImportExport's job tables. The
   central `media` registry is the only distinct responsibility and is the
   selected scope.
3. No image package is installed. GD is available as a project/runtime
   dependency, so re-encoding is used for metadata stripping and variants.
4. Vendor tenant resolution is already handled by the approved-workspace
   middleware and `ResolvesTenantContext`; MediaUpload consumes those resolved
   values and does not read tenant IDs from request bodies.
