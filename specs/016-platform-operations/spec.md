# Platform Operations

> **Status**: Draft
> **Phase**: 13
> **Feature ID**: 016

## Overview

Platform Operations covers the operational infrastructure that supports the entire platform's health, auditability, and extensibility. It includes a comprehensive Audit Log capturing all significant data changes by any actor, tenant-configured outbound Webhooks that notify external systems of business events, a centralized Media Library with deduplication and CDN delivery, an asynchronous Import/Export framework for bulk data processing, Marketplace Operations tools for Platform Admins to manage vendor disputes and bulk approvals, and optional Subscription Orders for recurring billing with automatic renewal.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | View cross-tenant audit trails, manage vendor disputes, monitor operational health |
| Tenant Admin | auth:tenant-admin | View their tenant's audit log, configure outbound webhooks, manage media, run imports and exports |
| Vendor Admin | auth:vendor | View audit events for their vendor's actions on the current tenant |

## User Stories

- As a **Platform Admin**, I want to see a full audit trail of who changed what across the platform so that I can investigate incidents and disputes.
- As a **Tenant Admin**, I want to configure a webhook so that my external system receives a notification whenever an order is placed.
- As a **Tenant Admin**, I want to upload product images once and reuse them across multiple products so that I save storage and keep my catalog consistent.
- As a **Tenant Admin**, I want to import my entire product catalog from a spreadsheet in the background so that my store is ready quickly without timing out.
- As a **Platform Admin**, I want to review and resolve vendor disputes from a central queue so that I do not need to log into each tenant separately.
- As a **Customer**, I want to be billed automatically each month for my subscription product so that I never miss a renewal.

## Functional Requirements

### Audit Log

**REQ-016-001**: The system automatically records an audit log entry for every significant data change, capturing: the entity changed, the event type (created, updated, deleted), the actor (their guard type and ID), a snapshot of changed fields (before and after values), the IP address, and the timestamp.
- Acceptance: A Tenant Admin updates a product price from $50 to $45; an audit log entry records the product ID, the "updated" event, the Tenant Admin's identity, the before value ($50) and after value ($45), and the request timestamp.

**REQ-016-002**: Audit events are captured for at minimum: authentication events, role and permission changes, tenant settings changes, vendor approval and suspension events, product publication, order status transitions, refund initiations, payout records, and manual inventory adjustments.
- Acceptance: A Platform Admin reviewing the audit log can see a complete history of who approved a vendor, what order status changes happened on an order, and who initiated a refund.

**REQ-016-003**: Platform Admins can search and filter the audit log across all tenants by entity type, entity ID, actor, date range, and event type.
- Acceptance: A Platform Admin filters for all "refund" events in the past 30 days across all tenants and sees a paginated list of matching audit entries.

**REQ-016-004**: Tenant Admins can search and filter the audit log for their own tenant only.
- Acceptance: A Tenant Admin viewing the audit log sees only entries for their tenant; audit entries from other tenants are never returned.

**REQ-016-005**: Audit log entries are immutable. No actor can modify or delete an audit log entry through any API.
- Acceptance: There is no audit log deletion endpoint; attempting to call one returns a 404 or 405 response.

**REQ-016-006**: Tenant Admins can export their audit log for a specified date range to a file for compliance archival.
- Acceptance: A Tenant Admin exports the last 12 months of audit events; a download link is provided after the export is generated in the background.

**REQ-016-007**: Audit logs are retained for a configurable minimum period (default two years). Logs older than the retention period are archived to cold storage before being purged from the primary database.
- Acceptance: A Platform Admin configuring a one-year retention period sees logs older than one year no longer appear in the search interface after the monthly purge job runs; the Platform Admin can still request archived logs through a separate process.

### Outbound Webhooks

**REQ-016-008**: Tenant Admins can configure one or more outbound webhook endpoints, specifying the destination URL, a secret signing key, and which business events trigger the webhook.
- Acceptance: A Tenant Admin configures a webhook for `order.placed` events at `https://myerp.example.com/webhook`; placing a new order triggers a POST request to that URL.

**REQ-016-009**: Supported outbound events include at minimum: `order.placed`, `order.confirmed`, `order.status_changed`, `order.cancelled`, `order.delivered`, `payment.succeeded`, `payment.failed`, `payment.refunded`, `shipment.dispatched`, `shipment.delivered`, `inventory.low_stock`, `review.published`, `return.approved`, and `return.refunded`.
- Acceptance: A Tenant Admin selecting `shipment.delivered` receives webhook notifications at their endpoint every time a shipment is marked delivered.

**REQ-016-010**: Outbound webhook payloads are signed with an HMAC using the tenant's configured secret key. Receiving systems can verify the signature to confirm authenticity.
- Acceptance: The webhook delivery includes a signature header; a receiving system recalculating the signature using the shared secret can verify the payload has not been tampered with.

