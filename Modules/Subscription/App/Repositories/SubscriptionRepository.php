<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Exceptions\OfferUnavailableException;
use Modules\Subscription\App\Models\SubscriptionAuditEntry;
use Modules\Subscription\App\Models\SubscriptionChangeRequest;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\SubscriptionPaymentEvent;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Subscription\App\Models\SubscriptionQuote;
use Modules\Subscription\App\Models\TenantSubscription;
use Modules\Subscription\App\Support\PackageFeatureCatalog;
use Prettus\Repository\Eloquent\BaseRepository;

final class SubscriptionRepository extends BaseRepository
{
    public function model(): string
    {
        return TenantSubscription::class;
    }

    public function plans(bool $public = false, array $filters = [])
    {
        return $this->orderedPlans()->with('translations')->filter($filters)
            ->when($public, fn (Builder $offers) => $offers->acquirable())
            ->get();
    }

    public function planPage(bool $acquirable, array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->filteredPlans($filters)->when($acquirable, fn (Builder $plans) => $plans->acquirable())
            ->with('translations')->paginate($perPage, ['*'], 'page', $page);
    }

    public function publicPlanCatalog(array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $standardSlugs = array_keys(SubscriptionPlan::STANDARD_PACKAGES);
        $placeholders = implode(', ', array_fill(0, count($standardSlugs), '?'));

        // The first pricing page contains both cadences for each standard package.
        return $this->filteredPlans($filters)->acquirable()->reorder()
            ->orderByRaw("case when slug in ({$placeholders}) then 0 else 1 end", $standardSlugs)
            ->orderBy('slug')->orderByDesc('version')
            ->with('translations:subscription_plan_id,locale,name,description')
            ->paginate($perPage, ['id', 'slug', 'version', 'billing_cycle', 'currency_code', 'price', 'trial_days', 'grace_days',
                'max_products', 'max_staff', 'max_branches', 'max_orders', 'max_vendors', 'marketplace_enabled', 'feature_keys', 'feature_catalog_version', 'is_test'], 'page', $page);
    }

    private function filteredPlans(array $filters): Builder
    {
        $query = $this->orderedPlans()->filter(isset($filters['search']) ? ['search' => $filters['search']] : []);
        foreach (['id', 'slug', 'currency_code', 'marketplace_enabled', 'is_active', 'is_published', 'is_test'] as $column) {
            if (array_key_exists($column, $filters)) {
                $query->where($column, $filters[$column]);
            }
        }

        return $query;
    }

    private function orderedPlans(): Builder
    {
        return SubscriptionPlan::query()->orderBy('slug')->orderByDesc('version');
    }

    public function plan(int $id, bool $lock = false): SubscriptionPlan
    {
        return SubscriptionPlan::query()->with('translations')->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    public function planForAcquisition(int $id): SubscriptionPlan
    {
        return SubscriptionPlan::query()->with('translations')->acquirable()->sharedLock()->find($id)
            ?? throw new OfferUnavailableException(__('subscription::billing.offer_unavailable'));
    }

    /** @return array{SubscriptionPlan, Collection<int, SubscriptionPlan>} */
    public function createPlan(array $data): array
    {
        $versions = SubscriptionPlan::query()->where('slug', $data['slug'])->orderByDesc('version')->lockForUpdate()->get();
        $latest = $versions->first();
        if ($latest !== null && (int) $data['version'] <= (int) $latest->version) {
            throw ValidationException::withMessages(['version' => __('subscription::billing.higher_version_required')]);
        }
        if (! array_key_exists('feature_keys', $data)) {
            $marketplace = (bool) $data['marketplace_enabled'];
            $previousOffer = $versions->firstWhere('is_test', (bool) ($data['is_test'] ?? true));
            $keys = $previousOffer?->effectiveFeatureKeys() ?? PackageFeatureCatalog::legacyKeys($marketplace);
            $data['feature_keys'] = $marketplace ? $keys : PackageFeatureCatalog::withoutVendorKeys($keys);
        }

        $data['feature_catalog_version'] = PackageFeatureCatalog::VERSION;
        $plan = SubscriptionPlan::create($data)->load('translations');
        $retired = $plan->is_published && $plan->is_active
            ? $versions->filter(fn (SubscriptionPlan $version): bool => $version->is_test === $plan->is_test && $version->is_active)->values()
            : new Collection;
        if ($retired->isNotEmpty()) {
            SubscriptionPlan::query()->whereKey($retired->modelKeys())->update(['is_active' => 0]);
        }

        return [$plan, $retired];
    }

    public function subscription(int $tenantId, bool $lock = false): ?TenantSubscription
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->when($lock, fn ($q) => $q->lockForUpdate())->with(['plan.translations', 'pendingPlan.translations'])->first();
    }

