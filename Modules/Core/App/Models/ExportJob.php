<?php

declare(strict_types=1);

namespace Modules\Core\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

final class ExportJob extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = [
        'tenant_id', 'actor_id', 'actor_type', 'module', 'file_path', 'status', 'expires_at',
    ];

    protected $casts = ['expires_at' => 'datetime'];

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }
}
