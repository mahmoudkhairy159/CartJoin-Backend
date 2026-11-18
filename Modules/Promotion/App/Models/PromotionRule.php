<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Promotion\App\Enums\PromotionConditionKind;
use Modules\Promotion\App\Filters\PromotionRuleFilter;
use Modules\Tenant\App\Models\Tenant;

class PromotionRule extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'promotion_rules';

    protected $fillable = [
        'tenant_id',
        'promotion_id',
        'condition_type',
        'payload_json',
    ];

    protected $casts = [
        'condition_kind' => PromotionConditionKind::class,
        'payload_json' => 'array',
    ];

    public function setConditionTypeAttribute(string $type): void
    {
        $this->attributes['condition_type'] = $type;
        $this->attributes['condition_kind'] = PromotionConditionKind::fromWire($type)->value;
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(PromotionRuleFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id');
    }
}
