<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Models;

use IlluminateDatabaseEloquentModel;
use IlluminateDatabaseEloquentRelations\MorphTo;
use Modules\MediaUpload\App\Enums\MediaStatus;

class Media extends Model
{
    protected $table = 'media';

    protected $fillable = [
        'tenant_id', 'vendor_id', 'owner_type', 'owner_id', 'disk', 'path',
        'mime_type', 'size', 'status', 'variants',
    ];

    protected function casts(): array
    {
        return ['status' => MediaStatus::class, 'variants' => 'array', 'size' => 'integer'];
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }
}