    public function lockTenant(int $tenantId): void
    {
        if (DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first() === null) {
            throw new ModelNotFoundException;
        }
    }

    public function createSubscription(array $data): TenantSubscription
    {
        return TenantSubscription::create($data);
    }

    public function invoices(int $tenantId, int $perPage = 20)
    {
        return SubscriptionInvoice::query()->where('tenant_id', $tenantId)->latest('id')->paginate($perPage);
    }

    public function invoice(int $tenantId, int $id, bool $lock = false): SubscriptionInvoice
    {
        return SubscriptionInvoice::query()->where('tenant_id', $tenantId)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function invoiceByKey(int $tenantId, string $key): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::query()->where('tenant_id', $tenantId)->where('idempotency_key', $key)->first();
    }

    public function createInvoice(array $data): SubscriptionInvoice
    {
        return SubscriptionInvoice::create($data);
    }

    public function event(string $provider, string $id): ?SubscriptionPaymentEvent
    {
        return SubscriptionPaymentEvent::query()->where('provider', $provider)->where('event_id', $id)->first();
    }

    public function createEvent(array $data): SubscriptionPaymentEvent
    {
        return SubscriptionPaymentEvent::create($data);
    }

    public function audit(int $tenantId, string $action, array $data): void
    {
        SubscriptionAuditEntry::create(['tenant_id' => $tenantId, 'action' => $action, 'actor_guard' => auth()->getDefaultDriver(), 'actor_id' => auth()->id(), 'data' => $data]);
    }

    public function usage(int $tenantId, bool $lock = false): array
    {
        return [
            'products' => $this->resourceUsage($tenantId, 'products', $lock),
            'vendors' => $this->resourceUsage($tenantId, 'vendors', $lock),
            'staff' => $this->resourceUsage($tenantId, 'staff', $lock),
            'branches' => $this->resourceUsage($tenantId, 'branches', $lock),
        ];
    }

    public function resourceUsage(int $tenantId, string $resource, bool $lock = false): int
    {
        $query = match ($resource) {
            'products' => DB::table('products'),
            'vendors' => DB::table('tenant_vendors')->where('status', 2),
            'branches' => DB::table('tenant_branches')->where('status', \Modules\Tenant\App\Enums\TenantBranchStatus::ACTIVE->value),
            'staff' => DB::table('tenant_admins')->whereNull('deleted_by_user_at')->where('is_active', 1),
            default => throw new \InvalidArgumentException('Unknown quota.'),
        };

        // A locking aggregate is a current read under MySQL Repeatable Read;
        // an earlier consistent read in the caller must not freeze capacity.
        return $query->where('tenant_id', $tenantId)->when($lock, fn ($current) => $current->lockForUpdate())->count();
    }

    public function orderUsage(int $tenantId, ?string $periodStart, bool $lock = false): int
    {
        if ($periodStart === null) {
            return 0;
        }

        return DB::table('orders')->where('tenant_id', $tenantId)
            ->where('subscription_order_period_start', $periodStart)
            ->when($lock, fn ($query) => $query->lockForUpdate())->count();
    }

    public function subscriptionsDue(): array
    {
        return TenantSubscription::query()->where('period_ends_at', '<=', now())
            ->where(fn ($due) => $due->whereIn('status', [SubscriptionStatus::TRIALING->value, SubscriptionStatus::ACTIVE->value, SubscriptionStatus::PAST_DUE->value])
                ->orWhere(fn ($suspended) => $suspended->where('status', SubscriptionStatus::SUSPENDED->value)
                    ->where(fn ($recovery) => $recovery->where('cancel_at_period_end', 1)
                        ->orWhereIn('exception_code', ['scheduled_change_blocked', 'renewal_invoice_blocked'])
                        ->orWhere(fn ($oldTrial) => $oldTrial->whereNull('paid_grace_ends_at')->whereColumn('trial_ends_at', 'period_ends_at')))))
            ->pluck('tenant_id')->all();
    }

