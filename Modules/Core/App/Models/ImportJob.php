<?php

declare(strict_types=1);

namespace Modules\Core\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

final class ImportJob extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = [
        'tenant_id', 'actor_id', 'actor_type', 'module', 'file_path', 'status',
        'total_rows', 'processed_rows', 'error_count',
    ];

    protected $casts = [
        'total_rows' => 'integer',
        'processed_rows' => 'integer',
        'error_count' => 'integer',
    ];

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    public function errors(): HasMany
    {
        return $this->hasMany(ImportRowError::class);
    }
}
