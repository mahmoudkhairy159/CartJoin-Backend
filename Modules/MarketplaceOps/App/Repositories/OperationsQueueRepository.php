<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\MarketplaceOps\App\Contracts\OperationsQueueRepositoryInterface;
use Modules\MarketplaceOps\App\DTOs\OperationsContext;
use Modules\MarketplaceOps\App\Models\ServiceCase;
use Modules\Order\App\Enums\OrderQuantityReductionStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\OrderReturn\App\Enums\ReturnRefundProgress;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use Modules\Payment\App\Reconciliation\ReconciliationState;
use Modules\Product\App\Enums\ProductReviewAction;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Shipping\App\Enums\FulfillmentProjectionState;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Enums\BostaRemittanceStatus;
use Modules\Vendor\App\Enums\VendorDocumentType;

final class OperationsQueueRepository extends CustomBaseRepository implements OperationsQueueRepositoryInterface
{
    public function model(): string
    {
        return ServiceCase::class;
    }

    public function queue(OperationsContext $context, string $key, int $perPage = 15): LengthAwarePaginator
    {
        if ($context->vendorId !== null && in_array($key, ['settlement-review', 'return-refund-attention', 'cod-reconciliation',
            'payment-reconciliation', 'refund-reconciliation'], true)) {
            throw new ModelNotFoundException;
        }
        [$query, $owner] = match ($key) {
            'late-dispatch' => [$this->dispatch(), 'target'],
            'document-expiry' => [$this->documents(), 'link'],
            'required-evidence' => [$this->requiredEvidence(), 'requirement'],
            'participation' => [$this->participation(), 'link'],
            'offers-under-review' => [$this->offers(), 'product'],
            'publication-corrections' => [$this->offers(true), 'product'],
            'open-returns' => [$this->returns(), 'order_record'],
            'payout-exceptions' => [$this->payouts(), 'payout'],
            'fulfillment-attention' => [$this->fulfillmentAttention(), 'producer'],
            'delivery-attention' => [$this->deliveryAttention(), 'producer'],
            'settlement-review' => [$this->settlementReview(), 'producer'],
            'return-refund-attention' => [$this->returnRefundAttention(), 'producer'],
            'cod-reconciliation' => [$this->codReconciliation(), 'remittance'],
            'payment-reconciliation' => [$this->financeReconciliation('payment_reconciliation_cases'), 'finance'],
            'refund-reconciliation' => [$this->financeReconciliation('refund_reconciliation_cases'), 'finance'],
            default => throw new ModelNotFoundException,
        };

        $query = $this->scope($query, $context, $owner)
            ->leftJoin('vendors as queue_vendor', 'queue_vendor.id', '=', $owner.'.vendor_id')
            ->leftJoin('tenants as queue_store', 'queue_store.id', '=', $owner.'.tenant_id')
            ->leftJoin('tenant_translations as queue_store_local', fn ($join) => $join->on('queue_store_local.tenant_id', '=', 'queue_store.id')->where('queue_store_local.locale', app()->getLocale()))
            ->leftJoin('tenant_translations as queue_store_en', fn ($join) => $join->on('queue_store_en.tenant_id', '=', 'queue_store.id')->where('queue_store_en.locale', 'en'))
            ->leftJoin('vendor_translations as queue_vendor_local', fn ($join) => $join->on('queue_vendor_local.vendor_id', '=', 'queue_vendor.id')->where('queue_vendor_local.locale', app()->getLocale()))
            ->leftJoin('vendor_translations as queue_vendor_en', fn ($join) => $join->on('queue_vendor_en.vendor_id', '=', 'queue_vendor.id')->where('queue_vendor_en.locale', 'en'))
            ->selectRaw('COALESCE(queue_vendor_local.name, queue_vendor_en.name, queue_vendor.slug) as vendor_name')
            ->selectRaw('COALESCE(queue_store_local.name, queue_store_en.name, queue_store.code) as tenant_name')
            ->orderBy($owner.'.tenant_id')->orderBy('queue_id');
        if ($key === 'required-evidence') {
            $query->orderBy('document_type');
        }

        return $query->paginate(min(100, max(1, $perPage)));
    }

