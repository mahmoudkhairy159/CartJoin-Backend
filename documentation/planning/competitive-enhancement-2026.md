# Competitive review and implementation plan, November 2026

1. Serialize status changes, payment confirmation and payment failure on the tenant-owned order. Recover missing inventory by order/variant quantity, preserve confirmed movements across replay, commit stock before shipment for delayed manual payment, and persist failed settlement per child order for retry. Protect gift-card holds when the tender was used.
2. Enforce vendor fulfillment authority and require Refund's cumulative full settlement on the same order before closing a refund.
3. Reprice the selected shipping option with the same address, weight and subtotal as the cart estimate. Reject missing or stale selections, distinguish temporary failures and preserve legitimately free quotes. Remove per-line product reads while keeping the checkout snapshot transactional.
4. Exercise late manual payment, expired stock, duplicate events, stale writes, split invoices, refund headroom, quote errors and exact decimal comparisons. Verify locking with two connections to the deployment engine.
5. Publish an evidence-linked MENA-first competitive matrix and scorecard. Document source dates, market, plan and first-party capability evidence. Measure dashboard duplication, bundles and selector usage. Treat 48 hours as a proposed target and omit the unverified churn statistic.
6. Dashboard rollout covers shared infrastructure, list refetch and focus, bulk actions under existing ACLs, saved filters, language switching, build budgets and tooling parity. Track each dashboard independently.
7. Storefront rollout covers tenant-aware SSR, existing backend sitemap and structured data, express checkout, tokenized cards, BNPL, verified guest tracking, stock notifications, facets, localized prices, reorder and addresses. Platform rollout builds on global customer credentials, plan listing and merchant application APIs.
8. Review webhook quarantine retention, FlashSale attribution, schema conventions and search. Establish a case-sensitive autoload failure before treating Promotion casing as a defect.
9. Synchronize API documentation, affected client guides and captured screenshots and walkthrough videos against the running applications. Verify each asset belongs to the current behavior.


## Review findings and implementation record

| Sequence | Review finding | Implementation and verification |
| --- | --- | --- |
| 1 | A 15-minute hold may expire before a delayed payment or dispatch. Independent writes also read stale order status. | Serialize order changes, make inventory and tender capture idempotent and keep a durable review flag per affected child. Queued retries handle recoverable shortages. A separate two-connection MySQL test demonstrates lock contention and rejection of the stale transition. |
| 2 | A vendor could decide a refund, and a cached total alone could incorrectly close the order. | Staff must have refund authority. The Refund service sums succeeded ledger entries for the same tenant and order before full closure. Regression coverage includes a pending entry and an apparently complete cached total. |
| 3 | An unavailable or failed delivery estimate could become free shipping. | Repeat the cart estimate under checkout, compare decimal quotes, reject a stale selection and return a retryable service error on outage. The buyer retains the cart and address. |
| 4 | Comparing live prices after purchase cannot identify a flash sale reliably. A captured gift-card order needs evidence for every redeemed unit of value. | Persist attribution across pricing, cart and order, cap campaign quantity once per confirmed line, and reject incomplete gift-card settlement. |
| 5 | Claimed churn reductions, bundle waste and duplication percentages lacked a reproducible baseline. | Use the evidence [matrix and scorecard](../competitive-analysis-2026.md). Treat activation time as a proposed operating metric. Record measured bundles and operator scenarios. |
| 6 | Dashboard changes affect access control, accessibility, translated workflows and distribution of common code across independent repositories. | Package common list and focus behavior, verify scoped selections, publication and exports in Chromium, and exercise English and Arabic walkthroughs. |
| 7 | Customer credentials already exist. Customer lifecycle, discovery and payment UIs each need isolation at their own boundary. | Platform login and application status, merchant wizard, bilingual SEO, scoped guest verification, reorder and stock watches. Hosted methods use the tenant gateway. Repeat checkout queries only the same buyer’s last paid purchase on that merchant account. Apple Pay goes through final review and a restricted hosted intention. |
| 8 | Webhook throttling existed. Unmatched payload retention, convention drift and actual search indexability needed separate verification. | Prune expired unverified orphan evidence. Keep the original Promotion namespace casing, whose class references match the directory name. Implement typed promotions and an optional indexed MySQL catalog search; track storage normalization in the [schema audit](schema-conventions-audit.md). |
| 9 | A screenshot of a checkout option cannot establish merchant enrollment or settlement. | Publish English and Arabic local UI captures with their provenance. Merchant sandbox callbacks and supported Apple devices require separate external acceptance. |

### Payment acceptance still requiring merchant access

Use the merchant’s Egypt/EGP sandbox with its encrypted tenant settings. Enable each contracted integration, configure the processed callback URL at the gateway, use a supported device for Apple Pay and verify a signed transaction, the child order settlement, a saved-card repeat purchase and a refund. The proposed development and staging account names are identifiers only. No credentials or external transaction evidence were supplied.

Dashboard rollout completed locally on all three staff surfaces. The [dashboard measurements](../competitive-analysis-2026.md#staff-dashboard-measurements) record build limits, shared components, duplication methodology and checks. Tenant bulk publication uses the existing versioned review command per eligible offer.


## Local verification on 18 November

- Applied 11 migrations to local MySQL with writers stopped. All 13 converted columns kept identical per-value row counts. Existing order, payment and gateway models still return their public enum names. No migrations remain pending.
- The combined money-path, inventory, checkout, payment, FlashSale and real MySQL checks passed 129 tests with 513 assertions. A further 60 shipping, refund and gift-card tests passed with 204 assertions. Search API coverage passed 29 tests with 68 assertions. The tests use isolated data.
- The Commission, Coupon and full-pipeline Pricing run passed 168 tests with 443 assertions. Promotions were verified with their own tenant forms, API validation and calculations.
- Production builds passed for the three staff dashboards, storefront, platform and client documentation. Admin measured 657.50 kB raw against its enforced 700 kB budget. The five Postman collections contain 1,180 request URLs verified against the application routes.
- The bilingual documentation contains 234 pages and 85 interactive tours. Browser checks verified captions and playback through the final frame for 19 video files across the affected tours. English and Arabic checkout videos run 60 seconds.
- Public deployment, live customer messaging and provider enrollment remain external acceptance steps. The approved local migration did not deploy code or change hosted merchant credentials.
