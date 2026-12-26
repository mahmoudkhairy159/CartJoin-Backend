<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Collection as EventCollection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Contracts\PaymentDeclineRepositoryInterface;
use Modules\Payment\App\Contracts\ReconciliationDeskRepositoryInterface;
use Modules\Payment\App\Models\PaymentReconciliationCase;
use Modules\Refund\App\Models\RefundReconciliationCase;

final class CaseRepository extends CustomBaseRepository implements PaymentDeclineRepositoryInterface, ReconciliationDeskRepositoryInterface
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

    private function desk(string $area, ?int $tenantId): Builder
    {
        return $this->cases($area)->with('currency:id,code')->when($tenantId !== null,
            fn (Builder $query) => $query->where('tenant_id', $tenantId));
    }

    public function deskPage(string $area, ?int $tenantId, array $filters): LengthAwarePaginator
    {
        return $this->desk($area, $tenantId)
            ->when(isset($filters['payment_id']), fn (Builder $query) => $this->forPaymentSource($query, (int) $filters['payment_id']))
            ->when(isset($filters['refund_id']), fn (Builder $query) => $query->where('refund_id', $filters['refund_id']))
            ->when(isset($filters['state']), fn (Builder $query) => $query->where('state', ReconciliationState::fromWire($filters['state'])->value))
            ->when(isset($filters['kind']), fn (Builder $query) => $query->where('kind', ReconciliationKind::fromWire($filters['kind'])->value))
            ->latest('id')->paginate(ApiPagination::limit($filters['per_page'] ?? 15));
    }

    public function byPublicId(string $area, ?int $tenantId, string $publicId): ReconciliationCase
    {
        return $this->desk($area, $tenantId)->where('public_id', $publicId)->firstOrFail();
    }

    public function lockByPublicId(string $area, int $tenantId, string $publicId): ReconciliationCase
    {
        return $this->desk($area, $tenantId)->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
    }

    private function forPaymentSource(Builder $cases, int $paymentId): Builder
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

    public function receipt(ReconciliationCase $case, string $key): ?object
    {
        return $this->events($case)->where('event_key', $key)->first();
    }

    public function timeline(ReconciliationCase $case): EventCollection
    {
        return $this->events($case)->latest('id')->limit(50)->get(['id', 'type', 'reason', 'actor_id', 'created_at']);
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

    public function declineForInvoice(int $tenantId, int $invoiceId): ?ReconciliationCase
    {
        return $this->cases('payment')->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)
            ->where('kind', ReconciliationKind::DECLINE_INVOICE_FINALIZATION->value)->first();
    }

    public function pendingOrderDecline(int $tenantId, int $orderId): bool
    {
        return $this->cases('payment')->where('tenant_id', $tenantId)
            ->where('kind', ReconciliationKind::DECLINE_CLEANUP->value)->where('order_id', $orderId)
            ->whereIn('state', [ReconciliationState::OPEN->value, ReconciliationState::WAITING_FOR_EVIDENCE->value])
            ->exists();
    }

    public function dueDeclines(int $tenantId, ?int $paymentId = null): Collection
    {
        return $this->cases('payment')->where('tenant_id', $tenantId)
            ->when($paymentId !== null, fn ($query) => $query->where('payment_id', $paymentId))
            ->whereIn('kind', [ReconciliationKind::DECLINE_CLEANUP->value, ReconciliationKind::DECLINE_INVOICE_FINALIZATION->value])
            ->whereIn('state', [ReconciliationState::OPEN->value, ReconciliationState::WAITING_FOR_EVIDENCE->value])
            ->where('due_at', '<=', now())->whereNull('lease_token')
            ->orderBy('due_at')->orderBy('id')->limit(50)->get();
    }
}
