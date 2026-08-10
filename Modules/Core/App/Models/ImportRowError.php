<?php

declare(strict_types=1);

namespace Modules\Core\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ImportRowError extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = [
        'tenant_id', 'import_job_id', 'row_number', 'field', 'message',
    ];

    protected $casts = ['row_number' => 'integer'];

    public function importJob(): BelongsTo
    {
        return $this->belongsTo(ImportJob::class);
    }
}