**REQ-016-011**: Failed webhook deliveries are retried up to three times with exponential backoff. Deliveries that fail all three attempts are marked "failed" and the Tenant Admin is notified.
- Acceptance: A webhook delivery fails due to the receiving server returning a 500 error; two automatic retries follow (at one minute and four minutes); after the third failure the delivery status shows "failed" and the Tenant Admin sees a notification.

**REQ-016-012**: Tenant Admins can view the delivery history for each webhook configuration, including the status, HTTP response code, and payload for each attempt.
- Acceptance: A Tenant Admin opens their webhook delivery log and sees every recent delivery attempt with its timestamp, status, and response code; they can view the full payload sent for any attempt.

**REQ-016-013**: Tenant Admins can manually retry a failed webhook delivery.
- Acceptance: A Tenant Admin clicks "Retry" on a failed delivery; a new delivery attempt is dispatched immediately.

**REQ-016-014**: Tenant Admins can send a test payload to verify that a new webhook endpoint is correctly configured and receiving requests.
- Acceptance: A Tenant Admin clicks "Send Test" on a new webhook configuration; a test payload is sent to the configured URL and the Tenant Admin sees whether the delivery succeeded.

### Media Library

**REQ-016-015**: Tenant Admins and Vendor Admins can upload media files to a centralized library. Each uploaded file is assigned a unique reference and stored with its metadata (file name, size, type, dimensions for images).
- Acceptance: A Tenant Admin uploads a product image; the image appears in the media library with its file name, size, and dimensions. The same image can be selected when editing multiple products.

**REQ-016-016**: Duplicate uploads (identical file content) are detected and linked to the existing file rather than storing a second copy.
- Acceptance: A Tenant Admin uploads the same product image twice; only one copy is stored in the underlying storage system, but the media library shows one entry that is usable across products.

**REQ-016-017**: Media files are served through a CDN with secure, signed URLs for private media. Public product images are served directly through the CDN.
- Acceptance: A product image URL provided in an API response loads quickly from a CDN endpoint. A private internal document URL is served via a time-limited signed URL that expires after one hour.

**REQ-016-018**: When a media item is used by at least one product, category, or other entity, it cannot be deleted. The Tenant Admin is shown a list of entities using the file before deletion is allowed.
- Acceptance: A Tenant Admin attempts to delete an image; the system returns a list of three products using that image and prevents deletion until all references are removed.

**REQ-016-019**: Uploaded images are processed in the background: thumbnails and medium-sized variants are generated, and the original is optionally converted to a more efficient format.
- Acceptance: After uploading a large product image, the API later returns three versions of the image (thumbnail, medium, and original) available for different use cases.

**REQ-016-020**: Uploaded files are scanned for malware. Files failing the scan are rejected and not stored.
- Acceptance: An upload of a file containing a malware signature is rejected with an error message; no file is stored and the uploader is informed.

### Import/Export

**REQ-016-021**: Tenant Admins can initiate bulk imports for products, inventory adjustments, and customers from structured files. Imports are processed in the background for large files.
- Acceptance: A Tenant Admin uploads a 10,000-row product CSV; the import runs in the background with progress updates. On completion, the admin receives a summary showing successful rows and any rows that failed validation with the reason.

**REQ-016-022**: Each import row is validated individually with tenant-aware rules (unique SKU per tenant, valid category IDs for the tenant). Rows failing validation are recorded as errors without stopping the rest of the import.
- Acceptance: An import of 1,000 products where 50 have duplicate SKUs imports 950 products successfully and produces an error report identifying the 50 failed rows.

**REQ-016-023**: Tenant Admins can initiate bulk exports for orders, products, inventory, and customers. Exports are generated in the background and delivered via a time-limited download link.
- Acceptance: A Tenant Admin requests an export of all orders from the last six months; within a few minutes, they receive a notification with a download link that expires in 24 hours.

**REQ-016-024**: The status of all background import and export jobs is visible to the initiating Tenant Admin, including progress percentage and any error summary.
- Acceptance: A Tenant Admin can see an import job at 60% progress with "600 of 1000 rows processed, 3 errors so far."

### Marketplace Operations

**REQ-016-025**: Platform Admins have a dedicated marketplace operations queue showing vendor dispute requests, escalated vendor applications, and pending bulk approval decisions.
- Acceptance: A Platform Admin opens the marketplace operations panel and sees a unified queue of vendor disputes from multiple tenants, sorted by escalation priority.

**REQ-016-026**: Platform Admins can bulk approve or suspend multiple vendors or vendor applications across tenants in a single action.
- Acceptance: A Platform Admin selects 10 pending vendor applications from a batch review queue and approves all 10 simultaneously; each vendor receives an approval notification.

