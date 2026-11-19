<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Order\App\Enums\OrderStatus;

final class ReconcileFlashSaleCounts extends Command
{
    protected $signature = 'flash-sales:reconcile {tenant : Tenant ID} {--enrollment= : Review a single offer} {--apply : Apply the reviewed repair} {--expect= : Previously reviewed sold count}';

    protected $description = 'Inspect confirmed flash-sale history and repair a reviewed enrollment counter';

    public function handle(): int
    {
        $tenantId = filter_var($this->argument('tenant'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $enrollmentId = filter_var($this->option('enrollment'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $expect = filter_var($this->option('expect'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $apply = (bool) $this->option('apply');

        if ($tenantId === false || ! DB::table('tenants')->where('id', $tenantId)->exists()) {
            $this->error('A valid tenant ID is required.');

            return self::FAILURE;
        }

        if (($this->option('enrollment') !== null && $enrollmentId === false)
            || ($apply && ($enrollmentId === false || $expect === false))) {
            $this->error('Apply requires one reviewed enrollment and its expected sold count.');

            return self::FAILURE;
        }

        $rows = DB::table('flash_sale_products')->where('tenant_id', $tenantId)
            ->when($enrollmentId !== false, fn (Builder $query) => $query->where('id', $enrollmentId));

        if ($apply) {
            return DB::transaction(function () use ($tenantId, $rows, $expect): int {
                DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
                $row = $rows->lockForUpdate()->first();
                if ($row === null || (int) $row->sold_count !== $expect) {
                    $this->error('Enrollment missing or its reviewed count changed. Run a new dry-run.');

                    return self::FAILURE;
                }

                return $this->reconcile($row, apply: true) ? self::SUCCESS : self::FAILURE;
            }, 3);
        }

        $rows->chunkById(100, function ($enrollments): void {
            foreach ($enrollments as $enrollment) {
                $this->reconcile($enrollment, apply: false);
            }
        });

        $orphaned = $this->attributedItems($tenantId)->whereNotExists(fn (Builder $enrollment) => $enrollment
            ->selectRaw('1')->from('flash_sale_products as p')->whereColumn('p.id', 'i.flash_sale_product_id')
            ->whereColumn('p.tenant_id', 'i.tenant_id')->whereColumn('p.variant_id', 'i.variant_id'))->count();
        $this->line("Unresolved attributed lines with missing or mismatched enrollment: {$orphaned}. Older lines without a source ID cannot be reconstructed.");

        return self::SUCCESS;
    }

    private function reconcile(object $row, bool $apply): bool
    {
        $legacy = $this->attributedItems((int) $row->tenant_id)->where('i.flash_sale_product_id', $row->id);
        $matching = (clone $legacy)->where('i.variant_id', $row->variant_id);
        $confirmed = (clone $matching)->whereExists(fn (Builder $history) => $history
            ->selectRaw('1')->from('order_status_history as h')->whereColumn('h.tenant_id', 'i.tenant_id')
            ->whereColumn('h.order_id', 'i.order_id')->where('h.to_status', OrderStatus::CONFIRMED->value));

        $legacyQuantity = (int) (clone $confirmed)->sum('i.quantity');
        $hasAllocations = Schema::hasTable('flash_sale_allocations');
        $captured = $hasAllocations ? (int) DB::table('flash_sale_allocations')->where('tenant_id', $row->tenant_id)
            ->where('flash_sale_product_id', $row->id)->where('status', 3)->sum('quantity') : 0;
        $proven = $legacyQuantity + $captured;
        $unproven = (clone $legacy)->whereNotIn('i.id', (clone $confirmed)->select('i.id'))->exists();
        $requiresReview = $unproven || ($proven === 0 && (int) $row->sold_count !== 0);
        $this->line(json_encode([
            'tenant_id' => (int) $row->tenant_id,
            'enrollment_id' => (int) $row->id,
            'stored' => (int) $row->sold_count,
            'proven' => $proven,
            'over_cap' => $row->stock_limit !== null && $proven > $row->stock_limit,
            'unresolved' => $requiresReview,
            'applied' => $apply && ! $requiresReview,
        ], JSON_THROW_ON_ERROR));

        if ($apply && ! $requiresReview) {
            DB::table('flash_sale_products')->where('tenant_id', $row->tenant_id)->where('id', $row->id)->update(['sold_count' => $proven]);
            $confirmed->whereNull('i.flash_sale_counted_at')->select('i.id')
                ->chunkById(100, function ($items) use ($row): void {
                    DB::table('order_items')->where('tenant_id', $row->tenant_id)->whereNull('flash_sale_counted_at')
                        ->whereIn('id', $items->pluck('id'))->update(['flash_sale_counted_at' => now()]);
                }, 'i.id', 'id');
            Log::notice('Flash-sale counter reconciliation applied.', [
                'tenant_id' => (int) $row->tenant_id,
                'enrollment_id' => (int) $row->id,
                'before' => (int) $row->sold_count,
                'after' => $proven,
            ]);
        }

        return ! $requiresReview;
    }

    private function attributedItems(int $tenantId): Builder
    {
        return DB::table('order_items as i')->where('i.tenant_id', $tenantId)->whereNotNull('i.flash_sale_product_id')
            ->when(Schema::hasTable('flash_sale_allocations'), fn (Builder $query) => $query
                ->whereNotExists(fn (Builder $allocation) => $allocation->selectRaw('1')->from('flash_sale_allocations as a')
                    ->whereColumn('a.tenant_id', 'i.tenant_id')->whereColumn('a.order_item_id', 'i.id')));
    }
}
