<?php

declare(strict_types=1);

namespace Modules\Commission\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Commission\App\Filters\CommissionRuleFilter;
use Modules\Tenant\App\Models\Tenant;

class CommissionRule extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'commission_rules';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'category_id',
        'type',
        'value',
        'priority',
        'status',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'priority' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(CommissionRuleFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