    public function pendingProjectionCount(OperationsContext $context): int
    {
        return $this->scope(DB::table('orders as producer')->whereNotNull('producer.vendor_id')->where('producer.status', '<>', OrderStatusCode::PENDING->value), $context, 'producer')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('marketplace_order_service_targets as target')->whereColumn('target.tenant_id', 'producer.tenant_id')->whereColumn('target.order_id', 'producer.id'))->count();
    }

    private function dispatch(): Builder
    {
        return DB::table('marketplace_order_service_targets as target')->join('orders as producer', function ($join): void {
            $join->on('producer.id', '=', 'target.order_id')->on('producer.tenant_id', '=', 'target.tenant_id')->on('producer.vendor_id', '=', 'target.vendor_id');
        })->where('target.monitoring_reason', 1)->where('target.dispatch_evidence', '<>', 3)->whereNull('target.cancelled_at')
            ->whereNotIn('producer.status', [OrderStatusCode::CANCELLED->value, OrderStatusCode::SHIPPED->value, OrderStatusCode::DELIVERED->value, OrderStatusCode::REFUNDED->value, OrderStatusCode::REFUND_REQUESTED->value])->where('target.dispatch_due_at', '<', now())
            // This is an actionable work queue; retain late dispatch history on the target, not as unfinished work.
            ->whereNull('target.dispatched_at')
            ->select(['target.id as queue_id', 'target.tenant_id', 'target.vendor_id', 'target.order_id as source_id', 'producer.order_number as reference', 'target.dispatch_due_at as due_at', 'target.dispatched_at', 'target.confirmed_at', 'target.updated_at as observed_at']);
    }

    private function documents(): Builder
    {
        return DB::table('vendor_documents as document')->join('tenant_vendors as link', 'link.vendor_id', '=', 'document.vendor_id')
            ->where('link.status', 2)->whereNotNull('document.expires_on')->whereDate('document.expires_on', '<=', now('UTC')->addDays(30)->toDateString())
            ->select(['document.id as queue_id', 'link.tenant_id', 'link.vendor_id', 'document.id as source_id', 'document.type as document_type', 'document.status', 'document.expires_on', 'document.updated_at as observed_at']);
    }

    private function participation(): Builder
    {
        return DB::table('tenant_vendors as link')
            ->join('vendors as participant', 'participant.id', '=', 'link.vendor_id')
            ->where(fn (Builder $attention) => $attention->whereIn('link.status', [1, 3, 4])->orWhere('participant.is_active', 0))
            ->select(['link.id as queue_id', 'link.tenant_id', 'link.vendor_id', 'link.id as source_id', 'link.status',
                'participant.is_active as vendor_is_active', 'link.updated_at as observed_at']);
    }

    private function requiredEvidence(): Builder
    {
        $union = null;
        foreach (VendorDocumentType::getValues() as $type) {
            $query = DB::table('tenant_vendors as link')->join('marketplace_service_policies as policy', 'policy.tenant_id', '=', 'link.tenant_id')
                ->where('link.status', 2)->where('policy.version', function ($latest): void {
                    $latest->selectRaw('MAX(current.version)')->from('marketplace_service_policies as current')->whereColumn('current.tenant_id', 'policy.tenant_id');
                })->whereJsonContains('policy.required_document_types', $type)
                ->whereNotExists(function ($document) use ($type): void {
                    $document->selectRaw('1')->from('vendor_documents as document')->whereColumn('document.vendor_id', 'link.vendor_id')
                        ->where('document.type', $type)->where('document.status', 2)->whereNotNull('document.path')->whereRaw("TRIM(document.path) <> ''")
                        ->where(fn ($validity) => $validity->whereNull('document.expires_on')->orWhereDate('document.expires_on', '>=', now('UTC')->toDateString()))
                        ->where(fn ($expiry) => $expiry->whereJsonDoesntContain('policy.required_expiry_types', $type)->orWhereNotNull('document.expires_on'));
                })->select(['link.id as queue_id', 'link.tenant_id', 'link.vendor_id', 'link.id as source_id', 'policy.id as policy_id', 'policy.version as policy_version', 'policy.published_at as observed_at'])
                ->selectRaw((int) $type.' as document_type');
            $union = $union === null ? $query : $union->unionAll($query);
        }

        return DB::query()->fromSub($union, 'requirement')->select('requirement.*');
    }

    private function offers(bool $corrections = false): Builder
    {
        $latest = DB::table('product_review_events as event')->selectRaw('MAX(event.id) as latest_id, event.product_id, event.tenant_id, event.vendor_id')
            ->groupBy('event.product_id', 'event.tenant_id', 'event.vendor_id');

        return DB::table('products as product')->whereNotNull('product.vendor_id')
            ->leftJoinSub($latest, 'latest_review', fn ($join) => $join->on('latest_review.product_id', '=', 'product.id')
                ->on('latest_review.tenant_id', '=', 'product.tenant_id')->on('latest_review.vendor_id', '=', 'product.vendor_id'))
            ->leftJoin('product_review_events as review', 'review.id', '=', 'latest_review.latest_id')
            ->where('product.status', $corrections ? ProductStatus::DRAFT->value : ProductStatus::UNDER_REVIEW->value)
            ->when($corrections, fn ($query) => $query->whereIn('review.action', [ProductReviewAction::REJECTED->value, ProductReviewAction::INVALIDATED->value]))
            // A correction and an invalidated review are distinct actual receipts;
            // legacy Under review rows remain honest about missing review evidence.
            ->select(['product.id as queue_id', 'product.tenant_id', 'product.vendor_id', 'product.id as source_id', 'product.sku as reference', 'product.status',
                'review.id as review_id', 'review.action as review_action', 'review.result_revision as review_revision', 'review.occurred_at as reviewed_at', 'product.updated_at as observed_at']);
    }

    private function returns(): Builder
    {
        return DB::table('return_requests as request')->join('orders as order_record', function ($join): void {
            $join->on('order_record.id', '=', 'request.order_id')->on('order_record.tenant_id', '=', 'request.tenant_id');
        })->whereNotNull('order_record.vendor_id')->whereIn('request.status', [1, 2, 4, 5])
            ->select(['request.id as queue_id', 'order_record.tenant_id', 'order_record.vendor_id', 'request.id as source_id', 'request.return_number as reference', 'request.status', 'request.updated_at as observed_at']);
    }

    private function payouts(): Builder
    {
        return DB::table('payouts as payout')->leftJoin('currencies as payout_currency', 'payout_currency.id', '=', 'payout.currency_id')->whereIn('payout.status', [3, 5])
            ->select(['payout.id as queue_id', 'payout.tenant_id', 'payout.vendor_id', 'payout.id as source_id', 'payout.payout_number as reference', 'payout.status', 'payout.amount', 'payout.currency_id', 'payout_currency.code as currency_code', 'payout.updated_at as observed_at']);
    }

    private function fulfillmentAttention(): Builder
    {
        return DB::table('shipment_fulfillment_projection_requests as projection')
            ->join('orders as producer', fn ($join) => $join->on('producer.id', '=', 'projection.order_id')
                ->on('producer.tenant_id', '=', 'projection.tenant_id'))
            ->whereIn('projection.state', [FulfillmentProjectionState::RETRY->value, FulfillmentProjectionState::ATTENTION->value])
            ->whereNotIn('producer.status', [OrderStatusCode::CANCELLED->value, OrderStatusCode::DELIVERED->value, OrderStatusCode::REFUNDED->value])
            ->select(['projection.id as queue_id', 'producer.tenant_id', 'producer.vendor_id', 'producer.id as source_id',
                'producer.order_number as reference', 'projection.state as status', 'projection.updated_at as observed_at']);
    }

    private function deliveryAttention(): Builder
    {
        return DB::table('bosta_bookings as booking')
            ->join('shipments as parcel', fn ($join) => $join->on('parcel.id', '=', 'booking.shipment_id')
                ->on('parcel.tenant_id', '=', 'booking.tenant_id'))
            ->join('orders as producer', fn ($join) => $join->on('producer.id', '=', 'parcel.order_id')
                ->on('producer.tenant_id', '=', 'parcel.tenant_id'))
            ->leftJoin('bosta_booking_observations as latest', function ($join): void {
                $join->on('latest.bosta_booking_id', '=', 'booking.id')->on('latest.tenant_id', '=', 'booking.tenant_id')
                    ->where('latest.corroborated', 1)->whereNotExists(function ($newer): void {
                        $newer->selectRaw('1')->from('bosta_booking_observations as candidate')
                            ->whereColumn('candidate.bosta_booking_id', 'latest.bosta_booking_id')
                            ->whereColumn('candidate.tenant_id', 'latest.tenant_id')->where('candidate.corroborated', 1)
                            ->where(fn ($query) => $query->whereColumn('candidate.occurred_at', '>', 'latest.occurred_at')
                                ->orWhere(fn ($same) => $same->whereColumn('candidate.occurred_at', 'latest.occurred_at')
                                    ->whereColumn('candidate.id', '>', 'latest.id')));
                    });
            })
            ->where('booking.is_test', 0)
            ->whereNotIn('producer.status', [OrderStatusCode::CANCELLED->value, OrderStatusCode::REFUNDED->value])
            ->where(function (Builder $attention): void {
                $attention->where('booking.status', BostaBookingStatus::REVIEW->value)
                    ->orWhereIn('latest.carrier_state', [46, 47, 49, 100, 101, 102, 103]);
            })
            ->select(['booking.id as queue_id', 'producer.tenant_id', 'producer.vendor_id', 'producer.id as source_id',
                'producer.order_number as reference', 'latest.carrier_state as status'])
            ->selectRaw('COALESCE(latest.occurred_at, booking.updated_at) as observed_at');
    }

    private function settlementReview(): Builder
    {
        return DB::table('orders as producer')->where(function (Builder $attention): void {
            $attention->whereNotNull('producer.settlement_review_at')
                ->orWhere(fn (Builder $cancelled) => $cancelled
                    ->where('producer.cancellation_refund_requested_at', '<', now()->subMinutes(15))
                    ->whereNull('producer.cancellation_refund_allocated_at'))
                ->orWhereExists(fn (Builder $reductions) => $reductions->selectRaw('1')
                    ->from('order_quantity_reductions as reduction')->whereColumn('reduction.order_id', 'producer.id')
                    ->whereColumn('reduction.tenant_id', 'producer.tenant_id')
                    ->where('reduction.status', OrderQuantityReductionStatus::ATTENTION->value))
                ->orWhereExists(fn (Builder $intents) => $intents->selectRaw('1')
                    ->from('payment_intents as attempt')->whereColumn('attempt.invoice_id', 'producer.invoice_id')
                    ->whereColumn('attempt.tenant_id', 'producer.tenant_id')
                    ->where('attempt.status', PaymentIntentStatusCode::PROCESSING->value))
                ->orWhereExists(fn (Builder $refunds) => $refunds->selectRaw('1')
                    ->from('refunds as refund')->whereColumn('refund.order_id', 'producer.id')
                    ->whereColumn('refund.tenant_id', 'producer.tenant_id')
                    ->where('refund.status', RefundStatus::PENDING->value)
                    ->where('refund.dispatch_started_at', '<', now()->subMinutes(15))
                    ->whereNull('refund.provider_refund_id'));
        })->select(['producer.id as queue_id', 'producer.tenant_id', 'producer.vendor_id', 'producer.id as source_id',
            'producer.order_number as reference', 'producer.status'])
            ->selectRaw('COALESCE(producer.settlement_review_at, producer.cancellation_refund_requested_at, producer.updated_at) as observed_at');
    }

    private function returnRefundAttention(): Builder
    {
        return DB::table('return_requests as request')->join('orders as producer',
            fn ($join) => $join->on('producer.id', '=', 'request.order_id')->on('producer.tenant_id', '=', 'request.tenant_id'))
            ->where('request.refund_progress', ReturnRefundProgress::ATTENTION->value)
            ->select(['request.id as queue_id', 'producer.tenant_id', 'producer.vendor_id', 'request.id as source_id',
                'request.return_number as reference', 'request.refund_progress as status', 'request.updated_at as observed_at']);
    }

    private function codReconciliation(): Builder
    {
        $source = DB::table('bosta_remittance_lines as line')->leftJoin('orders as producer',
            fn ($join) => $join->on('producer.id', '=', 'line.order_id')->on('producer.tenant_id', '=', 'line.tenant_id'))
            ->where('line.status', BostaRemittanceStatus::ATTENTION->value)
            ->select(['line.id as queue_id', 'line.tenant_id', 'producer.vendor_id', 'line.id as source_id',
                'producer.order_number as reference', 'line.status', 'line.checked_at as observed_at']);

        return DB::query()->fromSub($source, 'remittance')->select('remittance.*');
    }

    private function scope(Builder $query, OperationsContext $context, string $owner): Builder
    {
        return $query->when($context->tenantId !== null, fn ($q) => $q->where($owner.'.tenant_id', $context->tenantId))
            ->when($context->vendorId !== null, fn ($q) => $q->where($owner.'.vendor_id', $context->vendorId));
    }

    private function financeReconciliation(string $table): Builder
    {
        $cases = DB::table($table.' as ledger')
            ->leftJoin('currencies as currency', 'currency.id', '=', 'ledger.currency_id')
            ->leftJoin('orders as source_order', function ($join): void {
                $join->on('source_order.id', '=', 'ledger.order_id')->on('source_order.tenant_id', '=', 'ledger.tenant_id');
            })
            ->where('ledger.state', '!=', ReconciliationState::RESOLVED->value)
            ->select([
                'ledger.id as queue_id', 'ledger.tenant_id', 'ledger.id as source_id', 'ledger.public_id as case_id',
                'ledger.state as status', 'ledger.kind', 'ledger.reason', 'ledger.payment_id', 'ledger.refund_id',
                'ledger.order_id', 'ledger.invoice_id', 'ledger.amount', 'ledger.currency_id', 'currency.code as currency_code',
                'ledger.opened_at as observed_at', 'ledger.due_at',
            ])
            ->selectRaw('NULL as vendor_id, COALESCE(source_order.order_number, ledger.public_id) as reference');

        return DB::query()->fromSub($cases, 'finance')->select('finance.*');
    }
}
