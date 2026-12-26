<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use App\Support\ApiPagination;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\SettlementFinanceExceptionRepositoryInterface;
use Modules\SettlementPayout\App\Enums\SettlementExceptionReason;
use Modules\SettlementPayout\App\Enums\SettlementExceptionStatus;
use Modules\SettlementPayout\App\Models\SettlementFinanceException;
use Modules\SettlementPayout\App\Models\SettlementFinanceExceptionReview;

final class SettlementFinanceExceptionRepository extends CustomBaseRepository implements SettlementFinanceExceptionRepositoryInterface
{
    public function lockTenantForReview(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']);
    }

    public function model(): string
    {
        return SettlementFinanceException::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function listForTenant(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->forTenant($tenantId)->filter($filters)
            ->with(['latestReview' => fn ($review) => $review->where('tenant_id', $tenantId)])
            ->orderByDesc('id')->paginate(ApiPagination::limit($perPage), ['*'], 'page', $page);
    }

    public function findForTenant(int $tenantId, int $id, bool $lock = false): SettlementFinanceException
    {
        $query = $this->forTenant($tenantId)->whereKey($id);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    public function loadReviewHistory(SettlementFinanceException $exception): SettlementFinanceException
    {
        return $exception->load([
            'latestReview' => fn ($review) => $review->where('tenant_id', $exception->tenant_id),
            'reviews' => fn ($review) => $review->where('tenant_id', $exception->tenant_id)->latest('id')->limit(50),
        ]);
    }

    public function recordDetection(
        int $tenantId,
        int $vendorId,
        int $currencyId,
        SettlementExceptionReason $reason,
        int $sourceId,
        ?int $orderId,
        ?int $orderItemId,
        ?string $from = null,
        ?string $to = null,
    ): void {
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
        $start = $from === null ? null : CarbonImmutable::parse($from, 'UTC')->utc()->format('Y-m-d H:i:s');
        $end = $to === null ? null : CarbonImmutable::parse($to, 'UTC')->utc()->format('Y-m-d H:i:s');
        $identity = ['tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'currency_id' => $currencyId, 'reason' => $reason->value, 'source_id' => $sourceId];

        $this->forTenant($tenantId)->firstOrCreate($identity, [
            'order_id' => $orderId, 'order_item_id' => $orderItemId, 'period_start' => $start, 'period_end' => $end,
            'first_detected_at' => $now, 'last_detected_at' => $now, 'status' => SettlementExceptionStatus::OPEN->value,
        ]);
        $this->forTenant($tenantId)->where($identity)->where('last_detected_at', '<=', $now)
            ->update([
                'status' => DB::raw('CASE WHEN status = '.SettlementExceptionStatus::RESOLVED->value.' THEN '.SettlementExceptionStatus::OPEN->value.' ELSE status END'),
                'last_detected_at' => $now,
            ]);
    }

    public function recordReview(SettlementFinanceException $exception, array $review): void
    {
        $exception->save();
        SettlementFinanceExceptionReview::query()->create($review + ['tenant_id' => $exception->tenant_id, 'exception_id' => $exception->id]);
    }

    private function forTenant(int $tenantId): Builder
    {
        return SettlementFinanceException::query()->where('tenant_id', $tenantId);
    }
}