    public function saveQuote(array $data): SubscriptionQuote
    {
        return SubscriptionQuote::create($data);
    }

    public function quote(int $tenantId, string $reference): SubscriptionQuote
    {
        return SubscriptionQuote::query()->where('tenant_id', $tenantId)->where('reference', $reference)->firstOrFail();
    }

    public function changeRequest(int $tenantId, string $key): ?SubscriptionChangeRequest
    {
        return SubscriptionChangeRequest::query()->where('tenant_id', $tenantId)->where('idempotency_key', $key)->first();
    }

    public function quoteConsumed(int $quoteId): bool
    {
        return SubscriptionChangeRequest::query()->where('quote_id', $quoteId)->exists();
    }

    public function saveChangeRequest(array $data): void
    {
        SubscriptionChangeRequest::create($data);
    }

    /** @return Collection<int, SubscriptionInvoice> */
    public function openInvoices(int $tenantId, bool $lock = false): Collection
    {
        return SubscriptionInvoice::query()->where('tenant_id', $tenantId)
            ->whereIn('status', [BillingInvoiceStatus::PENDING->value, BillingInvoiceStatus::FAILED->value])
            ->when($lock, fn ($query) => $query->lockForUpdate())->latest('id')->get();
    }

    public function hasSuccessfulPayment(int $tenantId, int $invoiceId): bool
    {
        return SubscriptionPaymentEvent::query()->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)->where('succeeded', 1)->exists();
    }

    public function tenantActive(int $tenantId): bool
    {
        return DB::table('tenants')->where('id', $tenantId)->where('is_active', 1)->exists();
    }

    public function scopeVendorOffers(Builder $query): Builder
    {
        $asOf = now();

        return $query->where(fn ($offers) => $offers->whereNull('products.vendor_id')
            ->orWhere(fn ($external) => $external
                ->whereExists(fn ($tenants) => $tenants->selectRaw('1')->from('tenants')
                    ->whereColumn('tenants.id', 'products.tenant_id')->where('tenants.is_active', 1))
                ->where(fn ($eligible) => $eligible
                    ->whereNotExists(fn ($legacy) => $legacy->selectRaw('1')->from('tenant_subscriptions')->whereColumn('tenant_subscriptions.tenant_id', 'products.tenant_id'))
                    ->orWhereExists(fn ($subscription) => $subscription->selectRaw('1')->from('tenant_subscriptions as terms')
                        ->join('subscription_plans as accepted', 'accepted.id', '=', 'terms.plan_id')
                        ->leftJoin('subscription_plans as scheduled', 'scheduled.id', '=', 'terms.pending_plan_id')
                        ->whereColumn('terms.tenant_id', 'products.tenant_id')
                        ->where('accepted.marketplace_enabled', 1)
                        ->where(fn ($plan) => $plan->whereNull('terms.pending_plan_id')->orWhere('scheduled.marketplace_enabled', 1))
                        ->where(fn ($access) => $access
                            ->where(fn ($trial) => $trial->where('terms.status', SubscriptionStatus::TRIALING->value)
                                ->whereRaw('COALESCE(terms.trial_ends_at, terms.period_ends_at) > ?', [$asOf])
                                ->where(fn ($cancel) => $cancel->where('terms.cancel_at_period_end', 0)->orWhere('terms.period_ends_at', '>', $asOf)))
                            ->orWhere(fn ($active) => $active->where('terms.status', SubscriptionStatus::ACTIVE->value)->where('terms.period_ends_at', '>', $asOf))
                            ->orWhere(fn ($grace) => $grace->whereIn('terms.status', [SubscriptionStatus::ACTIVE->value, SubscriptionStatus::PAST_DUE->value])
                                ->where('terms.cancel_at_period_end', 0)->where('terms.paid_grace_ends_at', '>', $asOf)))))));
    }

    public function tenantExists(int $tenantId): bool
    {
        return DB::table('tenants')->where('id', $tenantId)->exists();
    }
}
