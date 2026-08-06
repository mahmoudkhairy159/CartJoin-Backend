# Quickstart: MediaUpload

1. Authenticate against a tenant/vendor/user guard.
2. Call the MediaUpload `media/presign` route with a byte count. A request over
   quota must fail before Core's presigned service is called.
3. PUT the bytes to the returned Core URL, then call `media/register` with the
   returned S3 key. A valid image is pending immediately and ready after the
   queued job; a non-image is ready without variants.
4. Call tenant quota/list or delete routes. Vendor requests must include the
   approved `X-Tenant-ID` workspace and cannot see another vendor's rows.
5. Dispatch the sweep job in a controlled environment to verify only old,
   unattached pending rows are removed.

Tests are intentionally not run by the implementation agent unless separately
authorized by the repository owner.
