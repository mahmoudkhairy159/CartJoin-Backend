<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Tenant\App\Models\Tenant;

class ReviewResponse extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;

    protected $table = 'review_responses';

    /**
     * The morph value a VENDOR reply carries in `replier_type`.
     *
     * A review can hold both a tenant store-reply and a vendor reply, so
     * "has someone replied" and "has THE VENDOR replied" are different
     * questions — and only the second one is the vendor's own job state.
     * Single-sourced here so the one-reply-per-vendor guard, the
     * `hasResponse` filter and the resource's derived flag cannot drift.
     */
    public const VENDOR_REPLIER_TYPE = \Modules\VendorAdmin\App\Models\VendorAdmin::class;

    protected $fillable = [
        'review_id',
        'tenant_id',
        'replier_id',
        'replier_type',
        'body',
    ];

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class, 'review_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function replier(): MorphTo
    {
        return $this->morphTo();
    }
}
