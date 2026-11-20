<?php

declare(strict_types=1);

namespace Modules\Cms\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentBlockPlacement extends Model
{
    use BelongsToCurrentTenant;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'content_block_id', 'location', 'sort_order'];

    protected $casts = ['content_block_id' => 'integer', 'sort_order' => 'integer'];

    public function block(): BelongsTo
    {
        return $this->belongsTo(ContentBlock::class, 'content_block_id');
    }
}
