<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Shipping\App\Contracts\DeliveredOrderLinesInterface;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentRepositoryInterface;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentServiceInterface;
use Modules\Shipping\App\Contracts\FulfillmentEvidenceEvaluatorInterface;
use Modules\Shipping\App\DTOs\FulfillmentAssessment;

final class FulfillmentAssessmentService implements DeliveredOrderLinesInterface, FulfillmentAssessmentServiceInterface
{
    public function __construct(
        private readonly TenantContextInterface $context,
        private readonly FulfillmentAssessmentRepositoryInterface $repository,
        private readonly FulfillmentEvidenceEvaluatorInterface $evaluator,
    ) {}

    public function forOrder(int $tenantId, int $orderId): FulfillmentAssessment
    {
        $this->guard($tenantId, $orderId);

        return DB::transaction(function () use ($tenantId, $orderId): FulfillmentAssessment {
            $input = $this->repository->lockedInput($tenantId, $orderId);

            return $this->evaluator->assess($input['snapshot'], $input['manifest'], $input['evidence'], CarbonImmutable::now('UTC'));
        }, 3);
    }

    public function deliveredLines(int $tenantId, int $orderId): array
    {
        $this->guard($tenantId, $orderId);

        return DB::transaction(function () use ($tenantId, $orderId): array {
            $input = $this->repository->lockedInput($tenantId, $orderId);
            $assessment = $this->evaluator->assess($input['snapshot'], $input['manifest'], $input['evidence'], CarbonImmutable::now('UTC'));
            $result = ['has_manifest' => $input['manifest'] !== [] || $input['evidence'] !== [], 'lines' => []];
            if (! $assessment->packingComplete || $assessment->isTest || $assessment->blockers !== []) {
                return $result;
            }

            $delivered = array_column($assessment->parcels, 'delivered_at', 'shipment_id');
            foreach ($input['snapshot']['allocations'] as $allocation) {
                $time = $delivered[$allocation['shipment_id']] ?? null;
                if ($time !== null) {
                    $result['lines'][$allocation['order_item_id']][] = [
                        'quantity' => $allocation['quantity'],
                        'delivered_at' => $time,
                    ];
                }
            }

            return $result;
        }, 3);
    }

    private function guard(int $tenantId, int $orderId): void
    {
        if ($tenantId < 1 || $orderId < 1 || $this->context->id() !== $tenantId) {
            throw new ModelNotFoundException;
        }
    }
}
