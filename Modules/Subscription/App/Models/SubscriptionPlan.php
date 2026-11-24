<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Subscription\App\Enums\BillingCycle;
use Modules\Subscription\App\Filters\SubscriptionPlanFilter;
use Modules\Subscription\App\Support\BillingEnvironment;
use Modules\Subscription\App\Support\PackageFeatureCatalog;

final class SubscriptionPlan extends Model
{
    use Filterable, Translatable;

    protected $fillable = ['slug', 'version', 'billing_cycle', 'currency_code', 'price', 'trial_days', 'grace_days', 'max_products', 'max_vendors', 'max_staff', 'max_branches', 'max_orders', 'marketplace_enabled', 'feature_keys', 'feature_catalog_version', 'is_published', 'is_active', 'is_test', 'family_key', 'draft_revision', 'published_at', 'retired_at'];

    public $translatedAttributes = ['name', 'description'];

    protected $casts = ['billing_cycle' => BillingCycle::class, 'price' => 'decimal:2', 'max_orders' => 'integer', 'marketplace_enabled' => 'boolean', 'feature_keys' => 'array', 'feature_catalog_version' => 'integer', 'is_published' => 'boolean', 'is_active' => 'boolean', 'is_test' => 'boolean'];

    public const array STANDARD_PACKAGES = [
        'store-monthly' => 'store',
        'store-annual' => 'store',
        'marketplace-monthly' => 'marketplace',
        'marketplace-annual' => 'marketplace',
    ];

    public function packageKey(): ?string
    {
        return self::STANDARD_PACKAGES[$this->slug] ?? $this->family_key;
    }

    public function isAcquirable(): bool
    {
        return $this->is_published && $this->is_active && (! $this->is_test || BillingEnvironment::testPaymentsAvailable());
    }

    public function scopeAcquirable(Builder $query): Builder
    {
        return $query->where('is_published', 1)->where('is_active', 1)
            ->when(! BillingEnvironment::testPaymentsAvailable(), fn (Builder $offers) => $offers->where('is_test', 0));
    }

    /** @return list<string> */
    public function effectiveFeatureKeys(): array
    {
        return $this->feature_keys === null
            ? PackageFeatureCatalog::legacyKeys($this->marketplace_enabled)
            : PackageFeatureCatalog::effectivePlanKeys($this->feature_keys, $this->feature_catalog_version ?? 1, $this->marketplace_enabled);
    }

    public function modelFilter(): string
    {
        return SubscriptionPlanFilter::class;
    }

    protected static function booted(): void
    {
        self::updating(function (self $plan): void {
            if ($plan->getOriginal('is_published') && array_diff(array_keys($plan->getDirty()), ['is_active', 'retired_at', 'updated_at']) !== []) {
                throw new \DomainException('Published plan versions are immutable. Create a new version.');
            }
        });
        self::deleting(fn () => throw new \DomainException('Retire plan versions instead of deleting them.'));
    }
}
