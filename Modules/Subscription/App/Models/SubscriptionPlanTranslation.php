<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use Illuminate\Database\Eloquent\Model;

final class SubscriptionPlanTranslation extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'description'];

    protected static function booted(): void
    {
        $guard = function (self $translation): void {
            if (SubscriptionPlan::query()->whereKey($translation->subscription_plan_id)->value('is_published')) {
                throw new \DomainException('Published plan text is immutable. Create a new version.');
            }
        };
        self::updating($guard);
        self::deleting($guard);
    }
}
