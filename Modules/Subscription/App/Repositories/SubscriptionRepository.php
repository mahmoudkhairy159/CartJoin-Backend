<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
        return SubscriptionPlan::query()->with('translations')->filter($filters)->when($public, fn ($q) => $q->where('is_published', 1)->where('is_active', 1))->orderBy('slug')->orderByDesc('version')->get();
    }

    public function plan(int $id, bool $public = false): SubscriptionPlan
    {
        return SubscriptionPlan::query()->with('translations')->when($public, fn ($q) => $q->where('is_published', 1)->where('is_active', 1))->findOrFail($id);
    }

    public function createPlan(array $data): SubscriptionPlan
    {
        $latest = SubscriptionPlan::query()->where('slug', $data['slug'])->orderByDesc('version')->lockForUpdate()->get()->first();
        if ($latest !== null && (int) $data['version'] <= (int) $latest->version) {
            throw ValidationException::withMessages(['version' => 'Create a higher plan version.']);
        }
        if (! array_key_exists('feature_keys', $data)) {
            $marketplace = (bool) $data['marketplace_enabled'];
            $keys = $latest?->effectiveFeatureKeys() ?? PackageFeatureCatalog::legacyKeys($marketplace);
            $data['feature_keys'] = $marketplace ? $keys : PackageFeatureCatalog::withoutVendorKeys($keys);
        }

        $data['feature_catalog_version'] = PackageFeatureCatalog::VERSION;
        $plan = SubscriptionPlan::create($data)->load('translations');
        if ($plan->is_published && $plan->is_active) {
            SubscriptionPlan::query()->where('slug', $plan->slug)->where('id', '<>', $plan->id)->update(['is_active' => 0]);
        }

        return $plan;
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

    public function invoices(int $tenantId)
    {
        return SubscriptionInvoice::query()->where('tenant_id', $tenantId)->latest('id')->paginate(20);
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

    public function usage(int $tenantId): array
    {
        return ['products' => DB::table('products')->where('tenant_id', $tenantId)->count(), 'vendors' => DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('status', 2)->count(), 'staff' => DB::table('tenant_admins')->where('tenant_id', $tenantId)->whereNull('deleted_by_user_at')->where('is_active', 1)->count()];
    }

    public function subscriptionsDue(): array
    {
        return TenantSubscription::query()->whereNotIn('status', [5, 6])->where('period_ends_at', '<=', now())->pluck('tenant_id')->all();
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

    public function openInvoice(int $tenantId): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::query()->where('tenant_id', $tenantId)->whereIn('status', [1, 4])->latest('id')->first();
    }

    public function tenantActive(int $tenantId): bool
    {
        return DB::table('tenants')->where('id', $tenantId)->where('is_active', 1)->exists();
    }

    public function scopeVendorOffers(Builder $query): Builder
    {
        return $query->where(function ($q): void {
            $q->whereNull('products.vendor_id')->orWhereNotExists(fn ($sub) => $sub->selectRaw('1')->from('tenant_subscriptions as offer_subscription')
                ->join('subscription_plans as offer_plan', 'offer_plan.id', '=', 'offer_subscription.plan_id')
                ->leftJoin('subscription_plans as pending_offer_plan', 'pending_offer_plan.id', '=', 'offer_subscription.pending_plan_id')
                ->whereColumn('offer_subscription.tenant_id', 'products.tenant_id')->where(fn ($plan) => $plan->where('offer_plan.marketplace_enabled', 0)->orWhere('pending_offer_plan.marketplace_enabled', 0)));
        });
    }

    public function tenantExists(int $tenantId): bool
    {
        return DB::table('tenants')->where('id', $tenantId)->exists();
    }
}
