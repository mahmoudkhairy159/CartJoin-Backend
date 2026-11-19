<?php

declare(strict_types=1);

namespace Modules\Refund\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Contracts\CommissionClawbackPortInterface;
use Modules\Refund\App\Contracts\RefundCommissionClawbackReplayInterface;
use Modules\Refund\App\Contracts\RefundCommissionClawbackReplayRepositoryInterface;

final readonly class RefundCommissionClawbackReplayService implements RefundCommissionClawbackReplayInterface
{
    public function __construct(private RefundCommissionClawbackReplayRepositoryInterface $repository,
        private CommissionClawbackPortInterface $clawback, private TenantContextInterface $context) {}

    public function replayForOrderItems(int $tenantId, array $originalItemIds): void
    {
        abort_unless($tenantId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
        abort_unless(count($originalItemIds) <= 200 && array_filter($originalItemIds, fn ($id) => ! is_int($id) || $id < 1) === [], 422);
        $originalItemIds = array_values(array_unique($originalItemIds));
        if ($originalItemIds === []) {
            return;
        }
        DB::transaction(function () use ($tenantId, $originalItemIds): void {
            $afterId = 0;
            do {
                $page = $this->repository->page($tenantId, $originalItemIds, $afterId);
                foreach ($page as $refund) {
                    // Missing bindings and real failures propagate, preventing
                    // an upstream availability promotion from hiding lost debt.
                    $this->clawback->handle($refund);
                    $afterId = (int) $refund->id;
                }
            } while (count($page) === 200);
        });
    }
}
