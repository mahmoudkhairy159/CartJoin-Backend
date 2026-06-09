# Finance Admin Business Requirement Specification

> **Marketplace Context:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Tenant isolation and vendor isolation are mandatory. Vendor admins have their own authentication guard. Vendors can belong to multiple tenants. Vendor admins can belong to multiple vendors and tenants. No actor may access data outside their authorized scope.

## 1. Actor Overview

The Finance Admin manages financial operations such as payments, refunds, wallet credits, gift cards, taxes, commissions, settlements, payouts, reconciliation, and financial reporting. This actor may exist at platform level or tenant level.

Relationship to tenants: platform finance may view cross-tenant financial health; tenant finance is limited to one tenant.

Relationship to vendors: manages tenant-vendor commission, settlement, payout, adjustments, and disputes within authorized scope.

Relationship to customers: can view customer financial records needed for refunds, wallet, payment disputes, and reconciliation.

Authentication guard: `auth:admin` for platform finance or `auth:tenant-admin` for tenant finance.

## 2. Access Scope

| Data Area | Scope |
|---|---|
| Payments | Authorized platform or tenant scope |
| Refunds | Authorized platform or tenant scope |
| Wallet/store credit/gift cards | Authorized tenant/customer financial scope |
| Commission | Tenant-vendor relationships in authorized scope |
| Settlement/payout | Authorized vendors and tenants |
| Tax reports | Authorized tenant or global aggregate |
| Customer data | Financially relevant subset only |

## 3. Business Capabilities

- Review payment status, failures, disputes, and reconciliation exceptions.
- Approve, reject, or escalate refunds according to thresholds.
- Issue or reverse store credit within policy.
- Review tax breakdowns and export finance reports.
- Configure or review commission rules when authorized.
- Generate, approve, hold, release, retry, or export settlements and payouts.
- Investigate payment webhook mismatches and duplicate provider events.

## 4. Managed Modules

Payment, Refund, Tax, Commission, Settlement/Payout, Store Credit/Wallet, GiftCard, Loyalty financial liability, Order financial snapshots, Customer/User financial views, Vendor financial views, Reports, Dashboard, Audit Log, Notification, Support Ticket, Marketplace Operations, Settings financial fields.

## 5. Business Workflows

### Refund Approval
1. Finance Admin receives refund request or escalation.
2. System shows order, payment, captured amount, prior refunds, return status, wallet option, and vendor split.
3. Admin approves, rejects, partially approves, or escalates.
4. Approved refund triggers provider or wallet flow.
5. System updates order/payment/refund state and records audit log.

Expected outcome: refund does not exceed available refundable amount.

### Vendor Settlement
1. System generates settlement for vendor-tenant period.
2. Finance Admin reviews gross sales, commission, refunds, chargebacks, adjustments, and net payout.
3. Admin approves, holds, rejects, or requests correction.
4. Payout is created or delayed.
5. Vendor receives settlement notification.

Expected outcome: vendor payment is accurate and traceable.

### Reconciliation
1. Finance Admin reviews provider transactions versus platform payments.
2. Exceptions are categorized as missing webhook, duplicate, amount mismatch, failed payout, or manual adjustment.
3. Admin resolves or escalates.
4. Reports and audit logs are updated.

Expected outcome: financial records match provider truth.

## 6. Dashboard Requirements

KPIs:
- Gross sales, net sales, captured payments.
- Refund amount, refund rate, pending refunds.
- Payout due, payout held, payout failed.
- Commission earned and adjustments.
- Wallet liability and gift card liability.
- Payment failures and reconciliation exceptions.

Charts:
- Revenue by period.
- Refunds by reason.
- Payout status by vendor.
- Payment failure by provider.

Quick actions:
- Approve refund.
- Hold payout.
- Retry payout.
- Export settlement.
- Create adjustment.
- Open finance dispute.

## 7. Business Rules

- Finance Admin cannot change immutable order item price snapshots.
- Refunds cannot exceed net paid minus successful prior refunds.
- Payouts must be scoped to one vendor and one tenant relationship.
- Closed settlements cannot be edited; corrections require adjustment entries.
- Wallet credits must use append-only ledger entries.
- Sensitive payment and payout credentials must be masked.
- All financial exports require audit reason and retention policy.

## 8. Permissions Matrix

| Resource | Action | Allowed | Scope |
|---|---|---|---|
| Payments | View/reconcile/export | Yes | Authorized financial scope |
| Refunds | Approve/reject/partial | Yes | Authorized thresholds |
| Wallet/store credit | Issue/adjust/view ledger | Conditional | Tenant/customer scope |
| Commission rules | View/update | Conditional | Tenant/vendor scope |
| Settlements | Generate/approve/hold/export | Yes | Authorized vendor/tenant scope |
| Payouts | Create/retry/hold/view | Yes | Authorized vendor/tenant scope |
| Orders | Edit totals | No | Not allowed |
| Customer PII | View full profile | Conditional | Financial need only |
| Platform-wide finance | View | Conditional | Platform finance only |

## 9. Notifications

| Event | Channel | Priority | Escalation |
|---|---|---|---|
| Refund pending approval | Database, email | High | Tenant Owner if overdue |
| Payout failed | Database, email | High | Operations Admin |
| Reconciliation mismatch | Database, email | Critical | Platform Finance |
| High chargeback rate | Database, email | High | Platform Admin |
| Settlement generated | Database | Medium | Vendor Admin |
| Wallet adjustment created | Database | Medium | Audit review if large |

## 10. Reports & Analytics

- Revenue and payment report.
- Refund, chargeback, and dispute report.
- Tax report.
- Commission report.
- Settlement and payout report.
- Wallet and gift card liability report.
- Reconciliation exceptions report.

## 11. Audit Requirements

Must audit:
- Refund approvals, rejections, and partial decisions.
- Wallet credits/debits and manual adjustments.
- Commission rule changes.
- Settlement generation, approval, hold, release.
- Payout creation, retry, failure, cancellation.
- Reconciliation resolution.
- Financial exports and credential access.

## 12. Future Enhancements

- Automated reconciliation rules.
- Multi-currency settlement.
- Tax filing export integrations.
- Payout risk scoring.
- Finance approval workflows by threshold.
