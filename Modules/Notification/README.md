# Notification delivery and campaigns

The Notification module records delivery work in the same transaction as the notice. Generic jobs carry a delivery ID. Reconciliation scans due work and records interrupted provider handoffs as unknown. The default worker handles deliveries and the maintenance worker handles reconciliation and campaign advancement.

## Rollout

1. Apply the additive module migrations before deploying code that writes delivery records. Keep live email and push disabled during the initial in-app rollout.
2. Review old notification queues and pending records. Pre-upgrade serialized jobs lack durable work IDs and are ignored by the new handler. Reconcile old work against known recipients and business events before creating replacement intents. A name or email from historical payload data is insufficient.
3. Confirm the default and maintenance queues are supervised, the effective worker timeout is below queue visibility, and reconciliation and campaign advancement appear in the scheduler.
4. Enable email only after verifying the configured non-log mailer in a controlled environment. Set NOTIFICATION_LIVE_EMAIL_ENABLED separately from NOTIFICATION_TENANT_CAMPAIGNS_ENABLED. Use NOTIFICATION_TENANT_CAMPAIGN_IDS to select the pilot stores.
5. Enable push only after verifying a current client registration and provider project. Historical token records require endpoint registration through the current authenticated API. Generic SMS is available only for local test acceptance.

Campaign sends recheck the sender's permission, store membership, verified email, current marketing consent, suppression and frequency before provider handoff. Cancellation stops unreserved work. A reserved external handoff can still reach the provider. Accepted means the provider accepted the handoff or an in-app entry became visible. It is separate from reading the entry.

Signed offer email links open an unsubscribe confirmation in the recipient language. Direct SMTP mailbox-not-found rejections record address suppression for that store. Provider-side delivery and asynchronous bounce events require a provider-specific integration.
