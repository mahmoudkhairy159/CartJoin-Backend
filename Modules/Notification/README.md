# Notification delivery and campaigns

Admin and tenant campaign lists accept positive `page` and `per_page` (or `perPage`) values. The default page size is 15, capped at 100. On admin detail reads, `include_data=1` only exposes editable data to staff with update permission. A retry accepts an optional `en` or `ar` locale. Missing and private notifications return 404 even with malformed input.

The Notification module records delivery work in the same transaction as the notice. Generic jobs carry a delivery ID. Reconciliation scans due work and records interrupted provider handoffs as unknown. The default worker handles deliveries and the maintenance worker handles reconciliation and campaign advancement.

## Rollout

1. Apply the additive module migrations before deploying code that writes delivery records. Keep live email and push disabled during the initial in-app rollout.
2. Review old notification queues and pending records. Pre-upgrade serialized jobs lack durable work IDs and are ignored by the new handler. Reconcile old work against known recipients and business events before creating replacement intents. A name or email from historical payload data is insufficient.
3. Confirm the default and maintenance queues are supervised, the effective worker timeout is below queue visibility, and reconciliation and campaign advancement appear in the scheduler.
4. Enable email only after verifying the configured non-log mailer in a controlled environment. Set NOTIFICATION_LIVE_EMAIL_ENABLED separately from NOTIFICATION_TENANT_CAMPAIGNS_ENABLED. Use NOTIFICATION_TENANT_CAMPAIGN_IDS to select the pilot stores.
5. Enable push only after verifying a current client registration and provider project. Historical token records require endpoint registration through the current authenticated API. Generic SMS is available only for local test acceptance.

Campaign sends recheck the sender's permission, store membership, verified email, current marketing consent, suppression and frequency before provider handoff. Cancellation stops unreserved work. A reserved external handoff can still reach the provider. Accepted means the provider accepted the handoff or an in-app entry became visible. It is separate from reading the entry.

The campaign worker captures recipient IDs when a scheduled campaign starts, then queues those recipients in batches. Account, workspace and consent checks still run before delivery. During upgrade, campaigns already processing under the previous audience logic finish their recorded deliveries. Any unrecorded recipients are skipped. Operators can review the outcome before starting a new campaign.

During deployment, pause campaign scheduling until the workers have been upgraded. Before rolling back the audience migration, pause scheduling and let processing campaigns settle.

Webhook auto-disable alerts appear in the shared Tenant inbox for active staff with webhook viewing permission. The alert links to the dashboard record and excludes the configured destination URL.

Campaign preview and detail responses expose configured channel availability. The Tenant dashboard keeps drafts and inbox tests available when campaign email is disabled. Scheduling uses the store's operating timezone and sends an explicit UTC instant to the API.

Signed offer email links open an unsubscribe confirmation in the recipient language. Direct SMTP mailbox-not-found rejections record address suppression for that store. Provider-side delivery and asynchronous bounce events require a provider-specific integration.

## Inbox and transport boundaries

The database channel commits acceptance or cancellation in [NotificationDeliveryService](App/Services/NotificationDeliveryService.php) after recipient, preference and campaign checks. It needs no external driver. Register only email, push and SMS transports in [the driver map](config/config.php). Per-channel rate limits and retry handling still apply. [Campaign coverage](Tests/Feature/NotificationEditableDataTest.php) dispatches through the queue and checks the selected inbox and cancellation.

## Local test receipts

Cart recovery and review reminders share a tenant-scoped test receipt reservation. A repeated key matches only its original delivery kind, including after the encrypted payload expires. Cart recovery returns a refusal for a malformed key or a collision. Review inbox retries do not create duplicate notices. The two test transports require an active store transaction, explicit test settings and a local or testing environment.
