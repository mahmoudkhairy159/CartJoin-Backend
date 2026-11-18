<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Models;

use Illuminate\Database\Eloquent\Model;

class ServicePolicyTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'marketplace_service_policy_translations';

    protected $fillable = ['locale', 'title', 'body'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Published policy translations are immutable.'));
        static::deleting(fn () => throw new \LogicException('Published policy translations are retained.'));
    }
}
