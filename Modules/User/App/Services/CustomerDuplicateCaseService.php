<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\User\App\Contracts\CustomerDuplicateCaseServiceInterface;
use Modules\User\App\Repositories\CustomerDuplicateCaseRepository;

final readonly class CustomerDuplicateCaseService implements CustomerDuplicateCaseServiceInterface
{
    public function __construct(
        private CustomerDuplicateCaseRepository $cases,
        private AuditLogServiceInterface $audit,
    ) {}

    public function preview(int $first, int $second, Model $actor): array
    {
        [$first, $second] = [min($first, $second), max($first, $second)];

        return DB::transaction(function () use ($first, $second, $actor): array {
            $case = $this->cases->openCase($first, $second);
            $accounts = array_map(fn (int $id): array => [
                ...$this->cases->inventory($id), ...$this->cases->unresolvedObligations($id),
            ], [$first, $second]);
            $reviews = $this->cases->overlappingReviews($first, $second);
            $financialReview = collect($accounts)->contains(fn (array $account): bool =>
                $account['wallet_balances'] > 0 || $account['wallet_holds'] > 0 || $account['loyalty_balances'] > 0
                    || $account['open_orders'] > 0 || $account['open_refunds'] > 0 || $account['open_returns'] > 0
                    || $account['open_support_cases'] > 0
                    || $account['open_payments'] > 0
            );
            $this->audit->recordTransactional(null, 'customer_duplicate.previewed', $case, [], $actor);

            return [
                'id' => $case->id,
                'accounts' => $accounts,
                'overlapping_reviews' => $reviews,
                'financial_review_required' => $financialReview,
                'surviving_customer_id' => $case->surviving_customer_id,
                'proof_complete' => $case->proof_expires_at?->isFuture() === true
                    && $case->first_proof_version !== null && $case->second_proof_version !== null,
                'resolved_at' => $case->resolved_at?->toIso8601String(),
            ];
        }, 3);
    }
}
