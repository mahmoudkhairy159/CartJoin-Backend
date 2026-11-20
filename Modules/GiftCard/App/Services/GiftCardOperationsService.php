<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Modules\GiftCard\App\Enums\GiftCardCaseSeverity;
use Modules\GiftCard\App\Enums\GiftCardCaseStatus;
use Modules\GiftCard\App\Enums\GiftCardWorkStatus;
use Modules\GiftCard\App\Contracts\GiftCardOperationsInterface;
use Modules\GiftCard\App\Models\GiftCardCase;
use Modules\GiftCard\App\Models\GiftCardReconciliationRun;
use Modules\GiftCard\App\Repositories\GiftCardOperationsRepository;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class GiftCardOperationsService implements GiftCardOperationsInterface
{
    public function __construct(
        private GiftCardOperationsRepository $repository,
        private GiftCardCaseService $cases,
        private GiftCardReconciliationRunService $reconciliation,
        private GiftCardSecurityService $security,
        private GiftCardExportService $exports,
    ) {}

    public function cases(?int $tenantId, GiftCardCaseKind $kind, array $filters): array
    {
        $rows = $this->repository->cases($tenantId)->where('kind', $kind->value)
            ->when(isset($filters['status']), fn ($q) => $q->where('status', constant(GiftCardCaseStatus::class.'::'.strtoupper($filters['status']))->value))
            ->when(isset($filters['severity']), fn ($q) => $q->where('severity', constant(GiftCardCaseSeverity::class.'::'.strtoupper($filters['severity']))->value))
            ->when(isset($filters['rule']), fn ($q) => $q->where('rule', $filters['rule']))
            ->orderByDesc('last_seen_at')->orderByDesc('id')->paginate(ApiPagination::limit($filters['per_page'] ?? 25));

        return $this->page($rows, $this->caseRow(...));
    }

    public function case(?int $tenantId, GiftCardCaseKind $kind, string $publicId, Model $actor): array
    {
        $case = $this->cases->lookup($tenantId, $kind, $publicId);
        $permission = $kind === GiftCardCaseKind::RECONCILIATION ? 'gift-cards.reconciliation.manage' : 'gift-cards.security.manage';

        return $this->caseRow($case) + [
            'can_manage' => ! $case->status->isClosed() && (bool) $actor->hasPermission($permission),
            'can_hold' => $tenantId !== null && ! $case->status->isClosed() && $actor->hasPermission('gift-cards.suspend'),
            'can_release' => $tenantId !== null && ! $case->status->isClosed() && $actor->hasPermission('gift-cards.resume'),
            'history' => $this->repository->source('gift_card_case_events', (int) $case->tenant_id)->where('case_id', $case->id)
                ->orderByDesc('id')->limit(50)->get(['action', 'actor_id', 'actor_type', 'reason', 'details', 'created_at'])
                ->map(function (object $event): array {
                    $details = json_decode($event->details ?? '{}', true);

                    return [...(array) $event, 'details' => $details];
                })->all(),
        ];
    }

    public function command(?int $tenantId, GiftCardCaseKind $kind, string $publicId, string $action, Model $actor, array $input): array
    {
        $case = DB::transaction(function () use ($tenantId, $kind, $publicId, $action, $actor, $input): GiftCardCase {
            $case = $this->cases->transition($tenantId, $kind, $publicId, $action, $actor, $input);
            if ($action === 'recheck') {
                $this->reconciliation->queue((int) $case->tenant_id, $actor, 'case:'.$case->public_id.':'.$case->version);
            }

            return $case;
        }, 3);

        return $this->caseRow($case);
    }

    public function runs(?int $tenantId, array $filters, Model $actor): array
    {
        $scope = $this->repository->runs($tenantId);
        $rows = (clone $scope)->orderByDesc('id')->paginate(ApiPagination::limit($filters['per_page'] ?? 25));
        $last = $scope->where('status', GiftCardWorkStatus::SUCCEEDED->value)->latest('finished_at')->first();

        return [
            'runs' => $this->page($rows, $this->runRow(...)),
            'last_successful_run_at' => $last?->finished_at?->toISOString(),
            'can_manage' => (bool) $actor->hasPermission('gift-cards.reconciliation.manage'),
        ];
    }

    public function run(?int $tenantId, string $publicId, array $filters): array
    {
        $run = $this->repository->runs($tenantId)->where('public_id', $publicId)->firstOrFail();
        $findings = $this->repository->source('gift_card_reconciliation_findings', (int) $run->tenant_id)
            ->where('run_id', $run->id)->orderBy('id')->paginate(ApiPagination::limit($filters['per_page'] ?? 25));

        return $this->runRow($run) + [
            'findings' => $this->page($findings, fn (object $row): array => json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR)),
        ];
    }

    public function startRun(int $tenantId, Model $actor, string $key): array
    {
        return $this->runRow($this->reconciliation->queue($tenantId, $actor, $key));
    }

    public function legacyReconciliation(?int $tenantId): array
    {
        $lastRuns = $this->repository->runs($tenantId)->where('status', GiftCardWorkStatus::SUCCEEDED->value)
            ->selectRaw('MAX(id)')->groupBy('tenant_id');
        $latest = DB::table('gift_card_reconciliation_findings')->whereIn('run_id', $lastRuns)
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->select('tenant_id', 'snapshot')->cursor();

        $rows = [];
        foreach ($latest as $row) {
            $summary = json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR)['evidence']['legacy'] ?? null;
            if ($summary !== null) {
                $rows[$row->tenant_id.':'.$summary['public_id']] = ['tenant_id' => (int) $row->tenant_id] + $summary;
            }
        }

        return array_values($rows);
    }

    public function securityStatus(?int $tenantId): array
    {
        return $this->security->migrationStatus($tenantId);
    }

    public function exports(int $tenantId, int $actorId, array $filters): array
    {
        return $this->page($this->exports->recent($tenantId, $actorId, $filters), $this->exports->project(...));
    }

    public function exportStatus(int $tenantId, int $actorId, string $publicId): array
    {
        return $this->exports->status($tenantId, $actorId, $publicId);
    }

    public function download(int $tenantId, int $actorId, string $publicId): StreamedResponse
    {
        return $this->exports->download($tenantId, $actorId, $publicId);
    }

    private function caseRow(GiftCardCase $case): array
    {
        return [
            'public_id' => $case->public_id,
            'tenant_id' => (int) $case->tenant_id,
            'rule' => $case->rule,
            'status' => $case->status->key(),
            'severity' => $case->severity->key(),
            'card_public_id' => $case->card_public_id,
            'order_id' => $case->order_id,
            'refund_id' => $case->refund_id,
            'currency_id' => $case->currency_id,
            'expected_amount' => $case->expected_amount,
            'actual_amount' => $case->actual_amount,
            'evidence' => $case->evidence,
            'assignee_id' => $case->assignee_id,
            'assignee_type' => $case->assignee_type,
            'version' => $case->version,
            'first_seen_at' => $case->first_seen_at->toISOString(),
            'last_seen_at' => $case->last_seen_at->toISOString(),
            'verified_at' => $case->verified_at?->toISOString(),
            'resolved_at' => $case->resolved_at?->toISOString(),
        ];
    }

    private function runRow(GiftCardReconciliationRun $run): array
    {
        return [
            'public_id' => $run->public_id,
            'tenant_id' => (int) $run->tenant_id,
            'status' => $run->status->key(),
            'as_of' => $run->as_of->toISOString(),
            'cards_checked' => (int) $run->cards_checked,
            'finding_count' => (int) $run->finding_count,
            'liability' => $run->liability ?? [],
            'started_at' => $run->started_at?->toISOString(),
            'finished_at' => $run->finished_at?->toISOString(),
        ];
    }

    private function page(LengthAwarePaginator $paginator, callable $project): array
    {
        return [
            'items' => array_map($project, $paginator->items()),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}
