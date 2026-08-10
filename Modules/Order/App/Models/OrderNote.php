<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Order\App\Filters\OrderNoteFilter;
use Modules\Tenant\App\Models\Tenant;

class OrderNote extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'order_notes';

    protected $fillable = [
        'order_id',
        'tenant_id',
        'body',
        'is_internal',
        'created_by_id',
        'created_by_type',
    ];

    protected $casts = [
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(OrderNoteFilter::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }
}
