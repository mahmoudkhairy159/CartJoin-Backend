<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\MarketplaceOps\App\Contracts\OperationsRepositoryInterface;
use Modules\MarketplaceOps\App\DTOs\OperationsContext;
use Modules\MarketplaceOps\App\Enums\OperationsActorType;
use Modules\MarketplaceOps\App\Enums\ServiceCaseEventKind;
use Modules\MarketplaceOps\App\Enums\ServiceCaseStatus;
use Modules\MarketplaceOps\App\Models\PolicyAcceptance;
use Modules\MarketplaceOps\App\Models\ServiceCase;
use Modules\MarketplaceOps\App\Models\ServiceCaseEvent;
use Modules\MarketplaceOps\App\Models\ServicePolicy;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Vendor\App\Enums\VendorDocumentType;

class OperationsRepository extends CustomBaseRepository implements OperationsRepositoryInterface
{
    public function model(): string
    {
        return ServiceCase::class;
    }

    public function lockTenant(int $tenantId): void
    {
        if (! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id'])) {
            throw new ModelNotFoundException;
        }
    }

    public function relationship(int $tenantId, int $vendorId, bool $approvedOnly = false, bool $lock = false): object
    {
        $query = DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId);
        if ($approvedOnly) {
            $query->where('status', 2)->whereExists(function ($company): void {
                $company->selectRaw('1')->from('vendors')->whereColumn('vendors.id', 'tenant_vendors.vendor_id')->where('vendors.is_active', 1);
            });
        }
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? throw new ModelNotFoundException;
    }

    public function assertActor(OperationsContext $context): void
    {
        $query = match ($context->actorType) {
            OperationsActorType::PLATFORM => DB::table('admins')->where('id', $context->actorId),
            OperationsActorType::TENANT => DB::table('tenant_admins')->where('id', $context->actorId)->where('tenant_id', $context->requiredTenantId()),
            OperationsActorType::VENDOR => DB::table('vendor_admins')->where('id', $context->actorId)->where('vendor_id', $context->vendorId),
            default => throw new ModelNotFoundException,
        };
        if ($context->actorType !== OperationsActorType::PLATFORM) {
            $query->whereNull('deleted_by_user_at');
        }
        if (! $query->where('is_active', 1)->where('blocked', 0)->exists()) {
            throw new ModelNotFoundException;
        }
    }

    public function policyByRequest(int $tenantId, string $key): ?ServicePolicy
    {
        return ServicePolicy::query()->where('tenant_id', $tenantId)->where('idempotency_key', $key)->with('translations')->first();
    }

    public function latestPolicy(int $tenantId, ?string $asOf = null): ?ServicePolicy
    {
        return ServicePolicy::query()->where('tenant_id', $tenantId)->when($asOf !== null, fn ($q) => $q->where('published_at', '<=', $asOf))->with('translations')->orderByDesc('version')->first();
    }

    public function findPolicy(int $tenantId, int $id): ServicePolicy
    {
        return ServicePolicy::query()->where('tenant_id', $tenantId)->with('translations')->findOrFail($id);
    }

    public function policies(int $tenantId): Collection
    {
        return ServicePolicy::query()->where('tenant_id', $tenantId)->with('translations')->orderByDesc('version')->get();
    }

    public function createPolicy(array $data): ServicePolicy
    {
        return ServicePolicy::create($data)->load('translations');
    }

    public function acceptance(int $tenantId, int $vendorId, int $policyId): ?PolicyAcceptance
    {
        return PolicyAcceptance::query()->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('policy_id', $policyId)->first();
    }

    public function createAcceptance(array $data): PolicyAcceptance
    {
        return PolicyAcceptance::create($data);
    }

    public function missingPublicationEvidence(int $vendorId, array $requiredTypes, array $expiryTypes): array
    {
        $missing = [];
        foreach ($requiredTypes as $type) {
            $document = $this->publicationDocuments((int) $type)->where('vendor_id', $vendorId)
                ->when(in_array($type, $expiryTypes, true), fn ($expiry) => $expiry->whereNotNull('expires_on'))
                ->lockForUpdate()->first(['id']);
            if (! $document) {
                $missing[] = (int) $type;
            }
        }

        return $missing;
    }

    public function requireCurrentPublicationEvidence(Builder $products): Builder
    {
        // A first-party offer or a tenant without a service policy has no
        // vendor evidence requirement.
        $unmetPolicies = DB::table('marketplace_service_policies as policy')
            ->selectRaw('1')->whereColumn('policy.tenant_id', 'products.tenant_id')
            ->whereNotExists(fn (QueryBuilder $newer) => $newer->selectRaw('1')
                ->from('marketplace_service_policies as newer')
                ->whereColumn('newer.tenant_id', 'policy.tenant_id')->whereColumn('newer.version', '>', 'policy.version'))
            ->where(function (QueryBuilder $unmet): void {
                $unmet->whereNotExists(fn (QueryBuilder $acceptance) => $acceptance->selectRaw('1')
                    ->from('marketplace_policy_acceptances as acceptance')
                    ->whereColumn('acceptance.tenant_id', 'policy.tenant_id')
                    ->whereColumn('acceptance.vendor_id', 'products.vendor_id')
                    ->whereColumn('acceptance.policy_id', 'policy.id')
                    ->whereColumn('acceptance.policy_hash', 'policy.policy_hash'));

                foreach (VendorDocumentType::getValues() as $type) {
                    $unmet->orWhere(fn (QueryBuilder $evidence) => $evidence
                        ->whereJsonContains('policy.required_document_types', $type)
                        ->whereNotExists($this->publicationDocuments($type)->selectRaw('1')
                            ->whereColumn('vendor_id', 'products.vendor_id')
                            ->where(fn (QueryBuilder $expiry) => $expiry
                                ->whereJsonDoesntContain('policy.required_expiry_types', $type)->orWhereNotNull('expires_on'))));
                }
            });

        return $products->where(fn (Builder $visible) => $visible
            ->whereNull('products.vendor_id')->orWhereNotExists($unmetPolicies));
    }

    private function publicationDocuments(int $type): QueryBuilder
    {
        return DB::table('vendor_documents')->where('type', $type)->where('status', 2)
            ->whereNotNull('path')->whereRaw("TRIM(path) <> ''")
            ->where(fn (QueryBuilder $valid) => $valid->whereNull('expires_on')
                ->orWhere('expires_on', '>=', now('UTC')->toDateString()));
    }

    public function reviewers(int $tenantId): Collection
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->where('is_active', 1)->where('blocked', 0)->whereNull('deleted_by_user_at')
            ->with(['role' => fn ($q) => $q->where('tenant_id', $tenantId)])
            ->orderByDesc('is_owner')->orderBy('id')->get(['id', 'tenant_id', 'role_id', 'name', 'is_owner'])
            ->filter(fn (TenantAdmin $staff) => $staff->hasPermission('marketplace-operations.show') && $staff->hasPermission('marketplace-cases.review'))->values();
    }

    public function caseByRequest(int $tenantId, int $vendorId, string $key): ?ServiceCase
    {
        return ServiceCase::query()->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('idempotency_key', $key)->first();
    }

    public function participants(int $tenantId, string $search = '', int $perPage = 25): LengthAwarePaginator
    {
        return DB::table('tenant_vendors as participation')->join('vendors as vendor', 'vendor.id', '=', 'participation.vendor_id')
            ->leftJoin('vendor_translations as local_name', fn ($join) => $join->on('local_name.vendor_id', '=', 'vendor.id')->where('local_name.locale', app()->getLocale()))
            ->leftJoin('vendor_translations as english_name', fn ($join) => $join->on('english_name.vendor_id', '=', 'vendor.id')->where('english_name.locale', 'en'))
            ->where('participation.tenant_id', $tenantId)->when(trim($search) !== '', fn ($q) => $q->where(function ($match) use ($search): void {
                $term = '%'.trim($search).'%';
                $match->where('vendor.slug', 'like', $term)->orWhere('local_name.name', 'like', $term)->orWhere('english_name.name', 'like', $term);
            }))->select(['vendor.id', 'participation.status'])->selectRaw('COALESCE(local_name.name, english_name.name, vendor.slug) as name')
            ->orderBy('vendor.id')->paginate(min(100, max(1, $perPage)));
    }

    public function listCases(OperationsContext $context, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->decoratedCases($context)->filter($filters)->orderByDesc('marketplace_service_cases.id')->paginate(min(100, max(1, $perPage)));
    }

    public function findCase(OperationsContext $context, int $id): ServiceCase
    {
        $case = $this->decoratedCases($context)->where('marketplace_service_cases.id', $id)->firstOrFail();
        $events = $this->caseEvents($context, $id, null, 100);
        $case->setRelation('events', $events->reverse()->values());

        return $case;
    }

    public function caseEvents(OperationsContext $context, int $id, ?int $beforeId = null, int $perPage = 50): Collection
    {
        $case = $this->scopedCases($context)->whereKey($id)->firstOrFail();

        $table = 'marketplace_service_case_events';

        return ServiceCaseEvent::query()->where($table.'.tenant_id', $case->tenant_id)->where($table.'.vendor_id', $case->vendor_id)
            ->where($table.'.case_id', $case->id)->when($beforeId !== null, fn ($q) => $q->where($table.'.id', '<', $beforeId))
            ->leftJoin('tenant_admins as event_store_actor', fn ($join) => $join->on('event_store_actor.id', '=', $table.'.actor_id')->on('event_store_actor.tenant_id', '=', $table.'.tenant_id')->where($table.'.actor_type', OperationsActorType::TENANT->value))
            ->leftJoin('vendor_admins as event_vendor_actor', fn ($join) => $join->on('event_vendor_actor.id', '=', $table.'.actor_id')->on('event_vendor_actor.vendor_id', '=', $table.'.vendor_id')->where($table.'.actor_type', OperationsActorType::VENDOR->value))
            ->leftJoin('admins as event_platform_actor', fn ($join) => $join->on('event_platform_actor.id', '=', $table.'.actor_id')->where($table.'.actor_type', OperationsActorType::PLATFORM->value))
            ->select($table.'.*')->selectRaw('COALESCE(event_store_actor.name, event_vendor_actor.name, event_platform_actor.name) as actor_name')
            ->orderByDesc($table.'.id')->limit(min(100, max(1, $perPage)))->get();
    }

    public function lockCase(OperationsContext $context, int $id): ServiceCase
    {
        // Lock only the case row, never the display joins or aggregate rows.
        return $this->scopedCases($context)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function createCase(array $data): ServiceCase
    {
        return ServiceCase::create($data);
    }

    public function updateCase(ServiceCase $case, array $data): void
    {
        $case->fill($data)->save();
    }

    public function eventByRequest(ServiceCase $case, string $key): ?ServiceCaseEvent
    {
        return ServiceCaseEvent::query()->where('tenant_id', $case->tenant_id)->where('vendor_id', $case->vendor_id)->where('case_id', $case->id)->where('idempotency_key', $key)->first();
    }

    public function appendEvent(array $data): ServiceCaseEvent
    {
        return ServiceCaseEvent::create($data);
    }

    public function sourceOrder(int $tenantId, int $vendorId, int $id): object
    {
        $order = DB::table('orders')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('id', $id)
            ->first(['id', 'tenant_id', 'vendor_id', 'order_number', 'status']) ?? throw new ModelNotFoundException;
        $order->status = OrderStatusCode::from((int) $order->status)->wireName();

        return $order;
    }

    public function sourceDocument(int $vendorId, int $id): object
    {
        return DB::table('vendor_documents')->where('vendor_id', $vendorId)->where('id', $id)
            ->first(['id', 'vendor_id', 'type', 'status', 'expires_on']) ?? throw new ModelNotFoundException;
    }

    public function lateDispatchTarget(int $tenantId, int $vendorId, int $orderId): bool
    {
        return DB::table('marketplace_order_service_targets')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('order_id', $orderId)
            ->where('monitoring_reason', 1)->whereNotNull('dispatch_due_at')->where('dispatch_due_at', '<', now())
            ->whereNull('cancelled_at')->where('dispatch_evidence', '<>', 3)
            ->where(fn ($q) => $q->whereNull('dispatched_at')->orWhereColumn('dispatched_at', '>', 'dispatch_due_at'))->exists();
    }

    public function caseCounts(OperationsContext $context): array
    {
        $counts = $this->scopedCases($context)->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $overdue = $this->scopedCases($context)->whereIn('status', [1, 2, 3])->whereNotNull('due_at')->where('due_at', '<', now())->count();

        return ['open' => (int) ($counts[1] ?? 0), 'response_received' => (int) ($counts[2] ?? 0), 'warning' => (int) ($counts[3] ?? 0), 'resolved' => (int) ($counts[4] ?? 0), 'dismissed' => (int) ($counts[5] ?? 0), 'overdue' => $overdue];
    }

    private function scopedCases(OperationsContext $context): Builder
    {
        $query = ServiceCase::query();
        if ($context->tenantId !== null) {
            $query->where('marketplace_service_cases.tenant_id', $context->tenantId);
        }
        if ($context->vendorId !== null) {
            $query->where('marketplace_service_cases.vendor_id', $context->vendorId);
        }

        return $query;
    }

    private function decoratedCases(OperationsContext $context): Builder
    {
        return $this->scopedCases($context)
            ->leftJoin('tenant_admins as case_owner', function ($join): void {
                $join->on('case_owner.id', '=', 'marketplace_service_cases.owner_id')->on('case_owner.tenant_id', '=', 'marketplace_service_cases.tenant_id');
            })
            ->leftJoin('vendors as case_vendor', 'case_vendor.id', '=', 'marketplace_service_cases.vendor_id')
            ->leftJoin('tenants as case_store', 'case_store.id', '=', 'marketplace_service_cases.tenant_id')
            ->leftJoin('tenant_translations as case_store_local', fn ($join) => $join->on('case_store_local.tenant_id', '=', 'case_store.id')->where('case_store_local.locale', app()->getLocale()))
            ->leftJoin('tenant_translations as case_store_en', fn ($join) => $join->on('case_store_en.tenant_id', '=', 'case_store.id')->where('case_store_en.locale', 'en'))
            ->leftJoin('vendor_translations as case_vendor_local', function ($join): void {
                $join->on('case_vendor_local.vendor_id', '=', 'case_vendor.id')->where('case_vendor_local.locale', app()->getLocale());
            })
            ->leftJoin('vendor_translations as case_vendor_en', function ($join): void {
                $join->on('case_vendor_en.vendor_id', '=', 'case_vendor.id')->where('case_vendor_en.locale', 'en');
            })
            ->select('marketplace_service_cases.*', 'case_owner.name as owner_name', 'case_owner.is_active as owner_active')
            ->selectRaw('COALESCE(case_vendor_local.name, case_vendor_en.name, case_vendor.slug) as vendor_name')
            ->selectRaw('COALESCE(case_store_local.name, case_store_en.name, case_store.code) as tenant_name')
            ->withMax(['events as latest_warning_id' => fn ($q) => $q->where('event_kind', ServiceCaseEventKind::REVIEW->value)->where('to_status', ServiceCaseStatus::WARNING->value)], 'id')
            ->withMax(['events as latest_appeal_id' => fn ($q) => $q->where('event_kind', ServiceCaseEventKind::APPEAL->value)], 'id');
    }
}
