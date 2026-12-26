<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Subscription\App\Contracts\SubscriptionBillingRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionRepositoryInterface;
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
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Prettus\Repository\Eloquent\BaseRepository;

final class SubscriptionRepository extends BaseRepository implements SubscriptionBillingRepositoryInterface, SubscriptionRepositoryInterface
{
    public function model(): string
    {
        return TenantSubscription::class;
    }

    public function plans(bool $public = false, array $filters = []): Collection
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
                'max_products', 'max_staff', 'max_branches', 'max_orders', 'max_vendors', 'marketplace_enabled', 'feature_keys', 'feature_catalog_version', 'is_test', 'family_key'], 'page', $page);
    }

    public function publicPlanFamilies(array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $keys = SubscriptionPlan::STANDARD_PACKAGES;
        $cases = implode(' ', array_map(static fn (string $slug, string $family): string => "WHEN '{$slug}' THEN '{$family}'",
            array_keys($keys), array_values($keys)));
        $expression = "COALESCE(family_key, CASE slug {$cases} ELSE slug END)";
        $plans = $this->filteredPlans($filters)->acquirable()->reorder();
        $families = (clone $plans)->toBase()->selectRaw($expression.' AS family')->groupByRaw($expression)
            ->orderBy('family')->paginate($perPage, ['*'], 'page', $page);
        $values = collect($families->items())->pluck('family')->all();
        $offers = $plans->whereIn(DB::raw($expression), $values)->orderByRaw($expression)->orderBy('billing_cycle')
            ->with('translations')->get();

        return new \Illuminate\Pagination\LengthAwarePaginator($offers, $families->total(), $perPage, $page);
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

    public function publishedCapacity(): array
    {
        return DB::table('subscription_capacity_packs')->where('is_published', 1)
            ->orderBy('resource')->orderBy('price')->get()->all();
    }

    public function publishedCapacityById(array $ids): SupportCollection
    {
        return DB::table('subscription_capacity_packs')->where('is_published', 1)->whereIn('id', $ids)->get()->keyBy('id');
    }

    public function lockCapacityVersions(string $slug): int
    {
        return (int) DB::table('subscription_capacity_packs')->where('slug', $slug)->lockForUpdate()->pluck('version')->max();
    }

    public function insertCapacityVersion(array $data): int
    {
        if ($data['is_published']) {
            DB::table('subscription_capacity_packs')->where('slug', $data['slug'])->update(['is_published' => 0, 'updated_at' => now()]);
        }

        return DB::table('subscription_capacity_packs')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
    }

    public function workspaceCode(int $tenantId): ?string
    {
        return DB::table('tenants')->where('id', $tenantId)->value('code');
    }

    public function billingPayer(int $tenantId, int $actorId): ?TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->where('is_active', 1)->where('blocked', 0)
            ->where('branch_access_restricted', 0)->whereNull('deleted_by_user_at')->find($actorId);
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
        $data['published_at'] = $data['is_published'] ? now() : null;
        $plan = SubscriptionPlan::create($data);
        $this->ensureCreated($plan);
        $plan->load('translations');
        $retired = $plan->is_published && $plan->is_active
            ? $versions->filter(fn (SubscriptionPlan $version): bool => $version->is_test === $plan->is_test && $version->is_active)->values()
            : new Collection;
        $this->retireSuperseded($retired);

        return [$plan, $retired];
    }

    public function editDraft(int $id, array $data): SubscriptionPlan
    {
        $plan = $this->plan($id, lock: true);
        if ($plan->is_published || $plan->retired_at !== null || $plan->slug !== $data['slug']
            || (int) $plan->version !== (int) $data['version'] || (int) $plan->draft_revision !== (int) ($data['draft_revision'] ?? 0)) {
            throw ValidationException::withMessages(['draft_revision' => __('subscription::billing.plan_draft_changed')]);
        }
        $this->savePlan($plan, array_replace($data, ['is_published' => 0, 'draft_revision' => (int) $plan->draft_revision + 1]));

        return $plan->load('translations');
    }

    /** @return array{SubscriptionPlan, Collection<int, SubscriptionPlan>} */
    public function publishDraft(int $id, int $revision, callable $validate): array
    {
        $slug = $this->plan($id)->slug;
        $versions = SubscriptionPlan::query()->where('slug', $slug)->orderByDesc('version')->lockForUpdate()->get();
        $plan = $versions->firstWhere('id', $id);
        if ($plan === null || $plan->is_published || $plan->retired_at !== null || (int) $plan->draft_revision !== $revision
            || $versions->contains(fn (SubscriptionPlan $other) => $other->is_published && $other->is_test === $plan->is_test
                && $other->version > $plan->version)) {
            throw ValidationException::withMessages(['draft_revision' => __('subscription::billing.plan_draft_changed')]);
        }
        $plan->loadMissing('translations');
        $validate($plan->attributesToArray());
        $this->savePlan($plan, ['is_published' => 1, 'is_active' => 1, 'published_at' => now(),
            'max_vendors' => $plan->marketplace_enabled ? $plan->max_vendors : 0]);
        $retired = $versions->filter(fn (SubscriptionPlan $other) => $other->id !== $id && $other->is_published
            && $other->is_active && $other->is_test === $plan->is_test)->values();
        $this->retireSuperseded($retired);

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
        $subscription = TenantSubscription::create($data);
        $this->ensureCreated($subscription);

        return $subscription->load('plan.translations');
    }

    public function invoices(int $tenantId, int $perPage = 20): LengthAwarePaginator
    {
        return SubscriptionInvoice::query()->with('hostedSession')->where('tenant_id', $tenantId)->latest('id')->paginate($perPage);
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
        $invoice = SubscriptionInvoice::create($data);
        $this->ensureCreated($invoice);

        return $invoice;
    }

    public function event(string $provider, string $id): ?SubscriptionPaymentEvent
    {
        return SubscriptionPaymentEvent::query()->where('provider', $provider)->where('event_id', $id)->first();
    }

    public function createEvent(array $data): SubscriptionPaymentEvent
    {
        $event = SubscriptionPaymentEvent::create($data);
        $this->ensureCreated($event);

        return $event;
    }

    public function audit(int $tenantId, string $action, array $data): void
    {
        $this->ensureCreated(SubscriptionAuditEntry::create(['tenant_id' => $tenantId, 'action' => $action, 'actor_guard' => auth()->getDefaultDriver(), 'actor_id' => auth()->id(), 'data' => $data]));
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
            'branches' => DB::table('tenant_branches')->where('status', TenantBranchStatus::ACTIVE->value),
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

    public function subscriptionsDue(int $afterTenantId, int $limit): array
    {
        return TenantSubscription::query()->where('period_ends_at', '<=', now())
            ->whereExists(fn ($tenant) => $tenant->selectRaw('1')->from('tenants')
                ->whereColumn('tenants.id', 'tenant_subscriptions.tenant_id')->where('tenants.is_active', 1))
            ->where(fn ($due) => $due->whereIn('status', [SubscriptionStatus::TRIALING->value, SubscriptionStatus::ACTIVE->value, SubscriptionStatus::PAST_DUE->value])
                ->orWhere(fn ($suspended) => $suspended->where('status', SubscriptionStatus::SUSPENDED->value)
                    ->where(fn ($recovery) => $recovery->where('cancel_at_period_end', 1)
                        ->orWhereIn('exception_code', ['scheduled_change_blocked', 'renewal_invoice_blocked'])
                        ->orWhere(fn ($oldTrial) => $oldTrial->whereNull('paid_grace_ends_at')->whereColumn('trial_ends_at', 'period_ends_at')))))
            ->where('tenant_id', '>', $afterTenantId)->orderBy('tenant_id')->limit($limit)->pluck('tenant_id')->all();
    }

    public function saveQuote(array $data): SubscriptionQuote
    {
        $quote = SubscriptionQuote::create($data);
        $this->ensureCreated($quote);

        return $quote;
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
        $this->ensureCreated(SubscriptionChangeRequest::create($data));
    }

    /** @return Collection<int, SubscriptionInvoice> */
    public function openInvoices(int $tenantId, bool $lock = false): Collection
    {
        return SubscriptionInvoice::query()->where('tenant_id', $tenantId)
            ->whereIn('status', [BillingInvoiceStatus::PENDING->value, BillingInvoiceStatus::FAILED->value])
            ->when($lock, fn ($query) => $query->lockForUpdate())->latest('id')->get();
    }

    public function hasUnresolvedProviderSession(int $tenantId, int $invoiceId): bool
    {
        return DB::table('subscription_payment_attempts')->where('tenant_id', $tenantId)
            ->where('invoice_id', $invoiceId)->whereNull('resolved_at')->exists();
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

    public function retirePlan(SubscriptionPlan $plan): void
    {
        $this->savePlan($plan, ['is_active' => 0, 'retired_at' => now()]);
    }

    public function saveTerms(TenantSubscription $subscription, array $changes): void
    {
        if (! $subscription->update($changes)) {
            throw new \RuntimeException('TenantSubscription write was rejected.');
        }
    }

    public function saveInvoiceStatus(SubscriptionInvoice $invoice, array $changes): void
    {
        if (! $invoice->update($changes)) {
            throw new \RuntimeException('SubscriptionInvoice write was rejected.');
        }
    }

    public function refreshedTerms(TenantSubscription $subscription): TenantSubscription
    {
        return $this->model->newQuery()->where('tenant_id', $subscription->tenant_id)
            ->with('plan.translations')->findOrFail($subscription->id);
    }

    private function savePlan(SubscriptionPlan $plan, array $changes): void
    {
        if (! $plan->update($changes)) {
            throw new \RuntimeException('SubscriptionPlan write was rejected.');
        }
    }

    private function retireSuperseded(Collection $retired): void
    {
        if ($retired->isEmpty()) {
            return;
        }

        $count = SubscriptionPlan::query()->whereKey($retired->modelKeys())->update(['is_active' => 0, 'retired_at' => now()]);
        if ($count !== $retired->count()) {
            throw new \RuntimeException('Superseded plan retirement was incomplete.');
        }
    }

    private function ensureCreated(Model $record): void
    {
        if (! $record->exists) {
            throw new \RuntimeException(class_basename($record).' write was rejected.');
        }
    }
}
