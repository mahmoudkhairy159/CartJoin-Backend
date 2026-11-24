<?php

declare(strict_types=1);

namespace Modules\Search\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Search\App\Filters\SearchQueryLogFilter;
use Modules\Tenant\App\Models\Tenant;

class SearchQueryLog extends Model
{
    use BelongsToCurrentTenant;
    use Filterable, HasFactory;

    protected $table = 'search_query_logs';

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'query',
        'result_count',
        'filters_json',
        'event_id',
        'occurred_at',
        'source',
        'click_eligible',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'result_count' => 'integer',
        'filters_json' => 'array',
        'occurred_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(SearchQueryLogFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
