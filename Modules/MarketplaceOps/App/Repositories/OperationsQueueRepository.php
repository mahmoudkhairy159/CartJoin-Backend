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
use Modules\Vendor\App\Enums\VendorDocumentType;

final class OperationsQueueRepository extends CustomBaseRepository implements OperationsQueueRepositoryInterface
{
    public function model(): string
    {
        return ServiceCase::class;
    }

    public function queue(OperationsContext $context, string $key, int $perPage = 15): LengthAwarePaginator
    {
        [$query, $owner] = match ($key) {
            'late-dispatch' => [$this->dispatch(), 'target'],
            'document-expiry' => [$this->documents(), 'link'],
            'required-evidence' => [$this->requiredEvidence(), 'requirement'],
            'participation' => [$this->participation(), 'link'],
            'offers-under-review' => [$this->offers(), 'product'],
            'open-returns' => [$this->returns(), 'order_record'],
            'payout-exceptions' => [$this->payouts(), 'payout'],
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
        return $this->scope(DB::table('orders as producer')->whereNotNull('producer.vendor_id')->where('producer.status', '<>', 'pending'), $context, 'producer')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('marketplace_order_service_targets as target')->whereColumn('target.tenant_id', 'producer.tenant_id')->whereColumn('target.order_id', 'producer.id'))->count();
    }

    private function dispatch(): Builder
    {
        return DB::table('marketplace_order_service_targets as target')->join('orders as producer', function ($join): void {
            $join->on('producer.id', '=', 'target.order_id')->on('producer.tenant_id', '=', 'target.tenant_id')->on('producer.vendor_id', '=', 'target.vendor_id');
        })->where('target.monitoring_reason', 1)->where('target.dispatch_evidence', '<>', 3)->whereNull('target.cancelled_at')
            ->whereNotIn('producer.status', ['cancelled', 'shipped', 'delivered', 'refunded', 'refund_requested'])->where('target.dispatch_due_at', '<', now())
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
        return DB::table('tenant_vendors as link')->whereIn('link.status', [1, 3, 4])
            ->select(['link.id as queue_id', 'link.tenant_id', 'link.vendor_id', 'link.id as source_id', 'link.status', 'link.updated_at as observed_at']);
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

    private function offers(): Builder
    {
        // UNDER_REVIEW is not rejection. A rejected-publication receipt will be a separate producer capability.
        return DB::table('products as product')->whereNotNull('product.vendor_id')->where('product.status', 5)
            ->select(['product.id as queue_id', 'product.tenant_id', 'product.vendor_id', 'product.id as source_id', 'product.sku as reference', 'product.status', 'product.updated_at as observed_at']);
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

    private function scope(Builder $query, OperationsContext $context, string $owner): Builder
    {
        return $query->when($context->tenantId !== null, fn ($q) => $q->where($owner.'.tenant_id', $context->tenantId))
            ->when($context->vendorId !== null, fn ($q) => $q->where($owner.'.vendor_id', $context->vendorId));
    }
}
