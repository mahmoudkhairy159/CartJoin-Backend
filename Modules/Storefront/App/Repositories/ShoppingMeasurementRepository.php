<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Models\Product;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRepositoryInterface;
use Modules\Storefront\App\Enums\ShoppingFunnelStage;
use Modules\Storefront\App\Models\ShoppingJourney;
use Modules\Vendor\App\Enums\TenantVendorStatus;

final class ShoppingMeasurementRepository extends CustomBaseRepository implements ShoppingMeasurementRepositoryInterface
{
    public function model(): string
    {
        return ShoppingJourney::class;
    }

    public function policy(int $tenantId, bool $lock = false): ?object
    {
        return DB::table('shopping_measurement_policies')->where('tenant_id', $tenantId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    public function updatePolicy(int $tenantId, bool $enabled, int $version): void
    {
        $row = $this->policy($tenantId, true);
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        $data = ['enabled' => (int) $enabled, 'notice_version' => $version, 'updated_at' => $now];
        if ($enabled && ($row?->first_enabled_at ?? null) === null) {
            $data['first_enabled_at'] = $now;
        }
        if ($row) {
            DB::table('shopping_measurement_policies')->where('tenant_id', $tenantId)->update($data);
        } else {
            DB::table('shopping_measurement_policies')->insert($data + ['tenant_id' => $tenantId, 'created_at' => $now]);
        }
        DB::table('shopping_measurement_policy_changes')->insert(['tenant_id' => $tenantId, 'notice_version' => $version, 'enabled' => (int) $enabled, 'occurred_at' => $now]);
    }

    public function byToken(int $tenantId, #[\SensitiveParameter] string $digest, bool $lock = false): ?ShoppingJourney
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->where('token_hash', $digest)->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    public function journey(int $tenantId, int $id, bool $lock = false): ?ShoppingJourney
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    public function createJourney(array $attributes): ShoppingJourney
    {
        $journey = $this->model->newQuery()->create($attributes);
        if (! $journey->exists) {
            throw new \RuntimeException('ShoppingJourney creation was rejected.');
        }

        return $journey;
    }

    public function visibleProduct(int $tenantId, int $productId): ?array
    {
        $p = Product::query()->where('tenant_id', $tenantId)->whereKey($productId)->published()->first(['id', 'vendor_id']);

        return $p ? ['id' => (int) $p->id, 'vendor_id' => $p->vendor_id === null ? null : (int) $p->vendor_id] : null;
    }

    public function event(int $tenantId, int $journeyId, int $kind, string $key): ?object
    {
        return DB::table('shopping_funnel_events')->where(['tenant_id' => $tenantId, 'journey_id' => $journeyId, 'kind' => $kind, 'key_hash' => $key])->first();
    }

    public function insertEvent(array $attributes): int
    {
        return (int) DB::table('shopping_funnel_events')->insertGetId($attributes);
    }

    public function eventById(int $tenantId, int $journeyId, int $id): ?object
    {
        return DB::table('shopping_funnel_events')->where(['tenant_id' => $tenantId, 'journey_id' => $journeyId, 'id' => $id])->first();
    }

    public function bind(ShoppingJourney $journey, int $kind, string $hash): void
    {
        $this->saveJourney($journey, ['actor_kind' => $kind, 'actor_hash' => $hash]);
        DB::table('shopping_journey_bindings')->insert(['tenant_id' => $journey->tenant_id, 'journey_id' => $journey->id, 'actor_kind' => $kind, 'actor_hash' => $hash, 'observed_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
    }

    public function coverage(?int $tenantId, ?int $vendorId, CarbonImmutable $asOf): array
    {
        $floor = CarbonImmutable::now('UTC')->subDays(180)->startOfDay();
        $policies = DB::table('shopping_measurement_policies')->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId));
        $first = (clone $policies)->whereNotNull('first_enabled_at')->where('first_enabled_at', '<', $asOf)->min('first_enabled_at');
        $changes = DB::table('shopping_measurement_policy_changes')->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))->where('occurred_at', '<', $asOf)->orderBy('id')->get();
        $latest = [];
        foreach ($changes as $change) {
            $latest[$change->tenant_id] = (bool) $change->enabled;
        }$enabled = in_array(true, $latest, true);

        return ['rollout_at' => $first ? CarbonImmutable::parse($first, 'UTC')->format('Y-m-d\TH:i:s.uP') : null, 'retained_from' => $floor->format('Y-m-d\TH:i:s.uP'), 'retention_days' => 180, 'collection_enabled' => $enabled];
    }

    public function batch(?int $tenantId, ?int $vendorId, string $from, string $to, CarbonImmutable $asOf, int $after, int $limit): array
    {
        $q = $this->model->newQuery()->where('admitted_at', '>=', CarbonImmutable::now('UTC')->subDays(180)->startOfDay())->where('id', '>', $after)->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))->where('admitted_at', '>=', $from)->where('admitted_at', '<', CarbonImmutable::parse($to, 'UTC')->addDay()->startOfDay())->where('observed_at', '<', $asOf);
        // Current policy/owner/revocation never removes historical observations.
        if ($vendorId !== null) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('shopping_funnel_events as sf')->whereColumn('sf.journey_id', 'shopping_journeys.id')->whereColumn('sf.tenant_id', 'shopping_journeys.tenant_id')->where('sf.observed_at', '<', $asOf)->whereJsonContains('sf.vendor_ids', $vendorId));
        }
        $journeys = $q->orderBy('id')->limit($limit)->get();
        $out = [];
        foreach ($journeys as $j) {
            $events = DB::table('shopping_funnel_events')->where(['tenant_id' => $j->tenant_id, 'journey_id' => $j->id])->where('observed_at', '<', $asOf)->orderBy('sequence')->get();
            $rows = [];
            foreach ($events as $e) {
                $vendors = json_decode($e->vendor_ids, true, flags: JSON_THROW_ON_ERROR);
                if ($vendorId !== null && ! in_array($vendorId, $vendors, true)) {
                    continue;
                }
                $children = json_decode($e->child_orders, true, flags: JSON_THROW_ON_ERROR);
                if ($vendorId !== null) {
                    $children = array_values(array_filter($children, fn ($c) => $c['vendor_id'] === $vendorId));
                    $vendors = [$vendorId];
                }
                $rows[] = ['id' => (int) $e->id, 'kind' => ShoppingFunnelStage::from((int) $e->kind)->wireName(), 'sequence' => (int) $e->sequence, 'occurred_at' => CarbonImmutable::parse($e->occurred_at, 'UTC')->format('Y-m-d\TH:i:s.uP'), 'observed_at' => CarbonImmutable::parse($e->observed_at, 'UTC')->format('Y-m-d\TH:i:s.uP'), 'is_test' => (bool) $e->is_test, 'vendor_ids' => $vendors, 'cart_id' => $e->cart_id === null ? null : (int) $e->cart_id, 'invoice_id' => $e->invoice_id === null ? null : (int) $e->invoice_id, 'submission_receipt_id' => $e->submission_receipt_id === null ? null : (int) $e->submission_receipt_id, 'child_orders' => $children];
            }
            if ($vendorId !== null && $rows === []) {
                continue;
            }
            $change = DB::table('shopping_measurement_policy_changes')->where('tenant_id', $j->tenant_id)->where('notice_version', '>', $j->policy_version)->where('occurred_at', '<', $asOf)->min('occurred_at');
            $ends = [$j->expires_at];
            foreach ([$j->revoked_at?->lt($asOf) ? $j->revoked_at : null, $j->context_invalidated_at?->lt($asOf) ? $j->context_invalidated_at : null, $change ? CarbonImmutable::parse($change, 'UTC') : null] as $date) {
                if ($date) {
                    $ends[] = $date;
                }
            }
            usort($ends, fn ($a, $b) => $a->eq($b) ? 0 : ($a->lt($b) ? -1 : 1));
            $out[] = ['id' => (int) $j->id, 'tenant_id' => (int) $j->tenant_id, 'admitted_at' => $j->admitted_at->format('Y-m-d\TH:i:s.uP'), 'expires_at' => $j->expires_at->format('Y-m-d\TH:i:s.uP'), 'collection_ends_at' => $ends[0]->format('Y-m-d\TH:i:s.uP'), 'revoked_at' => $j->revoked_at?->lt($asOf) ? $j->revoked_at->format('Y-m-d\TH:i:s.uP') : null, 'context_invalidated_at' => $j->context_invalidated_at?->lt($asOf) ? $j->context_invalidated_at->format('Y-m-d\TH:i:s.uP') : null, 'event_limit_reached' => $j->event_limit_reached_at !== null && $j->event_limit_reached_at->lt($asOf), 'event_limit_reached_at' => $j->event_limit_reached_at?->lt($asOf) ? $j->event_limit_reached_at->format('Y-m-d\TH:i:s.uP') : null, 'policy_version' => (int) $j->policy_version, 'is_test' => $j->test_marked_at !== null && $j->test_marked_at->lt($asOf), 'observed_at' => $j->observed_at->format('Y-m-d\TH:i:s.uP'), 'events' => $rows];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    public function cleanup(): void
    {
        $floor = now()->utc()->subDays(180)->startOfDay();
        $rows = DB::table('shopping_journeys')->where('admitted_at', '<', $floor)->orderBy('id')->limit(200)->get(['id', 'tenant_id']);
        foreach ($rows->groupBy('tenant_id') as $tenantId => $group) {
            DB::transaction(function () use ($tenantId, $group, $floor): void {
                $this->lockTenant((int) $tenantId);
                $ids = DB::table('shopping_journeys')->where('tenant_id', (int) $tenantId)->whereIn('id', $group->pluck('id'))->where('admitted_at', '<', $floor)->lockForUpdate()->pluck('id');
                if ($ids->isEmpty()) {
                    return;
                }
                // Explicitly erase owned private facts as well as retaining schema cascades.
                DB::table('shopping_funnel_events')->where('tenant_id', (int) $tenantId)->whereIn('journey_id', $ids)->delete();
                DB::table('shopping_journey_bindings')->where('tenant_id', (int) $tenantId)->whereIn('journey_id', $ids)->delete();
                DB::table('shopping_journeys')->where('tenant_id', (int) $tenantId)->whereIn('id', $ids)->delete();
            });
        }
    }

    public function vendorApproved(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors')->where(['tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'status' => TenantVendorStatus::APPROVED->value])->exists();
    }

    public function revoke(ShoppingJourney $journey): void
    {
        $this->saveJourney($journey, ['revoked_at' => now()->utc()]);
    }

    public function invalidateContext(ShoppingJourney $journey): void
    {
        $this->saveJourney($journey, ['context_invalidated_at' => now()->utc()]);
    }

    public function advanceSequence(ShoppingJourney $journey, bool $test, bool $limitReached): void
    {
        $changes = ['next_sequence' => $journey->next_sequence + 1];
        if ($test && ! $journey->is_test) {
            $changes += ['is_test' => 1, 'test_marked_at' => now()->utc()];
        }
        if ($limitReached && $journey->event_limit_reached_at === null) {
            $changes['event_limit_reached_at'] = now()->utc();
        }
        $this->saveJourney($journey, $changes);
    }

    private function saveJourney(ShoppingJourney $journey, array $changes): void
    {
        if (! $journey->update($changes)) {
            throw new \RuntimeException('ShoppingJourney changes were rejected.');
        }
    }
}
