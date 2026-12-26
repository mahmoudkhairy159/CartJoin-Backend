<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Subscription\App\Contracts\SubscriptionBillingRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionCapacityPacksInterface;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Subscription\App\Support\BillingEnvironment;

final readonly class SubscriptionCapacityPacks implements SubscriptionCapacityPacksInterface
{
    public function __construct(private SubscriptionBillingRepositoryInterface $billing) {}

    public function offers(): array
    {
        if (! config('subscription.capacity_packs_enabled')) {
            return [];
        }

        return $this->billing->publishedCapacity();
    }

    public function dashboard(int $tenantId): array
    {
        $subscription = $this->billing->subscription($tenantId);
        $plan = $subscription?->pendingPlan ?? $subscription?->plan;
        $offers = $plan === null ? [] : array_values(array_filter($this->offers(),
            fn (object $pack) => self::compatible($plan, [(array) $pack]) && $plan->getAttribute('max_'.$pack->resource) !== null));

        return ['offers' => $offers, 'current' => $subscription?->capacity_packs ?? [],
            'pending' => $subscription?->pending_capacity_packs, 'effective_at' => $subscription?->period_ends_at?->toIso8601String()];
    }

    public function create(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            if ($data['is_published'] && (! config('subscription.capacity_packs_enabled')
                || ! BillingEnvironment::livePaymentsAvailable($data['currency_code']))) {
                throw ValidationException::withMessages(['currency_code' => __('subscription::billing.live_unavailable')]);
            }
            if ($this->billing->lockCapacityVersions($data['slug']) >= $data['version']) {
                throw ValidationException::withMessages(['version' => __('subscription::billing.higher_version_required')]);
            }
            $id = $this->billing->insertCapacityVersion($data);

            return ['id' => $id, ...$data];
        }, 3);
    }

    public function update(int $tenantId, array $ids): array
    {
        return DB::transaction(function () use ($tenantId, $ids): array {
            $this->billing->lockTenant($tenantId);
            $subscription = $this->billing->subscription($tenantId, true);
            abort_unless($subscription !== null && $subscription->status === SubscriptionStatus::ACTIVE
                && $subscription->period_ends_at->isFuture() && $this->billing->tenantActive($tenantId)
                && $subscription->prepaid_invoice_id === null && ! $subscription->cancel_at_period_end, 409);
            $plan = $subscription->pendingPlan ?? $subscription->plan;
            $current = collect($subscription->capacity_packs ?? [])->keyBy('id');
            $rows = $this->billing->publishedCapacityById($ids);
            $packs = [];
            foreach ($ids as $id) {
                $pack = $current->get($id) ?? (config('subscription.capacity_packs_enabled') ? (array) $rows->get($id) : []);
                abort_unless($pack !== [] && self::compatible($plan, [$pack])
                    && ! isset($packs[$pack['resource']]) && $plan->getAttribute('max_'.$pack['resource']) !== null, 422);
                $packs[$pack['resource']] = array_intersect_key($pack, array_flip(['id', 'slug', 'version', 'resource', 'units', 'billing_cycle', 'currency_code', 'price']));
            }
            $packs = array_values($packs);
            foreach (['staff', 'branches'] as $resource) {
                $limit = self::limit($plan, $resource, $packs);
                if ($limit !== null && $this->billing->resourceUsage($tenantId, $resource, true) > $limit) {
                    throw ValidationException::withMessages(['pack_ids' => __('subscription::app.quota-exceeded', ['resource' => $resource, 'limit' => $limit])]);
                }
            }
            if ($packs !== ($subscription->pending_capacity_packs ?? $subscription->capacity_packs ?? [])) {
                $this->billing->saveTerms($subscription, ['pending_capacity_packs' => $packs, 'terms_revision' => $subscription->terms_revision + 1]);
                $this->billing->audit($tenantId, 'capacity_pack_change_scheduled', ['pack_ids' => $ids]);
            }

            return ['effective_at' => $subscription->period_ends_at->toIso8601String(), 'packs' => $packs];
        }, 3);
    }

    public static function compatible(SubscriptionPlan $plan, array $packs): bool
    {
        foreach ($packs as $pack) {
            if ((int) $pack['billing_cycle'] !== $plan->billing_cycle->value || $pack['currency_code'] !== $plan->currency_code
                || $plan->getAttribute('max_'.$pack['resource']) === null) {
                return false;
            }
        }

        return true;
    }

    public static function limit(?SubscriptionPlan $plan, string $resource, array $packs): ?int
    {
        $base = $plan?->getAttribute('max_'.$resource);
        if ($base === null) {
            return null;
        }
        $units = (int) $base;
        foreach ($packs as $pack) {
            if ($pack['resource'] === $resource) {
                $units += (int) $pack['units'];
            }
        }

        return min($units, 1_000_000);
    }

    public static function price(SubscriptionPlan $plan, array $packs): string
    {
        $price = $plan->price;
        foreach ($packs as $pack) {
            $price = bcadd($price, (string) $pack['price'], 2);
        }

        return $price;
    }
}
