<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;

class ServicePolicy extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment, Translatable;

    protected $table = 'marketplace_service_policies';

    protected $fillable = ['tenant_id', 'version', 'idempotency_key', 'payload_hash', 'policy_hash', 'dispatch_hours', 'required_document_types', 'required_expiry_types', 'published_at', 'created_by'];

    protected $casts = [
        'dispatch_hours' => 'integer',
        'required_document_types' => 'array',
        'required_expiry_types' => 'array',
        'published_at' => 'immutable_datetime',
    ];

    public array $translatedAttributes = ['title', 'body'];

    protected $translationModel = ServicePolicyTranslation::class;

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Published service policies are immutable.'));
        static::deleting(fn () => throw new \LogicException('Published service policies are retained.'));
    }
}
