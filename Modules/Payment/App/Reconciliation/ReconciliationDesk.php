<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

use App\Support\ApiPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Payment\App\Jobs\RunReconciliationCheck;

final readonly class ReconciliationDesk implements ReconciliationDeskInterface
{
    public function __construct(private CaseRepository $repository) {}

    public function index(string $area, ?int $tenantId, array $filters, bool $review, bool $replace): array
    {
        $sourceId = $area === 'payment' ? ($filters['payment_id'] ?? null) : ($filters['refund_id'] ?? null);
        $page = $this->scoped($area, $tenantId)->with('currency:id,code')
            ->when(isset($filters['payment_id']), fn (Builder $query) => $this->repository->forPaymentSource($query, (int) $filters['payment_id']))
            ->when(isset($filters['refund_id']), fn (Builder $query) => $query->where('refund_id', $filters['refund_id']))
            ->when(isset($filters['state']), fn (Builder $query) => $query->where('state', ReconciliationState::fromWire($filters['state'])->value))
            ->when(isset($filters['kind']), fn (Builder $query) => $query->where('kind', ReconciliationKind::fromWire($filters['kind'])->value))
            ->latest('id')->paginate(ApiPagination::limit($filters['per_page'] ?? 15));

        return [
            'items' => $page->getCollection()->map(fn (ReconciliationCase $case) => [
                ...$this->view($case, $review, $replace),
                ...($sourceId === null ? [] : ['matched_source_id' => (int) $sourceId]),
            ])->all(),
            'pagination' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(), 'total' => $page->total(),
            ],
        ];
    }

    public function show(string $area, ?int $tenantId, string $publicId, bool $review, bool $replace): array
    {
        $case = $this->scoped($area, $tenantId)->with('currency:id,code')->where('public_id', $publicId)->firstOrFail();

        return $this->detail($case, $review, $replace);
    }

    public function command(string $area, int $tenantId, string $publicId, int $actorId, string $action,
        array $input, bool $review, bool $replace): array
    {
        $command = ReconciliationEventType::fromWire(match ($action) {
            'assign' => 'assigned',
            'request-check' => 'check_requested',
            'submit-evidence' => 'evidence_submitted',
            'replace-failed-leg' => 'replacement_requested',
        });
        $key = hash('sha256', 'command:'.strtolower($input['request_key']));
        $evidence = [
            'event_id' => isset($input['event_id']) ? (int) $input['event_id'] : null,
            'reference' => $input['reference'] ?? null,
        ];
        $fingerprint = hash('sha256', json_encode([$actorId, $action, (int) $input['revision'], $evidence], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($area, $tenantId, $publicId, $actorId, $action, $input, $review, $replace, $command, $key, $evidence, $fingerprint): array {
            $this->repository->lockTenant($tenantId);
            $case = $this->scoped($area, $tenantId)->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            $receipt = $this->repository->events($case)->where('event_key', $key)->first();
            if ($receipt !== null) {
                abort_unless(hash_equals($receipt->fingerprint, $fingerprint), 409, __('payment::reconciliation.conflict'));

                return json_decode($receipt->context, true, flags: JSON_THROW_ON_ERROR)['response'];
            }
            abort_unless($case->revision === (int) $input['revision'], 409, __('payment::reconciliation.conflict'));
            abort_unless(in_array($action, $this->actions($case, $review, $replace), true), 409, __('payment::reconciliation.conflict'));
            if ($evidence['event_id'] !== null) {
                abort_unless(DB::table('payment_events')->where('tenant_id', $tenantId)->where('id', $evidence['event_id'])->exists(), 404);
            }

            $updates = ['revision' => $case->revision + 1];
            if ($action === 'assign') {
                $updates['owner_id'] = $actorId;
            } else {
                $updates += ['state' => 'checking', 'due_at' => now(), 'attempts' => 0];
            }
            $case->update($updates);
            $response = $this->view($case, $review, $replace);
            $this->repository->append($case, $command, $command->wireName(), $actorId, $key, $fingerprint,
                ['evidence' => $evidence, 'response' => $response]);
            if ($action !== 'assign') {
                $caseId = (int) $case->id;
                DB::afterCommit(static function () use ($tenantId, $area, $caseId): void {
                    try {
                        RunReconciliationCheck::dispatch($tenantId, $area, $caseId);
                    } catch (\Throwable $error) {
                        Log::warning('A reconciliation check will be recovered by the scheduled sweep.', [
                            'tenant_id' => $tenantId, 'area' => $area, 'case_id' => $caseId, 'error_type' => $error::class,
                        ]);
                    }
                });
            }

            return $response;
        }, 3);
    }

    private function scoped(string $area, ?int $tenantId): Builder
    {
        return $this->repository->cases($area)->when($tenantId !== null,
            fn (Builder $query) => $query->where('tenant_id', $tenantId));
    }

    private function detail(ReconciliationCase $case, bool $review, bool $replace): array
    {
        $events = $this->repository->events($case)->latest('id')->limit(50)
            ->get(['id', 'type', 'reason', 'actor_id', 'created_at']);

        return [
            ...$this->view($case, $review, $replace),
            'events' => $events->map(fn (object $event): array => [
                'id' => (int) $event->id,
                'type' => ReconciliationEventType::from((int) $event->type)->wireName(),
                'reason' => $event->reason,
                'actor_id' => $event->actor_id === null ? null : (int) $event->actor_id,
                'created_at' => Carbon::parse($event->created_at)->toIso8601String(),
            ])->all(),
        ];
    }

    private function view(ReconciliationCase $case, bool $review, bool $replace): array
    {
        return [
            'id' => $case->public_id,
            'tenant_id' => (int) $case->tenant_id,
            'kind' => $case->kind,
            'state' => $case->state,
            'reason' => $case->reason,
            'owner_id' => $case->owner_id,
            'invoice_id' => $case->invoice_id,
            'order_id' => $case->order_id,
            'refund_id' => $case->refund_id,
            'payment_id' => $case->payment_id,
            'payment_intent_id' => $case->payment_intent_id,
            'payment_event_id' => $case->payment_event_id,
            'amount' => $case->amount,
            'currency_id' => $case->currency_id,
            'currency_code' => $case->currency?->code,
            'provider' => $case->provider,
            'revision' => $case->revision,
            'opened_at' => $case->opened_at->toIso8601String(),
            'due_at' => $case->due_at?->toIso8601String(),
            'resolved_at' => $case->resolved_at?->toIso8601String(),
            'actions' => $this->actions($case, $review, $replace),
        ];
    }

    private function actions(ReconciliationCase $case, bool $review, bool $replace): array
    {
        if (in_array($case->state, ['resolved', 'checking'], true)) {
            return [];
        }
        $actions = $review ? ['assign', 'request-check'] : [];
        if ($review && ! ReconciliationKind::fromWire($case->kind)->isDeclineWork()) {
            $actions[] = 'submit-evidence';
        }
        if ($replace && $case->kind === 'refund_source_attention' && $case->reason === 'refund_rejected_final') {
            $actions[] = 'replace-failed-leg';
        }

        return $actions;
    }
}
