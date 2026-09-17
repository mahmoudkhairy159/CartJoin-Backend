<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionResolutionSource;
use Modules\Commission\App\Enums\CommissionRuleStatus;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Refund\App\Models\Refund;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;

/**
 * Commission layer of the vendor showcase scenario (see
 * `ShowcaseCatalogSeeder`/`ShowcaseOrderSeeder` for the anchor tenant/vendor
 * and the 5 orders this seeder walks).
 *
 * `order_item_commissions` and `commission_adjustments` are otherwise
 * completely empty tables (no other seeder writes to them), so this is the
 * first real data either table has ever held.
 *
 * Business rule: a commission is only earned once payment is captured, so
 * only order items belonging to a PAID or REFUNDED showcase order get a
 * commission row — the `pending` (unpaid) order is skipped entirely. The
 * `refunded` order earns its commission like any other paid order, and then
 * gets an equal-and-opposite `commission_adjustment` per item (type REFUND,
 * linked to the real `Refund` row `RefundSeeder` already created) so the
 * platform does not keep a commission on money it gave back — the
 * corresponding `OrderItemCommission` rows are moved straight to REVERSED
 * (per the model's documented lifecycle, a row can go directly from
 * pending/available to reversed without ever being settled).
 *
 * Idempotency: both tables are write-once financial ledgers (see their
 * migrations' comments), so this seeder only ever `firstOrCreate`s — a
 * second run creates nothing new and leaves every row untouched.
 */
class ShowcaseCommissionSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();
        $vendor = Vendor::withoutGlobalScopes()->where('slug', ShowcaseCatalogSeeder::VENDOR_SLUG)->first();

        if (! $tenant || ! $vendor) {
            $this->command?->warn('ShowcaseCommissionSeeder: anchor tenant/vendor not found.');

            return;
        }

        $link = TenantVendor::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('vendor_id', $vendor->id)
            ->first();

        if (! $link || $link->commission_percentage === null) {
            $this->command?->warn('ShowcaseCommissionSeeder: run ShowcaseCatalogSeeder first (no approved tenant-vendor link).');

            return;
        }

        $percentage = (string) $link->commission_percentage; // e.g. "12.00" — never hard-coded.

        $rule = $this->resolveCommissionRule($tenant, $vendor, $percentage);

        $orders = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('vendor_id', $vendor->id)
            ->where('order_number', 'like', 'SHOWCASE-%')
            ->whereIn('payment_status', [PaymentStatus::PAID, PaymentStatus::REFUNDED])
            ->orderBy('id')
            ->get();

        if ($orders->isEmpty()) {
            $this->command?->warn('ShowcaseCommissionSeeder: no paid/refunded showcase orders found — run ShowcaseOrderSeeder first.');

            return;
        }

        $commissionsCreated = 0;
        $commissionsExisting = 0;
        $adjustmentsCreated = 0;
        $adjustmentsExisting = 0;
        $reversedRows = 0;

        foreach ($orders as $order) {
            $items = OrderItem::withoutGlobalScopes()->where('order_id', $order->id)->orderBy('id')->get();
            $isRefunded = $order->payment_status === PaymentStatus::REFUNDED;

            $refund = $isRefunded
                ? Refund::withoutGlobalScopes()->where('order_id', $order->id)->first()
                : null;

            if ($isRefunded && ! $refund) {
                $this->command?->warn("ShowcaseCommissionSeeder: order #{$order->id} is refunded but no Refund row exists yet — run RefundSeeder first. Skipping.");

                continue;
            }

            foreach ($items as $item) {
                $commission = OrderItemCommission::withoutGlobalScopes()->where('tenant_id', $tenant->id)
                    ->where('order_item_id', $item->id)
                    ->first();
                $commissionExisted = $commission !== null;

                if ($commission === null) {
                    $base = (string) $item->line_total;
                    $commissionAmount = bcmul($base, bcdiv($percentage, '100', 4), 2);

                    // `order_item_commissions.commission_type` was a MySQL
                    // `unsignedTinyInteger` while the model casts it through
                    // the STRING-backed `CommissionRuleType` enum (same one
                    // `CreateOrderItemCommissionAction` writes) — a genuine
                    // schema bug that this table being empty until now had
                    // never surfaced. Fixed in migration
                    // `2026_09_17_130000_fix_order_item_commissions_commission_type_column`
                    // (column is now `ENUM('percentage','fixed')`, matching
                    // `commission_rules.type` and the frontend's own string
                    // typing), so this is now a normal Eloquent create — no
                    // workaround needed.
                    $commission = OrderItemCommission::withoutGlobalScopes()->create([
                        'tenant_id' => $tenant->id,
                        'order_id' => $order->id,
                        'order_item_id' => $item->id,
                        'vendor_id' => $vendor->id,
                        'gross_amount' => $base,
                        'commission_base_amount' => $base,
                        'commission_amount' => $commissionAmount,
                        'commission_percentage' => $percentage,
                        'commission_type' => CommissionRuleType::PERCENTAGE,
                        'commission_value' => $percentage,
                        'commission_rule_id' => $rule->id,
                        'resolution_source' => ($rule->vendor_id === null
                            ? CommissionResolutionSource::TENANT_RULE
                            : CommissionResolutionSource::VENDOR_RULE)->value,
                        'resolution_trace' => [
                            'rule_id' => $rule->id,
                            'priority' => $rule->priority,
                            'percentage' => $percentage,
                        ],
                        'base_components' => ['line_total' => $base],
                        'currency_id' => $order->currency_id,
                        'status' => CommissionStatus::AVAILABLE->value,
                        'settled_at' => null,
                    ]);
                    $commissionsCreated++;
                } else {
                    $commissionsExisting++;
                }

                if (! $isRefunded || $refund === null) {
                    continue;
                }

                $adjustment = CommissionAdjustment::withoutGlobalScopes()
                    ->where('refund_id', $refund->id)
                    ->where('order_item_id', $item->id)
                    ->first();

                if ($adjustment === null) {
                    $adjustment = CommissionAdjustment::withoutGlobalScopes()->create([
                        'tenant_id' => $tenant->id,
                        'vendor_id' => $vendor->id,
                        'order_id' => $order->id,
                        'order_item_id' => $item->id,
                        'refund_id' => $refund->id,
                        'order_item_commission_id' => $commission->id,
                        'type' => CommissionAdjustmentType::REFUND,
                        'currency_id' => $order->currency_id,
                        // Exactly cancels the commission earned on this item —
                        // the order was fully refunded, so the platform keeps
                        // none of it.
                        'amount' => bcmul($commission->commission_amount, '-1', 2),
                        'reason' => "Full refund reversal for {$order->order_number} item #{$item->id}.",
                        'actor_id' => null,
                        'actor_type' => null,
                        'metadata' => ['refund_id' => $refund->id, 'order_item_commission_id' => $commission->id],
                    ]);
                    $adjustmentsCreated++;
                } else {
                    $adjustmentsExisting++;
                }

                // A fully-reversed commission never gets settled — move it
                // straight to the terminal REVERSED state (idempotent: the
                // model only rejects money-column edits on already-SETTLED
                // rows, and status/settled_at are always writable).
                if ($commission->status !== CommissionStatus::REVERSED) {
                    $commission->status = CommissionStatus::REVERSED;
                    $commission->settled_at = null;
                    $commission->save();
                    $reversedRows++;
                }
            }
        }

        $netCommission = (string) DB::table('order_item_commissions')
            ->where('tenant_id', $tenant->id)
            ->where('vendor_id', $vendor->id)
            ->sum('commission_amount');
        $netAdjustments = (string) DB::table('commission_adjustments')
            ->where('tenant_id', $tenant->id)
            ->where('vendor_id', $vendor->id)
            ->sum('amount');

        $this->seedStatistics('ShowcaseCommissionSeeder', [
            'Tenant' => $tenant->code,
            'Vendor' => $vendor->slug,
            'Commission rule' => "#{$rule->id} ({$percentage}% ".($rule->vendor_id === null ? 'tenant-wide' : 'vendor-specific').')',
            'OrderItemCommission rows created' => $commissionsCreated,
            'OrderItemCommission rows already existed' => $commissionsExisting,
            'CommissionAdjustment rows created' => $adjustmentsCreated,
            'CommissionAdjustment rows already existed' => $adjustmentsExisting,
            'Commission rows moved to REVERSED' => $reversedRows,
            'Gross commission earned (sum commission_amount)' => $netCommission,
            'Adjustments total (sum amount, negative)' => $netAdjustments,
            'Net commission after reversal' => bcadd($netCommission, $netAdjustments, 2),
        ]);
    }

    /**
     * Reuse `CommissionSeeder`'s tenant-wide rule if its rate already matches
     * the tenant-vendor link's seeded percentage; otherwise create a
     * vendor-specific rule (higher priority, so it would win the resolver's
     * precedence order over the generic tenant-wide rule).
     */
    private function resolveCommissionRule(Tenant $tenant, Vendor $vendor, string $percentage): CommissionRule
    {
        $tenantWideRule = CommissionRule::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNull('vendor_id')
            ->whereNull('product_id')
            ->whereNull('category_id')
            ->where('status', CommissionRuleStatus::ACTIVE->value)
            ->first();

        if ($tenantWideRule !== null && bccomp((string) $tenantWideRule->value, $percentage, 2) === 0) {
            return $tenantWideRule;
        }

        return CommissionRule::withoutGlobalScopes()->firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'vendor_id' => $vendor->id,
                'product_id' => null,
                'category_id' => null,
            ],
            [
                'type' => CommissionRuleType::PERCENTAGE->value,
                'value' => $percentage,
                'priority' => 200,
                'status' => CommissionRuleStatus::ACTIVE->value,
            ]
        );
    }
}
