<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Order\App\Models\Order;
use Modules\SettlementPayout\App\Enums\PayoutEventProcessingStatus;
use Modules\SettlementPayout\App\Enums\PayoutEventType;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\PayoutEvent;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\SettlementLine;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorPayoutAccount;

/**
 * Settlement + payout layer of the vendor showcase scenario. Must run AFTER
 * `ShowcaseCommissionSeeder` — it only turns `order_item_commissions` and
 * `commission_adjustments` rows already seeded there into a real
 * `Settlement` statement and a paid `Payout`.
 *
 * `settlements`, `settlement_lines`, `payouts`, and `payout_events` are
 * otherwise completely empty tables, so this is the first data any of them
 * hold.
 *
 * Scope decision (documented per the task's "your call, keep it simple"):
 * this settlement is deliberately narrow — it only carries the commission
 * economics (one line per `order_item_commissions` row, one per
 * `commission_adjustments` row). It does NOT also synthesize `sale`/`refund`
 * settlement lines for the underlying order proceeds, because nothing asked
 * this seeder to reconcile the vendor's full gross payable — only the
 * commission ledger. Concretely:
 *   - one SettlementLine per OrderItemCommission, type=COMMISSION, amount =
 *     +commission_amount (the commission earned on that item).
 *   - one SettlementLine per CommissionAdjustment, type=MANUAL_ADJUSTMENT,
 *     amount = the adjustment's own (negative) amount, since it cancels out
 *     a previously-recorded positive commission line.
 *   - `settlements.net_amount` is the sum of every line above — this is the
 *     literal "net commission earned minus reversed" the task asks to
 *     reconcile, and what the resulting Payout is paid for.
 *   - `settlements.gross_amount` / `commission_amount` are additional,
 *     informational aggregates (total order-item base subject to commission,
 *     and gross commission before reversal) — they are not claimed to equal
 *     the sum of the lines, only `net_amount` is.
 *
 * Period: rather than hard-coding calendar dates (which would drift every
 * time this seeder runs against a freshly-seeded database on a different
 * day, since `ShowcaseOrderSeeder` places orders N days before "now"), the
 * settlement period is derived from the actual `placed_at` dates of the
 * commission-bearing showcase orders (confirmed/shipped/delivered/refunded —
 * the unpaid `pending` order never earns commission and is excluded). A
 * single period spanning full calendar months from the earliest to the
 * latest of those dates comfortably contains all of them without splitting
 * into two settlements.
 */
class ShowcaseSettlementSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();
        $vendor = Vendor::withoutGlobalScopes()->where('slug', ShowcaseCatalogSeeder::VENDOR_SLUG)->first();

        if (! $tenant || ! $vendor) {
            $this->command?->warn('ShowcaseSettlementSeeder: anchor tenant/vendor not found.');

            return;
        }

        $commissions = OrderItemCommission::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('vendor_id', $vendor->id)
            ->orderBy('id')
            ->get();

        if ($commissions->isEmpty()) {
            $this->command?->warn('ShowcaseSettlementSeeder: no commission rows found — run ShowcaseCommissionSeeder first.');

            return;
        }

        $adjustments = CommissionAdjustment::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('vendor_id', $vendor->id)
            ->orderBy('id')
            ->get();

        $orderIds = $commissions->pluck('order_id')->unique()->values();
        $orders = Order::withoutGlobalScopes()->whereIn('id', $orderIds)->get()->keyBy('id');

        $placedDates = $orders->pluck('placed_at')->filter();
        $periodStart = $placedDates->min()->copy()->startOfMonth()->toDateString();
        $periodEnd = $placedDates->max()->copy()->endOfMonth()->toDateString();
        $currencyId = (int) $commissions->first()->currency_id;

        $settlement = Settlement::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('vendor_id', $vendor->id)
            ->where('currency_id', $currencyId)
            ->where('period_start', $periodStart)
            ->where('period_end', $periodEnd)
            ->first();
        $settlementExisted = $settlement !== null;

        $grossBase = (string) $commissions->reduce(
            fn (?string $carry, OrderItemCommission $c) => bcadd($carry ?? '0.00', (string) $c->commission_base_amount, 2),
            '0.00'
        );
        $grossCommission = (string) $commissions->reduce(
            fn (?string $carry, OrderItemCommission $c) => bcadd($carry ?? '0.00', (string) $c->commission_amount, 2),
            '0.00'
        );

        $now = $this->seedNow();

        if ($settlement === null) {
            $settlement = Settlement::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'vendor_id' => $vendor->id,
                'settlement_number' => sprintf('SETTLE-SHOWCASE-%03d-%03d', $tenant->id, $vendor->id),
                'currency_id' => $currencyId,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                // Placeholders — recomputed exactly below once the lines exist.
                'gross_amount' => $grossBase,
                'commission_amount' => $grossCommission,
                'net_amount' => '0.00',
                'carry_forward_amount' => '0.00',
                'settings_snapshot' => ['showcase' => true, 'commission_percentage' => (string) $commissions->first()->commission_percentage],
                'status' => SettlementStatus::GENERATING,
            ]);
        }

        $linesCreated = 0;
        $linesExisting = 0;

        foreach ($commissions as $commission) {
            $order = $orders->get($commission->order_id);
            $key = SourceEventKeyBuilder::forCommission($tenant->id, (int) $commission->id);

            $line = SettlementLine::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('source_event_key', $key)->first();
            if ($line !== null) {
                $linesExisting++;

                continue;
            }

            SettlementLine::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'settlement_id' => $settlement->id,
                'vendor_id' => $vendor->id,
                'currency_id' => $commission->currency_id,
                // The closed vocabulary the generation service writes — the
                // frontend translates it (settlements.lines.sources.*).
                'source_type' => 'commission',
                'source_id' => $commission->id,
                // Commission earned on this item — positive in this
                // commission-only ledger (see class doc comment for the
                // sign-convention rationale).
                'amount' => $commission->commission_amount,
                'line_type' => SettlementLineType::COMMISSION,
                'source_event_key' => $key,
                'effective_at' => $order?->placed_at ?? $commission->created_at,
                'description' => "Commission earned on order item #{$commission->order_item_id} ({$order?->order_number}).",
                'metadata' => ['order_id' => $commission->order_id, 'order_item_id' => $commission->order_item_id],
            ]);
            $linesCreated++;
        }

        foreach ($adjustments as $adjustment) {
            $order = $orders->get($adjustment->order_id);
            $key = SourceEventKeyBuilder::forAdjustment($tenant->id, (int) $adjustment->id);

            $line = SettlementLine::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('source_event_key', $key)->first();
            if ($line !== null) {
                $linesExisting++;

                continue;
            }

            SettlementLine::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'settlement_id' => $settlement->id,
                'vendor_id' => $vendor->id,
                'currency_id' => $adjustment->currency_id,
                'source_type' => 'adjustment',
                'source_id' => $adjustment->id,
                // Already negative (it exactly cancels a positive commission
                // line above) — stored as-is, no re-signing.
                'amount' => $adjustment->amount,
                'line_type' => SettlementLineType::MANUAL_ADJUSTMENT,
                'source_event_key' => $key,
                'effective_at' => $order?->placed_at ?? $adjustment->created_at,
                'description' => "Commission reversal for order item #{$adjustment->order_item_id} ({$order?->order_number}), refund #{$adjustment->refund_id}.",
                'metadata' => ['refund_id' => $adjustment->refund_id, 'order_item_commission_id' => $adjustment->order_item_commission_id],
            ]);
            $linesCreated++;
        }

        // Recompute the settlement's aggregate totals from the real lines
        // now in the DB, so `net_amount` is provably `SUM(settlement_lines.amount)`
        // rather than a hand-carried duplicate that could drift.
        $netAmount = (string) DB::table('settlement_lines')
            ->where('tenant_id', $tenant->id)
            ->where('settlement_id', $settlement->id)
            ->sum('amount');

        if (! $settlementExisted || bccomp((string) $settlement->net_amount, $netAmount, 2) !== 0) {
            $settlement->gross_amount = $grossBase;
            $settlement->commission_amount = $grossCommission;
            $settlement->net_amount = $netAmount;
            $settlement->status = SettlementStatus::PAID;
            $settlement->closed_at = $settlement->closed_at ?? $now->copy()->subDays(1);
            $settlement->approved_at = $settlement->approved_at ?? $now->copy()->subHours(12);
            $settlement->paid_at = $settlement->paid_at ?? $now;
            $settlement->saveQuietly();
        }

        // Move every AVAILABLE commission row into SETTLED now that it has
        // been folded into a paid settlement. REVERSED rows (the refunded
        // order's items) are left alone — they were never settled.
        $settledCount = 0;
        foreach ($commissions as $commission) {
            if ($commission->status === CommissionStatus::AVAILABLE) {
                $commission->status = CommissionStatus::SETTLED;
                $commission->settled_at = $settlement->paid_at;
                $commission->save();
                $settledCount++;
            }
        }

        $payoutAccount = VendorPayoutAccount::query()->where('vendor_id', $vendor->id)->first();

        $payout = Payout::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('settlement_id', $settlement->id)
            ->first();
        $payoutCreated = false;

        if ($payout === null) {
            $payout = Payout::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'vendor_id' => $vendor->id,
                'settlement_id' => $settlement->id,
                'payout_number' => sprintf('PAYOUT-SHOWCASE-%03d-%03d', $tenant->id, $vendor->id),
                'vendor_payout_account_id' => $payoutAccount?->id,
                'destination_snapshot' => $payoutAccount ? [
                    'provider' => $payoutAccount->provider,
                    'is_verified' => $payoutAccount->is_verified,
                ] : null,
                'idempotency_key' => sprintf('showcase-payout-%d-%d', $tenant->id, $vendor->id),
                'amount' => $settlement->net_amount,
                'currency_id' => $settlement->currency_id,
                'provider' => $payoutAccount?->provider ?? 'manual',
                'provider_reference' => 'SEED-SHOWCASE-PAYOUT',
                'transfer_reference' => 'SEED-SHOWCASE-TRANSFER',
                'transferred_at' => $now,
                'proof_reference' => null,
                'note' => 'Vendor showcase anchor — commission settlement payout.',
                'status' => PayoutStatus::PAID,
                'paid_at' => $now,
            ]);
            $payoutCreated = true;
        }

        $payoutEventKey = sprintf('showcase-payout-event-%d-paid', $payout->id);
        $eventExists = PayoutEvent::withoutGlobalScopes()->where('idempotency_key', $payoutEventKey)->exists();

        if (! $eventExists) {
            PayoutEvent::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'payout_id' => $payout->id,
                'event_type' => PayoutEventType::PAID,
                'occurred_at' => $now,
                'payload' => ['amount' => (string) $payout->amount, 'currency_id' => $payout->currency_id],
                'processing_status' => PayoutEventProcessingStatus::PROCESSED,
                'processed_at' => $now,
                'failure_message' => null,
                'idempotency_key' => $payoutEventKey,
                'created_at' => $now,
            ]);
        }

        $this->seedStatistics('ShowcaseSettlementSeeder', [
            'Tenant' => $tenant->code,
            'Vendor' => $vendor->slug,
            'Settlement' => "#{$settlement->id} ({$settlement->settlement_number}) {$periodStart}..{$periodEnd}",
            'Settlement lines created' => $linesCreated,
            'Settlement lines already existed' => $linesExisting,
            'Commission rows moved to SETTLED' => $settledCount,
            'Settlement gross_amount (informational)' => $settlement->gross_amount,
            'Settlement commission_amount (informational)' => $settlement->commission_amount,
            'Settlement net_amount (== SUM(settlement_lines.amount))' => $settlement->net_amount,
            'Payout' => $payoutCreated ? "#{$payout->id} created" : "#{$payout->id} already existed",
            'Payout amount' => (string) $payout->amount,
        ]);
    }
}