**REQ-016-027**: Tenant Admins can escalate a vendor dispute to the Platform Admin level when they cannot resolve it independently. The escalated dispute appears in the Platform Admin's marketplace operations queue.
- Acceptance: A Tenant Admin opens a vendor dispute and clicks "Escalate to Platform Admin"; the dispute moves to the Platform Admin queue with the Tenant Admin's notes.

### Subscription Orders (Optional)

**REQ-016-028**: Tenant Admins can create subscription plans for specific products, defining the renewal frequency (weekly, monthly, quarterly, or annually) and an optional discount percentage for subscribers.
- Acceptance: A Tenant Admin creates a "Monthly Coffee Subscription" plan with a 10% subscriber discount; customers can subscribe and are billed monthly at the discounted price automatically.

**REQ-016-029**: Customers can subscribe, pause, resume, and cancel their subscriptions from their account. Billing for the next period is clearly shown on each subscription.
- Acceptance: A customer with an active monthly subscription can see their next billing date and amount, pause the subscription for one month, and resume it without losing their subscription history.

**REQ-016-030**: Subscription renewals are processed automatically at the scheduled billing date. If the payment fails, the subscription is paused and the customer is notified to update their payment method.
- Acceptance: A subscription renewal payment fails; the customer receives a notification that their subscription is on hold and is directed to update their payment method. The subscription resumes when the payment is resolved.

## Success Criteria

- An audit log entry is created within one second for every significant data change, capturing the correct before and after values.
- A configured outbound webhook receives a payload within 30 seconds of the triggering business event occurring.
- A bulk product import of 5,000 rows completes in the background without timing out and produces an accurate error report.
- A media upload of a product image is processed, thumbnail generated, and CDN URL returned within 30 seconds.

## Tenant Isolation Rules

- Audit logs are tenant-scoped for Tenant Admin access. Platform Admins can search cross-tenant. Vendor Admin audit access is dual-scoped by vendor identity and current tenant.
- Outbound webhook configurations and delivery history are scoped to the tenant that created them; no cross-tenant webhook data is accessible.
- Media library items carry the tenant's identity; one tenant's media cannot be accessed or used by another tenant.
- Import and export jobs are scoped to the initiating tenant; results and download links are accessible only to authorized actors on that tenant.
- Marketplace Operations is a Platform Admin tool; Tenant Admins can escalate but cannot view disputes from other tenants.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| AuditLog | An immutable record of a significant data change event | Yes (nullable for platform-level events) |
| TenantWebhook | An outbound webhook endpoint configuration | Yes |
| TenantWebhookDelivery | A record of a single outbound webhook delivery attempt | Yes |
| Media | A centralized media file with metadata | Yes |
| MediaUsage | A record of which entity uses a specific media item | Yes |
| AsyncJob | A background import, export, or processing job | Yes |
| VendorDispute | A dispute or escalation record in the marketplace operations queue | Yes (escalated to platform level) |
| SubscriptionPlan | A recurring billing configuration for a product | Yes |
| CustomerSubscription | A customer's active subscription record | Yes |

## Edge Cases

- Audit logs for platform-level actions (such as suspending a vendor globally) carry a null `tenant_id` to indicate they are cross-tenant platform events.
- A webhook endpoint that returns 200 but with an invalid response body is still considered delivered successfully; only non-2xx responses trigger retries.
- A media item that is actively being used by a product cannot be deleted even if the product is archived; the link must be explicitly removed first.
- Subscription renewal that occurs while the underlying product is out of stock creates a pending order flagged for manual review rather than failing silently.

## Assumptions

- Audit log retention defaults to two years; this is configurable by the Platform Admin at deployment time.
- Outbound webhook retry schedule: first retry at 1 minute, second at 5 minutes, third at 30 minutes. After three failures, the delivery is marked failed and no further automatic retries occur.
- Media files are stored in object storage with a CDN in front; local disk storage is not supported in production.
- Malware scanning uses an integrated scanning service; if the service is unavailable, uploads are temporarily blocked rather than bypassed.
- Subscription billing uses the customer's saved payment method on file (tokenized by the payment gateway); the platform never stores raw card data.
- The subscription feature is optional and disabled by default per tenant; Tenant Admins enable it through their feature settings.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, all preceding specs (audit log captures events from every feature)
- **Enables**: No additional feature specs; this is the final layer supporting the complete platform

## Out of Scope

- Real-time audit streaming or webhook to a SIEM system
- Tenant self-service billing and platform subscription management
- Advanced workflow automation beyond subscription billing
- Multi-step import transformations (data is expected to match the required import format)
