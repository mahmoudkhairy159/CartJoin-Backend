<?php

declare(strict_types=1);

namespace Modules\Seo\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Seo\App\Enums\SeoRedirectType;
use Modules\Seo\App\Filters\SeoRedirectFilter;
use Modules\Tenant\App\Models\Tenant;

class SeoRedirect extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'seo_redirects';

    protected $fillable = [
        'tenant_id',
        'from_path',
        'from_path_key',
        'to_path',
        'authored_to_path',
        'target_product_id',
        'type',
        'is_active',
        'hit_count',
    ];

    protected $casts = [
        'type' => SeoRedirectType::class,

        'hit_count' => 'integer',
        'target_product_id' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(SeoRedirectFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
