<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentRepositoryInterface;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentServiceInterface;
use Modules\Shipping\App\Contracts\FulfillmentEvidenceEvaluatorInterface;
use Modules\Shipping\App\DTOs\FulfillmentAssessment;

final class FulfillmentAssessmentService implements FulfillmentAssessmentServiceInterface
{
    public function __construct(
        private readonly TenantContextInterface $context,
        private readonly FulfillmentAssessmentRepositoryInterface $repository,
        private readonly FulfillmentEvidenceEvaluatorInterface $evaluator,
    ) {}

    public function forOrder(int $tenantId, int $orderId): FulfillmentAssessment
    {
        if ($tenantId < 1 || $orderId < 1 || $this->context->id() !== $tenantId) {
            throw new ModelNotFoundException;
        }

        return DB::transaction(function () use ($tenantId, $orderId): FulfillmentAssessment {
            $input = $this->repository->lockedInput($tenantId, $orderId);

            return $this->evaluator->assess($input['snapshot'], $input['manifest'], $input['evidence'], CarbonImmutable::now('UTC'));
        }, 3);
    }
}
