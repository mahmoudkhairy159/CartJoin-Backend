<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Payment\App\Enums\PaymentGatewayProviderCode;

final readonly class CaseLedger
{
    public function __construct(private CaseRepository $repository) {}

    public function query(string $area): Builder
    {
        return $this->repository->cases($area);
    }

    public function open(string $area, int $tenantId, string $kind, string $subjectKey, array $sources, string $reason,
        string $state = 'needs_review', ?CarbonInterface $dueAt = null): ReconciliationCase
    {
        $caseKind = ReconciliationKind::fromWire($kind);
        if ($area !== $caseKind->area() || ! preg_match('/^[a-z0-9:]+$/D', $subjectKey) || strlen($subjectKey) > 90
            || $state === 'resolved' || $state === 'checking') {
            throw new \InvalidArgumentException('Invalid reconciliation case.');
        }
        $caseState = ReconciliationState::fromWire($state);
        self::assertReason($reason);
        $values = array_intersect_key($sources, array_flip([
            'payment_id', 'payment_intent_id', 'payment_event_id', 'invoice_id', 'order_id', 'refund_id', 'amount', 'currency_id',
        ]));
        if ($provider = PaymentGatewayProviderCode::tryFromWire($sources['provider'] ?? null)) {
            $values['provider'] = $provider->wireName();
        }

        return DB::transaction(function () use ($area, $tenantId, $caseKind, $subjectKey, $reason, $caseState, $values, $dueAt): ReconciliationCase {
            $this->repository->lockTenant($tenantId);
            $case = $this->query($area)->where('tenant_id', $tenantId)->where('kind', $caseKind->value)
                ->where('subject_key', $subjectKey)->lockForUpdate()->first();
            if ($case !== null) {
                return $case;
            }

            $case = $this->query($area)->create([
                ...$values,
                'tenant_id' => $tenantId,
                'kind' => $caseKind->wireName(),
                'state' => $caseState->wireName(),
                'reason' => $reason,
                'subject_key' => $subjectKey,
                'public_id' => (string) Str::uuid(),
                'opened_at' => now(),
                // BE-3: decline work may defer its due date to the end of the
                // retry window; other kinds run as soon as their sweep sees them.
                'due_at' => $caseKind->isDeclineWork() ? ($dueAt ?? now()) : null,
                'revision' => 1,
                'attempts' => 0,
            ]);
            $this->repository->append($case, ReconciliationEventType::OPENED, $reason);

            return $case;
        }, 3);
    }

    public function resolve(string $area, int $tenantId, string $kind, string $subjectKey, string $reason): void
    {
        self::assertReason($reason);
        DB::transaction(function () use ($area, $tenantId, $kind, $subjectKey, $reason): void {
            $this->repository->lockTenant($tenantId);
            $case = $this->query($area)->where('tenant_id', $tenantId)->where('kind', ReconciliationKind::fromWire($kind)->value)
                ->where('subject_key', $subjectKey)->lockForUpdate()->first();
            if ($case !== null && $case->state !== 'resolved') {
                $this->recordResult($case, new CaseCheckResult('resolved', $reason));
            }
        }, 3);
    }

    public function locked(ReconciliationCase $case): ReconciliationCase
    {
        $this->repository->lockTenant((int) $case->tenant_id);

        return $this->query($case->area())->where('tenant_id', $case->tenant_id)->lockForUpdate()->findOrFail($case->id);
    }

    /**
     * Preserve the original provider event and dedupe evidence separately from ingestion.
     * The closure rechecks producer terms under this same tenant lock.
     */
    public function applyEvidence(ReconciliationCase $case, string $evidenceKey, Closure $transition, array $evidence = []): CaseCheckResult
    {
        return DB::transaction(function () use ($case, $evidenceKey, $transition, $evidence): CaseCheckResult {
            $current = $this->locked($case);
            $key = hash('sha256', 'evidence:'.$evidenceKey);
            $receipt = $this->repository->events($current)->where('event_key', $key)->first();
            if ($receipt !== null) {
                $context = json_decode($receipt->context, true, flags: JSON_THROW_ON_ERROR);

                return new CaseCheckResult($context['state'], $receipt->reason);
            }
            if ($current->state === 'resolved') {
                return new CaseCheckResult('resolved', $current->reason);
            }
            if ($current->revision !== $case->revision || $current->lease_token !== $case->lease_token) {
                return new CaseCheckResult('needs_review', 'check_superseded');
            }

            $result = $transition();
            self::assertReason($result->reason);
            if ($result->state === 'resolved' || in_array($result->reason, ['refund_rejected_final', 'refund_replacement_unavailable'], true)) {
                $this->repository->append($current, ReconciliationEventType::EVIDENCE_APPLIED, $result->reason,
                    key: $key, context: ['state' => $result->state, 'evidence' => $evidence]);
                $latest = $this->query($current->area())->where('tenant_id', $current->tenant_id)->findOrFail($current->id);
                if ($latest->state !== 'resolved' && $latest->revision === $current->revision && $latest->lease_token === $current->lease_token) {
                    $this->recordResult($latest, $result);
                }
            }

            return $result;
        }, 3);
    }

    public function finish(ReconciliationCase $case, CaseCheckResult $result, ?int $expectedRevision = null): void
    {
        DB::transaction(function () use ($case, $result, $expectedRevision): void {
            $locked = $this->locked($case);
            if ($locked->state === 'resolved' || ($expectedRevision !== null && $locked->revision !== $expectedRevision)
                || $locked->lease_token !== $case->lease_token) {
                return;
            }
            $this->recordResult($locked, $result);
        }, 3);
    }

    private function recordResult(ReconciliationCase $case, CaseCheckResult $result): void
    {
        self::assertReason($result->reason);
        $state = ReconciliationState::fromWire($result->state);
        $decline = ReconciliationKind::fromWire($case->kind)->isDeclineWork();
        $backoff = match (true) {
            $decline && $state === ReconciliationState::WAITING_FOR_EVIDENCE => [1, 5, 15],
            $state === ReconciliationState::CHECKING => [5, 15, 60],
            default => [],
        };
        $delay = $backoff[$case->attempts] ?? null;
        if ($backoff !== [] && $delay === null) {
            $state = ReconciliationState::NEEDS_REVIEW;
        }

        $case->update([
            'state' => $state->wireName(),
            'reason' => $result->reason,
            'revision' => $case->revision + 1,
            'attempts' => min($case->attempts + 1, 255),
            'due_at' => $delay === null ? null : now()->addMinutes($delay),
            'resolved_at' => $state === ReconciliationState::RESOLVED ? now() : null,
            'lease_token' => null,
            'lease_until' => null,
        ]);
        $this->repository->append($case,
            $state === ReconciliationState::RESOLVED ? ReconciliationEventType::RESOLVED : ReconciliationEventType::CHECK_COMPLETED,
            $result->reason);
    }

    private static function assertReason(string $reason): void
    {
        if (! preg_match('/^[a-z0-9_]{1,80}$/D', $reason)) {
            throw new \InvalidArgumentException('Reconciliation reasons must be machine codes.');
        }
    }
}
