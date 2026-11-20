<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CmsPageRevision extends Model
{
    protected $fillable = ['revision', 'snapshot', 'created_by_id', 'created_by_type'];

    protected $casts = ['revision' => 'integer', 'snapshot' => 'array'];

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }
}
