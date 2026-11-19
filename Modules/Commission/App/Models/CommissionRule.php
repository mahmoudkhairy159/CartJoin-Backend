<?php

declare(strict_types=1);

namespace Modules\Commission\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Carbon\CarbonImmutable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Category\App\Models\Category;
use Modules\Commission\App\Enums\CommissionRuleStatus;
use Modules\Commission\App\Enums\CommissionRuleStatusCode;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionRuleTypeCode;
use Modules\Commission\App\Filters\CommissionRuleFilter;
use Modules\Core\App\Casts\IntegerEnumName;
use Modules\Product\App\Models\Product;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

class CommissionRule extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'commission_rules';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'product_id',
        'category_id',
        'currency_id',
        'type',
        'value',
        'fixed_amount',
        'minimum_amount',
        'priority',
        'status',
        'effective_from',
        'effective_until',
        'replaces_rule_id',
    ];

    protected $casts = [
        'type' => IntegerEnumName::class.':'.CommissionRuleTypeCode::class.','.CommissionRuleType::class,
        'status' => IntegerEnumName::class.':'.CommissionRuleStatusCode::class.','.CommissionRuleStatus::class,
        'value' => 'decimal:2',
        'fixed_amount' => 'decimal:2',
        'minimum_amount' => 'decimal:2',
        'priority' => 'integer',
        'currency_id' => 'integer',
        'effective_from' => 'immutable_datetime',
        'effective_until' => 'immutable_datetime',
        'replaces_rule_id' => 'integer',
        'vendor_id' => 'integer',
        'product_id' => 'integer',
        'category_id' => 'integer',
        'tenant_id' => 'integer',
    ];

    public function windowStatus(): string
    {
        if ($this->status !== CommissionRuleStatus::ACTIVE) {
            return 'inactive';
        }

        $now = CarbonImmutable::now();
        if ($this->effective_from?->gt($now)) {
            return 'scheduled';
        }

        return $this->effective_until?->lte($now) ? 'ended' : 'effective';
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(CommissionRuleFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
