<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Models\PaymentReconciliationCase;
use Modules\Refund\App\Models\RefundReconciliationCase;

final class CaseRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return PaymentReconciliationCase::class;
    }

    /** @return Builder<ReconciliationCase> */
    public function cases(string $area): Builder
    {
        return match ($area) {
            'payment' => PaymentReconciliationCase::query(),
            'refund' => RefundReconciliationCase::query(),
            default => throw new \InvalidArgumentException('Unknown reconciliation area.'),
        };
    }

    public function forPaymentSource(Builder $cases, int $paymentId): Builder
    {
        $table = $cases->getModel()->getTable();

        return $cases->where(function (Builder $matches) use ($table, $paymentId): void {
            $matches->where('payment_id', $paymentId)
                ->orWhere(function (Builder $unpublished) use ($table, $paymentId): void {
                    $unpublished->whereNull('payment_id')->where('kind', ReconciliationKind::HOSTED_ATTEMPT_UNKNOWN->value)
                        ->whereExists(fn (Query $published) => $published->selectRaw('1')->from('payments as published')
                            ->where('published.id', $paymentId)
                            ->whereColumn('published.tenant_id', $table.'.tenant_id')
                            ->whereColumn('published.payment_intent_id', $table.'.payment_intent_id')
                            ->whereNotExists(fn (Query $duplicate) => $duplicate->selectRaw('1')->from('payments as duplicate')
                                ->whereColumn('duplicate.tenant_id', 'published.tenant_id')
                                ->whereColumn('duplicate.payment_intent_id', 'published.payment_intent_id')
                                ->where('duplicate.id', '!=', $paymentId)));
                });
        });
    }

    public function events(ReconciliationCase $case): Query
    {
        return DB::table($case->area().'_reconciliation_case_events')
            ->where('tenant_id', $case->tenant_id)->where('case_id', $case->id);
    }

    public function append(ReconciliationCase $case, ReconciliationEventType $type, string $reason, ?int $actorId = null,
        ?string $key = null, ?string $fingerprint = null, array $context = []): void
    {
        DB::table($case->area().'_reconciliation_case_events')->insert([
            'tenant_id' => $case->tenant_id,
            'case_id' => $case->id,
            'type' => $type->value,
            'reason' => $reason,
            'actor_id' => $actorId,
            'event_key' => $key,
            'fingerprint' => $fingerprint,
            'context' => $context === [] ? null : json_encode($context, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }

    public function lockTenant(int $tenantId): void
    {
        abort_unless(DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']), 404);
    }
}
