<?php

declare(strict_types=1);

namespace Modules\Product\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Product\App\Enums\ProductReviewAction;
use Modules\Product\App\Enums\ProductReviewActorType;

final class ProductReviewEvent extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'product_id', 'vendor_id', 'action', 'actor_type', 'actor_id', 'result_revision',
        'from_status', 'to_status', 'idempotency_key', 'payload_hash', 'content_fingerprint', 'snapshot', 'message', 'occurred_at'];

    protected $casts = ['action' => ProductReviewAction::class, 'actor_type' => ProductReviewActorType::class,
        'result_revision' => 'integer', 'snapshot' => 'array', 'occurred_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Product review receipts are immutable.'));
        self::deleting(fn () => throw new \LogicException('Product review history is retained.'));
    }
}
