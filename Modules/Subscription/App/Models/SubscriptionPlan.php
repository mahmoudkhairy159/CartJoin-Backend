<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Model;
use Modules\Subscription\App\Enums\BillingCycle;
use Modules\Subscription\App\Filters\SubscriptionPlanFilter;

final class SubscriptionPlan extends Model
{
    use Filterable, Translatable;

    protected $fillable = ['slug', 'version', 'billing_cycle', 'currency_code', 'price', 'trial_days', 'grace_days', 'max_products', 'max_vendors', 'max_staff', 'marketplace_enabled', 'is_published', 'is_active', 'is_test'];

    public $translatedAttributes = ['name', 'description'];

    protected $casts = ['billing_cycle' => BillingCycle::class, 'price' => 'decimal:2', 'marketplace_enabled' => 'boolean', 'is_published' => 'boolean', 'is_active' => 'boolean', 'is_test' => 'boolean'];

    public function modelFilter(): string
    {
        return SubscriptionPlanFilter::class;
    }

    protected static function booted(): void
    {
        self::updating(function (self $plan): void {
            if ($plan->getOriginal('is_published') && array_diff(array_keys($plan->getDirty()), ['is_active', 'updated_at']) !== []) {
                throw new \DomainException('Published plan versions are immutable. Create a new version.');
            }
        });
        self::deleting(fn () => throw new \DomainException('Retire plan versions instead of deleting them.'));
    }
}
