<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

class ContentBlockRevision extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = ['tenant_id', 'content_block_id', 'revision', 'payload'];

    protected $casts = ['revision' => 'integer', 'payload' => 'array', 'published_at' => 'datetime'];
}
